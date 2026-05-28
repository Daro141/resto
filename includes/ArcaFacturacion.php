<?php
// /includes/ArcaFacturacion.php
// Cliente mínimo defensivo para Facturación Electrónica ARCA/AFIP WSAA + WSFEv1.
// Requiere extensión PHP SOAP habilitada en el hosting y certificado digital asociado al servicio "Facturación Electrónica".

declare(strict_types=1);

class ArcaFiscalException extends Exception {}

class ArcaFacturacion
{
    private PDO $conn;
    private array $config;
    private string $service = 'wsfe';

    public function __construct(PDO $conn)
    {
        $this->conn = $conn;
        $stmt = $conn->query("SELECT * FROM configuracion_sistema WHERE id = 1");
        $this->config = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function isEnabled(): bool
    {
        return (int)($this->config['fiscal_enabled'] ?? 0) === 1;
    }

    public function getFailMode(): string
    {
        $modo = (string)($this->config['fiscal_fail_mode'] ?? 'bloquear');
        return in_array($modo, ['bloquear', 'permitir_ticket_interno'], true) ? $modo : 'bloquear';
    }

    public function getConfigStatus(): array
    {
        $faltan = [];
        if (!$this->isEnabled()) $faltan[] = 'Facturación fiscal desactivada';
        if (empty($this->config['fiscal_cuit'])) $faltan[] = 'CUIT emisor';
        if ((int)($this->config['fiscal_punto_venta'] ?? 0) <= 0) $faltan[] = 'Punto de venta';
        if (empty($this->config['fiscal_cert_path'])) $faltan[] = 'Ruta del certificado .crt';
        if (empty($this->config['fiscal_key_path'])) $faltan[] = 'Ruta de la clave privada .key';
        if (!class_exists('SoapClient')) $faltan[] = 'Extensión PHP SOAP habilitada';
        if ($this->isEnabled()) {
            $cert = $this->resolvePath((string)($this->config['fiscal_cert_path'] ?? ''));
            $key = $this->resolvePath((string)($this->config['fiscal_key_path'] ?? ''));
            if ($cert === '' || !is_readable($cert)) $faltan[] = 'Certificado no legible en servidor';
            if ($key === '' || !is_readable($key)) $faltan[] = 'Clave privada no legible en servidor';
        }
        return ['ok' => empty($faltan), 'faltan' => $faltan];
    }

    public function dummy(): array
    {
        $client = $this->wsfeClient();
        $resp = $client->FEDummy();
        return json_decode(json_encode($resp), true) ?: [];
    }

    public function autorizarPedido(int $pedidoId, float $importeFiscal, string $metodoPago, float $descuento = 0.0): array
    {
        if (!$this->isEnabled()) {
            return ['emitida' => false, 'estado' => 'desactivado', 'mensaje' => 'Facturación fiscal desactivada.'];
        }

        $status = $this->getConfigStatus();
        if (!$status['ok']) {
            throw new ArcaFiscalException('Configuración fiscal incompleta: ' . implode(', ', $status['faltan']));
        }

        if ($importeFiscal <= 0) {
            return ['emitida' => false, 'estado' => 'sin_importe', 'mensaje' => 'Importe fiscal cero.'];
        }

        $stmtPedido = $this->conn->prepare("SELECT * FROM pedidos WHERE id = ? FOR UPDATE");
        $stmtPedido->execute([$pedidoId]);
        $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);
        if (!$pedido) {
            throw new ArcaFiscalException('Pedido inexistente para facturación fiscal.');
        }

        if (($pedido['fiscal_estado'] ?? '') === 'autorizado' && !empty($pedido['cae'])) {
            return [
                'emitida' => true,
                'estado' => 'ya_autorizado',
                'cae' => (string)$pedido['cae'],
                'vto_cae' => (string)$pedido['vto_cae'],
                'cbte_nro' => (int)($pedido['nro_factura'] ?? 0),
                'cbte_tipo' => (int)($pedido['fiscal_cbte_tipo'] ?? 0),
                'pto_vta' => (int)($pedido['fiscal_pto_venta'] ?? 0),
            ];
        }

        $token = $this->getTokenSign();
        $client = $this->wsfeClient();

        $cuit = (int)preg_replace('/\D+/', '', (string)$this->config['fiscal_cuit']);
        $ptoVta = (int)$this->config['fiscal_punto_venta'];
        $cbteTipo = (int)($this->config['fiscal_tipo_cbte_default'] ?? 6);
        if (!in_array($cbteTipo, [1, 6, 11], true)) {
            $cbteTipo = 6;
        }

        $auth = ['Token' => $token['token'], 'Sign' => $token['sign'], 'Cuit' => $cuit];
        $ultimoResp = $client->FECompUltimoAutorizado(['Auth' => $auth, 'PtoVta' => $ptoVta, 'CbteTipo' => $cbteTipo]);
        $ultimoData = json_decode(json_encode($ultimoResp), true) ?: [];
        $ultimo = (int)($ultimoData['FECompUltimoAutorizadoResult']['CbteNro'] ?? 0);
        $proximo = $ultimo + 1;

        $importeFiscal = round($importeFiscal, 2);
        $ivaAlicuota = (float)($this->config['fiscal_iva_alicuota'] ?? 21.00);
        if ($ivaAlicuota <= 0) $ivaAlicuota = 21.00;

        $impTotal = $importeFiscal;
        $impNeto = $importeFiscal;
        $impIva = 0.00;
        $ivaDetalle = null;

        // Factura A/B de Responsable Inscripto: se informa IVA discriminado internamente aunque el precio sea final.
        // Factura C / Monotributo: IVA cero, todo como neto.
        if (in_array($cbteTipo, [1, 6], true)) {
            $impNeto = round($importeFiscal / (1 + ($ivaAlicuota / 100)), 2);
            $impIva = round($importeFiscal - $impNeto, 2);
            $ivaId = $this->ivaIdFromPorcentaje($ivaAlicuota);
            $ivaDetalle = [
                'AlicIva' => [[
                    'Id' => $ivaId,
                    'BaseImp' => $this->money($impNeto),
                    'Importe' => $this->money($impIva),
                ]]
            ];
        }

        $docTipo = (int)($pedido['fiscal_doc_tipo'] ?? 99);
        $docNro = (int)($pedido['fiscal_doc_nro'] ?? 0);
        if ($docTipo <= 0) $docTipo = 99;
        if ($docTipo === 99) $docNro = 0;

        $fechaCbte = date('Ymd');
        $detalle = [
            'Concepto' => 1,
            'DocTipo' => $docTipo,
            'DocNro' => $docNro,
            'CbteDesde' => $proximo,
            'CbteHasta' => $proximo,
            'CbteFch' => $fechaCbte,
            'ImpTotal' => $this->money($impTotal),
            'ImpTotConc' => '0.00',
            'ImpNeto' => $this->money($impNeto),
            'ImpOpEx' => '0.00',
            'ImpTrib' => '0.00',
            'ImpIVA' => $this->money($impIva),
            'MonId' => 'PES',
            'MonCotiz' => '1.000000',
        ];
        if ($ivaDetalle !== null) {
            $detalle['Iva'] = $ivaDetalle;
        }

        $request = [
            'Auth' => $auth,
            'FeCAEReq' => [
                'FeCabReq' => [
                    'CantReg' => 1,
                    'PtoVta' => $ptoVta,
                    'CbteTipo' => $cbteTipo,
                ],
                'FeDetReq' => [
                    'FECAEDetRequest' => [$detalle]
                ]
            ]
        ];

        try {
            $resp = $client->FECAESolicitar($request);
            $data = json_decode(json_encode($resp), true) ?: [];
        } catch (Throwable $e) {
            // Si ARCA autorizó pero se perdió la respuesta, intentamos recuperar ese comprobante exacto.
            $recuperado = $this->consultarComprobante($client, $auth, $ptoVta, $cbteTipo, $proximo);
            if ($recuperado !== null) {
                $data = $recuperado;
            } else {
                throw new ArcaFiscalException('ARCA no respondió autorización y no se pudo recuperar comprobante: ' . $e->getMessage());
            }
        }

        $resultado = $this->normalizarRespuestaCae($data, $ptoVta, $cbteTipo, $proximo);
        if (($resultado['resultado'] ?? '') !== 'A') {
            $msg = $resultado['mensaje'] ?: 'ARCA rechazó el comprobante.';
            $this->registrarFactura($pedidoId, $ptoVta, $cbteTipo, $proximo, $importeFiscal, 'rechazado', null, null, $request, $data, $msg, null);
            throw new ArcaFiscalException($msg);
        }

        $qrUrl = $this->generarQrUrl($cuit, $ptoVta, $cbteTipo, $proximo, $importeFiscal, $docTipo, $docNro, (string)$resultado['cae'], $fechaCbte);
        $facturaId = $this->registrarFactura($pedidoId, $ptoVta, $cbteTipo, $proximo, $importeFiscal, 'autorizado', (string)$resultado['cae'], (string)$resultado['vto_cae'], $request, $data, null, $qrUrl);

        return [
            'emitida' => true,
            'estado' => 'autorizado',
            'factura_id' => $facturaId,
            'cae' => (string)$resultado['cae'],
            'vto_cae' => (string)$resultado['vto_cae'],
            'cbte_nro' => $proximo,
            'cbte_tipo' => $cbteTipo,
            'pto_vta' => $ptoVta,
            'imp_total' => $importeFiscal,
            'imp_neto' => $impNeto,
            'imp_iva' => $impIva,
            'qr_url' => $qrUrl,
        ];
    }

    private function wsaaUrl(): string
    {
        return (($this->config['fiscal_modo'] ?? 'homologacion') === 'produccion')
            ? 'https://wsaa.afip.gov.ar/ws/services/LoginCms?WSDL'
            : 'https://wsaahomo.afip.gov.ar/ws/services/LoginCms?WSDL';
    }

    private function wsfeUrl(): string
    {
        return (($this->config['fiscal_modo'] ?? 'homologacion') === 'produccion')
            ? 'https://servicios1.afip.gov.ar/wsfev1/service.asmx?WSDL'
            : 'https://wswhomo.afip.gov.ar/wsfev1/service.asmx?WSDL';
    }

    private function wsfeClient()
    {
        if (!class_exists('SoapClient')) {
            throw new ArcaFiscalException('El hosting no tiene habilitada la extensión PHP SOAP. Activala antes de facturar con ARCA.');
        }
        return new SoapClient($this->wsfeUrl(), [
            'exceptions' => true,
            'trace' => false,
            'connection_timeout' => 20,
            'cache_wsdl' => WSDL_CACHE_MEMORY,
            'encoding' => 'UTF-8',
        ]);
    }

    private function wsaaClient()
    {
        if (!class_exists('SoapClient')) {
            throw new ArcaFiscalException('El hosting no tiene habilitada la extensión PHP SOAP.');
        }
        return new SoapClient($this->wsaaUrl(), [
            'exceptions' => true,
            'trace' => false,
            'connection_timeout' => 20,
            'cache_wsdl' => WSDL_CACHE_MEMORY,
            'encoding' => 'UTF-8',
        ]);
    }

    private function getTokenSign(): array
    {
        $modo = (string)($this->config['fiscal_modo'] ?? 'homologacion');
        $stmt = $this->conn->prepare("SELECT token, sign, expiration_time FROM arca_tokens WHERE service = ? AND modo = ? AND expiration_time > DATE_ADD(NOW(), INTERVAL 5 MINUTE) ORDER BY id DESC LIMIT 1");
        $stmt->execute([$this->service, $modo]);
        $cached = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($cached) {
            return ['token' => $cached['token'], 'sign' => $cached['sign']];
        }

        $tra = $this->crearTra();
        $cms = $this->firmarTra($tra);
        $client = $this->wsaaClient();
        $resp = $client->loginCms(['in0' => $cms]);
        $xml = (string)($resp->loginCmsReturn ?? '');
        if ($xml === '') {
            throw new ArcaFiscalException('WSAA no devolvió ticket de acceso.');
        }

        $sxml = @simplexml_load_string($xml);
        if (!$sxml) {
            throw new ArcaFiscalException('No se pudo leer la respuesta XML de WSAA.');
        }

        $token = (string)$sxml->credentials->token;
        $sign = (string)$sxml->credentials->sign;
        $expirationRaw = (string)$sxml->header->expirationTime;
        $expiration = date('Y-m-d H:i:s', strtotime($expirationRaw));

        if ($token === '' || $sign === '') {
            throw new ArcaFiscalException('WSAA no devolvió token/sign válidos.');
        }

        $stmtIns = $this->conn->prepare("INSERT INTO arca_tokens (service, modo, token, sign, expiration_time) VALUES (?, ?, ?, ?, ?)");
        $stmtIns->execute([$this->service, $modo, $token, $sign, $expiration]);

        return ['token' => $token, 'sign' => $sign];
    }

    private function crearTra(): string
    {
        $uniqueId = time();
        $genTime = date('c', time() - 60);
        $expTime = date('c', time() + 11 * 3600);
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<loginTicketRequest version="1.0">
  <header>
    <uniqueId>{$uniqueId}</uniqueId>
    <generationTime>{$genTime}</generationTime>
    <expirationTime>{$expTime}</expirationTime>
  </header>
  <service>{$this->service}</service>
</loginTicketRequest>
XML;
    }

    private function firmarTra(string $tra): string
    {
        $cert = $this->resolvePath((string)$this->config['fiscal_cert_path']);
        $key = $this->resolvePath((string)$this->config['fiscal_key_path']);
        $pass = (string)($this->config['fiscal_key_pass'] ?? '');

        if (!is_readable($cert)) throw new ArcaFiscalException('No se puede leer certificado fiscal: ' . $cert);
        if (!is_readable($key)) throw new ArcaFiscalException('No se puede leer clave privada fiscal: ' . $key);

        $tmpBase = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'arca_' . bin2hex(random_bytes(8));
        $traFile = $tmpBase . '.xml';
        $cmsFile = $tmpBase . '.cms';
        file_put_contents($traFile, $tra, LOCK_EX);

        $privateKey = $pass !== '' ? ['file://' . $key, $pass] : 'file://' . $key;
        $ok = @openssl_pkcs7_sign($traFile, $cmsFile, 'file://' . $cert, $privateKey, [], 0);
        @unlink($traFile);

        if (!$ok || !is_file($cmsFile)) {
            @unlink($cmsFile);
            throw new ArcaFiscalException('No se pudo firmar el TRA con OpenSSL. Revisá certificado, clave privada y passphrase.');
        }

        $cms = (string)file_get_contents($cmsFile);
        @unlink($cmsFile);
        $parts = preg_split('/\r?\n\r?\n/', $cms, 2);
        $payload = isset($parts[1]) ? trim($parts[1]) : trim($cms);
        $payload = preg_replace('/\r|\n/', '', $payload);
        if ($payload === '') {
            throw new ArcaFiscalException('Firma CMS vacía.');
        }
        return $payload;
    }

    private function consultarComprobante($client, array $auth, int $ptoVta, int $cbteTipo, int $cbteNro): ?array
    {
        try {
            $resp = $client->FECompConsultar([
                'Auth' => $auth,
                'FeCompConsReq' => [
                    'CbteTipo' => $cbteTipo,
                    'CbteNro' => $cbteNro,
                    'PtoVta' => $ptoVta,
                ]
            ]);
            $data = json_decode(json_encode($resp), true) ?: [];
            if (!empty($data['FECompConsultarResult']['ResultGet']['CodAutorizacion'])) {
                return $data;
            }
        } catch (Throwable $e) {}
        return null;
    }

    private function normalizarRespuestaCae(array $data, int $ptoVta, int $cbteTipo, int $cbteNro): array
    {
        $result = $data['FECAESolicitarResult'] ?? null;
        if ($result) {
            $det = $result['FeDetResp']['FECAEDetResponse'] ?? [];
            if (isset($det[0])) $det = $det[0];
            $resultado = (string)($det['Resultado'] ?? $result['FeCabResp']['Resultado'] ?? '');
            $cae = (string)($det['CAE'] ?? '');
            $vto = (string)($det['CAEFchVto'] ?? '');
            $mensaje = $this->extraerMensajes($result) . ' ' . $this->extraerMensajes($det);
            return [
                'resultado' => $resultado,
                'cae' => $cae,
                'vto_cae' => $vto !== '' ? date('Y-m-d', strtotime($vto)) : '',
                'mensaje' => trim($mensaje),
            ];
        }

        $cons = $data['FECompConsultarResult']['ResultGet'] ?? null;
        if ($cons) {
            $cae = (string)($cons['CodAutorizacion'] ?? '');
            $vto = (string)($cons['FchVto'] ?? '');
            return [
                'resultado' => $cae !== '' ? 'A' : 'R',
                'cae' => $cae,
                'vto_cae' => $vto !== '' ? date('Y-m-d', strtotime($vto)) : '',
                'mensaje' => '',
            ];
        }

        return ['resultado' => 'R', 'cae' => '', 'vto_cae' => '', 'mensaje' => $this->extraerMensajes($data) ?: 'Respuesta ARCA no reconocida.'];
    }

    private function extraerMensajes($data): string
    {
        $mensajes = [];
        $walker = function ($node) use (&$walker, &$mensajes) {
            if (!is_array($node)) return;
            foreach ($node as $k => $v) {
                if (in_array($k, ['Err', 'Obs', 'Evt'], true)) {
                    $arr = isset($v[0]) ? $v : [$v];
                    foreach ($arr as $x) {
                        if (is_array($x)) {
                            $code = $x['Code'] ?? '';
                            $msg = $x['Msg'] ?? '';
                            if ($msg !== '') $mensajes[] = trim(($code !== '' ? $code . ': ' : '') . $msg);
                        }
                    }
                } elseif (is_array($v)) {
                    $walker($v);
                }
            }
        };
        $walker($data);
        return implode(' | ', array_unique($mensajes));
    }

    private function registrarFactura(int $pedidoId, int $ptoVta, int $cbteTipo, int $cbteNro, float $importe, string $estado, ?string $cae, ?string $vtoCae, array $request, array $response, ?string $error, ?string $qrUrl): int
    {
        $stmt = $this->conn->prepare("INSERT INTO facturas_arca
            (pedido_id, modo, pto_venta, cbte_tipo, cbte_nro, importe_total, estado, cae, vto_cae, request_json, response_json, error_mensaje, qr_url, creado_en)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE estado = VALUES(estado), cae = VALUES(cae), vto_cae = VALUES(vto_cae), response_json = VALUES(response_json), error_mensaje = VALUES(error_mensaje), qr_url = VALUES(qr_url)");
        $stmt->execute([
            $pedidoId,
            (string)($this->config['fiscal_modo'] ?? 'homologacion'),
            $ptoVta,
            $cbteTipo,
            $cbteNro,
            $importe,
            $estado,
            $cae,
            $vtoCae,
            json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $error,
            $qrUrl,
        ]);

        $id = (int)$this->conn->lastInsertId();
        if ($id === 0) {
            $q = $this->conn->prepare("SELECT id FROM facturas_arca WHERE pedido_id = ? LIMIT 1");
            $q->execute([$pedidoId]);
            $id = (int)$q->fetchColumn();
        }
        return $id;
    }

    private function generarQrUrl(int $cuit, int $ptoVta, int $tipoCmp, int $nroCmp, float $importe, int $docTipo, int $docNro, string $cae, string $fechaYmd): string
    {
        $payload = [
            'ver' => 1,
            'fecha' => date('Y-m-d', strtotime($fechaYmd)),
            'cuit' => $cuit,
            'ptoVta' => $ptoVta,
            'tipoCmp' => $tipoCmp,
            'nroCmp' => $nroCmp,
            'importe' => round($importe, 2),
            'moneda' => 'PES',
            'ctz' => 1,
            'tipoDocRec' => $docTipo,
            'nroDocRec' => $docNro,
            'tipoCodAut' => 'E',
            'codAut' => (int)$cae,
        ];
        return 'https://www.afip.gob.ar/fe/qr/?p=' . base64_encode(json_encode($payload, JSON_UNESCAPED_SLASHES));
    }

    private function resolvePath(string $path): string
    {
        $path = trim($path);
        if ($path === '') return '';
        if (preg_match('/^([A-Za-z]:\\\\|\/)/', $path)) {
            return $path;
        }
        return realpath(__DIR__ . '/../' . $path) ?: (__DIR__ . '/../' . $path);
    }

    private function money(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }

    private function ivaIdFromPorcentaje(float $porcentaje): int
    {
        $map = [
            '0.00' => 3,
            '10.50' => 4,
            '21.00' => 5,
            '27.00' => 6,
            '5.00' => 8,
            '2.50' => 9,
        ];
        $key = number_format($porcentaje, 2, '.', '');
        return $map[$key] ?? 5;
    }
}
?>

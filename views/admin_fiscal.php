<?php
// /views/admin_fiscal.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';
require_once '../includes/ArcaFacturacion.php';

$db = new Database();
$conn = $db->getConnection();
requirePermission('admin_total', $conn);

// Esquema fiscal portable para producción. No depende de ADD COLUMN IF NOT EXISTS.
asegurarEsquemaFiscalRuntime($conn);

$mensaje = '';
$tipo_mensaje = 'success';
$test_resultado = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $accion = $_POST['accion'] ?? 'guardar';

    if ($accion === 'guardar') {
        $enabled = isset($_POST['fiscal_enabled']) ? 1 : 0;
        $modo = in_array($_POST['fiscal_modo'] ?? '', ['homologacion', 'produccion'], true) ? $_POST['fiscal_modo'] : 'homologacion';
        $razon = trim($_POST['fiscal_razon_social'] ?? '');
        $cuit = preg_replace('/\D+/', '', (string)($_POST['fiscal_cuit'] ?? ''));
        $condicion = in_array($_POST['fiscal_condicion_iva'] ?? '', ['responsable_inscripto','monotributo','exento'], true) ? $_POST['fiscal_condicion_iva'] : 'responsable_inscripto';
        $pto = max(1, (int)($_POST['fiscal_punto_venta'] ?? 1));
        $cbte = (int)($_POST['fiscal_tipo_cbte_default'] ?? 6);
        if (!in_array($cbte, [1, 6, 11], true)) $cbte = 6;
        $iva = is_numeric($_POST['fiscal_iva_alicuota'] ?? '') ? (float)$_POST['fiscal_iva_alicuota'] : 21.00;
        $cert = trim($_POST['fiscal_cert_path'] ?? 'private/arca/certificado.crt');
        $key = trim($_POST['fiscal_key_path'] ?? 'private/arca/privada.key');
        $pass = trim($_POST['fiscal_key_pass'] ?? '');
        $domicilio = trim($_POST['fiscal_domicilio'] ?? '');
        $iibb = trim($_POST['fiscal_iibb'] ?? '');
        $inicio = trim($_POST['fiscal_inicio_actividades'] ?? '');
        $fail = in_array($_POST['fiscal_fail_mode'] ?? '', ['bloquear','permitir_ticket_interno'], true) ? $_POST['fiscal_fail_mode'] : 'bloquear';

        $stmt = $conn->prepare("UPDATE configuracion_sistema SET
            fiscal_enabled = ?, fiscal_modo = ?, fiscal_razon_social = ?, fiscal_cuit = ?, fiscal_condicion_iva = ?,
            fiscal_punto_venta = ?, fiscal_tipo_cbte_default = ?, fiscal_iva_alicuota = ?, fiscal_cert_path = ?, fiscal_key_path = ?,
            fiscal_key_pass = ?, fiscal_domicilio = ?, fiscal_iibb = ?, fiscal_inicio_actividades = ?, fiscal_fail_mode = ?
            WHERE id = 1");
        $stmt->execute([$enabled, $modo, $razon, $cuit, $condicion, $pto, $cbte, $iva, $cert, $key, $pass, $domicilio, $iibb, ($inicio !== '' ? $inicio : null), $fail]);

        if (function_exists('registrarEvento')) {
            registrarEvento($conn, $_SESSION['usuario_id'], 'CONFIG_FISCAL_ARCA', 'Actualizó configuración fiscal ARCA. Modo: ' . $modo . ', PV: ' . $pto . ', comprobante: ' . $cbte);
        }
        $mensaje = 'Configuración fiscal guardada.';
    }

    if ($accion === 'test_dummy') {
        try {
            $fiscal = new ArcaFacturacion($conn);
            $test_resultado = $fiscal->dummy();
            $mensaje = 'Test FEDummy ejecutado. Si ves AppServer/DbServer/AuthServer OK, el WSFE responde.';
            $tipo_mensaje = 'success';
        } catch (Throwable $e) {
            $mensaje = 'No se pudo probar ARCA: ' . $e->getMessage();
            $tipo_mensaje = 'danger';
        }
    }
}

$config = $conn->query("SELECT * FROM configuracion_sistema WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$fiscalObj = new ArcaFacturacion($conn);
$status = $fiscalObj->getConfigStatus();
require_once '../includes/header.php';
?>

<style>
body, html, main, .bg-light, .bg-white { background:#000 !important; color:#fff !important; }
.panel { background:#111; border:1px solid #333; border-radius:12px; padding:20px; box-shadow:0 8px 24px rgba(0,0,0,.5); }
.form-control, .form-select { background:#000 !important; color:#fff !important; border:2px solid #444 !important; font-weight:700; }
.form-control:focus, .form-select:focus { border-color:#0d6efd !important; box-shadow:none; }
label { color:#aaa; font-weight:900; text-transform:uppercase; font-size:.85rem; }
.badge-big { font-size:1rem; padding:.6rem .9rem; }
pre { white-space:pre-wrap; color:#b7ffb7; background:#050505; border:1px solid #333; padding:12px; border-radius:8px; }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4 panel flex-wrap gap-3">
        <h2 class="fw-bold m-0">🧾 FISCAL ARCA / FACTURACIÓN ELECTRÓNICA</h2>
        <a href="admin_configuracion.php" class="btn btn-outline-secondary text-white fw-bold">⬅ Configuración general</a>
    </div>

    <?php if($mensaje): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?> fw-bold"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-xl-8">
            <form method="POST" class="panel">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($token_seguridad); ?>">
                <input type="hidden" name="accion" value="guardar">

                <div class="d-flex align-items-center justify-content-between border-bottom border-secondary pb-3 mb-4">
                    <div>
                        <h4 class="fw-bold m-0">Configuración fiscal</h4>
                        <small class="text-secondary">Activar solo cuando certificado, punto de venta y relación ARCA estén listos.</small>
                    </div>
                    <div class="form-check form-switch fs-4">
                        <input class="form-check-input" type="checkbox" name="fiscal_enabled" value="1" <?php echo ((int)($config['fiscal_enabled'] ?? 0) === 1) ? 'checked' : ''; ?>>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label>Modo</label>
                        <select name="fiscal_modo" class="form-select">
                            <option value="homologacion" <?php echo (($config['fiscal_modo'] ?? '') === 'homologacion') ? 'selected' : ''; ?>>Homologación / prueba</option>
                            <option value="produccion" <?php echo (($config['fiscal_modo'] ?? '') === 'produccion') ? 'selected' : ''; ?>>Producción real</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label>CUIT emisor</label>
                        <input type="text" name="fiscal_cuit" class="form-control" value="<?php echo htmlspecialchars($config['fiscal_cuit'] ?? ''); ?>" placeholder="20123456789">
                    </div>
                    <div class="col-md-4">
                        <label>Punto de venta ARCA</label>
                        <input type="number" name="fiscal_punto_venta" class="form-control" min="1" value="<?php echo htmlspecialchars((string)($config['fiscal_punto_venta'] ?? 1)); ?>">
                    </div>

                    <div class="col-md-6">
                        <label>Razón social</label>
                        <input type="text" name="fiscal_razon_social" class="form-control" value="<?php echo htmlspecialchars($config['fiscal_razon_social'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6">
                        <label>Domicilio fiscal</label>
                        <input type="text" name="fiscal_domicilio" class="form-control" value="<?php echo htmlspecialchars($config['fiscal_domicilio'] ?? ''); ?>">
                    </div>

                    <div class="col-md-4">
                        <label>Condición IVA</label>
                        <select name="fiscal_condicion_iva" class="form-select">
                            <option value="responsable_inscripto" <?php echo (($config['fiscal_condicion_iva'] ?? '') === 'responsable_inscripto') ? 'selected' : ''; ?>>Responsable Inscripto</option>
                            <option value="monotributo" <?php echo (($config['fiscal_condicion_iva'] ?? '') === 'monotributo') ? 'selected' : ''; ?>>Monotributo</option>
                            <option value="exento" <?php echo (($config['fiscal_condicion_iva'] ?? '') === 'exento') ? 'selected' : ''; ?>>Exento</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label>Comprobante por defecto</label>
                        <select name="fiscal_tipo_cbte_default" class="form-select">
                            <option value="6" <?php echo ((int)($config['fiscal_tipo_cbte_default'] ?? 6) === 6) ? 'selected' : ''; ?>>Factura B / Consumidor Final</option>
                            <option value="11" <?php echo ((int)($config['fiscal_tipo_cbte_default'] ?? 6) === 11) ? 'selected' : ''; ?>>Factura C / Monotributo</option>
                            <option value="1" <?php echo ((int)($config['fiscal_tipo_cbte_default'] ?? 6) === 1) ? 'selected' : ''; ?>>Factura A</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label>IVA interno</label>
                        <select name="fiscal_iva_alicuota" class="form-select">
                            <?php foreach(['21.00'=>'21%', '10.50'=>'10,5%', '27.00'=>'27%', '0.00'=>'0%'] as $v=>$txt): ?>
                                <option value="<?php echo $v; ?>" <?php echo (number_format((float)($config['fiscal_iva_alicuota'] ?? 21), 2, '.', '') === $v) ? 'selected' : ''; ?>><?php echo $txt; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label>Ruta certificado .crt</label>
                        <input type="text" name="fiscal_cert_path" class="form-control" value="<?php echo htmlspecialchars($config['fiscal_cert_path'] ?? 'private/arca/certificado.crt'); ?>">
                    </div>
                    <div class="col-md-6">
                        <label>Ruta clave privada .key</label>
                        <input type="text" name="fiscal_key_path" class="form-control" value="<?php echo htmlspecialchars($config['fiscal_key_path'] ?? 'private/arca/privada.key'); ?>">
                    </div>
                    <div class="col-md-4">
                        <label>Clave/passphrase key</label>
                        <input type="password" name="fiscal_key_pass" class="form-control" value="<?php echo htmlspecialchars($config['fiscal_key_pass'] ?? ''); ?>" autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label>Ingresos Brutos</label>
                        <input type="text" name="fiscal_iibb" class="form-control" value="<?php echo htmlspecialchars($config['fiscal_iibb'] ?? ''); ?>">
                    </div>
                    <div class="col-md-4">
                        <label>Inicio actividades</label>
                        <input type="date" name="fiscal_inicio_actividades" class="form-control" value="<?php echo htmlspecialchars($config['fiscal_inicio_actividades'] ?? ''); ?>">
                    </div>

                    <div class="col-12">
                        <label>Si ARCA falla al cobrar</label>
                        <select name="fiscal_fail_mode" class="form-select border-warning">
                            <option value="bloquear" <?php echo (($config['fiscal_fail_mode'] ?? 'bloquear') === 'bloquear') ? 'selected' : ''; ?>>Bloquear cobro hasta autorizar CAE</option>
                            <option value="permitir_ticket_interno" <?php echo (($config['fiscal_fail_mode'] ?? '') === 'permitir_ticket_interno') ? 'selected' : ''; ?>>Permitir ticket interno y marcar error fiscal</option>
                        </select>
                    </div>
                </div>

                <button class="btn btn-primary w-100 fw-bold fs-5 mt-4 py-3" type="submit">💾 GUARDAR FISCAL</button>
            </form>
        </div>

        <div class="col-xl-4">
            <div class="panel mb-4">
                <h4 class="fw-bold">Estado</h4>
                <?php if($status['ok']): ?>
                    <span class="badge bg-success badge-big">Configuración completa</span>
                <?php else: ?>
                    <span class="badge bg-warning text-dark badge-big">Faltan datos</span>
                    <ul class="mt-3">
                        <?php foreach($status['faltan'] as $f): ?><li><?php echo htmlspecialchars($f); ?></li><?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <form method="POST" class="panel mb-4">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($token_seguridad); ?>">
                <input type="hidden" name="accion" value="test_dummy">
                <h4 class="fw-bold">Test conexión</h4>
                <p class="text-secondary">Prueba conectividad con WSFEv1. No emite factura.</p>
                <button class="btn btn-outline-info w-100 fw-bold" type="submit">🔌 PROBAR FEDUMMY</button>
                <?php if($test_resultado !== null): ?>
                    <pre class="mt-3"><?php echo htmlspecialchars(json_encode($test_resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre>
                <?php endif; ?>
            </form>

            <div class="panel border-warning">
                <h4 class="fw-bold text-warning">Checklist ARCA</h4>
                <ol class="mb-0">
                    <li>Crear punto de venta para Web Services.</li>
                    <li>Obtener certificado digital de producción.</li>
                    <li>Asociar certificado al servicio Facturación Electrónica.</li>
                    <li>Subir <b>certificado.crt</b> y <b>privada.key</b> a <code>private/arca/</code>.</li>
                    <li>Guardar esta pantalla.</li>
                    <li>Probar primero en homologación.</li>
                    <li>Recién después activar producción.</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

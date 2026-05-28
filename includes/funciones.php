<?php
// /includes/funciones.php
declare(strict_types=1);

/**
 * Registra eventos en la auditoría.
 */
function registrarEvento($conn, $usuario_id, $accion, $detalles): void {
    try {
        $stmt = $conn->prepare('INSERT INTO auditoria (usuario_id, accion, detalles) VALUES (?, ?, ?)');
        $stmt->execute([(int)$usuario_id, (string)$accion, (string)$detalles]);
    } catch (PDOException $e) {
        error_log('Error en auditoria: ' . $e->getMessage());
    }
}

/**
 * Convierte montos escritos con formato argentino o decimal común a float.
 * Ejemplos: "6.000" => 6000, "6.000,50" => 6000.50, "6000.50" => 6000.50.
 */
function normalizarMonto($valor): float {
    $raw = trim((string)$valor);
    $raw = preg_replace('/[^0-9,\.\-]/', '', $raw) ?? '';
    if ($raw === '' || $raw === '-' || $raw === ',' || $raw === '.') {
        return 0.0;
    }

    $tieneComa = strpos($raw, ',') !== false;
    $tienePunto = strpos($raw, '.') !== false;

    if ($tieneComa && $tienePunto) {
        $raw = str_replace('.', '', $raw);
        $raw = str_replace(',', '.', $raw);
    } elseif ($tieneComa) {
        $raw = str_replace('.', '', $raw);
        $raw = str_replace(',', '.', $raw);
    } elseif ($tienePunto) {
        $partes = explode('.', $raw);
        $ultima = end($partes);
        if (count($partes) > 1 && strlen((string)$ultima) === 3) {
            $raw = str_replace('.', '', $raw);
        }
    }

    return is_numeric($raw) ? (float)$raw : 0.0;
}

/**
 * Validador de datos de entrada.
 */
function validarRequest(array $campos): array {
    $datos = [];
    foreach ($campos as $campo => $tipo) {
        if (!isset($_POST[$campo]) || $_POST[$campo] === '') {
            error_log("Falta campo requerido: $campo");
            die('Error: Información incompleta.');
        }
        
        $valor = $_POST[$campo];
        
        switch ($tipo) {
            case 'int':
                $datos[$campo] = (int)$valor;
                break;
            case 'float':
                $datos[$campo] = normalizarMonto($valor);
                break;
            case 'string':
                $datos[$campo] = textoPlano($valor, 255);
                break;
            default:
                $datos[$campo] = $valor;
        }
    }
    return $datos;
}

/**
 * Bloqueo de pedido para evitar concurrencia.
 */
function bloquearPedidoParaEscritura($conn, $pedido_id) {
    $stmt = $conn->prepare('SELECT id, estado FROM pedidos WHERE id = ? FOR UPDATE');
    $stmt->execute([(int)$pedido_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Escapado HTML consistente para vistas.
 */
function e($valor): string {
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Valida nombres de tablas/columnas antes de usarlos como identificadores SQL.
 */
function validarIdentificadorSql(string $nombre): string {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $nombre)) {
        throw new InvalidArgumentException('Identificador SQL inválido.');
    }
    return $nombre;
}

function columnaExiste(PDO $conn, string $tabla, string $columna): bool {
    validarIdentificadorSql($tabla);
    validarIdentificadorSql($columna);
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$tabla, $columna]);
    return ((int)$stmt->fetchColumn()) > 0;
}

function asegurarColumna(PDO $conn, string $tabla, string $columna, string $definicion): void {
    $tabla = validarIdentificadorSql($tabla);
    $columna = validarIdentificadorSql($columna);
    if (columnaExiste($conn, $tabla, $columna)) {
        return;
    }
    try {
        $conn->exec("ALTER TABLE `$tabla` ADD COLUMN `$columna` $definicion");
    } catch (Throwable $e) {
        // Otra petición pudo haber creado la columna al mismo tiempo. Revalidamos antes de registrar error.
        if (!columnaExiste($conn, $tabla, $columna)) {
            error_log("No se pudo asegurar columna $tabla.$columna: " . $e->getMessage());
        }
    }
}


/**
 * Asegura la tabla de trazabilidad operativa por pedido.
 */

/**
 * Asegura la tabla de notificaciones internas del sistema.
 */
function asegurarNotificacionesRuntime(PDO $conn): void {
    try {
        $conn->exec("CREATE TABLE IF NOT EXISTS notificaciones (
            id INT NOT NULL AUTO_INCREMENT,
            usuario_id INT NOT NULL,
            pedido_id INT DEFAULT NULL,
            tipo VARCHAR(60) NOT NULL DEFAULT 'sistema',
            titulo VARCHAR(160) NOT NULL,
            mensaje TEXT NOT NULL,
            link VARCHAR(255) DEFAULT NULL,
            leida TINYINT(1) NOT NULL DEFAULT 0,
            fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            leida_en DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_notif_usuario_leida (usuario_id, leida, fecha),
            KEY idx_notif_pedido (pedido_id),
            KEY idx_notif_fecha (fecha)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    } catch (Throwable $e) {
        error_log('No se pudo asegurar notificaciones: ' . $e->getMessage());
    }
}

/**
 * Crea una notificación interna para un usuario.
 */
function crearNotificacion(PDO $conn, int $usuario_id, ?int $pedido_id, string $tipo, string $titulo, string $mensaje, ?string $link = null): void {
    if ($usuario_id <= 0 || trim($titulo) === '' || trim($mensaje) === '') {
        return;
    }

    try {
        // Nunca ejecutar DDL dentro de una transacción: MySQL/MariaDB hace commit implícito.
        if (!$conn->inTransaction()) {
            asegurarNotificacionesRuntime($conn);
        }
        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_id, pedido_id, tipo, titulo, mensaje, link) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $usuario_id,
            $pedido_id ?: null,
            textoPlano($tipo, 60),
            textoPlano($titulo, 160),
            textoPlano($mensaje, 1000),
            $link !== null ? textoPlano($link, 255) : null
        ]);
    } catch (Throwable $e) {
        error_log('No se pudo crear notificación: ' . $e->getMessage());
    }
}

/**
 * Avisa a mozo responsable, administradores y cajeros activos cuando cocina despacha.
 */
function notificarComandaLista(PDO $conn, int $pedido_id, int $usuario_cocina_id): void {
    if ($pedido_id <= 0) {
        return;
    }

    try {
        // Nunca ejecutar DDL dentro de una transacción: la tabla debe estar asegurada antes.
        if (!$conn->inTransaction()) {
            asegurarNotificacionesRuntime($conn);
        }

        $stmtPedido = $conn->prepare("
            SELECT p.id, p.tipo_pedido, p.cliente_nombre, p.mozo_id, m.numero AS mesa_numero
            FROM pedidos p
            LEFT JOIN mesas m ON m.id = p.mesa_id
            WHERE p.id = ?
            LIMIT 1
        ");
        $stmtPedido->execute([$pedido_id]);
        $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);
        if (!$pedido) {
            return;
        }

        $destinatarios = [];

        if (!empty($pedido['mozo_id'])) {
            $destinatarios[(int)$pedido['mozo_id']] = true;
        }

        // Admins y cajeros activos.
        $stmtUsuarios = $conn->query("SELECT id FROM usuarios WHERE estado = 'activo' AND rol_id IN (1, 2)");
        foreach ($stmtUsuarios->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $destinatarios[(int)$uid] = true;
        }

        // Evita duplicar aviso al propio usuario que despachó si también tiene otro rol operativo.
        unset($destinatarios[$usuario_cocina_id]);

        $origen = strtolower((string)($pedido['tipo_pedido'] ?? 'salon'));
        if ($origen === 'salon') {
            $tituloPedido = 'Mesa ' . ($pedido['mesa_numero'] ?? 's/n');
        } else {
            $tituloPedido = strtoupper($origen) . (!empty($pedido['cliente_nombre']) ? ' - ' . $pedido['cliente_nombre'] : '');
        }

        $titulo = 'Comanda lista: ' . $tituloPedido;
        $mensaje = 'Cocina marcó como lista/despachada la comanda del pedido #' . $pedido_id . '.';
        $link = 'comanda.php?pedido_id=' . $pedido_id;

        foreach (array_keys($destinatarios) as $uid) {
            crearNotificacion($conn, (int)$uid, $pedido_id, 'COCINA_LISTA', $titulo, $mensaje, $link);
        }

        registrarEventoPedido($conn, $pedido_id, $usuario_cocina_id, 'NOTIFICACION_COCINA_LISTA', 'Se notificó a mozo/caja/admin que cocina despachó la comanda.');
    } catch (Throwable $e) {
        error_log('No se pudo notificar comanda lista: ' . $e->getMessage());
    }
}


function asegurarTrazabilidadOperativaRuntime(PDO $conn): void {
    try {
        $conn->exec("CREATE TABLE IF NOT EXISTS pedido_eventos (
            id INT NOT NULL AUTO_INCREMENT,
            pedido_id INT NOT NULL,
            detalle_id INT DEFAULT NULL,
            usuario_id INT DEFAULT NULL,
            accion VARCHAR(60) NOT NULL,
            descripcion TEXT NOT NULL,
            fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_pedido_eventos_pedido (pedido_id, fecha),
            KEY idx_pedido_eventos_usuario (usuario_id, fecha),
            KEY idx_pedido_eventos_detalle (detalle_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    } catch (Throwable $e) {
        error_log('No se pudo asegurar pedido_eventos: ' . $e->getMessage());
    }
}

/**
 * Registra un evento de trazabilidad ligado a un pedido.
 */
function registrarEventoPedido(PDO $conn, int $pedido_id, ?int $usuario_id, string $accion, string $descripcion, ?int $detalle_id = null): void {
    if ($pedido_id <= 0 || trim($accion) === '' || trim($descripcion) === '') {
        return;
    }

    try {
        // Nunca ejecutar DDL dentro de una transacción: MySQL/MariaDB hace commit implícito.
        if (!$conn->inTransaction()) {
            asegurarTrazabilidadOperativaRuntime($conn);
        }
        $stmt = $conn->prepare('INSERT INTO pedido_eventos (pedido_id, detalle_id, usuario_id, accion, descripcion) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$pedido_id, $detalle_id, $usuario_id ?: null, textoPlano($accion, 60), textoPlano($descripcion, 1000)]);
    } catch (Throwable $e) {
        error_log('Error en pedido_eventos: ' . $e->getMessage());
    }
}

/**
 * Esquema fiscal/producción compatible con MySQL/MariaDB sin depender de ADD COLUMN IF NOT EXISTS.
 */
function asegurarEsquemaFiscalRuntime(PDO $conn): void {
    $columnasConfiguracion = [
        'fiscal_enabled' => "TINYINT(1) NOT NULL DEFAULT 0",
        'fiscal_modo' => "ENUM('homologacion','produccion') NOT NULL DEFAULT 'homologacion'",
        'fiscal_razon_social' => "VARCHAR(150) DEFAULT NULL",
        'fiscal_cuit' => "VARCHAR(20) DEFAULT NULL",
        'fiscal_condicion_iva' => "ENUM('responsable_inscripto','monotributo','exento') NOT NULL DEFAULT 'responsable_inscripto'",
        'fiscal_punto_venta' => "INT NOT NULL DEFAULT 1",
        'fiscal_tipo_cbte_default' => "INT NOT NULL DEFAULT 6",
        'fiscal_iva_alicuota' => "DECIMAL(5,2) NOT NULL DEFAULT 21.00",
        'fiscal_cert_path' => "VARCHAR(255) DEFAULT 'private/arca/certificado.crt'",
        'fiscal_key_path' => "VARCHAR(255) DEFAULT 'private/arca/privada.key'",
        'fiscal_key_pass' => "VARCHAR(255) DEFAULT NULL",
        'fiscal_domicilio' => "VARCHAR(255) DEFAULT NULL",
        'fiscal_iibb' => "VARCHAR(80) DEFAULT NULL",
        'fiscal_inicio_actividades' => "DATE DEFAULT NULL",
        'fiscal_fail_mode' => "ENUM('bloquear','permitir_ticket_interno') NOT NULL DEFAULT 'bloquear'",
    ];
    foreach ($columnasConfiguracion as $columna => $definicion) {
        asegurarColumna($conn, 'configuracion_sistema', $columna, $definicion);
    }

    $columnasPedidos = [
        'cajero_id' => "INT DEFAULT NULL",
        'factura_arca_id' => "INT DEFAULT NULL",
        'fiscal_estado' => "ENUM('pendiente','autorizado','rechazado','error','desactivado','no_configurado','sin_importe') NOT NULL DEFAULT 'pendiente'",
        'fiscal_error' => "TEXT DEFAULT NULL",
        'fiscal_cbte_tipo' => "INT DEFAULT NULL",
        'fiscal_pto_venta' => "INT DEFAULT NULL",
        'fiscal_imp_neto' => "DECIMAL(10,2) DEFAULT NULL",
        'fiscal_imp_iva' => "DECIMAL(10,2) DEFAULT NULL",
        'fiscal_imp_total' => "DECIMAL(10,2) DEFAULT NULL",
        'fiscal_qr_url' => "TEXT DEFAULT NULL",
        'fiscal_doc_tipo' => "INT DEFAULT 99",
        'fiscal_doc_nro' => "BIGINT DEFAULT 0",
        'cae' => "VARCHAR(30) DEFAULT NULL",
        'vto_cae' => "DATE DEFAULT NULL",
        'nro_factura' => "INT DEFAULT NULL",
        'tipo_factura' => "VARCHAR(5) DEFAULT NULL",
    ];
    foreach ($columnasPedidos as $columna => $definicion) {
        asegurarColumna($conn, 'pedidos', $columna, $definicion);
    }

    try {
        $conn->exec("CREATE TABLE IF NOT EXISTS arca_tokens (
            id INT NOT NULL AUTO_INCREMENT,
            service VARCHAR(30) NOT NULL,
            modo ENUM('homologacion','produccion') NOT NULL DEFAULT 'homologacion',
            token TEXT NOT NULL,
            sign TEXT NOT NULL,
            expiration_time DATETIME NOT NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_arca_token_vigente (service, modo, expiration_time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    } catch (Throwable $e) {
        error_log('No se pudo asegurar arca_tokens: ' . $e->getMessage());
    }

    try {
        $conn->exec("CREATE TABLE IF NOT EXISTS facturas_arca (
            id INT NOT NULL AUTO_INCREMENT,
            pedido_id INT NOT NULL,
            modo ENUM('homologacion','produccion') NOT NULL DEFAULT 'homologacion',
            pto_venta INT NOT NULL,
            cbte_tipo INT NOT NULL,
            cbte_nro INT NOT NULL,
            importe_total DECIMAL(10,2) NOT NULL,
            estado ENUM('autorizado','rechazado','error') NOT NULL DEFAULT 'error',
            cae VARCHAR(30) DEFAULT NULL,
            vto_cae DATE DEFAULT NULL,
            request_json LONGTEXT DEFAULT NULL,
            response_json LONGTEXT DEFAULT NULL,
            error_mensaje TEXT DEFAULT NULL,
            qr_url TEXT DEFAULT NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_factura_pedido (pedido_id),
            UNIQUE KEY uq_factura_numero (modo, pto_venta, cbte_tipo, cbte_nro),
            KEY idx_facturas_arca_fecha (creado_en),
            KEY idx_facturas_arca_estado (estado)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    } catch (Throwable $e) {
        error_log('No se pudo asegurar facturas_arca: ' . $e->getMessage());
    }
}

?>

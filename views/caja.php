<?php
// /views/caja.php
// FIX SEGURIDAD: Cargamos auth y BD primero para validar permisos reales
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Solo Administradores y Cajeros pasan
requirePermission('caja_operativa', $conn);
require_once '../includes/funciones.php';
date_default_timezone_set('America/Argentina/Buenos_Aires');

function turnoAbiertoDelUsuario(PDO $conn, int $turno_id, int $usuario_id): bool {
    if ($turno_id <= 0 || $usuario_id <= 0) return false;
    $stmt = $conn->prepare("SELECT COUNT(*) FROM turnos_caja WHERE id = ? AND usuario_id = ? AND estado = 'abierto'");
    $stmt->execute([$turno_id, $usuario_id]);
    return ((int)$stmt->fetchColumn()) === 1;
}

// -------------------------------------------------------------------
// 🛠️ AUTO-PARCHE DE BASE DE DATOS ULTRA-COMPATIBLE
// -------------------------------------------------------------------
try {
    $conn->exec("CREATE TABLE IF NOT EXISTS caja_movimientos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        turno_id INT NOT NULL,
        tipo VARCHAR(50) NOT NULL,
        monto DECIMAL(10,2) NOT NULL,
        descripcion VARCHAR(255),
        usuario_id INT,
        fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    asegurarColumna($conn, 'turnos_caja', 'monto_final_real', 'DECIMAL(10,2) DEFAULT NULL');
    asegurarColumna($conn, 'turnos_caja', 'usuario_id_cierre', 'INT DEFAULT NULL');
    asegurarColumna($conn, 'turnos_caja', 'fecha_cierre', 'DATETIME DEFAULT NULL');
} catch(Throwable $e) {
    error_log('Auto-parche caja: ' . $e->getMessage());
}
// -------------------------------------------------------------------

// 🧠 PROCESAMIENTO DE TURNOS E INDEPENDENCIA DE CAJAS (VALIDACIÓN CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF(); 

    // APERTURA DE CAJA AISLADA POR USUARIO
    if (isset($_POST['abrir_caja'])) {
        $monto_inicial = normalizarMonto($_POST['monto_inicial'] ?? 0);

        if ($monto_inicial < 0) {
            header("Location: caja.php?error=monto_invalido"); exit;
        }

        try {
            $conn->beginTransaction();

            // Bloquea la fila del usuario para evitar dos cajas abiertas por doble clic/peticiones simultáneas.
            $stmtLockUser = $conn->prepare("SELECT id FROM usuarios WHERE id = ? FOR UPDATE");
            $stmtLockUser->execute([(int)$_SESSION['usuario_id']]);

            $stmtAbierta = $conn->prepare("SELECT id FROM turnos_caja WHERE estado = 'abierto' AND usuario_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $stmtAbierta->execute([(int)$_SESSION['usuario_id']]);
            if ($stmtAbierta->fetchColumn()) {
                $conn->rollBack();
                header("Location: caja.php?error=caja_ya_abierta"); exit;
            }

            $conn->prepare("INSERT INTO turnos_caja (usuario_id, monto_inicial, estado) VALUES (?, ?, 'abierto')")->execute([(int)$_SESSION['usuario_id'], $monto_inicial]);
            if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'APERTURA_CAJA', "Inició turno de caja independiente con $" . number_format($monto_inicial, 0, ',', '.'));

            $conn->commit();
            header("Location: caja.php"); exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) { $conn->rollBack(); }
            error_log('Error apertura caja: ' . $e->getMessage());
            die('No se pudo abrir la caja. Intente nuevamente.');
        }
    }

    // CIERRE DE CAJA EXCLUSIVO DEL TURNO ACTIVO DE ESTA SESIÓN
    if (isset($_POST['cerrar_caja'])) {
        $turno_id = (int)($_POST['turno_id'] ?? 0);
        $monto_real = normalizarMonto($_POST['monto_final_real'] ?? 0);

        $stmtCierre = $conn->prepare("UPDATE turnos_caja SET monto_final_real = ?, estado = 'cerrado', fecha_cierre = NOW(), usuario_id_cierre = ? WHERE id = ? AND usuario_id = ? AND estado = 'abierto'");
        $stmtCierre->execute([$monto_real, $_SESSION['usuario_id'], $turno_id, $_SESSION['usuario_id']]);
        if ($stmtCierre->rowCount() !== 1) {
            header("Location: caja.php?error=turno_invalido"); exit;
        }
        
        if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'CIERRE_CAJA', "Cerró su turno de caja #$turno_id declarando $" . number_format($monto_real, 0, ',', '.'));
        header("Location: caja.php?msg=caja_cerrada"); exit;
    }

    // REGISTRO DE GASTOS ASOCIADOS A ESTA CAJA ESPECÍFICA
    if (isset($_POST['nuevo_gasto'])) {
        $desc = textoPlano($_POST['descripcion_gasto'] ?? '', 255);
        $monto = normalizarMonto($_POST['monto_gasto'] ?? 0);
        $turno_id = (int)$_POST['turno_id'];
        if ($monto <= 0 || $desc === '' || !turnoAbiertoDelUsuario($conn, $turno_id, (int)$_SESSION['usuario_id'])) {
            header("Location: caja.php?error=turno_invalido"); exit;
        }

        $conn->prepare("INSERT INTO caja_movimientos (turno_id, tipo, monto, descripcion, usuario_id) VALUES (?, 'gasto', ?, ?, ?)")->execute([$turno_id, $monto, "GASTO: $desc", $_SESSION['usuario_id']]);
        if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'NUEVO_GASTO', "Registró salida por gasto de $$monto ($desc) en su turno");
        header("Location: caja.php"); exit;
    }

    // RETIROS DE EFECTIVO EXCLUSIVOS DE ESTA CAJA
    if (isset($_POST['retiro_caja'])) {
        $monto = normalizarMonto($_POST['monto_retiro'] ?? 0);
        $desc = textoPlano($_POST['descripcion_retiro'] ?? '', 255);
        $turno_id = (int)$_POST['turno_id'];
        if ($monto <= 0 || $desc === '' || !turnoAbiertoDelUsuario($conn, $turno_id, (int)$_SESSION['usuario_id'])) {
            header("Location: caja.php?error=turno_invalido"); exit;
        }

        $conn->prepare("INSERT INTO caja_movimientos (turno_id, tipo, monto, descripcion, usuario_id) VALUES (?, 'retiro', ?, ?, ?)")->execute([$turno_id, $monto, "RETIRO: $desc", $_SESSION['usuario_id']]);
        if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'RETIRO_CAJA', "Retiró $$monto ($desc) de su caja");
        header("Location: caja.php"); exit;
    }
}

// 🔍 OBTENER EL TURNO ABIERTO DE *ESTE* CAJERO/A ESPECÍFICO (SOLUCIÓN AL SOLAPE DE CAJAS)
try {
    $stmtTurno = $conn->prepare("SELECT * FROM turnos_caja WHERE estado = 'abierto' AND usuario_id = ? ORDER BY id DESC LIMIT 1");
    $stmtTurno->execute([$_SESSION['usuario_id']]);
    $turno_actual = $stmtTurno->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("<div style='background:red;color:white;padding:20px;'><strong>Error crítico:</strong> Error al verificar turno de caja.</div>");
}

// INICIALIZACIÓN DE MÉTRICAS
$monto_inicial = 0;
$total_efectivo = 0;
$total_transferencia = 0;
$total_mercadopago = 0;
$total_tarjeta = 0;
$total_propina = 0;
$total_gastos = 0;
$retiros_caja = 0;
$movimientos = [];

if ($turno_actual) {
    $turno_id = $turno_actual['id'];
    $monto_inicial = $turno_actual['monto_inicial'];

    try {
        // 1. Ingresos por Pedidos desde el segundo exacto de la apertura de ESTA caja
        $stmtPedidos = $conn->prepare("SELECT total, metodo_pago, propina FROM pedidos WHERE estado IN ('pagado', 'cerrado') AND cajero_id = ? AND fecha_cierre >= ?");
        $stmtPedidos->execute([$_SESSION['usuario_id'], $turno_actual['fecha_apertura']]);
        $pedidos = $stmtPedidos->fetchAll(PDO::FETCH_ASSOC);

        foreach ($pedidos as $p) {
            $total_propina += $p['propina'];
            $monto_pedido = $p['total'] - $p['propina']; 

            if ($p['metodo_pago'] == 'efectivo') { $total_efectivo += $monto_pedido; } 
            elseif ($p['metodo_pago'] == 'transferencia') { $total_transferencia += $monto_pedido; } 
            elseif ($p['metodo_pago'] == 'mercadopago') { $total_mercadopago += $monto_pedido; } 
            elseif ($p['metodo_pago'] == 'tarjeta') { $total_tarjeta += $monto_pedido; } 
            else { $total_efectivo += $monto_pedido; }
        }

        // 2. Gastos ejecutados únicamente en este turno
        $stmtGastos = $conn->prepare("SELECT SUM(monto) FROM caja_movimientos WHERE turno_id = ? AND tipo = 'gasto' AND usuario_id = ?");
        $stmtGastos->execute([$turno_id, $_SESSION['usuario_id']]);
        $total_gastos = $stmtGastos->fetchColumn() ?: 0;

        // 3. Retiros ejecutados únicamente en este turno
        $stmtRetiros = $conn->prepare("SELECT SUM(monto) FROM caja_movimientos WHERE turno_id = ? AND tipo = 'retiro' AND usuario_id = ?");
        $stmtRetiros->execute([$turno_id, $_SESSION['usuario_id']]);
        $retiros_caja = $stmtRetiros->fetchColumn() ?: 0;

        // 4. Construcción del Historial cruzado con Usuarios (Auditoría en vivo)
        $stmt1 = $conn->prepare("
            SELECT 'Venta' as tipo, CONCAT('Pedido - ', IFNULL(p.metodo_pago, 'efectivo')) as descripcion, (p.total - p.propina) as monto, p.fecha_cierre as fecha, u.username as responsable 
            FROM pedidos p 
            LEFT JOIN usuarios u ON p.cajero_id = u.id
            WHERE p.estado IN ('pagado', 'cerrado') AND p.cajero_id = ? AND p.fecha_cierre >= ?
        ");
        $stmt1->execute([$_SESSION['usuario_id'], $turno_actual['fecha_apertura']]);
        foreach($stmt1->fetchAll(PDO::FETCH_ASSOC) as $m) { $movimientos[] = $m; }

        $stmt2 = $conn->prepare("
            SELECT 'Gasto' as tipo, c.descripcion, c.monto, c.fecha, u.username as responsable 
            FROM caja_movimientos c
            LEFT JOIN usuarios u ON c.usuario_id = u.id
            WHERE c.turno_id = ? AND c.tipo = 'gasto' AND c.usuario_id = ?
        ");
        $stmt2->execute([$turno_id, $_SESSION['usuario_id']]);
        foreach($stmt2->fetchAll(PDO::FETCH_ASSOC) as $g) { $movimientos[] = $g; }

        $stmt3 = $conn->prepare("
            SELECT 'Retiro' as tipo, c.descripcion, c.monto, c.fecha, u.username as responsable 
            FROM caja_movimientos c
            LEFT JOIN usuarios u ON c.usuario_id = u.id
            WHERE c.turno_id = ? AND c.tipo = 'retiro' AND c.usuario_id = ?
        ");
        $stmt3->execute([$turno_id, $_SESSION['usuario_id']]);
        foreach($stmt3->fetchAll(PDO::FETCH_ASSOC) as $r) { $movimientos[] = $r; }

        // Ordenamos cronológicamente descencente
        usort($movimientos, function($a, $b) { return strtotime($b['fecha']) - strtotime($a['fecha']); });
        $movimientos = array_slice($movimientos, 0, 50);

    } catch (PDOException $e) {
        error_log("Error cargando caja: " . $e->getMessage());
    }
}

// CAJA FÍSICA TEÓRICA INDEPENDIENTE = Inicial + Efectivo + Propinas - Gastos - Retiros
$monto_final_teorico = $monto_inicial + $total_efectivo + $total_propina - $total_gastos - $retiros_caja;

require_once '../includes/header.php';
?>

<style>
    /* --- DISEÑO DASHBOARD POS - DARK PREMIUM --- */
    body, html, main, .bg-light, .bg-white { background-color: #000000 !important; color: #ffffff !important; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
    .panel-pos { background-color: #111111; border-radius: 10px; border: 1px solid #2a2a2a; padding: 20px; }

    .widget-caja { background-color: #0a0a0a; border: 1px solid #333; border-radius: 8px; padding: 15px; height: 100%; display: flex; flex-direction: column; justify-content: center; text-align: center; box-shadow: inset 0 0 20px rgba(0,0,0,0.5); }
    .widget-title { font-size: 0.9rem; font-weight: 900; text-transform: uppercase; color: #888; letter-spacing: 1px; margin-bottom: 10px; }
    
    .val-efectivo { color: #00ff66; font-size: 2.2rem; font-weight: 900; text-shadow: 0 0 10px rgba(0, 255, 102, 0.2); }
    .val-digital { color: #00ffff; font-size: 1.8rem; font-weight: 900; text-shadow: 0 0 10px rgba(0, 255, 255, 0.2); }
    .val-egreso { color: #ff3333; font-size: 1.8rem; font-weight: 900; text-shadow: 0 0 10px rgba(255, 51, 51, 0.2); }
    .val-propina { color: #ffcc00; font-size: 1.8rem; font-weight: 900; }
    
    .val-teorico { color: #00ff66; font-size: 4rem; font-weight: 900; line-height: 1; text-shadow: 0 0 20px rgba(0, 255, 102, 0.3); }

    .btn-pos { font-weight: 900; font-size: 1.2rem; padding: 15px 10px; border-radius: 8px; text-transform: uppercase; border: 2px solid transparent; transition: all 0.2s; }
    .btn-pos-danger { background-color: #220000; color: #ff3333; border-color: #ff3333; }
    .btn-pos-danger:hover { background-color: #ff3333; color: #fff; }
    .btn-pos-warning { background-color: #222200; color: #ffcc00; border-color: #ffcc00; }
    .btn-pos-warning:hover { background-color: #ffcc00; color: #000; }
    .btn-pos-info { background-color: #002222; color: #00ffff; border-color: #00ffff; }
    .btn-pos-info:hover { background-color: #00ffff; color: #000; }

    .table-dark-custom { width: 100%; color: #ffffff; border-collapse: collapse; }
    .table-dark-custom thead th { background-color: #222222 !important; color: #00ffff !important; border-bottom: 2px solid #555555 !important; font-size: 0.95rem; font-weight: 900; text-transform: uppercase; padding: 12px 10px; position: sticky; top: 0; z-index: 10; }
    .table-dark-custom tbody tr:nth-of-type(odd) td { background-color: #111111 !important; }
    .table-dark-custom tbody tr:nth-of-type(even) td { background-color: #1a1a1a !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #333333 !important; vertical-align: middle; padding: 12px 10px; font-weight: bold; }
    
    .modal-content.dark { background-color: #111111 !important; color: #ffffff !important; border: 2px solid #555555 !important; }
    .modal-content.dark .modal-header { border-bottom: 2px solid #333333 !important; background-color: #1a1a1a !important; }
    .modal-content.dark .modal-footer { border-top: 2px solid #333333 !important; background-color: #1a1a1a !important; }
    .modal-content.dark .form-control { background-color: #000000 !important; color: #00ff66 !important; border: 2px solid #444 !important; font-size: 1.5rem; font-weight: 900; text-align: center; padding: 15px; }
    .modal-content.dark .form-control:focus { border-color: #00ff66 !important; box-shadow: none; }
    .modal-content.dark .form-label { color: #888; font-weight: 900; text-transform: uppercase; font-size: 0.9rem; }

    .calc-btn { background-color: #333333; color: #ffffff; font-size: 1.5rem; font-weight: bold; border: none; border-radius: 50%; width: 65px; height: 65px; display: flex; justify-content: center; align-items: center; margin: auto; }
    .calc-btn:hover { background-color: #555555; }
    .calc-btn.op { background-color: #ff9f0a; color: white; }
    .calc-btn.op:hover { background-color: #ffb03a; }
    .calc-btn.action { background-color: #a5a5a5; color: black; }
    .calc-btn.action:hover { background-color: #d4d4d2; }
    #calc_display { background-color: #000 !important; color: #fff !important; font-size: 3rem !important; border: none !important; text-align: right; padding: 10px 20px; font-weight: 300; height: auto; }
</style>

<div class="container-fluid px-4 py-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-pos py-3 px-4">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-cash-register text-info me-3"></i> CAJA OPERATIVA</h2>
        <?php if($turno_actual): ?>
            <span class="badge bg-success fs-5 px-3 py-2 border border-light"><i class="fas fa-lock-open me-2"></i> TURNOS ABIERTO (<?php echo htmlspecialchars($_SESSION['username']); ?>)</span>
        <?php else: ?>
            <span class="badge bg-danger fs-5 px-3 py-2 border border-light"><i class="fas fa-lock me-2"></i> SIN TURNO ACTIVO</span>
        <?php endif; ?>
    </div>

    <?php if(isset($_GET['msg']) && $_GET['msg'] == 'caja_cerrada'): ?>
        <div class="alert bg-black border border-success text-success fw-bold fs-5 p-3 rounded text-center">
            <i class="fas fa-check-circle me-2"></i> TU TURNO DE CAJA SE CERRÓ CORRECTAMENTE. El saldo fue guardado para auditoría.
        </div>
    <?php endif; ?>

    <?php if (!$turno_actual): ?>
        <div class="row justify-content-center mt-5">
            <div class="col-md-6 col-lg-5">
                <form action="caja.php" method="POST" class="panel-pos text-center shadow-lg p-5">
                    <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                    <input type="hidden" name="abrir_caja" value="1">
                    
                    <i class="fas fa-user-clock text-secondary mb-4" style="font-size: 5rem;"></i>
                    <h3 class="fw-bold text-white mb-2">ABRIR TU CAJA INDEPENDIENTE</h3>
                    <p class="text-secondary mb-4">Hola <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong>, ingresá el fondo asignado a tu estación de trabajo.</p>
                    
                    <div class="mb-4 text-start">
                        <label class="form-label dark-label">Efectivo Inicial en Cajón</label>
                        <input type="text" name="monto_inicial" class="form-control input-miles" required placeholder="$ 0" autocomplete="off" autofocus>
                    </div>
                    
                    <button type="submit" class="btn btn-success w-100 fw-bold fs-4 py-3 text-uppercase border-0 shadow">
                        INICIAR MI TURNO
                    </button>
                </form>
            </div>
        </div>

    <?php else: ?>
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3">
                <div class="widget-caja">
                    <div class="widget-title">Tu Fondo Inicial</div>
                    <div class="val-digital">$<?php echo number_format($monto_inicial, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="widget-caja border-info">
                    <div class="widget-title text-info"><i class="fas fa-mobile-alt me-1"></i> MercadoPago (Turno)</div>
                    <div class="val-digital">$<?php echo number_format($total_mercadopago, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="widget-caja border-info">
                    <div class="widget-title text-info"><i class="fas fa-exchange-alt me-1"></i> Transferencias (Turno)</div>
                    <div class="val-digital">$<?php echo number_format($total_transferencia, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="widget-caja border-info">
                    <div class="widget-title text-info"><i class="fas fa-credit-card me-1"></i> Tarjetas (Turno)</div>
                    <div class="val-digital">$<?php echo number_format($total_tarjeta, 0, ',', '.'); ?></div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="widget-caja border-success" style="background-color: #001100;">
                    <div class="widget-title text-success"><i class="fas fa-money-bill-wave me-1"></i> Tu Efectivo Ingresado</div>
                    <div class="val-efectivo">+$<?php echo number_format($total_efectivo, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="widget-caja border-warning">
                    <div class="widget-title text-warning"><i class="fas fa-star me-1"></i> Tus Propinas</div>
                    <div class="val-propina">+$<?php echo number_format($total_propina, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="widget-caja border-danger" style="background-color: #110000;">
                    <div class="widget-title text-danger"><i class="fas fa-shopping-cart me-1"></i> Tus Gastos Registrados</div>
                    <div class="val-egreso">-$<?php echo number_format($total_gastos, 0, ',', '.'); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="widget-caja border-danger" style="background-color: #110000;">
                    <div class="widget-title text-danger"><i class="fas fa-hand-holding-usd me-1"></i> Tus Retiros Caja</div>
                    <div class="val-egreso">-$<?php echo number_format($retiros_caja, 0, ',', '.'); ?></div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="panel-pos h-100 d-flex flex-column justify-content-center align-items-center text-center py-5 border-success" style="box-shadow: 0 0 30px rgba(0, 255, 102, 0.1);">
                    <h5 class="fw-bold text-secondary text-uppercase tracking-wider mb-2">EFECTIVO TOTAL QUE DEBÉS TENER EN TU CAJÓN</h5>
                    <div class="val-teorico">$<?php echo number_format($monto_final_teorico, 0, ',', '.'); ?></div>
                    <small class="text-secondary mt-3 fw-bold">(Tu Fondo + Tu Efectivo + Propinas - Tus Gastos - Tus Retiros)</small>
                </div>
            </div>
            
            <div class="col-lg-6">
                <div class="panel-pos h-100 p-4">
                    <div class="row g-3 h-100">
                        <div class="col-6">
                            <button type="button" class="btn btn-pos btn-pos-danger w-100 h-100" data-bs-toggle="modal" data-bs-target="#modalGasto">
                                <i class="fas fa-minus-circle d-block fs-2 mb-2"></i> ANOTAR GASTO
                            </button>
                        </div>
                        <div class="col-6">
                            <button type="button" class="btn btn-pos btn-pos-warning w-100 h-100" data-bs-toggle="modal" data-bs-target="#modalRetiro">
                                <i class="fas fa-hand-holding-usd d-block fs-2 mb-2"></i> RETIRAR PLATA
                            </button>
                        </div>
                        <div class="col-6">
                            <button type="button" class="btn btn-pos btn-pos-info w-100 h-100" data-bs-toggle="modal" data-bs-target="#modalCalculadora">
                                <i class="fas fa-calculator d-block fs-2 mb-2"></i> CALCULADORA
                            </button>
                        </div>
                        <div class="col-6">
                            <button type="button" class="btn btn-danger w-100 h-100 fw-bold fs-5 text-uppercase border-0 shadow" data-bs-toggle="modal" data-bs-target="#modalCerrarCaja" style="background-color: #cc0000;">
                                <i class="fas fa-lock d-block fs-2 mb-2"></i> CERRAR MI TURNO
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="panel-pos p-0 overflow-hidden">
            <div class="p-3 bg-black border-bottom border-secondary d-flex justify-content-between align-items-center">
                <h5 class="m-0 fw-bold text-white"><i class="fas fa-list-ul text-info me-2"></i> HISTORIAL DE MOVIMIENTOS EN TU TURNO ASIGNADO</h5>
                <span class="badge bg-secondary"><?php echo count($movimientos); ?> Registros</span>
            </div>
            <div style="max-height: 400px; overflow-y: auto; scrollbar-width: thin;">
                <table class="table-dark-custom">
                    <thead>
                        <tr>
                            <th>Hora</th>
                            <th>Tipo</th>
                            <th>Descripción</th>
                            <th>Responsable</th>
                            <th class="text-end pe-4">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movimientos)): ?>
                            <tr><td colspan="5" class="text-center py-4 text-secondary fs-5">SIN MOVIMIENTOS EN TU TURNO ACTUAL.</td></tr>
                        <?php else: ?>
                            <?php foreach ($movimientos as $mov): 
                                $color = ''; $signo = '';
                                if ($mov['tipo'] == 'Venta') { $color = 'text-success'; $signo = '+'; }
                                elseif ($mov['tipo'] == 'Propina') { $color = 'text-warning'; $signo = '+'; }
                                else { $color = 'text-danger'; $signo = '-'; }
                            ?>
                            <tr>
                                <td class="text-secondary"><?php echo date('H:i', strtotime($mov['fecha'])); ?></td>
                                <td class="<?php echo $color; ?>"><?php echo strtoupper($mov['tipo']); ?></td>
                                <td class="text-light"><?php echo htmlspecialchars($mov['descripcion']); ?></td>
                                <td class="text-info fw-bold"><i class="fas fa-user me-2"></i><?php echo htmlspecialchars($mov['responsable'] ?? 'S/D'); ?></td>
                                <td class="text-end pe-4 <?php echo $color; ?> fs-5">
                                    <?php echo $signo; ?>$<?php echo number_format($mov['monto'], 0, ',', '.'); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="modal fade" id="modalGasto" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <form action="caja.php" method="POST" class="modal-content dark shadow-lg" onsubmit="document.getElementById('btn_gasto').disabled = true;">
                    <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                    <input type="hidden" name="nuevo_gasto" value="1">
                    <input type="hidden" name="turno_id" value="<?php echo $turno_id; ?>">
                    
                    <div class="modal-header border-0 py-3">
                        <h4 class="modal-title fw-bold text-danger m-0"><i class="fas fa-shopping-cart me-2"></i> REGISTRAR GASTO DESDE ESTA CAJA</h4>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4 text-start">
                        <div class="mb-4">
                            <label class="form-label dark-label">¿QUÉ SE COMPRÓ?</label>
                            <input type="text" name="descripcion_gasto" class="form-control text-white" style="text-align: left; font-size: 1.2rem;" required placeholder="Ej: Insumos de Limpieza..." autocomplete="off">
                        </div>
                        <div class="mb-2">
                            <label class="form-label dark-label">MONTO EXTRAÍDO DEL CAJÓN</label>
                            <input type="text" name="monto_gasto" class="form-control input-miles text-danger" required placeholder="$ 0" autocomplete="off">
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-secondary fw-bold fs-5 px-4" data-bs-dismiss="modal">CANCELAR</button>
                        <button type="submit" id="btn_gasto" class="btn btn-danger fw-bold fs-5 px-4 text-uppercase">Descontar Plata</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="modalRetiro" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <form action="caja.php" method="POST" class="modal-content dark shadow-lg" onsubmit="document.getElementById('btn_retiro').disabled = true;">
                    <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                    <input type="hidden" name="retiro_caja" value="1">
                    <input type="hidden" name="turno_id" value="<?php echo $turno_id; ?>">
                    
                    <div class="modal-header border-0 py-3">
                        <h4 class="modal-title fw-bold text-warning m-0"><i class="fas fa-hand-holding-usd me-2"></i> RETIRO / RETIRADA DE DINERO</h4>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4 text-start">
                        <div class="mb-4">
                            <label class="form-label dark-label">MOTIVO / DESTINATARIO</label>
                            <input type="text" name="descripcion_retiro" class="form-control text-white" style="text-align: left; font-size: 1.2rem;" required placeholder="Ej: Retiro Parcial Dueño..." autocomplete="off">
                        </div>
                        <div class="mb-2">
                            <label class="form-label dark-label">MONTO A RETIRAR</label>
                            <input type="text" name="monto_retiro" class="form-control input-miles text-warning" required placeholder="$ 0" autocomplete="off">
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-secondary fw-bold fs-5 px-4" data-bs-dismiss="modal">CANCELAR</button>
                        <button type="submit" id="btn_retiro" class="btn btn-warning text-black fw-bold fs-5 px-4 text-uppercase">Retirar Plata</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="modalCerrarCaja" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <form action="caja.php" method="POST" class="modal-content dark shadow-lg border-danger" onsubmit="document.getElementById('btn_cerrar').disabled = true;">
                    <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                    <input type="hidden" name="cerrar_caja" value="1">
                    <input type="hidden" name="turno_id" value="<?php echo $turno_id; ?>">
                    
                    <div class="modal-header border-0 py-3 bg-danger bg-opacity-25">
                        <h4 class="modal-title fw-bold text-danger m-0"><i class="fas fa-lock me-2"></i> FINALIZAR MI TURNO</h4>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4 text-center">
                        <h5 class="text-white mb-4">El sistema calculó que tu balance en efectivo es:<br><strong class="text-success fs-2">$<?php echo number_format($monto_final_teorico, 0, ',', '.'); ?></strong></h5>
                        
                        <div class="mb-2 text-start">
                            <label class="form-label dark-label text-warning">¿CUÁNTO DINERO REAL EN EFECTIVO CONTASTE EN TU CAJÓN?</label>
                            <input type="text" name="monto_final_real" class="form-control input-miles text-warning border-warning" required placeholder="$ 0" autocomplete="off" autofocus>
                        </div>
                        <small class="text-secondary fw-bold">Cualquier diferencia se guardará de forma transparente en los informes de auditoría.</small>
                    </div>
                    <div class="modal-footer border-0 bg-danger bg-opacity-10">
                        <button type="button" class="btn btn-secondary fw-bold fs-5 px-4" data-bs-dismiss="modal">CANCELAR</button>
                        <button type="submit" id="btn_cerrar" class="btn btn-danger fw-bold fs-5 px-4 text-uppercase">Finalizar Turno</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="modalCalculadora" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content bg-black border-secondary" style="border-radius: 20px;">
                    <div class="modal-body p-4">
                        <input type="text" id="calc_display" class="form-control mb-4" value="0" disabled>
                        
                        <div class="row g-3">
                            <div class="col-3"><button type="button" class="calc-btn action" onclick="calcAction('C')">AC</button></div>
                            <div class="col-3"><button type="button" class="calc-btn action" onclick="calcAction('+/-')">+/-</button></div>
                            <div class="col-3"><button type="button" class="calc-btn action" onclick="calcAction('%')">%</button></div>
                            <div class="col-3"><button type="button" class="calc-btn op" onclick="calcAction('/')">÷</button></div>

                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('7')">7</button></div>
                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('8')">8</button></div>
                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('9')">9</button></div>
                            <div class="col-3"><button type="button" class="calc-btn op" onclick="calcAction('*')">×</button></div>

                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('4')">4</button></div>
                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('5')">5</button></div>
                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('6')">6</button></div>
                            <div class="col-3"><button type="button" class="calc-btn op" onclick="calcAction('-')">−</button></div>

                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('1')">1</button></div>
                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('2')">2</button></div>
                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('3')">3</button></div>
                            <div class="col-3"><button type="button" class="calc-btn op" onclick="calcAction('+')">+</button></div>

                            <div class="col-6"><button type="button" class="calc-btn" style="width: 100%; border-radius: 40px;" onclick="calcAction('0')">0</button></div>
                            <div class="col-3"><button type="button" class="calc-btn" onclick="calcAction('.')">,</button></div>
                            <div class="col-3"><button type="button" class="calc-btn op" onclick="calcAction('=')">=</button></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.input-miles').forEach(function(input) {
    input.addEventListener('keyup', function(e) { 
        let valor = this.value.replace(/\D/g, ''); 
        if (valor) { this.value = parseInt(valor).toLocaleString('es-AR'); } 
        else { this.value = ''; }
    });
});

function calcAction(val) {
    let display = document.getElementById('calc_display');
    if (val === 'C') { display.value = '0'; return; }
    if (val === '=') {
        try { display.value = eval(display.value); } 
        catch (e) { display.value = 'Error'; }
        return;
    }
    if(display.value === '0' || display.value === 'Error') {
        if(['+','-','*','/'].includes(val)) display.value += val;
        else display.value = val;
    } else { display.value += val; }
}

document.addEventListener('keydown', function(event) {
    let modalCalc = document.getElementById('modalCalculadora');
    if (!modalCalc || !modalCalc.classList.contains('show')) return;
    
    let key = event.key;
    let validKeys = ['0','1','2','3','4','5','6','7','8','9','+','-','*','/'];
    if (validKeys.includes(key)) { calcAction(key); event.preventDefault(); } 
    else if (key === 'Enter' || key === '=') { calcAction('='); event.preventDefault(); } 
    else if (key === 'Backspace') {
        let display = document.getElementById('calc_display');
        if (display.value !== '0' && display.value !== 'Error') {
            display.value = display.value.slice(0, -1);
            if (display.value === '') display.value = '0';
        }
        event.preventDefault();
    } else if (key === 'Delete' || key.toLowerCase() === 'c') { calcAction('C'); event.preventDefault(); }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // 1. Bloquear el clic derecho
  document.addEventListener('contextmenu', function(e) {
    e.preventDefault();
  });

  // 2. Bloquear atajos de teclado de las herramientas de desarrollador
  document.addEventListener('keydown', function(e) {
    
    // Bloquear F12
    if (e.key === 'F12') {
      e.preventDefault();
      return false;
    }

    // Bloquear Ctrl + Shift + I (Inspeccionar)
    // Bloquear Ctrl + Shift + J (Consola)
    // Bloquear Ctrl + Shift + C (Selector de elementos)
    if (e.ctrlKey && e.shiftKey && (e.key === 'I' || e.key === 'J' || e.key === 'C' || e.key === 'i' || e.key === 'j' || e.key === 'c')) {
      e.preventDefault();
      return false;
    }

    // Bloquear Ctrl + U (Ver código fuente de la página)
    if (e.ctrlKey && (e.key === 'U' || e.key === 'u')) {
      e.preventDefault();
      return false;
    }
  });
</script>
</body>
</html>
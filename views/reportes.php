<?php
// /views/reportes.php

// --- FIX SEGURIDAD: Inyectamos auth.php y el Guardián ACL ---
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Solo Administradores ven reportes
requirePermission('admin_total', $conn);
// -------------------------------------------------------------

require_once '../includes/header.php';
date_default_timezone_set('America/Argentina/Buenos_Aires');

$hoy = date('Y-m-d');

/**
 * Mantenemos tus AUTO-PARCHES intactos por seguridad, 
 * pero dentro de un bloque try-catch silencioso.
 */
try {
    $conn->exec("ALTER TABLE turnos_caja ADD COLUMN IF NOT EXISTS usuario_id_cierre INT AFTER usuario_id");
    $conn->exec("ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS propina DECIMAL(10,2) DEFAULT 0.00");
    $conn->exec("ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS metodo_pago VARCHAR(50) DEFAULT 'efectivo'");
    $conn->exec("ALTER TABLE pedidos ADD COLUMN IF NOT EXISTS propina_para VARCHAR(50) DEFAULT 'comun'");
} catch(Exception $e) { }

try {
    // 1. INGRESOS NETOS (Solo pedidos cerrados/pagados de hoy)
    $stmtIngresos = $conn->prepare("SELECT SUM(total - propina) FROM pedidos WHERE estado IN ('cerrado', 'pagado') AND DATE(fecha_cierre) = ?");
    $stmtIngresos->execute([$hoy]);
    $ingresos_hoy = (float)$stmtIngresos->fetchColumn();

    // 2. GASTOS DE HOY
    $stmtGastos = $conn->prepare("SELECT SUM(monto) FROM gastos WHERE DATE(fecha) = ?");
    $stmtGastos->execute([$hoy]);
    $gastos_hoy = (float)$stmtGastos->fetchColumn();

    // 3. MERMAS / CANCELACIONES (Lo que el auditor pidió para Nivel Enterprise)
    // Esto cuenta cuánto dinero se "perdió" en platos que se marcaron como cancelados.
    $stmtMermas = $conn->prepare("
        SELECT SUM(dp.cantidad * dp.precio_unitario) 
        FROM detalle_pedidos dp
        JOIN pedidos p ON dp.pedido_id = p.id
        WHERE dp.estado_cocina = 'cancelado' AND DATE(p.fecha_apertura) = ?
    ");
    $stmtMermas->execute([$hoy]);
    $mermas_hoy = (float)$stmtMermas->fetchColumn();

    // 4. VENTAS POR PRODUCTO (Ranking de lo más vendido hoy)
    $stmtRanking = $conn->prepare("
        SELECT p.nombre, SUM(dp.cantidad) as total_qty, SUM(dp.cantidad * dp.precio_unitario) as total_pesos
        FROM detalle_pedidos dp
        JOIN productos p ON dp.producto_id = p.id
        JOIN pedidos ped ON dp.pedido_id = ped.id
        WHERE ped.estado IN ('cerrado', 'pagado') AND DATE(ped.fecha_cierre) = ? AND dp.estado_cocina != 'cancelado'
        GROUP BY p.id ORDER BY total_qty DESC LIMIT 10
    ");
    $stmtRanking->execute([$hoy]);
    $ranking_productos = $stmtRanking->fetchAll(PDO::FETCH_ASSOC);

    // 5. TURNOS DE CAJA
    $turnos_caja = $conn->query("
        SELECT t.*, u.username as cajero_abre, u2.username as cajero_cierra 
        FROM turnos_caja t 
        LEFT JOIN usuarios u ON t.usuario_id = u.id 
        LEFT JOIN usuarios u2 ON t.usuario_id_cierre = u2.id
        ORDER BY t.id DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Error en reportes: " . $e->getMessage());
}
?>

<style>
    /* --- FONDO NEGRO PURO Y TEXTO NÍTIDO --- */
    body, html, main, .bg-light, .bg-white {
        background-color: #000000 !important; 
        color: #ffffff !important;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    }

    .panel-oscuro {
        background-color: #111111; 
        border-radius: 10px;
        border: 1px solid #2a2a2a;
        padding: 20px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.5);
    }

    /* Widgets de Métricas Superiores */
    .widget-dash {
        padding: 25px 20px;
        border-radius: 10px;
        border: 2px solid transparent;
        text-align: center;
        background-color: #0a0a0a;
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

    /* Colores Flúor para Valores */
    .text-success-fluor { color: #00ff66 !important; text-shadow: 0 0 15px rgba(0, 255, 102, 0.3); }
    .text-danger-fluor { color: #ff3333 !important; text-shadow: 0 0 15px rgba(255, 51, 51, 0.3); }
    .text-warning-fluor { color: #ffcc00 !important; text-shadow: 0 0 15px rgba(255, 204, 0, 0.3); }
    .text-info-fluor { color: #00ffff !important; text-shadow: 0 0 15px rgba(0, 255, 255, 0.3); }

    /* Tabla Táctica */
    .table-dark-custom { width: 100%; color: #ffffff; border-collapse: collapse; }
    .table-dark-custom thead th { 
        background-color: #1a1a1a !important; 
        color: #00ffff !important; 
        border-bottom: 2px solid #333333 !important; 
        font-size: 0.95rem; 
        font-weight: 900; 
        text-transform: uppercase; 
        padding: 15px 10px; 
        position: sticky; 
        top: 0; 
        z-index: 10; 
    }
    .table-dark-custom tbody tr:nth-of-type(odd) td { background-color: #0a0a0a !important; }
    .table-dark-custom tbody tr:nth-of-type(even) td { background-color: #111111 !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #222222 !important; vertical-align: middle; padding: 15px 10px; }
    .table-dark-custom tbody tr:hover td { background-color: #1a1a1a !important; }

    .titulo-panel {
        font-size: 1.1rem;
        font-weight: 900;
        text-transform: uppercase;
        color: #ffffff;
        letter-spacing: 1px;
    }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro py-3 px-4 border-secondary">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-chart-line text-warning-fluor me-3"></i> CENTRO DE CONTROL FINANCIERO</h2>
        <a href="salon.php" class="btn btn-outline-secondary fw-bold text-white px-4 border-2">⬅ VOLVER AL INICIO</a>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-md-3">
            <div class="widget-dash border-success" style="box-shadow: 0 0 15px rgba(0, 255, 102, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">VENTAS NETAS (HOY)</h6>
                <div class="text-success-fluor fw-bold" style="font-size: 2.5rem; line-height: 1;">$<?php echo number_format($ingresos_hoy, 0, ',', '.'); ?></div>
                <small class="text-muted fw-bold mt-2">Total facturado en caja</small>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="widget-dash border-danger" style="box-shadow: 0 0 15px rgba(255, 51, 51, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">GASTOS Y SALIDAS (HOY)</h6>
                <div class="text-danger-fluor fw-bold" style="font-size: 2.5rem; line-height: 1;">-$<?php echo number_format($gastos_hoy, 0, ',', '.'); ?></div>
                <small class="text-muted fw-bold mt-2">Compras y egresos del día</small>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="widget-dash border-warning" style="box-shadow: 0 0 15px rgba(255, 204, 0, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">MERMAS / CANCELADOS</h6>
                <div class="text-warning-fluor fw-bold" style="font-size: 2.5rem; line-height: 1;">$<?php echo number_format($mermas_hoy, 0, ',', '.'); ?></div>
                <small class="text-muted fw-bold mt-2">Dinero perdido por errores</small>
            </div>
        </div>
        
        <div class="col-md-3">
            <?php 
                $balance = $ingresos_hoy - $gastos_hoy; 
                $clase_balance = ($balance >= 0) ? 'text-success-fluor' : 'text-danger-fluor';
                $borde_balance = ($balance >= 0) ? 'border-success' : 'border-danger';
            ?>
            <div class="widget-dash <?php echo $borde_balance; ?>" style="background-color: #111111;">
                <h6 class="text-white fw-bold text-uppercase tracking-wider mb-2"><i class="fas fa-wallet me-2"></i> BALANCE DE CAJA REAL</h6>
                <div class="<?php echo $clase_balance; ?> fw-bold" style="font-size: 2.8rem; line-height: 1;">
                    $<?php echo number_format($balance, 0, ',', '.'); ?>
                </div>
                <small class="text-muted fw-bold mt-2">Rentabilidad líquida del día</small>
            </div>
        </div>
    </div>

    <div class="row g-4">
        
        <div class="col-lg-6">
            <div class="panel-pos p-0 overflow-hidden h-100 panel-oscuro border-secondary">
                <div class="p-3 bg-black border-bottom border-secondary d-flex justify-content-between align-items-center">
                    <h5 class="m-0 titulo-panel"><i class="fas fa-trophy text-warning me-2"></i> TOP 10 MÁS VENDIDOS</h5>
                </div>
                <div style="max-height: 450px; overflow-y: auto; scrollbar-width: thin;">
                    <table class="table-dark-custom">
                        <thead>
                            <tr>
                                <th class="ps-4">PRODUCTO</th>
                                <th class="text-center">VENDIDOS</th>
                                <th class="text-end pe-4">RECAUDACIÓN</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($ranking_productos)): ?>
                                <tr><td colspan="3" class="text-center py-4 text-secondary fw-bold">NO HAY VENTAS REGISTRADAS HOY.</td></tr>
                            <?php endif; ?>

                            <?php foreach($ranking_productos as $index => $rp): 
                                // Ponemos una medalla dorada, plateada y bronce a los primeros 3
                                $icono = "";
                                if($index === 0) $icono = "<i class='fas fa-medal text-warning me-2 fs-5'></i>";
                                elseif($index === 1) $icono = "<i class='fas fa-medal text-secondary me-2 fs-5'></i>";
                                elseif($index === 2) $icono = "<i class='fas fa-medal me-2 fs-5' style='color: #cd7f32;'></i>";
                            ?>
                            <tr>
                                <td class="ps-4 fw-bold text-white fs-5">
                                    <?php echo $icono . htmlspecialchars($rp['nombre']); ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-info text-dark fw-bold fs-6 px-3 py-2"><?php echo $rp['total_qty']; ?> unid.</span>
                                </td>
                                <td class="text-end pe-4 fw-bold text-success-fluor fs-5">
                                    +$<?php echo number_format($rp['total_pesos'], 0, ',', '.'); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="panel-pos p-0 overflow-hidden h-100 panel-oscuro border-secondary">
                <div class="p-3 bg-black border-bottom border-secondary d-flex justify-content-between align-items-center">
                    <h5 class="m-0 titulo-panel"><i class="fas fa-lock text-info me-2"></i> ÚLTIMOS CIERRES DE TURNO</h5>
                </div>
                <div style="max-height: 450px; overflow-y: auto; scrollbar-width: thin;">
                    <table class="table-dark-custom">
                        <thead>
                            <tr>
                                <th class="ps-4">APERTURA</th>
                                <th>CIERRE</th>
                                <th class="text-end pe-4">REAL VS TEÓRICO (DIF.)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($turnos_caja)): ?>
                                <tr><td colspan="3" class="text-center py-4 text-secondary fw-bold">NO HAY HISTORIAL DE TURNOS.</td></tr>
                            <?php endif; ?>

                            <?php foreach($turnos_caja as $ct): 
                                $dif = ($ct['monto_final_real'] != null) ? ($ct['monto_final_real'] - $ct['monto_final_teorico']) : null;
                            ?>
                            <tr>
                                <td class="ps-4">
                                    <span class="text-info fw-bold d-block mb-1"><?php echo date('d/m/Y - H:i', strtotime($ct['fecha_apertura'])); ?> hs</span>
                                    <small class="text-secondary fw-bold"><i class="fas fa-user me-1"></i> Abre: <?php echo htmlspecialchars($ct['cajero_abre']); ?></small>
                                </td>
                                <td>
                                    <?php if($ct['fecha_cierre']): ?>
                                        <span class="text-warning fw-bold d-block mb-1"><?php echo date('d/m/Y - H:i', strtotime($ct['fecha_cierre'])); ?> hs</span>
                                        <small class="text-secondary fw-bold"><i class="fas fa-user-lock me-1"></i> Cierra: <?php echo htmlspecialchars($ct['cajero_cierra']); ?></small>
                                    <?php else: ?>
                                        <span class="badge bg-success border border-light text-uppercase fw-bold px-3 py-2"><i class="fas fa-lock-open me-1"></i> En Curso</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-4">
                                    <span class="fw-bold text-white fs-5 d-block mb-1">
                                        <?php echo ($ct['monto_final_real'] !== null) ? '$' . number_format($ct['monto_final_real'], 0, ',', '.') : '---'; ?>
                                    </span>
                                    
                                    <?php if($dif !== null): 
                                        $color_dif = ($dif == 0) ? 'text-secondary' : (($dif > 0) ? 'text-success-fluor' : 'text-danger-fluor');
                                        $signo = ($dif > 0) ? '+' : '';
                                    ?>
                                        <small class="<?php echo $color_dif; ?> fw-bold fs-6">
                                            (<?php echo $signo . number_format($dif, 0, ',', '.'); ?>)
                                        </small>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>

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
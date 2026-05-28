<?php
// /views/admin_balance_print.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('admin_total', $conn);

function fechaSqlInicio(string $fecha): string {
    return $fecha . ' 00:00:00';
}

function fechaSqlFin(string $fecha): string {
    return $fecha . ' 23:59:59';
}

function fechaValidaBalance(?string $fecha): bool {
    return is_string($fecha) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha);
}

$periodo = $_GET['periodo'] ?? '';
$hoy = new DateTimeImmutable('today');

if ($periodo === 'semana') {
    $desdeFecha = $hoy->modify('monday this week')->format('Y-m-d');
    $hastaFecha = $hoy->modify('sunday this week')->format('Y-m-d');
    $tituloPeriodo = 'Semana actual';
} elseif ($periodo === 'mes') {
    $desdeFecha = $hoy->modify('first day of this month')->format('Y-m-d');
    $hastaFecha = $hoy->modify('last day of this month')->format('Y-m-d');
    $tituloPeriodo = 'Mes actual';
} else {
    $desdeFecha = fechaValidaBalance($_GET['desde'] ?? null) ? $_GET['desde'] : $hoy->format('Y-m-d');
    $hastaFecha = fechaValidaBalance($_GET['hasta'] ?? null) ? $_GET['hasta'] : $desdeFecha;
    $tituloPeriodo = 'Personalizado';
}

if ($desdeFecha > $hastaFecha) {
    [$desdeFecha, $hastaFecha] = [$hastaFecha, $desdeFecha];
}

$desde = fechaSqlInicio($desdeFecha);
$hasta = fechaSqlFin($hastaFecha);

$config = $conn->query("SELECT * FROM configuracion_sistema WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$nombreLocal = $config['nombre_local'] ?? 'RestoPOS';

$ventasResumen = [
    'cantidad' => 0,
    'venta_neta' => 0,
    'propinas' => 0,
    'total_cobrado' => 0,
];

try {
    $stmt = $conn->prepare("
        SELECT
            COUNT(*) AS cantidad,
            COALESCE(SUM(total - IFNULL(propina, 0)), 0) AS venta_neta,
            COALESCE(SUM(IFNULL(propina, 0)), 0) AS propinas,
            COALESCE(SUM(total), 0) AS total_cobrado
        FROM pedidos
        WHERE estado IN ('cerrado', 'pagado')
          AND fecha_cierre BETWEEN ? AND ?
    ");
    $stmt->execute([$desde, $hasta]);
    $ventasResumen = $stmt->fetch(PDO::FETCH_ASSOC) ?: $ventasResumen;
} catch (Throwable $e) {
    error_log('Balance ventas resumen: ' . $e->getMessage());
}

$ventasPorMetodo = [];
try {
    $stmt = $conn->prepare("
        SELECT
            COALESCE(metodo_pago, 'sin_metodo') AS metodo_pago,
            COUNT(*) AS cantidad,
            COALESCE(SUM(total - IFNULL(propina, 0)), 0) AS venta_neta,
            COALESCE(SUM(IFNULL(propina, 0)), 0) AS propinas,
            COALESCE(SUM(total), 0) AS total_cobrado
        FROM pedidos
        WHERE estado IN ('cerrado', 'pagado')
          AND fecha_cierre BETWEEN ? AND ?
        GROUP BY COALESCE(metodo_pago, 'sin_metodo')
        ORDER BY total_cobrado DESC
    ");
    $stmt->execute([$desde, $hasta]);
    $ventasPorMetodo = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Balance ventas por método: ' . $e->getMessage());
}

$gastosResumen = [
    'cantidad' => 0,
    'total_gastos' => 0,
];

try {
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS cantidad, COALESCE(SUM(monto), 0) AS total_gastos
        FROM gastos
        WHERE fecha BETWEEN ? AND ?
    ");
    $stmt->execute([$desde, $hasta]);
    $gastosResumen = $stmt->fetch(PDO::FETCH_ASSOC) ?: $gastosResumen;
} catch (Throwable $e) {
    error_log('Balance gastos resumen: ' . $e->getMessage());
}

$gastosPorCategoria = [];
try {
    $stmt = $conn->prepare("
        SELECT
            COALESCE(categoria, 'Sin categoría') AS categoria,
            COALESCE(origen_fondo, 'Sin origen') AS origen_fondo,
            COUNT(*) AS cantidad,
            COALESCE(SUM(monto), 0) AS total
        FROM gastos
        WHERE fecha BETWEEN ? AND ?
        GROUP BY COALESCE(categoria, 'Sin categoría'), COALESCE(origen_fondo, 'Sin origen')
        ORDER BY total DESC
    ");
    $stmt->execute([$desde, $hasta]);
    $gastosPorCategoria = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Balance gastos por categoría: ' . $e->getMessage());
}

$detalleGastos = [];
try {
    $stmt = $conn->prepare("
        SELECT g.*, u.username
        FROM gastos g
        LEFT JOIN usuarios u ON g.usuario_id = u.id
        WHERE g.fecha BETWEEN ? AND ?
        ORDER BY g.fecha DESC
        LIMIT 200
    ");
    $stmt->execute([$desde, $hasta]);
    $detalleGastos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Balance detalle gastos: ' . $e->getMessage());
}

$retirosCaja = 0;
$gastosCaja = 0;
try {
    $stmt = $conn->prepare("
        SELECT tipo, COALESCE(SUM(monto), 0) AS total
        FROM caja_movimientos
        WHERE fecha BETWEEN ? AND ?
          AND tipo IN ('retiro', 'gasto')
        GROUP BY tipo
    ");
    $stmt->execute([$desde, $hasta]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $mov) {
        if ($mov['tipo'] === 'retiro') $retirosCaja = (float)$mov['total'];
        if ($mov['tipo'] === 'gasto') $gastosCaja = (float)$mov['total'];
    }
} catch (Throwable $e) {
    // Puede no existir en instalaciones viejas.
}

$ventaNeta = (float)$ventasResumen['venta_neta'];
$propinas = (float)$ventasResumen['propinas'];
$totalCobrado = (float)$ventasResumen['total_cobrado'];
$totalGastos = (float)$gastosResumen['total_gastos'];
$resultadoOperativo = $ventaNeta - $totalGastos;
$resultadoCaja = $totalCobrado - $totalGastos - $retirosCaja;

function moneyBal($n): string {
    return '$' . number_format((float)$n, 0, ',', '.');
}

$autoPrint = isset($_GET['print']) && $_GET['print'] === '1';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Balance <?php echo htmlspecialchars($tituloPeriodo); ?> - <?php echo htmlspecialchars($nombreLocal); ?></title>
    <style>
        body { font-family: Arial, sans-serif; color: #111; background: #fff; margin: 24px; }
        .header { border-bottom: 3px solid #111; padding-bottom: 12px; margin-bottom: 18px; display:flex; justify-content:space-between; gap:20px; }
        h1 { margin: 0; font-size: 24px; }
        h2 { margin-top: 24px; font-size: 18px; border-bottom: 1px solid #ccc; padding-bottom: 6px; }
        .muted { color: #666; font-size: 13px; }
        .cards { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin: 16px 0; }
        .card { border: 1px solid #ccc; border-radius: 8px; padding: 12px; }
        .label { color:#555; font-size:12px; text-transform:uppercase; font-weight:bold; }
        .value { font-size:22px; font-weight:900; margin-top:6px; }
        table { width:100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border-bottom: 1px solid #ddd; padding: 8px; text-align:left; font-size: 13px; }
        th { background:#f2f2f2; text-transform:uppercase; font-size:12px; }
        .right { text-align:right; }
        .ok { color:#087f23; }
        .bad { color:#b00020; }
        .no-print { margin-bottom: 16px; }
        .btn { background:#111; color:#fff; padding:10px 14px; border-radius:6px; text-decoration:none; display:inline-block; border:0; cursor:pointer; font-weight:bold; }
        @media print {
            .no-print { display:none; }
            body { margin: 0; }
            .cards { grid-template-columns: repeat(4, 1fr); }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn" onclick="window.print()">🖨️ Imprimir</button>
        <a class="btn" href="admin_auditoria.php">Volver</a>
    </div>

    <div class="header">
        <div>
            <h1>Balance de ingresos, egresos y gastos</h1>
            <div class="muted"><?php echo htmlspecialchars($nombreLocal); ?></div>
            <div class="muted">Período: <?php echo htmlspecialchars($tituloPeriodo); ?> · <?php echo date('d/m/Y', strtotime($desdeFecha)); ?> al <?php echo date('d/m/Y', strtotime($hastaFecha)); ?></div>
        </div>
        <div class="muted right">
            Generado: <?php echo date('d/m/Y H:i'); ?><br>
            Usuario admin: <?php echo htmlspecialchars($_SESSION['username'] ?? 'admin'); ?>
        </div>
    </div>

    <div class="cards">
        <div class="card">
            <div class="label">Ventas netas</div>
            <div class="value"><?php echo moneyBal($ventaNeta); ?></div>
            <div class="muted">Sin propinas</div>
        </div>
        <div class="card">
            <div class="label">Propinas</div>
            <div class="value"><?php echo moneyBal($propinas); ?></div>
            <div class="muted">Separado de venta</div>
        </div>
        <div class="card">
            <div class="label">Gastos cargados</div>
            <div class="value bad"><?php echo moneyBal($totalGastos); ?></div>
            <div class="muted"><?php echo (int)$gastosResumen['cantidad']; ?> movimientos</div>
        </div>
        <div class="card">
            <div class="label">Resultado operativo</div>
            <div class="value <?php echo $resultadoOperativo >= 0 ? 'ok' : 'bad'; ?>"><?php echo moneyBal($resultadoOperativo); ?></div>
            <div class="muted">Ventas netas - gastos</div>
        </div>
    </div>

    <h2>Resumen general</h2>
    <table>
        <tr><th>Concepto</th><th class="right">Importe</th></tr>
        <tr><td>Total cobrado, incluyendo propinas</td><td class="right"><?php echo moneyBal($totalCobrado); ?></td></tr>
        <tr><td>Ventas netas</td><td class="right"><?php echo moneyBal($ventaNeta); ?></td></tr>
        <tr><td>Propinas</td><td class="right"><?php echo moneyBal($propinas); ?></td></tr>
        <tr><td>Gastos administrativos cargados</td><td class="right bad"><?php echo moneyBal($totalGastos); ?></td></tr>
        <tr><td>Retiros de caja registrados</td><td class="right bad"><?php echo moneyBal($retirosCaja); ?></td></tr>
        <tr><td><strong>Resultado operativo</strong></td><td class="right"><strong><?php echo moneyBal($resultadoOperativo); ?></strong></td></tr>
        <tr><td><strong>Resultado caja aproximado</strong></td><td class="right"><strong><?php echo moneyBal($resultadoCaja); ?></strong></td></tr>
    </table>

    <h2>Ingresos por método de pago</h2>
    <table>
        <thead>
            <tr>
                <th>Método</th>
                <th class="right">Tickets</th>
                <th class="right">Venta neta</th>
                <th class="right">Propinas</th>
                <th class="right">Total cobrado</th>
            </tr>
        </thead>
        <tbody>
            <?php if(empty($ventasPorMetodo)): ?>
                <tr><td colspan="5">Sin ventas en el período.</td></tr>
            <?php endif; ?>
            <?php foreach($ventasPorMetodo as $v): ?>
                <tr>
                    <td><?php echo htmlspecialchars(strtoupper($v['metodo_pago'])); ?></td>
                    <td class="right"><?php echo (int)$v['cantidad']; ?></td>
                    <td class="right"><?php echo moneyBal($v['venta_neta']); ?></td>
                    <td class="right"><?php echo moneyBal($v['propinas']); ?></td>
                    <td class="right"><strong><?php echo moneyBal($v['total_cobrado']); ?></strong></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2>Gastos por categoría y origen</h2>
    <table>
        <thead>
            <tr>
                <th>Categoría</th>
                <th>Origen fondo</th>
                <th class="right">Cantidad</th>
                <th class="right">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php if(empty($gastosPorCategoria)): ?>
                <tr><td colspan="4">Sin gastos cargados en el período.</td></tr>
            <?php endif; ?>
            <?php foreach($gastosPorCategoria as $g): ?>
                <tr>
                    <td><?php echo htmlspecialchars($g['categoria']); ?></td>
                    <td><?php echo htmlspecialchars($g['origen_fondo']); ?></td>
                    <td class="right"><?php echo (int)$g['cantidad']; ?></td>
                    <td class="right bad"><strong><?php echo moneyBal($g['total']); ?></strong></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2>Detalle de gastos</h2>
    <table>
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Concepto</th>
                <th>Categoría</th>
                <th>Origen</th>
                <th>Usuario</th>
                <th class="right">Monto</th>
            </tr>
        </thead>
        <tbody>
            <?php if(empty($detalleGastos)): ?>
                <tr><td colspan="6">Sin detalle de gastos.</td></tr>
            <?php endif; ?>
            <?php foreach($detalleGastos as $g): ?>
                <tr>
                    <td><?php echo date('d/m/Y H:i', strtotime($g['fecha'])); ?></td>
                    <td><?php echo htmlspecialchars($g['concepto']); ?></td>
                    <td><?php echo htmlspecialchars($g['categoria']); ?></td>
                    <td><?php echo htmlspecialchars($g['origen_fondo']); ?></td>
                    <td><?php echo htmlspecialchars($g['username'] ?? 'Sin dato'); ?></td>
                    <td class="right bad"><?php echo moneyBal($g['monto']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if($autoPrint): ?>
    <script>
        window.onload = function() {
            setTimeout(function(){ window.print(); }, 400);
        };
    </script>
    <?php endif; ?>
</body>
</html>

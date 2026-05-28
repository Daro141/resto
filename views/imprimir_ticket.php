<?php
// /views/imprimir_ticket.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';
requireLogin();
$db = new Database();
$conn = $db->getConnection();
requirePermission('caja_operativa', $conn);

if (!isset($_GET['pedido_id']) || !is_numeric($_GET['pedido_id'])) { die("Pedido no válido."); }
$pedido_id = (int)$_GET['pedido_id'];

// Obtener nombre del local
$config_sistema = $conn->query("SELECT * FROM configuracion_sistema WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$nombre_local = $config_sistema['nombre_local'] ?? 'RestoPOS';

try {
    $stmt = $conn->prepare("SELECT p.*, m.numero as mesa_numero FROM pedidos p LEFT JOIN mesas m ON p.mesa_id = m.id WHERE p.id = ?");
    $stmt->execute([$pedido_id]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) { die("Pedido no encontrado."); }

    $stmtDetalle = $conn->prepare("SELECT dp.cantidad, prod.nombre, prod.categoria, dp.precio_unitario FROM detalle_pedidos dp JOIN productos prod ON dp.producto_id = prod.id WHERE dp.pedido_id = ? AND dp.estado_cocina != 'cancelado'");
    $stmtDetalle->execute([$pedido_id]);
    $items = $stmtDetalle->fetchAll(PDO::FETCH_ASSOC);

    $factura_arca = null;
    try {
        $stmtFiscal = $conn->prepare("SELECT * FROM facturas_arca WHERE pedido_id = ? AND estado = 'autorizado' LIMIT 1");
        $stmtFiscal->execute([$pedido_id]);
        $factura_arca = $stmtFiscal->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        $factura_arca = null;
    }

} catch (Exception $e) { die("Error al generar ticket."); }

$tipo_ticket = ($pedido['tipo_pedido'] == 'salon') ? "MESA " . $pedido['mesa_numero'] : strtoupper($pedido['tipo_pedido']);

$subtotal_consumo = 0;
foreach($items as $it) {
    $subtotal_consumo += $it['cantidad'] * $it['precio_unitario'];
}

// Lógica de visualización
$propina_a_mostrar = (float) $pedido['propina'];
$propina_para_mostrar = $pedido['propina_para'] ?: 'Común';
$metodo_impresion = $pedido['metodo_pago'] ?: 'EFECTIVO';
$total_a_mostrar = $pedido['total'];
$descuento_a_mostrar = 0;
$porcentaje_desc_mostrar = 0;

if ($pedido['estado'] != 'cerrado' && $pedido['estado'] != 'pagado') {
    $propina_a_mostrar = isset($_GET['propina']) ? (float)$_GET['propina'] : 0;
    
    // --- LECTURA DEL DESCUENTO DESDE LA CAJA ---
    $descuento_a_mostrar = isset($_GET['descuento']) ? (float)$_GET['descuento'] : 0;
    $porcentaje_desc_mostrar = isset($_GET['porcentaje_desc']) ? (float)$_GET['porcentaje_desc'] : 0;

    if (isset($_GET['propina_para']) && $_GET['propina_para'] != 'comun') {
        $propina_para_mostrar = limpiarDato($_GET['propina_para']);
    }
    if (isset($_GET['metodo'])) {
        $metodo_impresion = limpiarDato($_GET['metodo']);
    }
    
    // El cálculo real para el papel: Subtotal + Propina - Descuento
    $total_a_mostrar = $subtotal_consumo + $propina_a_mostrar - $descuento_a_mostrar;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ticket #<?php echo $pedido_id; ?></title>
    <style>
        body { font-family: 'Courier New', Courier, monospace; margin: 0; padding: 0; font-size: 14px; color: #000; }
        .ticket { width: 300px; margin: 0 auto; padding: 10px; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .fw-bold { font-weight: bold; }
        .border-top { border-top: 1px dashed #000; margin-top: 5px; padding-top: 5px; }
        .border-bottom { border-bottom: 1px dashed #000; margin-bottom: 5px; padding-bottom: 5px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2px 0; }
        .item-nombre { font-size: 12px; }
        .fiscal-box { border: 1px solid #000; padding: 6px; margin: 8px 0; font-size: 11px; }
        .qr { width: 110px; height: 110px; margin-top: 4px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="ticket">
        <div class="text-center fw-bold border-bottom" style="font-size: 18px; padding-bottom: 10px;">
            <?php echo htmlspecialchars($nombre_local); ?>
            <?php if(!empty($config_sistema['fiscal_razon_social'])): ?>
                <div style="font-size:11px; font-weight:normal; margin-top:3px;"><?php echo htmlspecialchars($config_sistema['fiscal_razon_social']); ?></div>
            <?php endif; ?>
            <?php if(!empty($config_sistema['fiscal_cuit'])): ?>
                <div style="font-size:11px; font-weight:normal;">CUIT: <?php echo htmlspecialchars($config_sistema['fiscal_cuit']); ?></div>
            <?php endif; ?>
            <?php if(!empty($config_sistema['fiscal_domicilio'])): ?>
                <div style="font-size:10px; font-weight:normal;"><?php echo htmlspecialchars($config_sistema['fiscal_domicilio']); ?></div>
            <?php endif; ?>
        </div>

        <?php if($factura_arca): ?>
            <?php
                $letraFiscal = ((int)$factura_arca['cbte_tipo'] === 1) ? 'A' : (((int)$factura_arca['cbte_tipo'] === 11) ? 'C' : 'B');
                $nroFiscal = str_pad((string)$factura_arca['pto_venta'], 5, '0', STR_PAD_LEFT) . '-' . str_pad((string)$factura_arca['cbte_nro'], 8, '0', STR_PAD_LEFT);
            ?>
            <div class="text-center fiscal-box">
                <div class="fw-bold" style="font-size:16px;">FACTURA <?php echo $letraFiscal; ?></div>
                <div>Comp. Nº <?php echo htmlspecialchars($nroFiscal); ?></div>
                <div>CAE: <?php echo htmlspecialchars($factura_arca['cae']); ?></div>
                <div>Vto. CAE: <?php echo htmlspecialchars(date('d/m/Y', strtotime($factura_arca['vto_cae']))); ?></div>
                <div>ARCA WSFEv1 - <?php echo htmlspecialchars(strtoupper($factura_arca['modo'])); ?></div>
            </div>
        <?php else: ?>
            <div class="text-center fiscal-box fw-bold">DOCUMENTO NO VÁLIDO COMO FACTURA</div>
        <?php endif; ?>
        
        <div style="margin: 10px 0;">
            <div><span class="fw-bold">TICKET NO:</span> #<?php echo $pedido_id; ?></div>
            <div><span class="fw-bold">FECHA:</span> <?php echo date('d/m/Y H:i'); ?></div>
            <div><span class="fw-bold">ORDEN:</span> <?php echo $tipo_ticket; ?></div>
            <?php if(!empty($pedido['mozo_nombre'])): ?><div><span class="fw-bold">ABRIÓ:</span> <?php echo htmlspecialchars($pedido['mozo_nombre']); ?></div><?php endif; ?>
            <?php if(!empty($pedido['cajero_nombre'])): ?><div><span class="fw-bold">COBRÓ:</span> <?php echo htmlspecialchars($pedido['cajero_nombre']); ?></div><?php endif; ?>
        </div>

        <?php if(in_array(strtolower($pedido['tipo_pedido']), ['delivery', 'moto'])): ?>
            <div style="border: 2px dashed #000; padding: 8px; margin: 10px 0; text-align: center; font-size: 16px; font-weight: bold; line-height: 1.4;">
                <?php 
                    $estado_ticket = $pedido['estado'];
                    if(isset($_GET['estado_delivery']) && $_GET['estado_delivery'] == 'pagado') {
                        $estado_ticket = 'pagado';
                    }

                    if(in_array($estado_ticket, ['cerrado', 'pagado'])) {
                        echo "⚠️ PAGO YA REALIZADO ⚠️<br>";
                        echo "<span style='font-size: 13px; font-weight: normal;'>PAGO POR: " . htmlspecialchars(strtoupper($metodo_impresion), ENT_QUOTES, 'UTF-8') . "</span>";
                    } else {
                        echo "*** A COBRAR EN DOMICILIO ***";
                    }
                ?>
            </div>
            
            <div class="border-bottom" style="margin-bottom: 10px; padding-bottom: 5px; font-size: 13px;">
                <?php if(!empty($pedido['cliente_nombre'])): ?>
                    <div><span class="fw-bold">CLIENTE:</span> <?php echo htmlspecialchars($pedido['cliente_nombre']); ?></div>
                <?php endif; ?>
                <?php if(!empty($pedido['cliente_telefono'])): ?>
                    <div><span class="fw-bold">TEL:</span> <?php echo htmlspecialchars($pedido['cliente_telefono']); ?></div>
                <?php endif; ?>
                <?php if(!empty($pedido['cliente_direccion'])): ?>
                    <div><span class="fw-bold">DIR:</span> <?php echo htmlspecialchars($pedido['cliente_direccion']); ?></div>
                <?php endif; ?>
            </div>
            
        <?php elseif(!empty($pedido['cliente_nombre'])): ?>
            <div style="margin-bottom: 10px;">
                <div><span class="fw-bold">CLIENTE:</span> <?php echo htmlspecialchars($pedido['cliente_nombre']); ?></div>
            </div>
        <?php endif; ?>

        <table class="border-bottom border-top">
            <thead>
                <tr>
                    <th class="text-left fw-bold">Cant</th>
                    <th class="text-left fw-bold">Descripción</th>
                    <th class="text-right fw-bold">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($items as $it): 
                    $subtotal_linea = $it['cantidad'] * $it['precio_unitario'];
                ?>
                <tr>
                    <td class="text-left" style="vertical-align: top;"><?php echo $it['cantidad']; ?></td>
                    <td class="text-left item-nombre">
                        <?php echo htmlspecialchars($it['categoria'] . ' - ' . $it['nombre']); ?>
                    </td>
                    <td class="text-right" style="vertical-align: top;">$<?php echo number_format($subtotal_linea, 0, ',', '.'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <table style="margin-top: 10px;">
            <?php if($propina_a_mostrar > 0 || $descuento_a_mostrar > 0): ?>
                <tr>
                    <td class="text-left" style="font-size: 13px;">Subtotal Consumo</td>
                    <td class="text-right" style="font-size: 13px;">$<?php echo number_format($subtotal_consumo, 0, ',', '.'); ?></td>
                </tr>
            <?php endif; ?>

            <?php if($descuento_a_mostrar > 0): ?>
                <tr>
                    <td class="text-left fw-bold" style="font-size: 13px;">DESCUENTO (<?php echo htmlspecialchars((string)$porcentaje_desc_mostrar); ?>%)</td>
                    <td class="text-right fw-bold" style="font-size: 13px;">-$<?php echo number_format($descuento_a_mostrar, 0, ',', '.'); ?></td>
                </tr>
            <?php endif; ?>

            <?php if($propina_a_mostrar > 0): ?>
                <tr>
                    <td class="text-left fw-bold" style="font-size: 13px;">PROPINA (<?php echo htmlspecialchars($propina_para_mostrar); ?>)</td>
                    <td class="text-right fw-bold" style="font-size: 13px;">+$<?php echo number_format($propina_a_mostrar, 0, ',', '.'); ?></td>
                </tr>
            <?php endif; ?>
            
            <tr>
                <td class="text-left fw-bold border-top" style="font-size: 16px;">TOTAL</td>
                <td class="text-right fw-bold border-top" style="font-size: 16px;">$<?php echo number_format($total_a_mostrar, 0, ',', '.'); ?></td>
            </tr>
            <tr>
                <td class="text-left" style="font-size: 12px; padding-top: 5px;">Medio de Pago:</td>
                <td class="text-right fw-bold" style="font-size: 12px; padding-top: 5px;"><?php echo htmlspecialchars(strtoupper($metodo_impresion), ENT_QUOTES, 'UTF-8'); ?></td>
            </tr>
            <?php if($factura_arca && isset($pedido['fiscal_imp_total'])): ?>
            <tr>
                <td class="text-left" style="font-size: 12px;">Importe fiscal:</td>
                <td class="text-right fw-bold" style="font-size: 12px;">$<?php echo number_format((float)$pedido['fiscal_imp_total'], 2, ',', '.'); ?></td>
            </tr>
            <?php endif; ?>
        </table>

        <?php if($factura_arca && !empty($factura_arca['qr_url'])): ?>
            <div class="text-center border-top" style="margin-top:10px; padding-top:8px;">
                <div class="fw-bold" style="font-size:11px;">QR ARCA</div>
                <img class="qr" src="https://api.qrserver.com/v1/create-qr-code/?size=110x110&data=<?php echo urlencode($factura_arca['qr_url']); ?>" alt="QR ARCA">
                <div style="font-size:8px; word-break:break-all;"><?php echo htmlspecialchars($factura_arca['qr_url']); ?></div>
            </div>
        <?php endif; ?>

        <div class="text-center border-top" style="margin-top: 15px; padding-top: 10px;">
            <p style="margin: 0; font-size: 12px;">¡Muchas gracias por su visita!</p>
            <p style="margin: 0; font-size: 12px;">Desarrollado con DevLab</p>
        </div>
    </div>

    <script>
        window.onload = function() { window.print(); }
    </script>
	
</body>
</html>
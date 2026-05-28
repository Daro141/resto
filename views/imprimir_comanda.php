<?php
// /views/imprimir_comanda.php
require_once '../includes/auth.php';
require_once '../config/database.php';

requireLogin();
if (!isset($_GET['pedido_id']) || !is_numeric($_GET['pedido_id'])) { die("Pedido no especificado."); }
$db = new Database();
$conn = $db->getConnection();
requirePermission('salon_operativo', $conn);
$pedido_id = (int)$_GET['pedido_id'];

try {
    $stmt = $conn->prepare("SELECT p.*, m.numero as mesa_nro, u.username as mozo FROM pedidos p LEFT JOIN mesas m ON p.mesa_id = m.id LEFT JOIN usuarios u ON p.mozo_id = u.id WHERE p.id = :pid");
    $stmt->execute([':pid' => $pedido_id]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

    // Solo traemos los ítems configurados para cocina en admin_productos.
    // Bebidas/barra/no cocina no salen en la comanda de cocina.
    $stmtItems = $conn->prepare("
        SELECT dp.*, prod.nombre
        FROM detalle_pedidos dp
        JOIN productos prod ON dp.producto_id = prod.id
        WHERE dp.pedido_id = :pid
          AND dp.estado_cocina != 'entregado'
          AND COALESCE(prod.va_a_cocina, 1) = 1
    ");
    $stmtItems->execute([':pid' => $pedido_id]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    // Solo lectura: no se cambian estados por GET. Los estados se actualizan desde mandar_cocina.php con POST + CSRF.

} catch (PDOException $e) { die("Error de BD."); }

$titulo = ($pedido['tipo_pedido'] == 'salon') ? "MESA " . $pedido['mesa_nro'] : strtoupper($pedido['tipo_pedido']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Comanda #<?php echo $pedido_id; ?></title>
    <style>
        body { font-family: 'Courier New', Courier, monospace; margin: 0; padding: 10px; width: 100%; max-width: 300px; color: #000; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }
        .fs-large { font-size: 22px; }
        .border-top { border-top: 2px dashed #000; margin-top: 10px; padding-top: 10px; }
        .border-bottom { border-bottom: 2px dashed #000; margin-bottom: 10px; padding-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 4px 0; font-size: 16px; vertical-align: top; }
        .cant { width: 15%; font-weight: bold; font-size: 18px; }
        .nota { font-size: 14px; font-style: italic; display: block; margin-left: 10px; }
        @media print { 
            body { max-width: 100%; padding: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="text-center border-bottom">
        <div class="fs-large fw-bold">** COMANDA **</div>
        <div class="fs-large fw-bold mt-1"><?php echo $titulo; ?></div>
        <div>Pedido: #<?php echo $pedido_id; ?></div>
        <div><?php echo date('d/m/Y H:i'); ?></div>
        <div>Mozo: <?php echo htmlspecialchars($pedido['mozo']); ?></div>
    </div>

    <table>
        <tbody>
            <?php if(empty($items)): ?>
            <tr>
                <td colspan="2" class="fw-bold text-center">SIN ÍTEMS DE COCINA</td>
            </tr>
            <?php endif; ?>
            <?php foreach($items as $it): ?>
            <tr>
                <td class="cant"><?php echo $it['cantidad']; ?>x</td>
                <td class="fw-bold">
                    <?php echo htmlspecialchars($it['nombre']); ?>
                    <?php if($it['notas_cocina']): ?>
                        <span class="nota">-> <?php echo htmlspecialchars($it['notas_cocina']); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="text-center border-top">
        --- FIN DE COMANDA ---
    </div>

    <script>
        // Imprime automáticamente y cierra la pestaña para no interrumpir el trabajo del mozo
        window.onload = function() {
            window.print();
            setTimeout(function() { window.close(); }, 500);
        }
    </script>
</body>
</html>
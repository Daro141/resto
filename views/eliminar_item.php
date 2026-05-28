<?php
// /views/eliminar_item.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
asegurarTrazabilidadOperativaRuntime($conn);

requirePermission('salon_operativo', $conn);
requirePost();
validarCSRF();

$detalle_id = isset($_POST['detalle_id']) ? (int)$_POST['detalle_id'] : 0;
$pedido_id = isset($_POST['pedido_id']) ? (int)$_POST['pedido_id'] : 0;
$cantidad_remover = isset($_POST['cantidad_remover']) ? (int)$_POST['cantidad_remover'] : 0;

if ($detalle_id <= 0 || $pedido_id <= 0) {
    header('Location: salon.php?error=datos_invalidos');
    exit;
}

try {
    $conn->beginTransaction();

    $stmtPedido = $conn->prepare("SELECT id, estado FROM pedidos WHERE id = ? FOR UPDATE");
    $stmtPedido->execute([$pedido_id]);
    $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);
    if (!$pedido || $pedido['estado'] !== 'abierto') {
        $conn->rollBack();
        header('Location: salon.php?error=pedido_no_abierto');
        exit;
    }

    $stmtInfo = $conn->prepare("SELECT dp.id, dp.pedido_id, dp.producto_id, dp.cantidad, dp.precio_unitario, dp.notas_cocina, dp.estado_cocina, prod.nombre AS producto_nombre FROM detalle_pedidos dp JOIN productos prod ON prod.id = dp.producto_id WHERE dp.id = ? AND dp.pedido_id = ? FOR UPDATE");
    $stmtInfo->execute([$detalle_id, $pedido_id]);
    $info = $stmtInfo->fetch(PDO::FETCH_ASSOC);

    if (!$info || $info['estado_cocina'] === 'cancelado') {
        $conn->rollBack();
        header('Location: comanda.php?pedido_id=' . $pedido_id . '&error=item_invalido');
        exit;
    }

    $cantidad_actual = (int)$info['cantidad'];
    if ($cantidad_remover <= 0 || $cantidad_remover >= $cantidad_actual) {
        $cantidad_remover = $cantidad_actual;
        $stmtCancel = $conn->prepare("UPDATE detalle_pedidos SET estado_cocina = 'cancelado' WHERE id = ?");
        $stmtCancel->execute([$detalle_id]);
    } else {
        $stmtUpdateCant = $conn->prepare('UPDATE detalle_pedidos SET cantidad = cantidad - ? WHERE id = ?');
        $stmtUpdateCant->execute([$cantidad_remover, $detalle_id]);

        $stmtInsertCancel = $conn->prepare("INSERT INTO detalle_pedidos (pedido_id, producto_id, cantidad, precio_unitario, notas_cocina, estado_cocina) VALUES (?, ?, ?, ?, ?, 'cancelado')");
        $stmtInsertCancel->execute([$pedido_id, (int)$info['producto_id'], $cantidad_remover, (float)$info['precio_unitario'], $info['notas_cocina']]);
    }

    // El stock se había descontado al agregar el ítem. Al cancelar/quitar, se devuelve.
    $stmtStock = $conn->prepare('UPDATE productos SET stock = stock + ? WHERE id = ?');
    $stmtStock->execute([$cantidad_remover, (int)$info['producto_id']]);

    $stmtTotal = $conn->prepare("UPDATE pedidos SET total = (
        SELECT COALESCE(SUM(cantidad * precio_unitario), 0)
        FROM detalle_pedidos
        WHERE pedido_id = ? AND estado_cocina != 'cancelado'
    ) WHERE id = ?");
    $stmtTotal->execute([$pedido_id, $pedido_id]);

    $descEvento = 'Quitó/canceló ' . $cantidad_remover . ' x ' . ($info['producto_nombre'] ?? ('Producto #' . $info['producto_id'])) . ' del pedido.';
    registrarEventoPedido($conn, $pedido_id, (int)$_SESSION['usuario_id'], 'QUITAR_ITEM', $descEvento, $detalle_id);
    registrarEvento($conn, (int)$_SESSION['usuario_id'], 'ITEM_CANCELADO', 'Pedido #' . $pedido_id . ': ' . $descEvento . ' Devolvió stock.');

    $conn->commit();
    header('Location: comanda.php?pedido_id=' . $pedido_id . '&msg=item_quitado');
    exit;
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error al quitar ítem: ' . $e->getMessage());
    die('Error al quitar el ítem.');
}

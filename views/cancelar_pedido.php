<?php
// /views/cancelar_pedido.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
asegurarTrazabilidadOperativaRuntime($conn);

requirePermission('salon_operativo', $conn);
requirePost();
validarCSRF();

$pedido_id = isset($_POST['pedido_id']) ? (int)$_POST['pedido_id'] : 0;
if ($pedido_id <= 0) {
    header('Location: salon.php?error=pedido_invalido');
    exit;
}

try {
    $conn->beginTransaction();

    $stmtPedido = $conn->prepare("SELECT id, estado, mesa_id FROM pedidos WHERE id = ? FOR UPDATE");
    $stmtPedido->execute([$pedido_id]);
    $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) {
        $conn->rollBack();
        header('Location: salon.php?error=pedido_inexistente');
        exit;
    }

    if ($pedido['estado'] !== 'abierto') {
        $conn->rollBack();
        header('Location: salon.php?error=pedido_no_abierto');
        exit;
    }

    $stmtItems = $conn->prepare("SELECT producto_id, cantidad FROM detalle_pedidos WHERE pedido_id = ? AND estado_cocina != 'cancelado' FOR UPDATE");
    $stmtItems->execute([$pedido_id]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    $stmtStock = $conn->prepare('UPDATE productos SET stock = stock + ? WHERE id = ?');
    foreach ($items as $item) {
        $stmtStock->execute([(int)$item['cantidad'], (int)$item['producto_id']]);
    }

    $stmtCancelarItems = $conn->prepare("UPDATE detalle_pedidos SET estado_cocina = 'cancelado' WHERE pedido_id = ? AND estado_cocina != 'cancelado'");
    $stmtCancelarItems->execute([$pedido_id]);

    if (!empty($pedido['mesa_id'])) {
        $stmtMesa = $conn->prepare("UPDATE mesas SET estado = 'libre' WHERE id = ?");
        $stmtMesa->execute([(int)$pedido['mesa_id']]);
    }

    $stmtCancelar = $conn->prepare("UPDATE pedidos SET estado = 'cancelado', fecha_cierre = NOW(), total = 0 WHERE id = ?");
    $stmtCancelar->execute([$pedido_id]);

    registrarEvento($conn, (int)$_SESSION['usuario_id'], 'CANCELAR_PEDIDO', "Canceló el pedido #$pedido_id y devolvió el stock de los ítems activos.");
    registrarEventoPedido($conn, $pedido_id, (int)$_SESSION['usuario_id'], 'CANCELAR_PEDIDO', 'Canceló completamente el pedido y liberó la mesa/stock.');

    $conn->commit();
    header('Location: salon.php?msg=cancelado');
    exit;
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error al cancelar pedido: ' . $e->getMessage());
    die('Ocurrió un error al intentar cancelar. Intente de nuevo.');
}

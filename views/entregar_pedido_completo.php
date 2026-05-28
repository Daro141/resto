<?php
// /views/entregar_pedido_completo.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
asegurarNotificacionesRuntime($conn);
require_once '../includes/funciones.php';
asegurarTrazabilidadOperativaRuntime($conn);

requirePermission('cocina_despacho', $conn);
requirePost();
validarCSRF();

$pedido_id = isset($_POST['pedido_id']) ? (int)$_POST['pedido_id'] : 0;

if ($pedido_id > 0) {
    try {
        $stmt = $conn->prepare("UPDATE detalle_pedidos SET estado_cocina = 'entregado' WHERE pedido_id = :pid AND estado_cocina = 'preparando'");
        $stmt->execute([':pid' => $pedido_id]);
        registrarEvento($conn, (int)$_SESSION['usuario_id'], 'PEDIDO_ENTREGADO', "Despachó completo el pedido #$pedido_id");
        registrarEventoPedido($conn, $pedido_id, (int)$_SESSION['usuario_id'], 'PEDIDO_ENTREGADO', 'Despachó/entregó completo el pedido desde cocina.');
        notificarComandaLista($conn, $pedido_id, (int)$_SESSION['usuario_id']);
    } catch (PDOException $e) {
        error_log('Error entregar_pedido_completo: ' . $e->getMessage());
        die('Ocurrió un error al despachar la comanda.');
    }
}

header('Location: cocina.php');
exit;
?>

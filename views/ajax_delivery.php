<?php
// /views/ajax_delivery.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

header('Content-Type: application/json; charset=utf-8');

$db = new Database();
$conn = $db->getConnection();

requirePermission('caja_operativa', $conn);
requirePost();
validarCSRF();

$accion = $_POST['accion'] ?? '';
$id = isset($_POST['pedido_id']) ? (int)$_POST['pedido_id'] : 0;

if ($id <= 0) {
    echo json_encode(['exito' => false, 'mensaje' => 'Pedido inválido']);
    exit;
}

if ($accion === 'despachar') {
    try {
        $stmt = $conn->prepare("UPDATE pedidos SET estado = 'en_camino' WHERE id = ? AND estado = 'abierto' AND tipo_pedido = 'delivery'");
        $stmt->execute([$id]);
        if ($stmt->rowCount() !== 1) {
            echo json_encode(['exito' => false, 'mensaje' => 'El pedido no está disponible para despacho']);
            exit;
        }
        registrarEvento($conn, (int)$_SESSION['usuario_id'], 'DESPACHAR_DELIVERY', "Despachó el pedido #$id");
        echo json_encode(['exito' => true]);
    } catch (Exception $e) {
        error_log('Error ajax_delivery: ' . $e->getMessage());
        echo json_encode(['exito' => false, 'mensaje' => 'Error interno']);
    }
    exit;
}

echo json_encode(['exito' => false, 'mensaje' => 'Acción inválida']);
?>

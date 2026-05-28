<?php
// /views/entregar_plato.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
require_once '../includes/funciones.php';
asegurarTrazabilidadOperativaRuntime($conn);

requirePermission('cocina_despacho', $conn);
requirePost();
validarCSRF();

$detalle_id = isset($_POST['detalle_id']) ? (int)$_POST['detalle_id'] : 0;
if ($detalle_id > 0) {
    try {
        $stmtInfo = $conn->prepare("SELECT dp.pedido_id, prod.nombre AS producto_nombre FROM detalle_pedidos dp JOIN productos prod ON prod.id = dp.producto_id WHERE dp.id = :id LIMIT 1");
        $stmtInfo->execute([':id' => $detalle_id]);
        $info = $stmtInfo->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $conn->prepare("UPDATE detalle_pedidos SET estado_cocina = 'entregado' WHERE id = :id AND estado_cocina = 'preparando'");
        $stmt->execute([':id' => $detalle_id]);
        registrarEvento($conn, (int)$_SESSION['usuario_id'], 'PLATO_ENTREGADO', "Entregó ítem de cocina ID $detalle_id");
        if (!empty($info['pedido_id'])) {
            registrarEventoPedido($conn, (int)$info['pedido_id'], (int)$_SESSION['usuario_id'], 'PLATO_ENTREGADO', 'Marcó como listo: ' . ($info['producto_nombre'] ?? ('ítem #' . $detalle_id)) . '.', $detalle_id);
        }
    } catch (PDOException $e) {
        error_log('Error entregar_plato: ' . $e->getMessage());
        die('Error procesando la entrega.');
    }
}

header('Location: cocina.php');
exit;
?>

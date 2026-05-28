<?php
// /views/check_cocina.php
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('cocina_operativa', $conn);

$stmt = $conn->query("
    SELECT COUNT(DISTINCT dp.pedido_id)
    FROM detalle_pedidos dp
    JOIN productos prod ON prod.id = dp.producto_id
    WHERE dp.estado_cocina = 'preparando'
      AND COALESCE(prod.va_a_cocina, 1) = 1
");
echo (int)$stmt->fetchColumn();
?>

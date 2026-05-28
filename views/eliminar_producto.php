<?php
// /views/eliminar_producto.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('admin_total', $conn);
requirePost();
validarCSRF();

$id = isset($_POST['producto_id']) ? (int)$_POST['producto_id'] : 0;
if ($id <= 0) {
    header('Location: admin_productos.php?error=datos_invalidos');
    exit;
}

try {
    $stmtInfo = $conn->prepare('SELECT nombre FROM productos WHERE id = ?');
    $stmtInfo->execute([$id]);
    $nombre = (string)($stmtInfo->fetchColumn() ?: 'Producto desconocido');

    // Baja lógica: conserva historial de ventas y evita romper foreign keys.
    $stmt = $conn->prepare("UPDATE productos SET estado = 'inactivo' WHERE id = ?");
    $stmt->execute([$id]);
    registrarEvento($conn, (int)$_SESSION['usuario_id'], 'BAJA_PRODUCTO', "Desactivó el producto ID: $id ($nombre)");
    header('Location: admin_productos.php?msg=ok');
    exit;
} catch (PDOException $e) {
    error_log('Error eliminar_producto: ' . $e->getMessage());
    header('Location: admin_productos.php?error=db');
    exit;
}
?>

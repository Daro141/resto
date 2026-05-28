<?php
// /views/guardar_producto.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('admin_total', $conn);
requirePost();
validarCSRF();

$nombre = textoPlano($_POST['nombre'] ?? '', 100);
$categoria = textoPlano($_POST['categoria'] ?? '', 50);
$precio = isset($_POST['precio']) ? normalizarMonto($_POST['precio']) : 0;
$stock = isset($_POST['stock']) ? max(0, (int)$_POST['stock']) : 0;
$va_a_cocina = isset($_POST['va_a_cocina']) ? 1 : 0;
$costo_produccion = isset($_POST['costo_produccion']) ? max(0, normalizarMonto($_POST['costo_produccion'])) : 0.00;
$margen_ganancia = isset($_POST['margen_ganancia']) ? normalizarMonto($_POST['margen_ganancia']) : 0.00;

if ($nombre === '' || $categoria === '' || $precio < 0) {
    header('Location: admin_productos.php?error=datos_invalidos');
    exit;
}

try {
    $stmt = $conn->prepare("INSERT INTO productos (nombre, categoria, precio, stock, va_a_cocina, costo_produccion, margen_ganancia, estado) VALUES (?, ?, ?, ?, ?, ?, ?, 'activo')");
    $stmt->execute([$nombre, $categoria, $precio, $stock, $va_a_cocina, $costo_produccion, $margen_ganancia]);
    registrarEvento($conn, (int)$_SESSION['usuario_id'], 'ALTA_PRODUCTO', "Creó el producto: $nombre");
    header('Location: admin_productos.php?msg=ok');
    exit;
} catch (PDOException $e) {
    error_log('Error guardar_producto: ' . $e->getMessage());
    header('Location: admin_productos.php?error=db');
    exit;
}
?>

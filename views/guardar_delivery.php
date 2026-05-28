<?php
// /views/guardar_delivery.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
asegurarTrazabilidadOperativaRuntime($conn);

requirePermission('caja_operativa', $conn);
requirePost();
validarCSRF();

$tipo = $_POST['tipo_pedido'] ?? 'delivery';
if (!in_array($tipo, ['delivery', 'mostrador'], true)) {
    $tipo = 'delivery';
}
$nombre = textoPlano($_POST['cliente_nombre'] ?? '', 150);
$tel = textoPlano($_POST['cliente_telefono'] ?? '', 50);
$dir = textoPlano($_POST['cliente_direccion'] ?? '', 255);
$mozo_id = (int)$_SESSION['usuario_id'];

if ($nombre === '') {
    header('Location: delivery.php?error=datos_invalidos');
    exit;
}

try {
    $conn->beginTransaction();

    if (isset($_POST['guardar_cliente']) && $_POST['guardar_cliente'] == '1') {
        $stmtC = $conn->prepare('INSERT INTO clientes (nombre, telefono, direccion) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE telefono = ?, direccion = ?');
        $stmtC->execute([$nombre, $tel, $dir, $tel, $dir]);
    }

    $stmtP = $conn->prepare("INSERT INTO pedidos (tipo_pedido, cliente_nombre, cliente_telefono, cliente_direccion, estado, mozo_id, fecha_apertura, total) VALUES (?, ?, ?, ?, 'abierto', ?, NOW(), 0)");
    $stmtP->execute([$tipo, $nombre, $tel, $dir, $mozo_id]);
    $pedido_id = $conn->lastInsertId();

    registrarEvento($conn, $mozo_id, 'NUEVO_DELIVERY', "Pedido #$pedido_id para $nombre");
    registrarEventoPedido($conn, (int)$pedido_id, $mozo_id, 'PEDIDO_ABIERTO', 'Creó el pedido de ' . $tipo . ' para ' . $nombre . '.');

    $conn->commit();
    header('Location: comanda.php?pedido_id=' . $pedido_id);
    exit;
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error en guardar_delivery: ' . $e->getMessage());
    die('Error al crear el pedido de delivery.');
}
?>

<?php
// /views/accion_mesa.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
asegurarTrazabilidadOperativaRuntime($conn);

requirePermission('salon_operativo', $conn);
requirePost();
validarCSRF();

$mesa_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$mozo_id = (int)$_SESSION['usuario_id'];

if ($mesa_id <= 0) {
    header('Location: salon.php');
    exit;
}

try {
    $conn->beginTransaction();

    $stmtCheck = $conn->prepare('SELECT estado, numero FROM mesas WHERE id = :id FOR UPDATE');
    $stmtCheck->execute([':id' => $mesa_id]);
    $mesa = $stmtCheck->fetch(PDO::FETCH_ASSOC);

    if ($mesa && $mesa['estado'] === 'libre') {
        $stmtUpdate = $conn->prepare("UPDATE mesas SET estado = 'ocupada' WHERE id = :id");
        $stmtUpdate->execute([':id' => $mesa_id]);

        $stmtInsert = $conn->prepare("INSERT INTO pedidos (mesa_id, mozo_id, estado, total, fecha_apertura) VALUES (:mid, :moz, 'abierto', 0, NOW())");
        $stmtInsert->execute([':mid' => $mesa_id, ':moz' => $mozo_id]);

        $nuevo_pedido_id = $conn->lastInsertId();
        registrarEvento($conn, $mozo_id, 'ABRIR_MESA', 'Abrió la Mesa ' . $mesa['numero'] . " (Pedido #$nuevo_pedido_id)");
        registrarEventoPedido($conn, (int)$nuevo_pedido_id, $mozo_id, 'PEDIDO_ABIERTO', 'Abrió la mesa ' . $mesa['numero'] . ' y creó la comanda.');

        $conn->commit();
        header('Location: comanda.php?pedido_id=' . $nuevo_pedido_id);
        exit;
    }

    // Si la mesa ya tiene pedido abierto, entra al pedido sin crear duplicado.
    $stmtActive = $conn->prepare("SELECT id FROM pedidos WHERE mesa_id = :mid AND estado = 'abierto' LIMIT 1 FOR UPDATE");
    $stmtActive->execute([':mid' => $mesa_id]);
    $active = $stmtActive->fetch(PDO::FETCH_ASSOC);

    $conn->commit();
    if ($active) {
        registrarEventoPedido($conn, (int)$active['id'], $mozo_id, 'INGRESO_COMANDA', 'Ingresó a una comanda ya abierta de la mesa ' . ($mesa['numero'] ?? $mesa_id) . '.');
        header('Location: comanda.php?pedido_id=' . $active['id']);
        exit;
    }

    header('Location: salon.php?error=mesa_no_disponible');
    exit;
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error en accion_mesa: ' . $e->getMessage());
    die('Error crítico al abrir la mesa. Contacte soporte.');
}
?>

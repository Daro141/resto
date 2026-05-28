<?php
// /views/guardar_nota.php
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
$pedido_id  = isset($_POST['pedido_id']) ? (int)$_POST['pedido_id'] : 0;
$notas = textoPlano($_POST['notas'] ?? '', 500);

if ($detalle_id > 0 && $pedido_id > 0) {
    try {
        $stmtInfo = $conn->prepare("SELECT prod.nombre AS producto_nombre FROM detalle_pedidos dp JOIN productos prod ON prod.id = dp.producto_id WHERE dp.id = :id AND dp.pedido_id = :pid LIMIT 1");
        $stmtInfo->execute([':id' => $detalle_id, ':pid' => $pedido_id]);
        $itemInfo = $stmtInfo->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $conn->prepare("UPDATE detalle_pedidos SET notas_cocina = :notas WHERE id = :id AND pedido_id = :pid AND estado_cocina = 'pendiente'");
        $stmt->execute([':notas' => $notas, ':id' => $detalle_id, ':pid' => $pedido_id]);

        if ($stmt->rowCount() > 0) {
            $descEvento = 'Actualizó nota de ' . ($itemInfo['producto_nombre'] ?? ('ítem #' . $detalle_id));
            if ($notas !== '') {
                $descEvento .= ': ' . $notas;
            } else {
                $descEvento .= ' (sin nota).';
            }
            registrarEventoPedido($conn, $pedido_id, (int)$_SESSION['usuario_id'], 'EDITAR_NOTA', $descEvento, $detalle_id);
            registrarEvento($conn, (int)$_SESSION['usuario_id'], 'EDITAR_NOTA', 'Pedido #' . $pedido_id . ': ' . $descEvento);
        }

        header('Location: comanda.php?pedido_id=' . $pedido_id);
        exit;
    } catch (PDOException $e) {
        error_log('Error al guardar la nota de cocina: ' . $e->getMessage());
        die('Ocurrió un error al intentar guardar la nota.');
    }
}

header('Location: salon.php');
exit;
?>

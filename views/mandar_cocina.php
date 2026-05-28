<?php
// /views/mandar_cocina.php

require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
asegurarColumna($conn, 'detalle_pedidos', 'fecha_envio_cocina', 'DATETIME DEFAULT NULL');
asegurarTrazabilidadOperativaRuntime($conn);

// 🛡️ EL GUARDIÁN ACL
requirePermission('salon_operativo', $conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: salon.php");
    exit;
}

// 🛡️ ANTI-FALSIFICACIÓN
validarCSRF(); 


$pedido_id = isset($_POST['pedido_id']) ? (int)$_POST['pedido_id'] : 0;

if ($pedido_id > 0) {
    try {
        // 🔒 INICIO DE TRANSACCIÓN INVIOLABLE
        $conn->beginTransaction();

        // 🔴 CANDADO PARA EVITAR CARRERAS CONCURRENTES
        $stmtLock = $conn->prepare("SELECT id, estado FROM pedidos WHERE id = ? FOR UPDATE");
        $stmtLock->execute([$pedido_id]);
        $pedido = $stmtLock->fetch(PDO::FETCH_ASSOC);

        if (!$pedido) {
            throw new RuntimeException('Pedido inexistente.');
        }
        if ($pedido['estado'] !== 'abierto') {
            $conn->rollBack();
            header('Location: salon.php?error=pedido_no_abierto');
            exit;
        }

        // 1. Productos marcados como NO COCINA en admin_productos: quedan listos/directos.
        //    Ejemplo: bebidas, cafetería ya servida, productos de barra o mostrador.
        $stmtDirectos = $conn->prepare("
            UPDATE detalle_pedidos dp
            JOIN productos prod ON prod.id = dp.producto_id
            SET dp.estado_cocina = 'entregado'
            WHERE dp.pedido_id = ?
              AND dp.estado_cocina = 'pendiente'
              AND COALESCE(prod.va_a_cocina, 1) = 0
        ");
        $stmtDirectos->execute([$pedido_id]);

        // 2. Productos marcados como VA A COCINA en admin_productos: se envían a cocina.
        //    El backend NO confía en checkboxes del navegador: respeta la configuración del producto.
        $stmtCocina = $conn->prepare("
            UPDATE detalle_pedidos dp
            JOIN productos prod ON prod.id = dp.producto_id
            SET dp.estado_cocina = 'preparando',
                dp.fecha_envio_cocina = COALESCE(dp.fecha_envio_cocina, NOW())
            WHERE dp.pedido_id = ?
              AND dp.estado_cocina = 'pendiente'
              AND COALESCE(prod.va_a_cocina, 1) = 1
        ");
        $stmtCocina->execute([$pedido_id]);

        $cant_cocina = $stmtCocina->rowCount();
        $cant_directos = $stmtDirectos->rowCount();

        if(function_exists('registrarEvento')) {
            registrarEvento($conn, $_SESSION['usuario_id'], 'ENVIO_COCINA', "Pedido #$pedido_id confirmado. A cocina: $cant_cocina. Directos/no cocina: $cant_directos.");
        }
        registrarEventoPedido($conn, $pedido_id, (int)$_SESSION['usuario_id'], 'ENVIAR_COCINA', 'Confirmó la comanda. A cocina: ' . $cant_cocina . '. Directos/no cocina: ' . $cant_directos . '.');

        // 🔒 GUARDADO SEGURO
        $conn->commit();

        header("Location: comanda.php?pedido_id=" . $pedido_id . "&msg=enviado_cocina");
        exit;
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("Error al mandar a cocina: " . $e->getMessage());
        die("Error de sistema al enviar a cocina.");
    }
}
header("Location: salon.php");
exit;
?>
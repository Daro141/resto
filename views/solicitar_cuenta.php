<?php
// /views/solicitar_cuenta.php

// 1. INYECTAMOS EL GUARDIÁN Y LA CONEXIÓN
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Mozo, Cajero o Admin pueden pedir cuenta
requirePermission('salon_operativo', $conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: salon.php");
    exit;
}

// 🛡️ ANTI-HACKERS: Validamos que el botón se apretó desde tu sistema
validarCSRF(); 

require_once '../includes/funciones.php';

$pedido_id = isset($_POST['pedido_id']) ? (int)$_POST['pedido_id'] : 0;

if ($pedido_id > 0) {
    try {
        // 🔒 INICIO DE TRANSACCIÓN INVIOLABLE
        $conn->beginTransaction();

        $stmtPedido = $conn->prepare("SELECT id, estado, mesa_id FROM pedidos WHERE id = ? FOR UPDATE");
        $stmtPedido->execute([$pedido_id]);
        $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);
        if (!$pedido || $pedido['estado'] !== 'abierto' || empty($pedido['mesa_id'])) {
            $conn->rollBack();
            header("Location: salon.php?error=pedido_invalido");
            exit;
        }

        $stmt = $conn->prepare("UPDATE mesas SET estado = 'cerrando' WHERE id = ?");
        $stmt->execute([(int)$pedido['mesa_id']]);

        if(function_exists('registrarEvento')) {
            registrarEvento($conn, $_SESSION['usuario_id'], 'CUENTA_SOLICITADA', "Solicitó la cuenta del pedido #$pedido_id");
        }
        registrarEventoPedido($conn, $pedido_id, (int)$_SESSION['usuario_id'], 'SOLICITAR_CUENTA', 'Solicitó la cuenta del pedido.');

        // 🔒 SI TODO SALIÓ BIEN, GUARDAMOS
        $conn->commit();

        header("Location: comanda.php?pedido_id=" . $pedido_id . "&msg=cuenta_solicitada");
        exit;

    } catch (PDOException $e) {
        // 🚫 SI ALGO FALLA (ej. microcorte), REVERTIMOS TODO
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("Error al solicitar cuenta: " . $e->getMessage());
        die("Error al procesar la solicitud. Intente nuevamente.");
    }
}
header("Location: salon.php");
exit;
?>
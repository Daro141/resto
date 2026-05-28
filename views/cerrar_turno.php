<?php
// /views/cerrar_turno.php
require_once '../includes/auth.php';


require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
requirePermission('caja_operativa', $conn);
requirePost();
validarCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $turno_id = intval($_POST['turno_id']);
    $monto_real = normalizarMonto($_POST['monto_real'] ?? 0);
    $monto_teorico = normalizarMonto($_POST['monto_teorico'] ?? 0);
    $usuario_id = $_SESSION['usuario_id'];

    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("
            UPDATE turnos_caja 
            SET estado = 'cerrado',
                fecha_cierre = NOW(), 
                monto_final_teorico = ?, 
                monto_final_real = ?, 
                usuario_id_cierre = ? 
            WHERE id = ? AND usuario_id = ? AND estado = 'abierto'
        ");
        $stmt->execute([$monto_teorico, $monto_real, $usuario_id, $turno_id, $usuario_id]);
        if ($stmt->rowCount() !== 1) {
            throw new Exception('Turno inválido o ya cerrado.');
        }

        $diferencia = $monto_real - $monto_teorico;
        $msg_auditoria = "Cerró el turno #$turno_id. Real: $monto_real | Diferencia: $diferencia";
        registrarEvento($conn, $usuario_id, 'CIERRE_CAJA', $msg_auditoria);

        $conn->commit();
        header("Location: caja.php?msg=cerrado");
        exit;
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log($e->getMessage());
        die("Error al cerrar caja.");
    }
}
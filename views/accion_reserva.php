<?php
// /views/accion_reserva.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('salon_operativo', $conn);
requirePost();
validarCSRF();

$reserva_id = isset($_POST['reserva_id']) ? (int)$_POST['reserva_id'] : 0;
$accion = $_POST['accion'] ?? '';

if ($reserva_id > 0 && in_array($accion, ['completada', 'cancelada'], true)) {
    try {
        $stmt = $conn->prepare('UPDATE reservas SET estado = :estado WHERE id = :id');
        $stmt->execute([':estado' => $accion, ':id' => $reserva_id]);
        registrarEvento($conn, (int)$_SESSION['usuario_id'], 'RESERVA_' . strtoupper($accion), "Reserva ID $reserva_id marcada como $accion.");
    } catch (PDOException $e) {
        error_log('Error en accion_reserva: ' . $e->getMessage());
    }
}

header('Location: reservas.php');
exit;
?>

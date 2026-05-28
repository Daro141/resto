<?php
// /views/eliminar_mesa.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('admin_total', $conn);
requirePost();
validarCSRF();

$id = isset($_POST['mesa_id']) ? (int)$_POST['mesa_id'] : 0;
if ($id <= 0) {
    header('Location: admin_mesas.php?error=datos_invalidos');
    exit;
}

try {
    // Baja lógica: evita romper históricos con foreign keys.
    $stmt = $conn->prepare("UPDATE mesas SET estado = 'inactiva' WHERE id = :id AND estado = 'libre'");
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() < 1) {
        header('Location: admin_mesas.php?error=en_uso');
        exit;
    }

    registrarEvento($conn, (int)$_SESSION['usuario_id'], 'ELIMINAR_MESA', "Desactivó la mesa ID $id.");
    header('Location: admin_mesas.php?msg=eliminada');
    exit;
} catch (PDOException $e) {
    error_log('Error eliminar_mesa: ' . $e->getMessage());
    header('Location: admin_mesas.php?error=db');
    exit;
}
?>

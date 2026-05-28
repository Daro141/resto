<?php
// /views/notificaciones_marcar_leida.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requireLogin();
requirePost();
validarCSRF();
asegurarNotificacionesRuntime($conn);

try {
    $stmt = $conn->prepare("UPDATE notificaciones SET leida = 1, leida_en = NOW() WHERE usuario_id = ? AND leida = 0");
    $stmt->execute([(int)$_SESSION['usuario_id']]);
} catch (Throwable $e) {
    error_log('Error marcando notificaciones como leídas: ' . $e->getMessage());
}

header('Location: ' . roleHomePath());
exit;

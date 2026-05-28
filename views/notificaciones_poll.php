<?php
// /views/notificaciones_poll.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requireLogin();
asegurarNotificacionesRuntime($conn);

header('Content-Type: application/json; charset=utf-8');

try {
    $stmtCount = $conn->prepare("SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND leida = 0");
    $stmtCount->execute([(int)$_SESSION['usuario_id']]);
    $count = (int)$stmtCount->fetchColumn();

    $stmtLatest = $conn->prepare("SELECT titulo, mensaje, fecha FROM notificaciones WHERE usuario_id = ? AND leida = 0 ORDER BY fecha DESC, id DESC LIMIT 1");
    $stmtLatest->execute([(int)$_SESSION['usuario_id']]);
    $latest = $stmtLatest->fetch(PDO::FETCH_ASSOC) ?: [];

    echo json_encode([
        'ok' => true,
        'count' => $count,
        'latest_title' => $latest['titulo'] ?? '',
        'latest_message' => $latest['mensaje'] ?? '',
        'latest_fecha' => $latest['fecha'] ?? '',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Error poll notificaciones: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'count' => 0], JSON_UNESCAPED_UNICODE);
}

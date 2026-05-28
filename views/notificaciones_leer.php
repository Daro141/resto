<?php
// /views/notificaciones_leer.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requireLogin();
asegurarNotificacionesRuntime($conn);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: salon.php');
    exit;
}

try {
    $stmt = $conn->prepare("SELECT id, link FROM notificaciones WHERE id = ? AND usuario_id = ? LIMIT 1");
    $stmt->execute([$id, (int)$_SESSION['usuario_id']]);
    $notif = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$notif) {
        header('Location: ' . roleHomePath());
        exit;
    }

    $stmtUpd = $conn->prepare("UPDATE notificaciones SET leida = 1, leida_en = NOW() WHERE id = ? AND usuario_id = ?");
    $stmtUpd->execute([$id, (int)$_SESSION['usuario_id']]);

    $link = trim((string)($notif['link'] ?? ''));
    if ($link === '' || strpos($link, '://') !== false || substr($link, 0, 2) === '//') {
        $link = roleHomePath();
    }

    header('Location: ' . $link);
    exit;
} catch (Throwable $e) {
    error_log('Error leyendo notificación: ' . $e->getMessage());
    header('Location: ' . roleHomePath());
    exit;
}

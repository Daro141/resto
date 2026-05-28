<?php
// /views/guardar_usuario.php
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ GUARDIÁN: Solo Administrador
requirePermission('admin_total', $conn);
requirePost();
validarCSRF();

require_once '../includes/funciones.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = textoPlano($_POST['username'] ?? '', 50);
    $password = (string)($_POST['password'] ?? '');
    $rol_id   = isset($_POST['rol_id']) ? (int)$_POST['rol_id'] : 0;

    if ($username === '' || strlen($username) > 50 || !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username) || strlen($password) < 8 || $rol_id <= 0) {
        header('Location: admin_usuarios.php?error=datos_invalidos');
        exit;
    }

    $stmtRol = $conn->prepare('SELECT COUNT(*) FROM roles WHERE id = ?');
    $stmtRol->execute([$rol_id]);
    if ((int)$stmtRol->fetchColumn() !== 1) {
        header('Location: admin_usuarios.php?error=rol_invalido');
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $conn->prepare("INSERT INTO usuarios (username, password_hash, rol_id, estado) VALUES (:u, :h, :r, 'activo')");
        $stmt->execute([':u' => $username, ':h' => $hash, ':r' => $rol_id]);

        registrarEvento($conn, $_SESSION['usuario_id'], 'CREAR_USUARIO', "Creó la cuenta de personal: $username");

        header("Location: admin_usuarios.php?msg=creado");
        exit;
    } catch (PDOException $e) {
        error_log($e->getMessage());
        header("Location: admin_usuarios.php?error=duplicado");
    }
}
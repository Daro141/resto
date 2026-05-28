<?php
// /views/actualizar_usuario.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('admin_total', $conn);
requirePost();
validarCSRF();

$id = isset($_POST['usuario_id']) ? (int)$_POST['usuario_id'] : 0;
$rol_id = isset($_POST['rol_id']) ? (int)$_POST['rol_id'] : 0;
$estado = (string)($_POST['estado'] ?? '');
$nueva_password = trim((string)($_POST['nueva_password'] ?? ''));
$usuarioSesion = (int)$_SESSION['usuario_id'];

if ($id <= 0 || $rol_id <= 0 || !in_array($estado, ['activo', 'inactivo'], true)) {
    header('Location: admin_usuarios.php?error=datos_invalidos');
    exit;
}

if ($nueva_password !== '' && strlen($nueva_password) < 8) {
    die('La nueva contraseña debe tener al menos 8 caracteres.');
}

try {
    $conn->beginTransaction();

    $stmtRol = $conn->prepare('SELECT COUNT(*) FROM roles WHERE id = ?');
    $stmtRol->execute([$rol_id]);
    if ((int)$stmtRol->fetchColumn() !== 1) {
        $conn->rollBack();
        header('Location: admin_usuarios.php?error=rol_invalido');
        exit;
    }

    $stmtActual = $conn->prepare('SELECT id, rol_id, estado FROM usuarios WHERE id = ? FOR UPDATE');
    $stmtActual->execute([$id]);
    $usuarioActual = $stmtActual->fetch(PDO::FETCH_ASSOC);
    if (!$usuarioActual) {
        $conn->rollBack();
        header('Location: admin_usuarios.php?error=usuario_inexistente');
        exit;
    }

    if ($id === $usuarioSesion && $estado === 'inactivo') {
        $conn->rollBack();
        die('No podés suspender tu propia cuenta.');
    }

    if ($id === $usuarioSesion && $rol_id !== 1) {
        $conn->rollBack();
        die('No podés quitarte tu propio rol de Administrador. Pedile a otro administrador que haga ese cambio.');
    }

    if ((int)$usuarioActual['rol_id'] === 1 && ($rol_id !== 1 || $estado !== 'activo')) {
        $stmtAdmins = $conn->prepare("SELECT id FROM usuarios WHERE rol_id = 1 AND estado = 'activo' AND id <> ? FOR UPDATE");
        $stmtAdmins->execute([$id]);
        if (count($stmtAdmins->fetchAll(PDO::FETCH_ASSOC)) < 1) {
            $conn->rollBack();
            die('No se puede dejar el sistema sin al menos un Administrador activo.');
        }
    }

    if ($nueva_password !== '') {
        $hash = password_hash($nueva_password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare('UPDATE usuarios SET rol_id = :rol, estado = :est, password_hash = :hash WHERE id = :id');
        $stmt->execute([':rol' => $rol_id, ':est' => $estado, ':hash' => $hash, ':id' => $id]);
        $mensajeLog = "Modificó rol, estado y contraseña del usuario ID $id";
    } else {
        $stmt = $conn->prepare('UPDATE usuarios SET rol_id = :rol, estado = :est WHERE id = :id');
        $stmt->execute([':rol' => $rol_id, ':est' => $estado, ':id' => $id]);
        $mensajeLog = "Modificó rol y estado del usuario ID $id";
    }

    registrarEvento($conn, (int)$_SESSION['usuario_id'], 'EDITAR_USUARIO', $mensajeLog);
    $conn->commit();
    header('Location: admin_usuarios.php?msg=success');
    exit;
} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Error actualizar_usuario: ' . $e->getMessage());
    die('Error en base de datos.');
}

<?php
// /views/guardar_reserva.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('salon_operativo', $conn);
requirePost();
validarCSRF();

$cliente_nombre = textoPlano($_POST['cliente_nombre'] ?? '', 150);
$cliente_telefono = textoPlano($_POST['cliente_telefono'] ?? '', 50);
$fecha = (string)($_POST['fecha_reserva'] ?? '');
$hora = (string)($_POST['hora_reserva'] ?? '');
$personas = max(1, (int)($_POST['cantidad_personas'] ?? 1));
$mesa_id = !empty($_POST['mesa_id']) ? (int)$_POST['mesa_id'] : null;

if ($cliente_nombre === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora)) {
    header('Location: reservas.php?error=datos_invalidos');
    exit;
}

try {
    if ($mesa_id) {
        $checkMesa = $conn->prepare("SELECT COUNT(*) FROM mesas WHERE id = ? AND estado != 'inactiva'");
        $checkMesa->execute([$mesa_id]);
        if ((int)$checkMesa->fetchColumn() !== 1) {
            header('Location: reservas.php?error=mesa_invalida');
            exit;
        }

        $check = $conn->prepare("SELECT id FROM reservas WHERE mesa_id = ? AND fecha_reserva = ? AND estado IN ('pendiente','confirmada') LIMIT 1");
        $check->execute([$mesa_id, $fecha]);
        if ($check->fetchColumn()) {
            echo "<script>alert('Error: La mesa seleccionada ya tiene una reserva activa para este día.'); window.history.back();</script>";
            exit;
        }
    }

    $stmt = $conn->prepare("INSERT INTO reservas (mesa_id, cliente_nombre, cliente_telefono, fecha_reserva, hora_reserva, cantidad_personas, estado) VALUES (:mid, :nom, :tel, :fec, :hor, :pax, 'confirmada')");
    $stmt->execute([
        ':mid' => $mesa_id,
        ':nom' => $cliente_nombre,
        ':tel' => $cliente_telefono,
        ':fec' => $fecha,
        ':hor' => $hora,
        ':pax' => $personas
    ]);

    registrarEvento($conn, (int)$_SESSION['usuario_id'], 'NUEVA_RESERVA', "Reserva agendada para $cliente_nombre el $fecha");
    header('Location: reservas.php?msg=success');
    exit;
} catch (PDOException $e) {
    error_log('Error en guardar_reserva: ' . $e->getMessage());
    die('Error al guardar la reserva.');
}

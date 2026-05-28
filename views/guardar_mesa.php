<?php
// /views/guardar_mesa.php

require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ SEGURIDAD ACTIVA
requirePermission('admin_total', $conn);
requirePost();
validarCSRF(); // Validamos que el formulario sea legítimo

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // Capturamos los datos
    $numero = isset($_POST['numero']) ? intval($_POST['numero']) : 0;
    $capacidad = isset($_POST['capacidad']) ? intval($_POST['capacidad']) : 0;

    // Verificamos que no nos estén mandando capacidad en 0
    if ($numero > 0 && $capacidad > 0) {
        try {
            // Verificar si el número de mesa ya está ocupado en el sistema
            $stmtCheck = $conn->prepare("SELECT id FROM mesas WHERE numero = ? AND estado != 'inactiva'");
            $stmtCheck->execute([$numero]);
            
            if ($stmtCheck->rowCount() > 0) {
                header("Location: admin_mesas.php?error=duplicada");
                exit;
            }

            // Inserción de la mesa limpia
            $stmt = $conn->prepare("INSERT INTO mesas (numero, capacidad, estado) VALUES (?, ?, 'libre')");
            $stmt->execute([$numero, $capacidad]);

            if(function_exists('registrarEvento')) {
                @registrarEvento($conn, $_SESSION['usuario_id'], 'ALTA_MESA', "Agregó la mesa #$numero");
            }

            header("Location: admin_mesas.php?msg=creada");
            exit;
            
        } catch (Exception $e) {
            error_log($e->getMessage());
            header("Location: admin_mesas.php?error=db");
            exit;
        }
    } else {
        // SI LOS DATOS LLEGAN VACÍOS, AHORA AVISA Y NO FALLA EN SILENCIO
        header("Location: admin_mesas.php?error=datos_invalidos");
        exit;
    }
}

// Si se intenta entrar directamente por la URL (GET)
header("Location: admin_mesas.php");
exit;
?>
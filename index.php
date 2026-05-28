<?php
declare(strict_types=1);

// 1. INYECTAMOS EL GUARDIÁN ANTI-FUERZA BRUTA AQUÍ
// auth.php ya se encarga de iniciar la sesión de forma segura si no arrancó
require_once __DIR__ . '/includes/auth.php';
verificarRateLimit(); 

require_once __DIR__ . '/config/database.php';

if (isset($_SESSION['usuario_id'])) {
    if ($_SESSION['rol_id'] == 4) {
        header('Location: views/cocina.php');
    } else {
        header('Location: views/salon.php');
    }
    exit;
}

$error = '';
$csrf_token = generarCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Complete usuario y contraseña.';
    } else {
        try {
            $db = new Database();
            $conn = $db->getConnection(); 

            $sql = "SELECT id, username, password_hash, rol_id, estado FROM usuarios WHERE username = :username LIMIT 1";
            $stmt = $conn->prepare($sql);
            $stmt->execute(['username' => $username]);
            $user = $stmt->fetch();

            if (!$user) {
                $error = 'Usuario o contraseña incorrectos.';
                registrarIntentoFallido();
            } elseif ($user['estado'] !== 'activo') {
                $error = 'Usuario o contraseña incorrectos.';
                registrarIntentoFallido();
            } elseif (!password_verify($password, $user['password_hash'])) {
                $error = 'Usuario o contraseña incorrectos.';
                registrarIntentoFallido();
            } else {
                // ÉXITO: Limpiamos el historial físico de fallos
                limpiarRateLimit();

                session_regenerate_id(true);

                $_SESSION['usuario_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['rol_id'] = $user['rol_id'];
                $_SESSION['last_activity'] = time();

                try {
                    $stmtAudit = $conn->prepare("INSERT INTO auditoria (usuario_id, accion, detalles) VALUES (?, 'LOGIN', ?)");
                    $stmtAudit->execute([(int)$user['id'], 'Ingreso correcto al sistema. IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'desconocida')]);
                } catch (Throwable $auditError) {
                    error_log('No se pudo auditar LOGIN: ' . $auditError->getMessage());
                }

                if ($user['rol_id'] == 4) {
                    header('Location: views/cocina.php');
                } else {
                    header('Location: views/salon.php');
                }
                exit;
            }
        } catch (PDOException $e) {
            $error = 'Error de conexión con la base de datos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - RestoPOS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #020617 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            overflow: hidden;
            position: relative;
        }

        /* Esferas de luz sutiles de fondo para dar profundidad */
        body::before {
            content: '';
            position: absolute;
            width: 350px;
            height: 350px;
            background: rgba(45, 212, 191, 0.12);
            border-radius: 50%;
            top: 15%;
            left: 20%;
            filter: blur(90px);
            z-index: 0;
        }

        body::after {
            content: '';
            position: absolute;
            width: 450px;
            height: 450px;
            background: rgba(249, 115, 22, 0.08);
            border-radius: 50%;
            bottom: 10%;
            right: 15%;
            filter: blur(110px);
            z-index: 0;
        }

        .login-container {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 430px;
            padding: 20px;
        }

        /* Tarjeta efecto Cristal Esmerilado */
        .glass-card {
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 255, 255, 0.07);
            border-radius: 24px;
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            box-shadow: 0 30px 60px -15px rgba(0, 0, 0, 0.6);
            padding: 45px 35px;
        }

        .brand-title {
            color: #ffffff;
            font-weight: 700;
            letter-spacing: -0.5px;
            font-size: 2.3rem;
            margin-bottom: 6px;
            text-shadow: 0 2px 10px rgba(0,0,0,0.4);
        }

        .brand-subtitle {
            color: #94a3b8;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 40px;
            letter-spacing: 0.3px;
        }

        .form-label {
            color: #94a3b8;
            font-size: 0.8rem;
            font-weight: 700;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .input-container-custom {
            position: relative;
            margin-bottom: 24px;
        }

        .input-container-custom i {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: #475569;
            transition: color 0.3s ease;
            font-size: 1.05rem;
        }

        .form-input {
            width: 100%;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 14px;
            padding: 14px 16px 14px 50px;
            color: #ffffff;
            font-size: 0.95rem;
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .form-input::placeholder {
            color: #475569;
        }

        .form-input:focus {
            background: rgba(255, 255, 255, 0.06);
            border-color: rgba(45, 212, 191, 0.4);
            box-shadow: 0 0 0 4px rgba(45, 212, 191, 0.08);
            outline: none;
        }

        /* Iluminación de íconos al enfocar input */
        .form-input:focus + i {
            color: #2dd4bf;
        }

        /* Botón Premium Gradiente Dual de tu diseño */
        .btn-login {
            width: 100%;
            background: linear-gradient(90deg, #4edcc4 0%, #fbb272 100%);
            border: none;
            border-radius: 14px;
            padding: 15px;
            color: #0f172a;
            font-size: 1.05rem;
            font-weight: 700;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 20px rgba(78, 220, 196, 0.2);
            margin-top: 12px;
            cursor: pointer;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 28px rgba(251, 178, 114, 0.35);
            opacity: 0.95;
        }

        .btn-login:active {
            transform: translateY(0);
        }

        /* Errores adaptados al estilo oscuro */
        .alert-danger-custom {
            background: rgba(239, 68, 68, 0.08);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: #f87171;
            border-radius: 14px;
            padding: 12px;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 25px;
        }

        .footer-text {
            position: absolute;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            color: #334155;
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-align: center;
            width: 100%;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="glass-card text-center">
            <h1 class="brand-title">RestoPOS</h1>
            <p class="brand-subtitle">Gestión Gastronómica Profesional</p>
            
            <?php if ($error): ?>
                <div class="alert alert-danger-custom">
                    <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <div class="text-start">
                    <label class="form-label">Usuario</label>
                    <div class="input-container-custom">
                        <input type="text" name="username" class="form-input" placeholder="Nombre de usuario" required autofocus autocomplete="off">
                        <i class="fas fa-user"></i>
                    </div>
                </div>
                
                <div class="text-start">
                    <label class="form-label">Contraseña</label>
                    <div class="input-container-custom">
                        <input type="password" name="password" class="form-input" placeholder="••••••••" required>
                        <i class="fas fa-lock"></i>
                    </div>
                </div>
                
                <button type="submit" class="btn-login">Log In</button>
            </form>
        </div>
    </div>

    <div class="footer-text">
        &copy; 2026 RestoPOS. All rights reserved.
    </div>
</body>
</html>
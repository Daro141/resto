<?php
// /views/admin_configuracion.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
requirePermission('admin_total', $conn);
$mensaje = '';
$tipo_mensaje = 'success';

// --- Configuración cargada desde base de datos. Instaladores removidos en versión producción. ---

// Procesar el guardado del formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $nombre = trim($_POST['nombre_local'] ?? 'RestoPOS');
    $token = trim($_POST['mp_access_token'] ?? '');
    $key = trim($_POST['mp_public_key'] ?? '');

    try {
        $stmt = $conn->prepare("UPDATE configuracion_sistema SET nombre_local = ?, mp_access_token = ?, mp_public_key = ? WHERE id = 1");
        $stmt->execute([$nombre, $token, $key]);
        
        // También podemos guardar esto en la auditoría si querés
        require_once '../includes/funciones.php';
        if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'CONFIG_SISTEMA', "Actualizó las credenciales de pago y configuración del local.");
        
        $mensaje = "¡Configuración guardada exitosamente!";
        $tipo_mensaje = 'success';
    } catch(PDOException $e) {
        $mensaje = "Error al guardar la configuración.";
        $tipo_mensaje = 'danger';
    }
}

// Cargar los datos actuales para mostrarlos en los inputs
$config = $conn->query("SELECT * FROM configuracion_sistema WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
require_once '../includes/header.php';
?>

<style>
    /* --- FONDO NEGRO PURO Y TEXTO NÍTIDO --- */
    body, html, main, .bg-light, .bg-white {
        background-color: #000000 !important; 
        color: #ffffff !important;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    }

    .panel-oscuro {
        background-color: #111111; 
        border-radius: 12px;
        border: 1px solid #2a2a2a;
        padding: 20px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.6);
    }

    /* Formularios Oscuros Premium */
    .form-control.dark-input {
        background-color: #000000 !important;
        color: #ffffff !important;
        border: 2px solid #333333 !important;
        font-size: 1.2rem;
        font-weight: 900;
        padding: 15px;
        border-radius: 8px;
        letter-spacing: 1px;
        transition: all 0.3s ease;
    }
    .form-control.dark-input:focus {
        border-color: #0d6efd !important;
        box-shadow: 0 0 15px rgba(13, 110, 253, 0.4);
        outline: none;
    }
    .form-control.dark-input::placeholder { color: #444444; }

    .dark-label {
        color: #aaaaaa;
        font-weight: 900;
        text-transform: uppercase;
        font-size: 0.9rem;
        letter-spacing: 1px;
        margin-bottom: 10px;
    }

    /* Colores Flúor */
    .text-fluor-cyan { color: #00ffff !important; text-shadow: 0 0 10px rgba(0, 255, 255, 0.3); }
    .text-fluor-green { color: #00ff66 !important; text-shadow: 0 0 10px rgba(0, 255, 102, 0.3); }
    .text-fluor-warning { color: #ffcc00 !important; }

    .btn-accion-gigante { 
        font-weight: 900; 
        font-size: 1.2rem; 
        padding: 15px; 
        text-transform: uppercase; 
        border-radius: 8px; 
        letter-spacing: 1.5px; 
    }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro py-3 px-4 border-secondary flex-wrap gap-3">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-cogs text-info me-3"></i> CONFIGURACIÓN GENERAL</h2>
        <a href="salon.php" class="btn btn-outline-secondary text-white fw-bold fs-6 px-4 py-2 border-2">
            ⬅ VOLVER AL INICIO
        </a>
    </div>

    <?php if($mensaje): ?>
        <?php 
            $alerta_bg = ($tipo_mensaje == 'success') ? 'border-success text-fluor-green' : 'border-danger text-danger';
            $alerta_icon = ($tipo_mensaje == 'success') ? 'fa-check-circle' : 'fa-exclamation-triangle';
        ?>
        <div class="alert bg-black border <?php echo $alerta_bg; ?> fw-bold p-3 rounded mb-4 text-center fs-5 shadow-sm">
            <i class="fas <?php echo htmlspecialchars($alerta_icon, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> me-2"></i> <?php echo htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
            <button type="button" class="btn-close btn-close-white float-end" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-lg-8 col-xl-7">
            <form action="admin_configuracion.php" method="POST" class="panel-oscuro p-0 overflow-hidden border-primary" style="box-shadow: 0 0 20px rgba(13, 110, 253, 0.1);">
                <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                
                <div class="bg-primary text-white fw-bold p-3 text-center fs-5 text-uppercase" style="letter-spacing: 2px;">
                    <i class="fas fa-shield-alt me-2"></i> Credenciales e Integración
                </div>
                
                <div class="p-4 p-md-5 bg-black">
                    <h5 class="fw-bold text-info mb-3 text-uppercase border-bottom border-secondary pb-2"><i class="fas fa-store me-2"></i> Datos del Local</h5>
                    <div class="mb-5">
                        <label class="form-label dark-label">Nombre del Restaurante (Aparecerá en los Tickets)</label>
                        <input type="text" name="nombre_local" class="form-control dark-input text-white text-center fs-4" value="<?php echo htmlspecialchars($config['nombre_local'] ?? ''); ?>" required>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-3 border-bottom border-secondary pb-2 mt-5">
                        <h5 class="fw-bold text-primary m-0 text-uppercase"><i class="fas fa-hand-holding-usd me-2"></i> Mercado Pago API</h5>
                        <span class="badge bg-success text-dark fw-bold px-3 py-1 shadow-sm">INTEGRACIÓN</span>
                    </div>
                    
                    <div class="alert bg-dark border border-info text-info fw-bold p-3 mb-4 rounded shadow-sm" style="font-size: 0.95rem;">
                        <i class="fas fa-info-circle me-2 fs-5 float-start mt-1"></i> 
                        Pegá aquí tus credenciales de producción para generar códigos QR dinámicos en la pantalla de cobro. Si dejás estos campos vacíos, el sistema funcionará en modo "Cobro Manual" tradicional.
                    </div>

                    <div class="mb-4">
                        <label class="form-label dark-label">Access Token (Producción)</label>
                        <input type="password" name="mp_access_token" class="form-control dark-input text-fluor-warning" value="<?php echo htmlspecialchars($config['mp_access_token'] ?? ''); ?>" placeholder="APP_USR-xxxxxxxxxxxx...">
                    </div>
                    
                    <div class="mb-5">
                        <label class="form-label dark-label">Public Key (Opcional)</label>
                        <input type="text" name="mp_public_key" class="form-control dark-input text-fluor-warning" value="<?php echo htmlspecialchars($config['mp_public_key'] ?? ''); ?>" placeholder="APP_USR-xxxxxxxxxxxx...">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 btn-accion-gigante shadow">
                        <i class="fas fa-save me-2"></i> GUARDAR CONFIGURACIÓN
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // 1. Bloquear el clic derecho
  document.addEventListener('contextmenu', function(e) {
    e.preventDefault();
  });

  // 2. Bloquear atajos de teclado de las herramientas de desarrollador
  document.addEventListener('keydown', function(e) {
    
    // Bloquear F12
    if (e.key === 'F12') {
      e.preventDefault();
      return false;
    }

    // Bloquear Ctrl + Shift + I (Inspeccionar)
    // Bloquear Ctrl + Shift + J (Consola)
    // Bloquear Ctrl + Shift + C (Selector de elementos)
    if (e.ctrlKey && e.shiftKey && (e.key === 'I' || e.key === 'J' || e.key === 'C' || e.key === 'i' || e.key === 'j' || e.key === 'c')) {
      e.preventDefault();
      return false;
    }

    // Bloquear Ctrl + U (Ver código fuente de la página)
    if (e.ctrlKey && (e.key === 'U' || e.key === 'u')) {
      e.preventDefault();
      return false;
    }
  });
</script>
</body>
</html>
<?php
// /views/admin_mesas.php
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Solo Administradores gestionan mesas.
requirePermission('admin_total', $conn);

require_once '../includes/header.php';

// Generar CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    $mesas = $conn->query("SELECT * FROM mesas WHERE estado != 'inactiva' ORDER BY numero ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { error_log($e->getMessage()); }
?>

<style>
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

    .form-control.dark-input {
        background-color: #000000 !important;
        color: #00ffff !important;
        border: 2px solid #333333 !important;
        font-size: 1.5rem;
        font-weight: 900;
        padding: 15px;
        border-radius: 8px;
        text-align: center;
        letter-spacing: 1px;
    }
    .form-control.dark-input:focus {
        border-color: #0d6efd !important;
        box-shadow: 0 0 15px rgba(13, 110, 253, 0.4);
    }
    .dark-label {
        color: #aaaaaa;
        font-weight: 900;
        text-transform: uppercase;
        font-size: 0.9rem;
        letter-spacing: 1px;
        margin-bottom: 10px;
    }

    .table-dark-custom { width: 100%; color: #ffffff; border-collapse: collapse; }
    .table-dark-custom thead th { 
        background-color: #1a1a1a !important; 
        color: #00ffff !important; 
        border-bottom: 2px solid #333333 !important; 
        font-size: 0.95rem; 
        font-weight: 900; 
        text-transform: uppercase; 
        padding: 18px 15px; 
        position: sticky; 
        top: 0; 
        z-index: 10; 
        letter-spacing: 1px;
    }
    .table-dark-custom tbody tr.fila-mesa { transition: background-color 0.2s ease; }
    .table-dark-custom tbody tr.fila-mesa:nth-of-type(odd) td { background-color: #0a0a0a !important; }
    .table-dark-custom tbody tr.fila-mesa:nth-of-type(even) td { background-color: #111111 !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #222222 !important; vertical-align: middle; padding: 15px; }
    .table-dark-custom tbody tr.fila-mesa:hover td { background-color: #1f1f1f !important; }

    .btn-action-solid {
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-radius: 6px;
        padding: 10px 20px;
        font-size: 0.95rem;
        border: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
    }
    .btn-action-solid:hover { filter: brightness(1.2); transform: translateY(-1px); }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro py-3 px-4 border-secondary flex-wrap gap-3">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-th text-primary me-3"></i> GESTIÓN DE MESAS Y SALÓN</h2>
        <a href="salon.php" class="btn btn-outline-secondary text-white fw-bold fs-6 px-4 py-2 border-2">
            ⬅ VOLVER AL INICIO
        </a>
    </div>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert bg-black border border-success text-success-fluor fw-bold p-3 rounded mb-4 text-center fs-5 shadow-sm" style="color: #00ff66;">
            <i class="fas fa-check-circle me-2"></i> MESA AGREGADA AL SALÓN CON ÉXITO.
            <button type="button" class="btn-close btn-close-white float-end" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if(isset($_GET['error'])): ?>
        <div class="alert bg-black border border-danger text-danger fw-bold p-4 rounded mb-4 text-center fs-5 shadow-sm">
            <i class="fas fa-exclamation-triangle fs-3 d-block mb-2"></i>
            <?php 
                if($_GET['error'] == 'duplicada') echo "ESA MESA YA EXISTE EN EL SALÓN.";
                elseif($_GET['error'] == 'datos_invalidos') echo "DATOS INVÁLIDOS. Verificá que la mesa y la capacidad tengan números.";
                else echo "ERROR AL PROCESAR LA OPERACIÓN EN LA BASE DE DATOS.";
            ?>
            <button type="button" class="btn-close btn-close-white float-end" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="panel-oscuro p-0 overflow-hidden border-primary" style="box-shadow: 0 0 20px rgba(13, 110, 253, 0.1);">
                <div class="bg-primary text-white fw-bold p-3 text-center fs-5 text-uppercase">
                    <i class="fas fa-plus-circle me-2"></i> CREAR NUEVA MESA
                </div>
                <div class="p-4 bg-black">
                    <form action="guardar_mesa.php" method="POST">
                        
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        
                        <div class="mb-4 text-center">
                            <label class="form-label dark-label">NÚMERO DE MESA</label>
                            <input type="number" name="numero" class="form-control dark-input text-info" required autofocus placeholder="Ej: 1" min="1">
                        </div>
                        <div class="mb-4 text-center">
                            <label class="form-label dark-label">CAPACIDAD (PERSONAS)</label>
                            <input type="number" name="capacidad" class="form-control dark-input" required placeholder="Ej: 4" min="1">
                        </div>
                        <button type="submit" class="btn btn-primary btn-action-solid w-100 shadow" style="font-size: 1.2rem; padding: 15px;">
                            AGREGAR AL SALÓN
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="panel-oscuro p-0 overflow-hidden h-100">
                <div class="p-3 bg-black border-bottom border-secondary d-flex justify-content-between align-items-center">
                    <h5 class="m-0 fw-bold text-white"><i class="fas fa-list text-info me-2"></i> MESAS REGISTRADAS</h5>
                    <span class="badge bg-secondary fs-6"><?php echo count($mesas); ?> Mesas</span>
                </div>
                <div style="max-height: 600px; overflow-y: auto; scrollbar-width: thin;">
                    <table class="table-dark-custom">
                        <thead>
                            <tr>
                                <th class="ps-4">MESA N°</th>
                                <th class="text-center">CAPACIDAD</th>
                                <th class="text-center">ESTADO ACTUAL</th>
                                <th class="text-end pe-4">ACCIÓN</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($mesas)): ?>
                                <tr><td colspan="4" class="text-center py-5 text-secondary fw-bold fs-5">NO HAY MESAS CARGADAS EN EL SALÓN.</td></tr>
                            <?php endif; ?>

                            <?php foreach($mesas as $m): 
                                $badge_class = 'bg-secondary';
                                $icono_estado = 'fa-info-circle';
                                
                                if ($m['estado'] == 'libre') {
                                    $badge_class = 'bg-success text-dark border border-light';
                                    $icono_estado = 'fa-check-circle';
                                } elseif ($m['estado'] == 'ocupada') {
                                    $badge_class = 'bg-danger text-white';
                                    $icono_estado = 'fa-users';
                                } elseif ($m['estado'] == 'cerrando') {
                                    $badge_class = 'bg-warning text-dark border border-warning';
                                    $icono_estado = 'fa-clock';
                                }
                            ?>
                            <tr class="fila-mesa">
                                <td class="ps-4 fw-bold fs-3" style="color: #00ffff;">#<?php echo $m['numero']; ?></td>
                                <td class="text-center"><span class="fw-bold text-white fs-5"><i class="fas fa-user-friends text-secondary me-2"></i> <?php echo $m['capacidad']; ?> pax</span></td>
                                <td class="text-center">
                                    <span class="badge <?php echo $badge_class; ?> px-3 py-2 fw-bold text-uppercase rounded-pill shadow-sm">
                                        <i class="fas <?php echo $icono_estado; ?> me-1"></i> <?php echo htmlspecialchars($m['estado']); ?>
                                    </span>
                                </td>
                                <td class="text-end pe-4">
                                    <form action="eliminar_mesa.php" method="POST" class="m-0" onsubmit="return confirm('¿ELIMINAR DEFINITIVAMENTE?');">
                                        <input type="hidden" name="mesa_id" value="<?php echo $m['id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                        <button type="submit" class="btn btn-danger text-white btn-action-solid"><i class="fas fa-trash-alt me-2"></i> BORRAR</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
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
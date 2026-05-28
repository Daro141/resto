<?php
// /views/admin_usuarios.php

// --- FIX SEGURIDAD: Inyectamos auth y conectamos a la BD primero ---
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Solo el Administrador accede a Usuarios
requirePermission('admin_total', $conn);
// -------------------------------------------------------------------

require_once '../includes/header.php';

// Generar CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    $stmt = $conn->query("
        SELECT u.id, u.username, u.estado, u.rol_id, r.nombre as rol 
        FROM usuarios u 
        JOIN roles r ON u.rol_id = r.id 
        ORDER BY r.nombre, u.username
    ");
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $roles = $conn->query("SELECT * FROM roles ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { error_log($e->getMessage()); }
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

    /* Tabla Táctica Premium */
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
    .table-dark-custom tbody tr.fila-usuario { transition: background-color 0.2s ease; }
    .table-dark-custom tbody tr.fila-usuario:nth-of-type(odd) td { background-color: #0a0a0a !important; }
    .table-dark-custom tbody tr.fila-usuario:nth-of-type(even) td { background-color: #111111 !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #222222 !important; vertical-align: middle; padding: 15px; }
    .table-dark-custom tbody tr.fila-usuario:hover td { background-color: #1f1f1f !important; }

    /* Modales Oscuros Premium */
    .modal-content.dark { background-color: #151515 !important; color: #ffffff !important; border: 1px solid #444 !important; border-radius: 12px; }
    .modal-content.dark .modal-header { border-bottom: 1px solid #333333 !important; background-color: #111111 !important; border-radius: 12px 12px 0 0; }
    .modal-content.dark .modal-footer { border-top: 1px solid #333333 !important; background-color: #111111 !important; border-radius: 0 0 12px 12px; }
    
    .form-control.dark-input, .form-select.dark-input {
        background-color: #000000 !important;
        color: #ffffff !important;
        border: 2px solid #333333 !important;
        font-size: 1.1rem;
        font-weight: 900;
        padding: 12px;
        border-radius: 8px;
    }
    .form-control.dark-input:focus, .form-select.dark-input:focus {
        border-color: #0d6efd !important;
        box-shadow: 0 0 15px rgba(13, 110, 253, 0.3);
    }
    
    .form-control.dark-input:read-only {
        background-color: #1a1a1a !important;
        color: #888888 !important;
        cursor: not-allowed;
    }

    .dark-label {
        color: #aaaaaa;
        font-weight: 900;
        text-transform: uppercase;
        font-size: 0.85rem;
        letter-spacing: 1px;
        margin-bottom: 8px;
    }

    /* Botones de acción macizos */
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
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-users-cog text-info me-3"></i> PERSONAL Y ACCESOS</h2>
        
        <div class="d-flex flex-wrap gap-3 align-items-center">
            <button class="btn btn-success fw-bold fs-6 px-4 py-2 shadow-sm border-0 d-flex align-items-center" data-bs-toggle="modal" data-bs-target="#modalUsuario" style="background-color: #00cc66; color: #000;">
                <i class="fas fa-user-plus me-2 fs-5"></i> NUEVO USUARIO
            </button>
            <a href="salon.php" class="btn btn-outline-secondary text-white fw-bold fs-6 px-4 py-2 border-2">
                ⬅ VOLVER AL INICIO
            </a>
        </div>
    </div>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert bg-black border border-success text-success-fluor fw-bold p-3 rounded mb-4 text-center fs-5 shadow-sm" style="color: #00ff66;">
            <i class="fas fa-check-circle me-2"></i> OPERACIÓN REALIZADA CON ÉXITO.
            <button type="button" class="btn-close btn-close-white float-end" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="panel-oscuro p-0 overflow-hidden h-100">
        <div style="max-height: 650px; overflow-y: auto; scrollbar-width: thin;">
            <table class="table-dark-custom">
                <thead>
                    <tr>
                        <th class="ps-4">USUARIO / PIN</th>
                        <th>ROL ASIGNADO</th>
                        <th class="text-center">ESTADO</th>
                        <th class="text-center pe-4" style="width: 200px;">ACCIONES</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($usuarios)): ?>
                        <tr><td colspan="4" class="text-center py-5 text-secondary fw-bold fs-5">NO HAY USUARIOS CARGADOS.</td></tr>
                    <?php endif; ?>

                    <?php foreach($usuarios as $u): ?>
                    <tr class="fila-usuario">
                        <td class="ps-4 fw-bold text-white fs-4">
                            <i class="fas fa-user-circle text-secondary me-2"></i> <?php echo htmlspecialchars($u['username']); ?>
                        </td>
                        
                        <td>
                            <span class="badge bg-info text-dark fw-bold px-3 py-2 text-uppercase rounded-3 shadow-sm border border-info" style="font-size: 0.85rem;">
                                <?php echo htmlspecialchars($u['rol']); ?>
                            </span>
                        </td>
                        
                        <td class="text-center">
                            <?php if($u['estado'] == 'activo'): ?>
                                <span class="badge bg-success text-dark fw-bold px-3 py-2 rounded-pill shadow-sm"><i class="fas fa-check-circle me-1"></i> ACTIVO</span>
                            <?php else: ?>
                                <span class="badge bg-danger text-white fw-bold px-3 py-2 rounded-pill shadow-sm"><i class="fas fa-ban me-1"></i> SUSPENDIDO</span>
                            <?php endif; ?>
                        </td>
                        
                        <td class="text-center pe-4">
                            <button class="btn btn-warning text-dark btn-action-solid w-100" 
                                onclick='abrirEdicionUsuario(<?php echo (int)$u["id"]; ?>, <?php echo js($u["username"]); ?>, <?php echo (int)$u["rol_id"]; ?>, <?php echo js($u["estado"]); ?>)'>
                                <i class="fas fa-user-edit me-2"></i> GESTIONAR
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalUsuario" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="guardar_usuario.php" method="POST" class="modal-content dark shadow-lg border-success">
            <div class="modal-header border-0 py-3 bg-success bg-opacity-10">
                <h5 class="modal-title fw-bold m-0" style="color: #00ff66;"><i class="fas fa-user-plus me-2"></i> CREAR NUEVA CUENTA</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 bg-black">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div class="mb-4">
                    <label class="form-label dark-label text-info">USUARIO / NOMBRE (Para Loguearse)</label>
                    <input type="text" name="username" class="form-control dark-input" placeholder="Ej: JuanCajero" required autocomplete="off">
                </div>
                
                <div class="mb-4">
                    <label class="form-label dark-label" style="color: #00ff66;">CONTRASEÑA / PIN</label>
                    <input type="password" name="password" class="form-control dark-input border-success" placeholder="****" required>
                </div>
                
                <div class="mb-3">
                    <label class="form-label dark-label">ROL Y PERMISOS EN EL SISTEMA</label>
                    <select name="rol_id" class="form-select dark-input" required>
                        <option value="" selected disabled>Seleccionar rol...</option>
                        <?php foreach($roles as $r): ?>
                            <option value="<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['nombre']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-0 bg-success bg-opacity-10">
                <button type="button" class="btn btn-secondary fw-bold fs-6 px-4 py-2" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-success fw-bold fs-6 px-4 py-2 text-dark shadow" style="background-color: #00cc66;">✔ GUARDAR USUARIO</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEditarUsuario" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="actualizar_usuario.php" method="POST" class="modal-content dark shadow-lg border-warning">
            <div class="modal-header border-0 py-3 bg-warning bg-opacity-10">
                <h5 class="modal-title fw-bold text-warning m-0"><i class="fas fa-user-cog me-2"></i> GESTIONAR PERSONAL</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 bg-black">
                <input type="hidden" name="usuario_id" id="edit_user_id">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div class="mb-4">
                    <label class="form-label dark-label">USUARIO DE SISTEMA</label>
                    <input type="text" id="edit_username" class="form-control dark-input" readonly>
                </div>
                
                <div class="mb-4">
                    <label class="form-label dark-label" style="color: #ff3333;">NUEVA CONTRASEÑA <small>(Dejar vacío si no querés cambiarla)</small></label>
                    <input type="password" name="nueva_password" class="form-control dark-input" style="border-color: #ff3333 !important;" placeholder="****">
                </div>
                
                <div class="row g-3 mb-2">
                    <div class="col-md-6">
                        <label class="form-label dark-label text-info">MODIFICAR ROL</label>
                        <select name="rol_id" id="edit_rol_id" class="form-select dark-input border-info" required>
                            <?php foreach($roles as $r): ?>
                                <option value="<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label dark-label">ESTADO DE CUENTA</label>
                        <select name="estado" id="edit_estado" class="form-select dark-input" required>
                            <option value="activo">🟢 Activo (Puede entrar)</option>
                            <option value="inactivo">🔴 Suspendido (Bloqueado)</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 bg-warning bg-opacity-10">
                <button type="button" class="btn btn-secondary fw-bold fs-6 px-4 py-2" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-warning fw-bold fs-6 px-4 py-2 text-dark shadow">✔ GUARDAR CAMBIOS</button>
            </div>
        </form>
    </div>
</div>

<script>
function abrirEdicionUsuario(id, username, rol, estado) {
    document.getElementById('edit_user_id').value = id;
    document.getElementById('edit_username').value = username;
    document.getElementById('edit_rol_id').value = rol;
    document.getElementById('edit_estado').value = estado;
    
    new bootstrap.Modal(document.getElementById('modalEditarUsuario')).show();
}
</script>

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
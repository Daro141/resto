<?php
// /views/admin_categorias.php
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database(); 
$conn = $db->getConnection();
requirePermission('admin_total', $conn);
$error = '';

// 2. PROCESAMOS FORMULARIOS ANTES DE CUALQUIER HTML
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    if (!empty($_POST['nueva_categoria'])) {
        $nom = limpiarDato($_POST['nueva_categoria']);
        try {
            $stmt = $conn->prepare("INSERT INTO categorias (nombre) VALUES (?)");
            $stmt->execute([$nom]);
            if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'ALTA_CATEGORIA', "Creó la categoría de menú: $nom");
            header("Location: admin_categorias.php?msg=added"); 
            exit; 
        } catch(Exception $e) { 
            $error = "Esa categoría ya existe en el sistema."; 
        }
    } elseif (!empty($_POST['eliminar_id'])) {
        $id = intval($_POST['eliminar_id']);
        try {
            $stmt = $conn->prepare("DELETE FROM categorias WHERE id = ?");
            $stmt->execute([$id]);
            if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'BAJA_CATEGORIA', "Eliminó una categoría del menú (ID: $id).");
            header("Location: admin_categorias.php?msg=deleted"); 
            exit;
        } catch(Exception $e) { 
            $error = "No se puede eliminar la categoría."; 
        }
    }
}

// 3. RECIÉN AHORA CARGAMOS EL HEADER VISUAL
require_once '../includes/header.php';

$categorias = $conn->query("SELECT * FROM categorias ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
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
        border-radius: 10px;
        border: 1px solid #2a2a2a;
        padding: 20px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.5);
    }

    /* Formularios Oscuros */
    .form-control.dark-input {
        background-color: #000000 !important;
        color: #00ffff !important;
        border: 2px solid #333333 !important;
        font-size: 1.3rem;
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
        color: #888888;
        font-weight: 900;
        text-transform: uppercase;
        font-size: 0.95rem;
        letter-spacing: 1px;
    }

    /* Tabla Táctica */
    .table-dark-custom { width: 100%; color: #ffffff; border-collapse: collapse; }
    .table-dark-custom thead th { 
        background-color: #1a1a1a !important; 
        color: #00ffff !important; 
        border-bottom: 2px solid #333333 !important; 
        font-size: 1rem; 
        font-weight: 900; 
        text-transform: uppercase; 
        padding: 15px 20px; 
        position: sticky; 
        top: 0; 
        z-index: 10; 
    }
    .table-dark-custom tbody tr:nth-of-type(odd) td { background-color: #0a0a0a !important; }
    .table-dark-custom tbody tr:nth-of-type(even) td { background-color: #111111 !important; }
    .table-dark-custom tbody td { 
        border-bottom: 1px solid #222222 !important; 
        vertical-align: middle; 
        padding: 15px 20px; 
    }
    .table-dark-custom tbody tr:hover td { background-color: #1a1a1a !important; }

    /* Botones Gigantes */
    .btn-accion { 
        font-weight: 900; 
        font-size: 1.1rem; 
        padding: 15px; 
        text-transform: uppercase; 
        border-radius: 8px; 
        letter-spacing: 1px;
    }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro py-3 px-4 border-secondary">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-tags text-primary me-3"></i> GESTIÓN DE CATEGORÍAS</h2>
        <div>
            <a href="admin_productos.php" class="btn btn-outline-info fw-bold px-4 border-2 me-2"><i class="fas fa-box-open me-2"></i> IR A PRODUCTOS</a>
            <a href="salon.php" class="btn btn-outline-secondary text-white fw-bold px-4 border-2">⬅ VOLVER AL INICIO</a>
        </div>
    </div>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert bg-black border border-success text-success fw-bold p-3 rounded mb-4 shadow-sm text-center fs-5">
            <i class="fas fa-check-circle me-2"></i> 
            <?php 
                if($_GET['msg'] == 'added') echo "CATEGORÍA CREADA CON ÉXITO.";
                if($_GET['msg'] == 'deleted') echo "CATEGORÍA ELIMINADA CORRECTAMENTE.";
            ?>
            <button type="button" class="btn-close btn-close-white float-end" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if($error): ?>
        <div class="alert bg-black border border-danger text-danger fw-bold p-3 rounded mb-4 shadow-sm text-center fs-5">
            <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $error; ?>
            <button type="button" class="btn-close btn-close-white float-end" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="panel-oscuro p-0 overflow-hidden border-primary" style="box-shadow: 0 0 20px rgba(13, 110, 253, 0.1);">
                <div class="bg-primary text-white fw-bold p-3 text-center fs-5 text-uppercase">
                    <i class="fas fa-plus-circle me-2"></i> NUEVA PESTAÑA DE MENÚ
                </div>
                <div class="p-4 bg-black">
                    <form action="admin_categorias.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                        <div class="mb-4 text-center">
                            <label class="form-label dark-label mb-3">NOMBRE DE LA CATEGORÍA</label>
                            <input type="text" name="nueva_categoria" class="form-control dark-input" placeholder="Ej: Vinos Tintos" required autofocus autocomplete="off">
                            <small class="text-secondary mt-3 d-block fw-bold">Esta categoría aparecerá como una pestaña en la pantalla del Salón y Delivery.</small>
                        </div>
                        <button type="submit" class="btn btn-primary btn-accion w-100 shadow">CREAR CATEGORÍA</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="panel-oscuro p-0 overflow-hidden h-100">
                <div class="p-3 bg-black border-bottom border-secondary d-flex justify-content-between align-items-center">
                    <h5 class="m-0 fw-bold text-white"><i class="fas fa-list text-info me-2"></i> CATEGORÍAS ACTIVAS</h5>
                    <span class="badge bg-secondary fs-6"><?php echo count($categorias); ?> Registros</span>
                </div>
                <div style="max-height: 600px; overflow-y: auto; scrollbar-width: thin;">
                    <table class="table-dark-custom">
                        <thead>
                            <tr>
                                <th>NOMBRE DE LA PESTAÑA</th>
                                <th class="text-center">ESTADO</th>
                                <th class="text-end">ACCIÓN</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($categorias)): ?>
                                <tr><td colspan="3" class="text-center py-5 text-secondary fw-bold fs-5">NO HAY CATEGORÍAS CARGADAS.</td></tr>
                            <?php endif; ?>

                            <?php foreach($categorias as $c): ?>
                            <tr>
                                <td class="fw-bold text-info fs-4">
                                    <i class="fas fa-folder me-2 text-secondary fs-5"></i> <?php echo htmlspecialchars($c['nombre']); ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-success text-dark fw-bold px-3 py-2 border border-light">Activa</span>
                                </td>
                                <td class="text-end">
                                    <form action="admin_categorias.php" method="POST" class="m-0" onsubmit="return confirm('¿Seguro que querés eliminar esta categoría?\n\nLos productos que estén adentro NO se van a borrar, pero quedarán \'Sin Categoría\'.');">
                                        <input type="hidden" name="eliminar_id" value="<?php echo $c['id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                                        <button type="submit" class="btn btn-outline-danger fw-bold text-uppercase px-4 py-2">
                                            <i class="fas fa-trash-alt me-1"></i> Eliminar
                                        </button>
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
<?php
// /views/auditoria.php
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();
requirePermission('admin_total', $conn);
$mensaje = '';

// --- Auditoría cargada desde base de datos. Instaladores removidos en versión producción. ---

// PROCESAR EL BORRADO TOTAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_sistema'])) {
    
    validarCSRF();

    if (trim(strtolower($_POST['palabra_seguridad'])) === 'borrar') {
        try {
            $conn->beginTransaction();
            $conn->exec("DELETE FROM detalle_pedidos");
            $conn->exec("DELETE FROM pedidos");
            $conn->exec("DELETE FROM gastos");
            $conn->exec("ALTER TABLE detalle_pedidos AUTO_INCREMENT = 1");
            $conn->exec("ALTER TABLE pedidos AUTO_INCREMENT = 1");
            $conn->exec("ALTER TABLE gastos AUTO_INCREMENT = 1");
            $conn->exec("UPDATE mesas SET estado = 'libre'");
            
            $stmtLog = $conn->prepare("INSERT INTO auditoria (usuario_id, accion, detalles) VALUES (?, 'RESET_GENERAL', 'Borrado total de pedidos, caja y mesas.')");
            $stmtLog->execute([$_SESSION['usuario_id']]);
            $conn->commit();
            $mensaje = "¡Sistema reseteado con éxito!";
        } catch(PDOException $e) {
            if ($conn->inTransaction()) { $conn->rollBack(); }
            error_log('Error reset auditoria: ' . $e->getMessage());
            $mensaje = "Error al intentar resetear. Revise el log del servidor.";
        }
    } else {
        $mensaje = "Palabra de seguridad incorrecta.";
    }
}

// TRAER REGISTROS
$logs_generales = [];
$logs_personal = [];
try {
    // Todos los logs
    $logs_generales = $conn->query("SELECT a.*, u.username FROM auditoria a LEFT JOIN usuarios u ON a.usuario_id = u.id ORDER BY a.fecha DESC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC);
    // Logs específicos de Asistencia (Aperturas, Cierres, Login)
    $logs_personal = $conn->query("SELECT a.*, u.username FROM auditoria a LEFT JOIN usuarios u ON a.usuario_id = u.id WHERE a.accion IN ('LOGIN', 'LOGOUT', 'APERTURA_CAJA', 'CIERRE_CAJA') ORDER BY a.fecha DESC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

require_once '../includes/header.php';
?>

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom pb-3">
        <h2 class="fw-bold text-dark m-0">🛡️ Auditoría y Personal</h2>
    </div>

    <?php if($mensaje): ?>
        <div class="alert <?php echo (strpos($mensaje, 'éxito') !== false) ? 'alert-success' : 'alert-danger'; ?> alert-dismissible shadow-sm fw-bold">
            <?php echo htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- TABS DE NAVEGACIÓN -->
    <ul class="nav nav-tabs fw-bold mb-4" id="auditoriaTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active text-dark" data-bs-toggle="tab" data-bs-target="#personal">👥 Asistencia de Personal</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link text-dark" data-bs-toggle="tab" data-bs-target="#sistema">⚙️ Sistema y Peligro</button>
        </li>
    </ul>

    <div class="tab-content" id="auditoriaTabsContent">
        
        <!-- PESTAÑA 1: ASISTENCIA Y PERSONAL -->
        <div class="tab-pane fade show active" id="personal">
            <div class="card shadow-sm border-0 rounded-4">
                <div class="card-header bg-info text-dark p-3 rounded-top-4 fw-bold">
                    Registro de Conexiones y Turnos
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
                        <table class="table table-hover align-middle m-0">
                            <thead class="table-light position-sticky top-0">
                                <tr>
                                    <th class="ps-4">Fecha y Hora</th>
                                    <th>Usuario</th>
                                    <th>Tipo de Marca</th>
                                    <th>Detalles</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($logs_personal as $lp): 
                                    $badge = 'bg-secondary';
                                    if($lp['accion'] == 'LOGIN') $badge = 'bg-success';
                                    if($lp['accion'] == 'APERTURA_CAJA') $badge = 'bg-primary';
                                    if($lp['accion'] == 'CIERRE_CAJA') $badge = 'bg-danger';
                                ?>
                                <tr>
                                    <td class="ps-4 fw-bold text-muted small">
                                        <?php echo date('d/m/Y', strtotime($lp['fecha'])); ?> - <span class="text-dark"><?php echo date('H:i', strtotime($lp['fecha'])); ?> hs</span>
                                    </td>
                                    <td class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($lp['username'] ?? 'Desc'); ?></td>
                                    <td><span class="badge <?php echo $badge; ?> shadow-sm"><?php echo htmlspecialchars($lp['accion']); ?></span></td>
                                    <td class="small text-muted"><?php echo htmlspecialchars($lp['detalles']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- PESTAÑA 2: SISTEMA Y RESET -->
        <div class="tab-pane fade" id="sistema">
            <div class="row g-4">
                <!-- ZONA DE PELIGRO -->
                <div class="col-lg-4">
                    <div class="card border-danger shadow-sm rounded-4 h-100">
                        <div class="card-header bg-danger text-white p-3 rounded-top-4 text-center">
                            <h5 class="mb-0 fw-bold">⚠️ ZONA DE PELIGRO</h5>
                        </div>
                        <div class="card-body p-4 d-flex flex-column">
                            <h6 class="fw-bold text-dark text-center mb-3">Resetear Sistema</h6>
                            <p class="text-muted small text-center mb-4">
                                Borrará <strong>TODOS</strong> los pedidos y la caja chica. <br>
                                <em>Los platos, usuarios y configuración <strong>NO</strong> se borrarán.</em>
                            </p>
                            <form action="auditoria.php" method="POST" class="bg-light p-3 rounded-4 border mt-auto">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <div class="mb-3">
                                    <label class="form-label fw-bold text-danger small">Escriba "borrar" para confirmar:</label>
                                    <input type="text" name="palabra_seguridad" class="form-control text-center fw-bold border-danger" required placeholder="...">
                                </div>
                                <button type="submit" name="reset_sistema" class="btn btn-danger w-100 fw-bold shadow-sm" onclick="return confirm('¿ESTÁS ABSOLUTAMENTE SEGURO?');">🗑️ BORRAR DATOS</button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- TODOS LOS LOGS TÉCNICOS -->
                <div class="col-lg-8">
                    <div class="card shadow-sm border-0 rounded-4 h-100">
                        <div class="card-header bg-dark text-white p-3 rounded-top-4 d-flex justify-content-between">
                            <h5 class="mb-0 fw-bold">📋 Logs Técnicos (Todo)</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive" style="max-height: 60vh; overflow-y: auto;">
                                <table class="table table-hover align-middle m-0 small">
                                    <thead class="table-light position-sticky top-0">
                                        <tr>
                                            <th class="ps-3">Hora</th>
                                            <th>Usuario</th>
                                            <th>Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($logs_generales as $log): ?>
                                            <tr>
                                                <td class="ps-3 text-muted"><?php echo date('d/m H:i', strtotime($log['fecha'])); ?></td>
                                                <td class="fw-bold"><?php echo htmlspecialchars($log['username'] ?? 'Sis'); ?></td>
                                                <td>
                                                    <span class="fw-bold d-block text-dark"><?php echo htmlspecialchars($log['accion']); ?></span>
                                                    <span class="text-muted" style="font-size: 0.75rem;"><?php echo htmlspecialchars($log['detalles']); ?></span>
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
<?php
// /views/reservas.php

// 🛡️ 1. SEGURIDAD Y CONEXIÓN (Carga Prioritaria)
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN ACL: Mozo, Cajero o Admin pueden gestionar la agenda
requirePermission('salon_operativo', $conn);
require_once '../includes/funciones.php'; 

// 🛡️ 2. PROCESAMIENTO DE ACCIONES (Antes de cualquier salida HTML)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    
    // FIX SEGURIDAD: Validamos el token para evitar acciones malintencionadas
    validarCSRF(); 

    if ($_POST['accion'] == 'cambiar_estado') {
        $reserva_id = intval($_POST['reserva_id']);
        $nuevo_estado = strtolower((string)($_POST['estado'] ?? ''));
        $estados_validos = ['pendiente', 'confirmada', 'cumplida', 'cancelada'];
        if ($reserva_id <= 0 || !in_array($nuevo_estado, $estados_validos, true)) {
            header('Location: reservas.php?error=datos_invalidos');
            exit;
        }
        
        $conn->prepare("UPDATE reservas SET estado = ? WHERE id = ?")->execute([$nuevo_estado, $reserva_id]);
        
        registrarEvento($conn, $_SESSION['usuario_id'], 'CAMBIO_ESTADO_RESERVA', "Reserva #$reserva_id pasó a estado: $nuevo_estado");
        header("Location: reservas.php?actualizado=1");
        exit;
    }

    if ($_POST['accion'] == 'eliminar_reserva') {
        $reserva_id = intval($_POST['reserva_id']);
        
        $stmtCheck = $conn->prepare("SELECT cliente_nombre FROM reservas WHERE id = ?");
        $stmtCheck->execute([$reserva_id]);
        $nombre_cliente = $stmtCheck->fetchColumn();

        $conn->prepare("UPDATE reservas SET estado = 'cancelada' WHERE id = ?")->execute([$reserva_id]);
        
        registrarEvento($conn, $_SESSION['usuario_id'], 'ELIMINAR_RESERVA', "Canceló la reserva de: " . ($nombre_cliente ?? "ID $reserva_id"));
        header("Location: reservas.php?eliminado=1");
        exit;
    }

    // --- NUEVA ACCIÓN: EDITAR RESERVA ---
    if ($_POST['accion'] == 'editar_reserva') {
        $reserva_id = intval($_POST['reserva_id']);
        $cliente_nombre = textoPlano($_POST['cliente_nombre'] ?? '', 150);
        $cliente_telefono = textoPlano($_POST['cliente_telefono'] ?? '', 50);
        $fecha_reserva = (string)($_POST['fecha_reserva'] ?? '');
        $hora_reserva = (string)($_POST['hora_reserva'] ?? '');
        $cantidad_personas = max(1, intval($_POST['cantidad_personas'] ?? 1));
        $mesa_id = !empty($_POST['mesa_id']) ? intval($_POST['mesa_id']) : null;

        if ($reserva_id <= 0 || $cliente_nombre === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_reserva) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora_reserva)) {
            header('Location: reservas.php?error=datos_invalidos');
            exit;
        }

        $sql = "UPDATE reservas SET cliente_nombre = ?, cliente_telefono = ?, fecha_reserva = ?, hora_reserva = ?, cantidad_personas = ?, mesa_id = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$cliente_nombre, $cliente_telefono, $fecha_reserva, $hora_reserva, $cantidad_personas, $mesa_id, $reserva_id]);

        registrarEvento($conn, $_SESSION['usuario_id'], 'EDITAR_RESERVA', "Modificó datos de la reserva #$reserva_id");
        header("Location: reservas.php?editado=1");
        exit;
    }
}

// 🛡️ 3. CARGA DE DATOS PARA LA VISTA
try {
    $stmtMesas = $conn->query("SELECT * FROM mesas WHERE estado != 'inactiva' ORDER BY numero ASC");
    $mesas = $stmtMesas->fetchAll(PDO::FETCH_ASSOC);

    $stmtReservas = $conn->query("
        SELECT r.*, m.numero as mesa_numero 
        FROM reservas r 
        LEFT JOIN mesas m ON r.mesa_id = m.id 
        WHERE r.estado != 'cancelada'
        ORDER BY r.fecha_reserva DESC, r.hora_reserva ASC
    ");
    $reservas = $stmtReservas->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error en reservas: " . $e->getMessage());
}

require_once '../includes/header.php';
?>

<style>
    body, html, main, .bg-light, .bg-white {
        background-color: #000000 !important; 
        color: #ffffff !important;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    }

    .panel-oscuro {
        background-color: #111111; 
        border-radius: 6px;
        border: 2px solid #333333;
    }

    .table-reservas-dark { width: 100%; color: #ffffff; margin-bottom: 0; border-collapse: collapse; }
    
    .table-reservas-dark thead th { 
        background-color: #222222 !important;
        color: #00ffff !important; 
        border-bottom: 3px solid #555555 !important;
        font-size: 1.1rem;
        font-weight: 900;
        text-transform: uppercase;
        padding: 15px 10px;
        position: sticky;
        top: 0;
        z-index: 10;
    }

    .table-reservas-dark tbody tr:nth-of-type(odd) td { background-color: #111111 !important; }
    .table-reservas-dark tbody tr:nth-of-type(even) td { background-color: #1a1a1a !important; }
    .table-reservas-dark tbody td { 
        border-bottom: 1px solid #333333 !important; 
        vertical-align: middle; 
        padding: 15px 10px;
    }

    .table-reservas-dark th:last-child,
    .table-reservas-dark td:last-child {
        position: sticky;
        right: 0;
        box-shadow: -6px 0 10px rgba(0,0,0,0.6);
    }
    
    .table-reservas-dark thead th:last-child { background-color: #222222 !important; z-index: 20; }
    .table-reservas-dark tbody tr:nth-of-type(odd) td:last-child { background-color: #111111 !important; z-index: 5; }
    .table-reservas-dark tbody tr:nth-of-type(even) td:last-child { background-color: #1a1a1a !important; z-index: 5; }

    .badge-estado { 
        font-size: 1rem; 
        padding: 8px 12px; 
        font-weight: 900; 
        border: 2px solid #555; 
        border-radius: 4px;
        text-transform: uppercase;
        display: inline-block;
    }
    .estado-pendiente { background-color: #ffc107; color: #000; border-color: #d39e00; }
    .estado-confirmada { background-color: #0d6efd; color: #fff; border-color: #0a58ca; }
    .estado-completada { background-color: #198754; color: #fff; border-color: #146c43; }

    .badge-pax {
        font-size: 1.1rem;
        padding: 6px 12px;
        background-color: #000000;
        color: #ffffff;
        border: 2px solid #777;
        border-radius: 4px;
        font-weight: 900;
    }

    .btn-accion { font-weight: 900; font-size: 1.1rem; text-transform: uppercase; }
    
    .dropdown-menu.dark-menu { 
        background-color: #111111; 
        border: 2px solid #555; 
        z-index: 9999 !important; 
    }
    .dropdown-menu.dark-menu .dropdown-item { color: #ffffff; font-weight: bold; font-size: 1.1rem; padding: 12px 20px;}
    .dropdown-menu.dark-menu .dropdown-item:hover { background-color: #333333; }
    .dropdown-menu.dark-menu .dropdown-divider { border-top: 1px solid #444; }

    .modal-content.dark { background-color: #111111; color: #ffffff; border: 2px solid #555555; }
    .modal-content.dark .modal-header { border-bottom: 2px solid #333333; background-color: #1a1a1a; }
    .modal-content.dark .modal-footer { border-top: 2px solid #333333; background-color: #1a1a1a; }
    .modal-content.dark .form-control, .modal-content.dark .form-select { 
        background-color: #000000; 
        color: #ffffff; 
        border: 2px solid #555555; 
        font-size: 1.2rem; 
        font-weight: bold; 
        padding: 12px;
    }
    .modal-content.dark .form-control:focus, .modal-content.dark .form-select:focus {
        border-color: #0d6efd; box-shadow: none;
    }
    .modal-content.dark .form-label { color: #00ffff; font-weight: 900; text-transform: uppercase; }
    
    .alert-dark-custom { background-color: #111111; border: 2px solid #555; color: #fff; font-weight: bold; font-size: 1.1rem;}
</style>

<div class="container pb-5 mt-3" style="padding-bottom: 150px !important;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 panel-oscuro p-3">
        <h2 class="fw-bold m-0 text-white" style="font-size: 2rem;">📅 AGENDA DE RESERVAS</h2>
        <button class="btn btn-primary btn-accion px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalReserva">+ NUEVA RESERVA</button>
    </div>

    <?php if(isset($_GET['actualizado'])): ?>
        <div class="alert alert-dark-custom alert-dismissible fade show border-success">
            <i class="fas fa-check-circle text-success me-2"></i> Estado de la reserva actualizado.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if(isset($_GET['eliminado'])): ?>
        <div class="alert alert-dark-custom alert-dismissible fade show border-warning">
            <i class="fas fa-exclamation-triangle text-warning me-2"></i> Reserva cancelada.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if(isset($_GET['editado'])): ?>
        <div class="alert alert-dark-custom alert-dismissible fade show border-info">
            <i class="fas fa-info-circle text-info me-2"></i> Datos de la reserva modificados correctamente.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="panel-oscuro">
        <table class="table-reservas-dark">
            <thead>
                <tr>
                    <th class="ps-4 py-3">FECHA Y HORA</th>
                    <th>CLIENTE</th>
                    <th class="text-center">PAX</th>
                    <th>MESA</th>
                    <th class="text-center">ESTADO</th>
                    <th class="text-center pe-4">ACCIONES</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($reservas)): ?>
                    <tr><td colspan="6" class="text-center py-5 text-white fw-bold fs-4">NO HAY RESERVAS AGENDADAS.</td></tr>
                <?php endif; ?>

                <?php foreach($reservas as $r): 
                    $clase_estado = 'estado-pendiente';
                    if($r['estado'] == 'confirmada') $clase_estado = 'estado-confirmada';
                    if($r['estado'] == 'completada') $clase_estado = 'estado-completada';
                ?>
                <tr>
                    <td class="ps-4">
                        <span class="fw-bold d-block text-white" style="font-size: 1.3rem;"><?php echo date('d/m/Y', strtotime($r['fecha_reserva'])); ?></span>
                        <span class="text-info fw-bold" style="font-size: 1.2rem;">🕒 <?php echo date('H:i', strtotime($r['hora_reserva'])); ?> hs</span>
                    </td>
                    <td>
                        <span class="fw-bold text-white d-block" style="font-size: 1.3rem; text-transform: uppercase;"><?php echo htmlspecialchars($r['cliente_nombre']); ?></span>
                        <span class="text-warning fw-bold" style="font-size: 1.1rem;">📞 <?php echo htmlspecialchars($r['cliente_telefono'] ?: 'Sin teléfono'); ?></span>
                    </td>
                    <td class="text-center">
                        <span class="badge-pax"><?php echo $r['cantidad_personas']; ?> PERS.</span>
                    </td>
                    <td>
                        <?php if($r['mesa_numero']): ?>
                            <span class="fw-bold text-success" style="font-size: 1.3rem;">MESA <?php echo $r['mesa_numero']; ?></span>
                        <?php else: ?>
                            <span class="text-danger fw-bold" style="font-size: 1.1rem;">SIN ASIGNAR</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <span class="badge-estado <?php echo $clase_estado; ?>"><?php echo $r['estado']; ?></span>
                    </td>
                    
                    <td class="text-center pe-4">
                        <div class="btn-group">
                            <button type="button" class="btn btn-outline-light fw-bold dropdown-toggle fs-5" data-bs-toggle="dropdown" data-bs-boundary="window">GESTIONAR</button>
                            <ul class="dropdown-menu dropdown-menu-end dark-menu shadow">
                                <li>
                                    <form action="reservas.php" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                                        <input type="hidden" name="accion" value="cambiar_estado">
                                        <input type="hidden" name="reserva_id" value="<?php echo $r['id']; ?>">
                                        <input type="hidden" name="estado" value="completada">
                                        <button type="submit" class="dropdown-item text-success"><i class="fas fa-check-circle me-2"></i> COMPLETAR (Sentar)</button>
                                    </form>
                                </li>
                                <li>
                                    <form action="reservas.php" method="POST">
                                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                                        <input type="hidden" name="accion" value="cambiar_estado">
                                        <input type="hidden" name="reserva_id" value="<?php echo $r['id']; ?>">
                                        <input type="hidden" name="estado" value="pendiente">
                                        <button type="submit" class="dropdown-item text-warning"><i class="fas fa-clock me-2"></i> MARCAR PENDIENTE</button>
                                    </form>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                
                                <li>
                                    <button type="button" class="dropdown-item text-info" onclick='abrirModalEditar(<?php echo (int)$r["id"]; ?>, <?php echo js($r["cliente_nombre"]); ?>, <?php echo js($r["cliente_telefono"]); ?>, <?php echo js($r["fecha_reserva"]); ?>, <?php echo js(date("H:i", strtotime($r["hora_reserva"]))); ?>, <?php echo (int)$r["cantidad_personas"]; ?>, <?php echo js($r["mesa_id"] ?: ""); ?>)'>
                                        <i class="fas fa-edit me-2"></i> EDITAR DATOS
                                    </button>
                                </li>
                                
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form action="reservas.php" method="POST" onsubmit="return confirm('¿CONFIRMÁS LA CANCELACIÓN DE ESTA RESERVA?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                                        <input type="hidden" name="accion" value="eliminar_reserva">
                                        <input type="hidden" name="reserva_id" value="<?php echo $r['id']; ?>">
                                        <button type="submit" class="dropdown-item text-danger"><i class="fas fa-times-circle me-2"></i> CANCELAR RESERVA</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="modalReserva" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="guardar_reserva.php" method="POST" class="modal-content dark">
            <div class="modal-header py-3">
                <h4 class="modal-title fw-bold m-0 text-white">🗓️ NUEVA RESERVA</h4>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                
                <div class="mb-4">
                    <label class="form-label">Nombre del Cliente</label>
                    <input type="text" name="cliente_nombre" class="form-control" required placeholder="EJ: JUAN PÉREZ">
                </div>
                
                <div class="mb-4">
                    <label class="form-label">Teléfono de Contacto</label>
                    <input type="text" name="cliente_telefono" class="form-control" placeholder="OPCIONAL">
                </div>
                
                <div class="row g-4 mb-4">
                    <div class="col-6">
                        <label class="form-label">Fecha</label>
                        <input type="date" name="fecha_reserva" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Hora</label>
                        <input type="time" name="hora_reserva" class="form-control" required>
                    </div>
                </div>
                
                <div class="row g-4">
                    <div class="col-6">
                        <label class="form-label">Cantidad de Personas (PAX)</label>
                        <input type="number" name="cantidad_personas" class="form-control" min="1" value="2" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Asignar Mesa</label>
                        <select name="mesa_id" class="form-select">
                            <option value="">(SIN ASIGNAR AÚN)</option>
                            <?php foreach($mesas as $m): ?>
                                <option value="<?php echo $m['id']; ?>">MESA <?php echo $m['numero']; ?> (<?php echo $m['capacidad']; ?> PAX)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-accion px-4" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-primary btn-accion px-4">GUARDAR RESERVA</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEditarReserva" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="reservas.php" method="POST" class="modal-content dark border-info">
            <div class="modal-header py-3">
                <h4 class="modal-title fw-bold m-0 text-info"><i class="fas fa-edit me-2"></i> EDITAR DATOS DE RESERVA</h4>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                <input type="hidden" name="accion" value="editar_reserva">
                <input type="hidden" name="reserva_id" id="edit_reserva_id" value="">
                
                <div class="mb-4">
                    <label class="form-label">Nombre del Cliente</label>
                    <input type="text" name="cliente_nombre" id="edit_cliente_nombre" class="form-control" required>
                </div>
                
                <div class="mb-4">
                    <label class="form-label">Teléfono de Contacto</label>
                    <input type="text" name="cliente_telefono" id="edit_cliente_telefono" class="form-control">
                </div>
                
                <div class="row g-4 mb-4">
                    <div class="col-6">
                        <label class="form-label">Fecha</label>
                        <input type="date" name="fecha_reserva" id="edit_fecha_reserva" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Hora</label>
                        <input type="time" name="hora_reserva" id="edit_hora_reserva" class="form-control" required>
                    </div>
                </div>
                
                <div class="row g-4">
                    <div class="col-6">
                        <label class="form-label">Cantidad de Personas (PAX)</label>
                        <input type="number" name="cantidad_personas" id="edit_cantidad_personas" class="form-control" min="1" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Asignar Mesa</label>
                        <select name="mesa_id" id="edit_mesa_id" class="form-select">
                            <option value="">(SIN ASIGNAR AÚN)</option>
                            <?php foreach($mesas as $m): ?>
                                <option value="<?php echo $m['id']; ?>">MESA <?php echo $m['numero']; ?> (<?php echo $m['capacidad']; ?> PAX)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-accion px-4" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-info btn-accion px-4 text-white">GUARDAR CAMBIOS</button>
            </div>
        </form>
    </div>
</div>

<script>
function abrirModalEditar(id, nombre, tel, fecha, hora, pax, mesa) {
    document.getElementById('edit_reserva_id').value = id;
    document.getElementById('edit_cliente_nombre').value = nombre;
    document.getElementById('edit_cliente_telefono').value = tel;
    document.getElementById('edit_fecha_reserva').value = fecha;
    document.getElementById('edit_hora_reserva').value = hora;
    document.getElementById('edit_cantidad_personas').value = pax;
    document.getElementById('edit_mesa_id').value = mesa;
    
    new bootstrap.Modal(document.getElementById('modalEditarReserva')).show();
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
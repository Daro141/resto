<?php
// /views/admin_gastos.php
// --- FIX SEGURIDAD: Inyectamos auth.php y el Guardián ACL ---
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Solo el Administrador accede a Gastos
requirePermission('admin_total', $conn);
// -------------------------------------------------------------

require_once '../includes/funciones.php'; 

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    validarCSRF();
    
    try {
        // 🔒 INICIAMOS TRANSACCIÓN
        $conn->beginTransaction();

        if ($_POST['accion'] == 'nuevo_gasto') {
            $concepto = textoPlano($_POST['concepto'] ?? '', 255);
            $monto = normalizarMonto($_POST['monto'] ?? 0);
            $categoria = textoPlano($_POST['categoria'] ?? '', 100);
            $origen_fondo = textoPlano($_POST['origen_fondo'] ?? 'Caja Efectivo', 100);
            
            if ($monto > 0 && !empty($concepto)) {
                $stmt = $conn->prepare("INSERT INTO gastos (concepto, monto, categoria, origen_fondo, usuario_id) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$concepto, $monto, $categoria, $origen_fondo, $_SESSION['usuario_id']]);
                
                $gasto_id = $conn->lastInsertId();

                // 🛡️ REGISTRO EN EL LEDGER INMUTABLE
                $metodo = (strpos(strtolower($origen_fondo), 'banco') !== false || strpos(strtolower($origen_fondo), 'mercadopago') !== false) ? 'transferencia' : 'efectivo';
                $stmtLedger = $conn->prepare("INSERT INTO movimientos_financieros (usuario_id, tipo_movimiento, metodo_pago, monto, referencia_id, referencia_tipo, descripcion) VALUES (?, 'egreso', ?, ?, ?, 'gasto', ?)");
                $stmtLedger->execute([$_SESSION['usuario_id'], $metodo, $monto, $gasto_id, "Pago a $categoria: $concepto"]);

                if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'NUEVO_GASTO', "Pago a $categoria: $concepto ($" . number_format($monto, 0, ',', '.') . ") desde $origen_fondo");
                
                $conn->commit();
                header("Location: admin_gastos.php?msg=creado");
                exit;
            }
        }
        
        elseif ($_POST['accion'] == 'editar_gasto') {
            $id = intval($_POST['gasto_id']);
            $concepto = textoPlano($_POST['concepto'] ?? '', 255);
            $monto = normalizarMonto($_POST['monto'] ?? 0);
            $categoria = textoPlano($_POST['categoria'] ?? '', 100);
            $origen_fondo = textoPlano($_POST['origen_fondo'] ?? 'Caja Efectivo', 100);
            
            if ($id > 0 && $monto > 0 && !empty($concepto)) {
                $stmtOld = $conn->prepare("SELECT monto, concepto, origen_fondo FROM gastos WHERE id = ? FOR UPDATE");
                $stmtOld->execute([$id]);
                $oldGasto = $stmtOld->fetch(PDO::FETCH_ASSOC);

                $stmt = $conn->prepare("UPDATE gastos SET concepto = ?, monto = ?, categoria = ?, origen_fondo = ? WHERE id = ?");
                $stmt->execute([$concepto, $monto, $categoria, $origen_fondo, $id]);
                
                if ($oldGasto && ($oldGasto['monto'] != $monto || $oldGasto['origen_fondo'] != $origen_fondo)) {
                    $oldMetodo = (strpos(strtolower($oldGasto['origen_fondo']), 'banco') !== false || strpos(strtolower($oldGasto['origen_fondo']), 'mercadopago') !== false) ? 'transferencia' : 'efectivo';
                    $conn->prepare("INSERT INTO movimientos_financieros (usuario_id, tipo_movimiento, metodo_pago, monto, referencia_id, referencia_tipo, descripcion) VALUES (?, 'ajuste', ?, ?, ?, 'gasto', ?)")
                         ->execute([$_SESSION['usuario_id'], $oldMetodo, $oldGasto['monto'], $id, "Reversión por edición Gasto #$id"]);
                    
                    $newMetodo = (strpos(strtolower($origen_fondo), 'banco') !== false || strpos(strtolower($origen_fondo), 'mercadopago') !== false) ? 'transferencia' : 'efectivo';
                    $conn->prepare("INSERT INTO movimientos_financieros (usuario_id, tipo_movimiento, metodo_pago, monto, referencia_id, referencia_tipo, descripcion) VALUES (?, 'egreso', ?, ?, ?, 'gasto', ?)")
                         ->execute([$_SESSION['usuario_id'], $newMetodo, $monto, $id, "Gasto editado: $concepto"]);
                }

                if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'EDITAR_GASTO', "Modificó gasto ID $id: $concepto ($" . number_format($monto, 0, ',', '.') . ")");
                
                $conn->commit();
                header("Location: admin_gastos.php?msg=editado");
                exit;
            }
        }

        elseif ($_POST['accion'] == 'eliminar_gasto') {
            $id = intval($_POST['gasto_id']);
            if ($id > 0) {
                $stmtOld = $conn->prepare("SELECT monto, concepto, origen_fondo FROM gastos WHERE id = ? FOR UPDATE");
                $stmtOld->execute([$id]);
                $oldGasto = $stmtOld->fetch(PDO::FETCH_ASSOC);

                $stmt = $conn->prepare("DELETE FROM gastos WHERE id = ?");
                $stmt->execute([$id]);
                
                if ($oldGasto) {
                    $oldMetodo = (strpos(strtolower($oldGasto['origen_fondo']), 'banco') !== false || strpos(strtolower($oldGasto['origen_fondo']), 'mercadopago') !== false) ? 'transferencia' : 'efectivo';
                    $conn->prepare("INSERT INTO movimientos_financieros (usuario_id, tipo_movimiento, metodo_pago, monto, referencia_id, referencia_tipo, descripcion) VALUES (?, 'ajuste', ?, ?, ?, 'gasto', ?)")
                         ->execute([$_SESSION['usuario_id'], $oldMetodo, $oldGasto['monto'], $id, "Anulación y devolución Gasto #$id: {$oldGasto['concepto']}"]);
                }

                if(function_exists('registrarEvento')) registrarEvento($conn, $_SESSION['usuario_id'], 'ELIMINAR_GASTO', "Eliminó el gasto ID $id.");
                
                $conn->commit();
                header("Location: admin_gastos.php?msg=eliminado");
                exit;
            }
        }

    } catch (PDOException $e) { 
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("Error guardando gasto: " . $e->getMessage()); 
        die("Ocurrió un error al procesar el gasto.");
    }
}

// -------------------------------------------------------------
// 🧠 CEREBRO FINANCIERO HISTÓRICO (DÍA CERO HASTA HOY)
// -------------------------------------------------------------

// 1. Ingresos Reales Históricos (Ventas - Propinas)
$stmtIngresos = $conn->query("SELECT SUM(total - IFNULL(propina, 0)) FROM pedidos WHERE estado IN ('pagado', 'cerrado')");
$total_ingresos_historico = $stmtIngresos->fetchColumn() ?: 0;

// 2. Gastos Totales Históricos
$stmtGastosTotal = $conn->query("SELECT SUM(monto) FROM gastos");
$total_gastos_historico = $stmtGastosTotal->fetchColumn() ?: 0;

// 3. Balance Neto
$balance_neto = $total_ingresos_historico - $total_gastos_historico;
$color_balance = ($balance_neto >= 0) ? 'text-info' : 'text-danger';

// Listado para la tabla
$gastos = $conn->query("SELECT g.*, u.username FROM gastos g LEFT JOIN usuarios u ON g.usuario_id = u.id ORDER BY g.fecha DESC")->fetchAll(PDO::FETCH_ASSOC);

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
        border-radius: 10px;
        border: 1px solid #2a2a2a;
        padding: 20px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.5);
    }

    /* Tarjetas de Dashboard Superior */
    .widget-dash {
        padding: 20px;
        border-radius: 10px;
        border: 2px solid transparent;
        text-align: center;
        background-color: #0a0a0a;
    }

    /* Formularios Oscuros */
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
        border-color: #dc3545 !important;
        box-shadow: none;
    }
    .dark-label {
        color: #888888;
        font-weight: 900;
        text-transform: uppercase;
        font-size: 0.9rem;
        letter-spacing: 1px;
    }

    /* Tabla Táctica */
    .table-dark-custom { width: 100%; color: #ffffff; border-collapse: collapse; }
    .table-dark-custom thead th { 
        background-color: #1a1a1a !important; 
        color: #aaaaaa !important; 
        border-bottom: 2px solid #333333 !important; 
        font-size: 0.95rem; 
        font-weight: 900; 
        text-transform: uppercase; 
        padding: 15px 10px; 
        position: sticky; 
        top: 0; 
        z-index: 10; 
    }
    .table-dark-custom tbody tr:nth-of-type(odd) td { background-color: #0a0a0a !important; }
    .table-dark-custom tbody tr:nth-of-type(even) td { background-color: #111111 !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #222222 !important; vertical-align: middle; padding: 15px 10px; }

    /* Colores Flúor */
    .text-danger-fluor { color: #ff3333 !important; text-shadow: 0 0 10px rgba(255, 51, 51, 0.3); }
    .text-success-fluor { color: #00ff66 !important; text-shadow: 0 0 10px rgba(0, 255, 102, 0.3); }

    /* Modales Oscuros */
    .modal-content.dark { background-color: #111111 !important; color: #ffffff !important; border: 2px solid #555555 !important; }
    .modal-content.dark .modal-header { border-bottom: 2px solid #333333 !important; background-color: #1a1a1a !important; }
    .modal-content.dark .modal-footer { border-top: 2px solid #333333 !important; background-color: #1a1a1a !important; }

    .btn-accion { font-weight: 900; font-size: 1.1rem; padding: 12px; text-transform: uppercase; border-radius: 8px; }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro py-3 px-4 border-secondary">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-file-invoice-dollar text-info me-3"></i> BALANCE FINANCIERO GLOBAL</h2>
        <a href="salon.php" class="btn btn-outline-secondary fw-bold text-white px-4">⬅ VOLVER AL INICIO</a>
    </div>

    <?php if(isset($_GET['msg'])): ?>
        <div class="alert bg-black border border-success text-success fw-bold p-3 rounded mb-4">
            <i class="fas fa-check-circle me-2"></i>
            <?php 
                if($_GET['msg'] == 'creado') echo "GASTO REGISTRADO CORRECTAMENTE EN EL BALANCE.";
                if($_GET['msg'] == 'editado') echo "GASTO MODIFICADO CON ÉXITO.";
                if($_GET['msg'] == 'eliminado') echo "GASTO ELIMINADO. EL DINERO VOLVIÓ AL BALANCE.";
            ?>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="widget-dash border-success" style="box-shadow: 0 0 15px rgba(0, 255, 102, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">INGRESOS HISTÓRICOS (VENTAS)</h6>
                <div class="text-success-fluor fw-bold" style="font-size: 2.8rem; line-height: 1;">+$<?php echo number_format($total_ingresos_historico, 0, ',', '.'); ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="widget-dash border-danger" style="box-shadow: 0 0 15px rgba(255, 51, 51, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">SALIDAS HISTÓRICAS (GASTOS)</h6>
                <div class="text-danger-fluor fw-bold" style="font-size: 2.8rem; line-height: 1;">-$<?php echo number_format($total_gastos_historico, 0, ',', '.'); ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="widget-dash border-info" style="box-shadow: 0 0 15px rgba(0, 255, 255, 0.1);">
                <h6 class="text-secondary fw-bold text-uppercase tracking-wider mb-2">BALANCE NETO (RENTABILIDAD)</h6>
                <div class="<?php echo $color_balance; ?> fw-bold" style="font-size: 2.8rem; line-height: 1; text-shadow: 0 0 15px rgba(0,255,255,0.2);">$<?php echo number_format($balance_neto, 0, ',', '.'); ?></div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="panel-oscuro p-0 overflow-hidden border-0">
                <div class="bg-danger text-white fw-bold p-3 text-center fs-5 text-uppercase">
                    <i class="fas fa-plus-circle me-2"></i> REGISTRAR NUEVA SALIDA
                </div>
                <div class="p-4 bg-black">
                    <form action="admin_gastos.php" method="POST">
                        <input type="hidden" name="accion" value="nuevo_gasto">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label dark-label">¿DE DÓNDE SALE EL DINERO?</label>
                            <select name="origen_fondo" class="form-select dark-input border-info text-info" required>
                                <option value="Caja Efectivo" selected>💵 CAJA (Billetes Físicos)</option>
                                <option value="Banco Transferencia">🏦 BANCO (Transferencia)</option>
                                <option value="MercadoPago">📱 BILLETERA VIRTUAL (MP)</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label dark-label">CATEGORÍA</label>
                            <select name="categoria" class="form-select dark-input" required>
                                <option value="Proveedores">📦 Proveedores (Insumos)</option>
                                <option value="Servicios">💡 Servicios (Luz/Internet)</option>
                                <option value="Sueldos">👥 Sueldos / Adelantos</option>
                                <option value="Mantenimiento">🔧 Mantenimiento</option>
                                <option value="Retiro Socios">🏦 Retiro de Socios</option>
                                <option value="Otros" selected>📌 Otros</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label dark-label">CONCEPTO / DESCRIPCIÓN</label>
                            <input type="text" name="concepto" class="form-control dark-input" placeholder="Ej: Pago jardinero..." required autocomplete="off">
                        </div>

                        <div class="mb-4">
                            <label class="form-label dark-label">MONTO A DESCONTAR ($)</label>
                            <input type="text" inputmode="numeric" name="monto" class="form-control dark-input text-danger-fluor" style="font-size: 2rem; border-color: #ff3333 !important;" oninput="formatMiles(this)" placeholder="$ 0" required autocomplete="off">
                        </div>

                        <button type="submit" class="btn btn-danger btn-accion w-100 shadow">REGISTRAR GASTO</button>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-lg-8">
            <div class="panel-oscuro p-0 overflow-hidden h-100">
                <div class="p-3 bg-black border-bottom border-secondary d-flex justify-content-between align-items-center">
                    <h5 class="m-0 fw-bold text-white"><i class="fas fa-list-ul text-info me-2"></i> LISTADO HISTÓRICO DE SALIDAS</h5>
                    <span class="badge bg-secondary fs-6"><?php echo count($gastos); ?> Registros</span>
                </div>
                
                <div style="max-height: 600px; overflow-y: auto; scrollbar-width: thin;">
                    <table class="table-dark-custom">
                        <thead>
                            <tr>
                                <th class="ps-4">FECHA</th>
                                <th>ORIGEN / CATEGORÍA</th>
                                <th>CONCEPTO</th>
                                <th class="text-end">MONTO</th>
                                <th class="text-center pe-4">ACCIÓN</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($gastos)): ?>
                                <tr><td colspan="5" class="text-center py-5 text-secondary fw-bold fs-5">NO HAY GASTOS REGISTRADOS.</td></tr>
                            <?php endif; ?>

                            <?php foreach ($gastos as $g): 
                                $is_caja = (strpos($g['origen_fondo'] ?? '', 'Caja') !== false);
                                $color_origen = $is_caja ? 'text-success' : 'text-info';
                                $icon_origen = $is_caja ? 'fa-money-bill-wave' : 'fa-university';
                            ?>
                            <tr>
                                <td class="ps-4 text-secondary fw-bold">
                                    <span class="text-white d-block"><?php echo date('d/m/Y', strtotime($g['fecha'])); ?></span>
                                    <small><i class="fas fa-clock me-1"></i><?php echo date('H:i', strtotime($g['fecha'])); ?> hs</small>
                                </td>
                                <td>
                                    <span class="<?php echo $color_origen; ?> fw-bold d-block mb-1" style="font-size: 0.9rem;">
                                        <i class="fas <?php echo $icon_origen; ?> me-1"></i> <?php echo htmlspecialchars($g['origen_fondo'] ?? 'Caja Efectivo'); ?>
                                    </span>
                                    <span class="badge bg-dark border border-secondary"><?php echo htmlspecialchars($g['categoria']); ?></span>
                                </td>
                                <td class="fw-bold text-white">
                                    <span class="d-block mb-1 fs-5"><?php echo htmlspecialchars($g['concepto']); ?></span>
                                    <small class="text-secondary fw-normal"><i class="fas fa-user-edit me-1"></i> Por: <?php echo htmlspecialchars($g['username'] ?? 'Desc.'); ?></small>
                                </td>
                                <td class="text-danger-fluor text-end fw-bold fs-4">-$<?php echo number_format((float)$g['monto'], 0, ',', '.'); ?></td>
                                <td class="text-center pe-4">
                                    <div class="d-flex flex-column gap-2">
                                        <button class="btn btn-sm btn-outline-warning fw-bold text-uppercase" 
                                            onclick='abrirEdicionGasto(<?php echo (int)$g["id"]; ?>, <?php echo js($g["concepto"]); ?>, <?php echo js($g["monto"]); ?>, <?php echo js($g["categoria"]); ?>, <?php echo js($g["origen_fondo"] ?? "Caja Efectivo"); ?>)'>
                                            <i class="fas fa-edit me-1"></i> Editar
                                        </button>
                                        <form action="admin_gastos.php" method="POST" class="m-0" onsubmit="return confirm('¿ELIMINAR DEFINITIVAMENTE?\nEl dinero volverá a sumarse en el balance.');">
                                            <input type="hidden" name="accion" value="eliminar_gasto">
                                            <input type="hidden" name="gasto_id" value="<?php echo $g['id']; ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger fw-bold text-uppercase w-100"><i class="fas fa-trash-alt me-1"></i> Borrar</button>
                                        </form>
                                    </div>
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

<div class="modal fade" id="modalEditarGasto" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="admin_gastos.php" method="POST" class="modal-content dark shadow-lg">
            <div class="modal-header border-0 py-3 bg-warning bg-opacity-10">
                <h5 class="modal-title fw-bold text-warning m-0"><i class="fas fa-edit me-2"></i> MODIFICAR GASTO</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-start bg-black">
                <input type="hidden" name="accion" value="editar_gasto">
                <input type="hidden" name="gasto_id" id="edit_gasto_id">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div class="mb-3">
                    <label class="form-label dark-label">ORIGEN DE FONDOS</label>
                    <select name="origen_fondo" id="edit_origen_fondo" class="form-select dark-input border-info text-info" required>
                        <option value="Caja Efectivo">💵 CAJA (Billetes físicos)</option>
                        <option value="Banco Transferencia">🏦 BANCO (Transferencia)</option>
                        <option value="MercadoPago">📱 BILLETERA VIRTUAL (MP)</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label dark-label">CATEGORÍA</label>
                    <select name="categoria" id="edit_gasto_categoria" class="form-select dark-input" required>
                        <option value="Proveedores">📦 Proveedores (Insumos)</option>
                        <option value="Servicios">💡 Servicios (Luz/Internet)</option>
                        <option value="Sueldos">👥 Sueldos / Adelantos</option>
                        <option value="Mantenimiento">🔧 Mantenimiento</option>
                        <option value="Retiro Socios">🏦 Retiro de Socios</option>
                        <option value="Otros">📌 Otros</option>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="form-label dark-label">CONCEPTO</label>
                    <input type="text" name="concepto" id="edit_gasto_concepto" class="form-control dark-input" required autocomplete="off">
                </div>
                <div class="mb-3">
                    <label class="form-label dark-label">MONTO ($)</label>
                    <input type="text" inputmode="numeric" name="monto" id="edit_gasto_monto" class="form-control dark-input text-warning" oninput="formatMiles(this)" required autocomplete="off">
                </div>
            </div>
            <div class="modal-footer border-0 bg-warning bg-opacity-10">
                <button type="button" class="btn btn-secondary fw-bold px-4" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-warning text-dark fw-bold px-4">GUARDAR CAMBIOS</button>
            </div>
        </form>
    </div>
</div>

<script>
// Script mágico que pone los puntos mientras escribís
function formatMiles(input) {
    let valor = input.value.replace(/\D/g, ''); 
    if (valor !== '') {
        input.value = parseInt(valor, 10).toLocaleString('es-AR');
    } else {
        input.value = '';
    }
}

function abrirEdicionGasto(id, concepto, monto_puro, categoria, origen) {
    document.getElementById('edit_gasto_id').value = id;
    document.getElementById('edit_gasto_concepto').value = concepto;
    document.getElementById('edit_gasto_categoria').value = categoria;
    document.getElementById('edit_origen_fondo').value = origen;
    
    // Le metemos el formato visual apenas abrimos el modal
    let formatMonto = parseInt(monto_puro, 10).toLocaleString('es-AR');
    document.getElementById('edit_gasto_monto').value = formatMonto;
    
    new bootstrap.Modal(document.getElementById('modalEditarGasto')).show();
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
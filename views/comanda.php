<?php
// /views/comanda.php
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();
require_once '../includes/funciones.php';
asegurarTrazabilidadOperativaRuntime($conn);

// 🛡️ GUARDIÁN
requirePermission('salon_operativo', $conn);
// ---------------------

// --- AJAX PAGO ANTICIPADO DELIVERY ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_metodo_pago'])) {
    validarCSRF();
    header('Content-Type: application/json; charset=utf-8');
    $metodos_validos = ['efectivo', 'transferencia', 'mercadopago', 'tarjeta'];
    $metodo = in_array($_POST['metodo'] ?? '', $metodos_validos, true) ? $_POST['metodo'] : 'efectivo';
    $pid = intval($_POST['pedido_id'] ?? 0);
    if ($pid <= 0) {
        http_response_code(400);
        echo json_encode(['exito' => false, 'mensaje' => 'Pedido inválido']);
        exit;
    }
    $stmtMetodo = $conn->prepare("UPDATE pedidos SET metodo_pago = ? WHERE id = ? AND estado = 'abierto' AND tipo_pedido IN ('delivery','mostrador')");
    $stmtMetodo->execute([$metodo, $pid]);
    echo json_encode(['exito' => $stmtMetodo->rowCount() === 1]);
    exit;
}

require_once '../includes/header.php';

if (!isset($_GET['pedido_id']) || !is_numeric($_GET['pedido_id'])) { 
    die("<div class='container mt-5'><div class='alert alert-danger'>Error: Pedido no válido.</div></div>"); 
}

$pedido_id = (int)$_GET['pedido_id'];

try {
    // Info del pedido (AGREGAMOS p.metodo_pago)
    $stmtPedido = $conn->prepare("
        SELECT p.id, p.estado, p.tipo_pedido, p.cliente_nombre, p.total, p.fecha_apertura, p.metodo_pago,
               m.numero as mesa_numero, m.estado as mesa_estado, u.username as mozo_nombre
        FROM pedidos p 
        LEFT JOIN mesas m ON p.mesa_id = m.id 
        LEFT JOIN usuarios u ON p.mozo_id = u.id
        WHERE p.id = :pid LIMIT 1
    ");
    $stmtPedido->execute([':pid' => $pedido_id]);
    $pedido = $stmtPedido->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) die("<div class='container mt-5'><div class='alert alert-danger'>Pedido no encontrado.</div></div>"); 

    // Detalle de la comanda
    $stmtItems = $conn->prepare("
        SELECT dp.*, 
               prod.nombre as producto_nombre, 
               prod.stock as stock_actual,
               prod.categoria,
               COALESCE(prod.va_a_cocina, 1) as va_a_cocina 
        FROM detalle_pedidos dp
        JOIN productos prod ON dp.producto_id = prod.id
        WHERE dp.pedido_id = :pid
        ORDER BY dp.id ASC
    ");
    $stmtItems->execute([':pid' => $pedido_id]);
    $items_comanda = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    // Menú de productos
    $categorias = $conn->query("SELECT * FROM categorias ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
    $productos_db = $conn->query("SELECT * FROM productos WHERE estado = 'activo' ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);

    $stmtEventos = $conn->prepare("
        SELECT pe.*, u.username
        FROM pedido_eventos pe
        LEFT JOIN usuarios u ON pe.usuario_id = u.id
        WHERE pe.pedido_id = :pid
        ORDER BY pe.fecha DESC, pe.id DESC
        LIMIT 12
    " );
    $stmtEventos->execute([':pid' => $pedido_id]);
    $eventos_pedido = $stmtEventos->fetchAll(PDO::FETCH_ASSOC);
    $ultimo_evento = $eventos_pedido[0] ?? null;

} catch (PDOException $e) {
    error_log("Error en comanda: " . $e->getMessage());
    die("Error de sistema.");
}
?>

<style>
    body, html, main, .bg-light, .bg-white { background-color: #121212 !important; color: #f8f9fa !important; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
    .caja-oscura { background-color: #1e1e1e; border: 1px solid #333333; border-radius: 8px; padding: 15px; margin-bottom: 20px; }
    .nav-pills { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
    .nav-pills .nav-link { background-color: #2a2a2a; color: #cccccc; border: 1px solid #444444; border-radius: 6px; font-weight: bold; padding: 10px 15px; }
    .nav-pills .nav-link:hover { background-color: #3a3a3a; color: #ffffff; }
    .nav-pills .nav-link.active { background-color: #0d6efd; color: #ffffff !important; border-color: #0d6efd; }
    .caja-producto { background-color: #252525; border: 1px solid #444444; border-radius: 8px; padding: 12px; height: 100%; display: flex; flex-direction: column; transition: background-color 0.2s; }
    .caja-producto:hover { background-color: #2c2c2c; }
    .prod-titulo { font-size: 1rem; font-weight: bold; line-height: 1.2; white-space: normal; word-wrap: break-word; margin-bottom: 10px; color: #ffffff; }
    .prod-precio { color: #20c997; font-size: 1.1rem; font-weight: bold; }
    .badge-stock { font-size: 0.9rem; padding: 4px 8px; border-radius: 4px; font-weight: bold; }
    .stock-ok { background-color: #198754; color: #ffffff; }
    .stock-bajo { background-color: #ffc107; color: #000000; }
    .stock-cero { background-color: #dc3545; color: #ffffff; }
    .input-cantidad { background-color: #111111; border: 1px solid #555555; color: #ffffff; text-align: center; font-weight: bold; width: 65px; border-radius: 6px; -moz-appearance: textfield; }
    .input-cantidad::-webkit-outer-spin-button, .input-cantidad::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .input-cantidad:focus { background-color: #000000; color: #ffffff; border-color: #0d6efd; box-shadow: none; }
    .btn-agregar { background-color: #0d6efd; color: white; font-weight: bold; border: none; border-radius: 6px; padding: 8px; }
    .btn-agregar:hover { background-color: #0b5ed7; color: white; }
    .btn-agregar:disabled { background-color: #444444; color: #888888; cursor: not-allowed; }
    .tabla-comanda { width: 100%; color: #ffffff; font-size: 0.95rem; }
    .tabla-comanda th { background-color: #111111 !important; color: #aaaaaa; padding: 12px 10px; border-bottom: 2px solid #333333; text-transform: uppercase; }
    .tabla-comanda td { padding: 12px 10px; border-bottom: 1px solid #333333; vertical-align: middle; }
    .table-striped > tbody > tr:nth-of-type(odd) > * { background-color: #1e1e1e !important; color: #ffffff !important; }
    .table-striped > tbody > tr:nth-of-type(even) > * { background-color: #181818 !important; color: #ffffff !important; }
    .form-check-input { width: 1.5rem; height: 1.5rem; background-color: #333333; border-color: #555555; cursor: pointer; }
    .form-check-input:checked { background-color: #0d6efd; border-color: #0d6efd; }
    .btn-accion-grande { padding: 15px; font-size: 1.1rem; font-weight: bold; text-transform: uppercase; border-radius: 8px; border: none; }
    .modal-content.dark { background-color: #1e1e1e; color: #ffffff; border: 1px solid #444444; }
    .modal-content.dark .form-control { background-color: #111111; color: #ffffff; border: 1px solid #444444; }
    .modal-content.dark .form-control:focus { border-color: #0d6efd; box-shadow: none; }
</style>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<div class="container-fluid px-3 py-3">
    
    <div class="caja-oscura d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3" style="padding: 12px 20px;">
        <div class="d-flex align-items-center gap-4">
            <h3 class="fw-bold mb-0 text-white">
                <span class="text-secondary me-2">#<?php echo $pedido['id']; ?></span>
                <?php echo ($pedido['tipo_pedido'] == 'salon') ? "Mesa " . $pedido['mesa_numero'] : "Orden: " . htmlspecialchars($pedido['cliente_nombre']); ?>
            </h3>
            <div class="text-light fw-bold" style="font-size: 1rem;">
                <div><i class="fas fa-user-tag text-primary me-2"></i>Abró / responsable: <?php echo htmlspecialchars($pedido['mozo_nombre'] ?: 'Sin asignar'); ?></div>
                <div class="mt-1"><i class="fas fa-user-check text-info me-2"></i>Sesión actual: <?php echo htmlspecialchars($_SESSION['username'] ?? 'Usuario'); ?></div>
                <div class="mt-1"><i class="fas fa-clock text-warning me-2"></i><?php echo date('H:i', strtotime($pedido['fecha_apertura'])); ?></div>
                <?php if (!empty($ultimo_evento)): ?>
                    <div class="mt-1 text-secondary" style="font-size:0.92rem;"><i class="fas fa-history me-2"></i>Últ. acción: <?php echo htmlspecialchars($ultimo_evento['username'] ?? 'Sistema'); ?> - <?php echo htmlspecialchars($ultimo_evento['descripcion']); ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex gap-2">
            <form action="solicitar_cuenta.php" method="POST" class="m-0">
                <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                <input type="hidden" name="pedido_id" value="<?php echo $pedido_id; ?>">
                <button type="submit" class="btn btn-warning fw-bold"><i class="fas fa-receipt me-1"></i> Pedir Cuenta</button>
            </form>
            <a href="salon.php" class="btn btn-outline-light fw-bold">Volver al Salón</a>
        </div>
    </div>

    <div class="row g-4">
        
        <div class="col-lg-7">
            <div class="caja-oscura">
                <h5 class="fw-bold mb-3 border-bottom border-secondary pb-2"><i class="fas fa-book-open me-2"></i> Menú de Productos</h5>
                
                <ul class="nav nav-pills" id="pills-tab" role="tablist">
                    <?php foreach($categorias as $index => $cat): ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?php echo ($index === 0) ? 'active' : ''; ?>" id="tab-<?php echo $cat['id']; ?>" data-bs-toggle="pill" data-bs-target="#cat-<?php echo $cat['id']; ?>" type="button"><?php echo htmlspecialchars($cat['nombre']); ?></button>
                    </li>
                    <?php endforeach; ?>
                </ul>
                
                <div class="tab-content" id="pills-tabContent">
                    <?php foreach($categorias as $index => $cat): ?>
                    <div class="tab-pane fade <?php echo ($index === 0) ? 'show active' : ''; ?>" id="cat-<?php echo $cat['id']; ?>">
                        <div class="row g-2">
                            <?php foreach($productos_db as $p): 
                                if($p['categoria'] == $cat['nombre']): 
                                    $stock = (int)$p['stock'];
                                    $clase_stock = 'stock-ok';
                                    $disabled = '';
                                    if($stock <= 10 && $stock > 0) $clase_stock = 'stock-bajo';
                                    if($stock <= 0) { $clase_stock = 'stock-cero'; $disabled = 'disabled'; }
                            ?>
                            <div class="col-12 col-sm-6 col-md-4 col-xl-3">
                                <div class="caja-producto">
                                    <form action="agregar_item.php" method="POST" class="h-100 d-flex flex-column">
                                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                                        <input type="hidden" name="pedido_id" value="<?php echo $pedido_id; ?>">
                                        <input type="hidden" name="producto_id" value="<?php echo $p['id']; ?>">
                                        <input type="hidden" name="precio" value="<?php echo $p['precio']; ?>">
                                        
                                        <div class="prod-titulo"><?php echo htmlspecialchars($p['nombre']); ?></div>
                                        
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <span class="prod-precio">$<?php echo number_format($p['precio'], 0, ',', '.'); ?></span>
                                            <span class="badge-stock <?php echo $clase_stock; ?>"><?php echo $stock; ?></span>
                                        </div>

                                        <div class="mt-auto d-flex gap-2">
                                            <input type="number" name="cantidad" value="1" min="1" max="<?php echo ($stock > 0) ? $stock : 1; ?>" class="form-control input-cantidad px-1" <?php echo $disabled; ?>>
                                            <button type="submit" class="btn-agregar flex-grow-1" <?php echo $disabled; ?>><i class="fas fa-plus"></i> Agregar</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            <?php endif; endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="caja-oscura sticky-top" style="top: 15px;">
                <div class="d-flex justify-content-between align-items-center mb-3 border-bottom border-secondary pb-2">
                    <h5 class="fw-bold mb-0 text-white"><i class="fas fa-list-ol me-2"></i> Detalle de Comanda</h5>
                    <span class="badge bg-secondary fs-6"><?php echo count($items_comanda); ?> Ítems</span>
                </div>
                
                <form id="form_cocina" action="mandar_cocina.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                    <input type="hidden" name="pedido_id" value="<?php echo $pedido_id; ?>">
                    
                    <table class="tabla-comanda table table-striped mb-4">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 5%;">Coc.</th>
                                <th class="text-center" style="width: 8%;">Cant.</th>
                                <th style="width: 45%;">Producto</th>
                                <th class="text-center" style="width: 15%;">Stock</th>
                                <th class="text-end" style="width: 20%;">Total</th>
                                <th class="text-center" style="width: 7%;">Elim.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($items_comanda)): ?>
                                <tr><td colspan="6" class="text-center py-4 text-muted fw-bold">No hay productos cargados.</td></tr>
                            <?php endif; ?>

                            <?php foreach($items_comanda as $item): ?>
                            <tr>
                                <td class="text-center">
                                    <?php
                                        $va_a_cocina = (int)($item['va_a_cocina'] ?? 1);
                                        $estado_item = $item['estado_cocina'];
                                    ?>
                                    <?php if($estado_item === 'pendiente' && $va_a_cocina === 1): ?>
                                        <span class="badge bg-warning text-dark fw-bold" title="Este producto se envía a cocina"><i class="fas fa-fire me-1"></i>Cocina</span>
                                    <?php elseif($estado_item === 'pendiente' && $va_a_cocina === 0): ?>
                                        <span class="badge bg-secondary fw-bold" title="Este producto no se envía a cocina"><i class="fas fa-glass-martini-alt me-1"></i>Directo</span>
                                    <?php elseif($estado_item === 'preparando'): ?>
                                        <span class="badge bg-primary fw-bold"><i class="fas fa-fire me-1"></i>En cocina</span>
                                    <?php elseif($estado_item === 'entregado'): ?>
                                        <i class="fas fa-check text-success fs-4" title="Listo/entregado"></i>
                                    <?php elseif($estado_item === 'cancelado'): ?>
                                        <span class="badge bg-danger fw-bold">Cancelado</span>
                                    <?php else: ?>
                                        <span class="badge bg-dark border border-secondary"><?php echo htmlspecialchars($estado_item); ?></span>
                                    <?php endif; ?>
                                </td>
                                
                                <td class="text-center fw-bold fs-5 text-primary"><?php echo $item['cantidad']; ?></td>
                                
                                <td>
                                    <span class="fw-bold text-white d-block" style="font-size: 1.05rem;"><?php echo htmlspecialchars($item['producto_nombre']); ?></span>
                                    <span class="text-warning d-block mt-1" style="font-size: 0.85rem;">$<?php echo number_format($item['precio_unitario'], 0, ',', '.'); ?> c/u</span>
                                    
                                    <?php if(!empty($item['notas_cocina'])): ?>
                                        <div class="mt-2 p-2 bg-dark text-warning border border-warning border-opacity-25 rounded fw-bold" style="font-size: 0.9rem;"><i class="fas fa-exclamation-circle me-1"></i> <?php echo htmlspecialchars($item['notas_cocina']); ?></div>
                                    <?php endif; ?>
                                    
                                    <?php if($item['estado_cocina'] == 'pendiente' && (int)($item['va_a_cocina'] ?? 1) === 1): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary mt-2 text-white" onclick='abrirModalNota(<?php echo (int)$item["id"]; ?>, <?php echo js($item["notas_cocina"] ?? ""); ?>)'><i class="fas fa-edit me-1"></i> <?php echo empty($item['notas_cocina']) ? 'Escribir Nota' : 'Editar Nota'; ?></button>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center font-monospace fs-6"><?php echo $item['stock_actual']; ?></td>
                                <td class="text-end fw-bold fs-5 text-white">$<?php echo number_format($item['precio_unitario'] * $item['cantidad'], 0, ',', '.'); ?></td>
                                <td class="text-center"><button type="button" class="btn btn-link text-danger p-0" style="font-size: 1.5rem;" onclick="abrirModalEliminar(<?php echo $item['id']; ?>, <?php echo $item['cantidad']; ?>)"><i class="fas fa-times-circle"></i></button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </form>

                <?php foreach($items_comanda as $item): ?>
                    <form id="form_delete_<?php echo $item['id']; ?>" action="eliminar_item.php" method="POST" style="display:none;">
                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                        <input type="hidden" name="pedido_id" value="<?php echo $pedido_id; ?>">
                        <input type="hidden" name="detalle_id" value="<?php echo $item['id']; ?>">
                    </form>
                <?php endforeach; ?>

                <div class="bg-black p-3 rounded border border-secondary mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <h4 class="text-muted fw-bold mb-0">TOTAL A COBRAR</h4>
                        <h2 class="fw-bold text-success mb-0">$<?php echo number_format($pedido['total'], 0, ',', '.'); ?></h2>
                    </div>
                </div>
                
                <?php if($pedido['tipo_pedido'] == 'delivery' || $pedido['tipo_pedido'] == 'mostrador'): ?>
                    
                    <div class="bg-dark p-3 rounded mb-3 border border-secondary">
                        <label class="text-warning fw-bold mb-2 fs-5">ESTADO DEL PAGO DEL CLIENTE:</label>
                        <select id="metodo_pago_delivery" class="form-select form-select-lg bg-black text-white fw-bold border-warning">
                            <option value="efectivo" <?php echo ($pedido['metodo_pago'] == 'efectivo' || empty($pedido['metodo_pago'])) ? 'selected' : ''; ?>>💵 PAGA AL ENTREGAR (A Cobrar)</option>
                            <option value="transferencia" <?php echo ($pedido['metodo_pago'] == 'transferencia') ? 'selected' : ''; ?>>📲 YA ABONÓ (Transferencia)</option>
                            <option value="mercadopago" <?php echo ($pedido['metodo_pago'] == 'mercadopago') ? 'selected' : ''; ?>>📱 YA ABONÓ (MercadoPago)</option>
                        </select>
                    </div>
                    
                    <div class="row g-2">
                        <div class="col-12">
                            <button type="button" onclick="enviarACocinaDelivery()" class="btn btn-primary w-100 btn-accion-grande py-3 shadow-sm">
                                <i class="fas fa-fire me-2"></i> ENVIAR / CONFIRMAR Y VOLVER AL PANEL
                            </button>
                        </div>
                    </div>

                <?php else: ?>
                    <div class="row g-3">
                        <div class="<?php echo hasPermission('caja_operativa') ? 'col-6' : 'col-12'; ?>">
                            <button type="submit" form="form_cocina" class="btn btn-primary w-100 btn-accion-grande"><i class="fas fa-fire me-2"></i> Enviar / Confirmar</button>
                        </div>
                        <?php if (hasPermission('caja_operativa')): ?>
                        <div class="col-6">
                            <a href="cobrar_mesa.php?pedido_id=<?php echo $pedido_id; ?>" class="btn btn-success w-100 btn-accion-grande d-flex align-items-center justify-content-center"><i class="fas fa-cash-register me-2"></i> Cobrar Mesa</a>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalNota" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form id="form_nota" action="guardar_nota.php" method="POST" class="modal-content dark">
            <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
            <input type="hidden" name="pedido_id" value="<?php echo $pedido_id; ?>">
            <input type="hidden" name="detalle_id" id="nota_detalle_id">
            <div class="modal-header border-bottom border-secondary">
                <h5 class="modal-title fw-bold">Modificar Nota de Cocina</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label fw-bold text-muted">Texto de la nota:</label>
                <textarea name="notas" id="nota_texto" class="form-control" rows="3"></textarea>
            </div>
            <div class="modal-footer border-top border-secondary d-flex justify-content-between">
                <button type="button" class="btn btn-danger fw-bold" onclick="document.getElementById('nota_texto').value=''; document.getElementById('form_nota').submit();"><i class="fas fa-trash-alt me-1"></i> Borrar</button>
                <div>
                    <button type="button" class="btn btn-secondary fw-bold" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold">Guardar</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalEliminar" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content dark border-danger border-opacity-50">
            <div class="modal-body text-center p-4">
                <i class="fas fa-trash-alt text-danger mb-3" style="font-size: 3rem;"></i>
                <h5 class="fw-bold mb-2 text-white">¿Quitar producto?</h5>
                <div class="mb-4 d-flex flex-column align-items-center">
                    <label class="text-warning fw-bold mb-2">Cantidad a borrar:</label>
                    <input type="number" id="input_cantidad_eliminar" class="form-control text-center bg-black text-white fw-bold" style="width: 80px;" min="1" value="1">
                </div>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-secondary fw-bold" data-bs-dismiss="modal">CANCELAR</button>
                    <button type="button" class="btn btn-danger fw-bold" onclick="ejecutarEliminacion()">ELIMINAR</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function abrirModalNota(id, texto) {
    document.getElementById('nota_detalle_id').value = id;
    document.getElementById('nota_texto').value = texto; 
    new bootstrap.Modal(document.getElementById('modalNota')).show();
}

let itemAEliminar = null;
function abrirModalEliminar(id, cantidadMax) {
    itemAEliminar = id;
    document.getElementById('input_cantidad_eliminar').max = cantidadMax;
    document.getElementById('input_cantidad_eliminar').value = cantidadMax;
    new bootstrap.Modal(document.getElementById('modalEliminar')).show();
}

function ejecutarEliminacion() {
    if(itemAEliminar) {
        let form = document.getElementById('form_delete_' + itemAEliminar);
        let cant = document.getElementById('input_cantidad_eliminar').value;
        let inputCant = document.createElement('input');
        inputCant.type = 'hidden';
        inputCant.name = 'cantidad_remover';
        inputCant.value = cant;
        form.appendChild(inputCant);
        form.submit();
    }
}

// NUEVA FUNCIÓN PARA ENVIAR Y GRABAR PAGO
function enviarACocinaDelivery() {
    let metodoSelect = document.getElementById('metodo_pago_delivery');
    if (metodoSelect) {
        let formData = new FormData();
        formData.append('ajax_metodo_pago', '1');
        formData.append('pedido_id', '<?php echo $pedido_id; ?>');
        formData.append('metodo', metodoSelect.value);
        formData.append('csrf_token', '<?php echo $token_seguridad; ?>');
        
        fetch('comanda.php?pedido_id=<?php echo $pedido_id; ?>', {
            method: 'POST',
            body: formData
        }).then(() => {
            document.getElementById('form_cocina').submit();
        }).catch(() => {
            document.getElementById('form_cocina').submit();
        });
    }
}

document.addEventListener("DOMContentLoaded", function() {
    var triggerTabList = [].slice.call(document.querySelectorAll('#pills-tab button[data-bs-toggle="pill"]'));
    var lastTab = sessionStorage.getItem('lastTabComanda_<?php echo $pedido_id; ?>');
    if (lastTab) {
        var tabElement = document.querySelector('[data-bs-target="' + lastTab + '"]');
        if (tabElement) {
            document.querySelectorAll('#pills-tab button').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('show', 'active'));
            tabElement.classList.add('active');
            document.querySelector(lastTab).classList.add('show', 'active');
        }
    }
    triggerTabList.forEach(function (triggerEl) {
        triggerEl.addEventListener('shown.bs.tab', function (event) {
            sessionStorage.setItem('lastTabComanda_<?php echo $pedido_id; ?>', event.target.getAttribute('data-bs-target'));
        });
    });
});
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
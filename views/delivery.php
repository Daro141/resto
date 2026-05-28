<?php
// /views/delivery.php

require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('caja_operativa', $conn);
require_once '../includes/header.php';

try {
    $stmtPedidos = $conn->query("
        SELECT * FROM pedidos 
        WHERE tipo_pedido IN ('delivery', 'mostrador') AND estado IN ('abierto', 'en_camino')
        ORDER BY estado ASC, fecha_apertura DESC
    ");
    $pedidos = $stmtPedidos->fetchAll(PDO::FETCH_ASSOC);

    $stmtItems = $conn->query("
        SELECT dp.pedido_id, dp.cantidad, prod.nombre 
        FROM detalle_pedidos dp
        JOIN productos prod ON dp.producto_id = prod.id
        JOIN pedidos p ON dp.pedido_id = p.id
        WHERE p.tipo_pedido IN ('delivery', 'mostrador') AND p.estado IN ('abierto', 'en_camino')
    ");
    $items_crudos = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    $items_por_pedido = [];
    foreach($items_crudos as $item) {
        $items_por_pedido[$item['pedido_id']][] = $item;
    }

    $clientes_agenda = $conn->query("SELECT * FROM clientes ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) { die("Error de base de datos."); }
?>

<style>
    body, html, main, .bg-light, .bg-white { background-color: #000000 !important; color: #ffffff !important; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
    .panel-pedido { background-color: #111111 !important; border-radius: 8px; border: 2px solid #333333 !important; box-shadow: 0 4px 10px rgba(0,0,0,0.8) !important; }
    .panel-pedido .card-header { background-color: #1a1a1a !important; border-bottom: 2px solid #333333 !important; }
    .panel-pedido .card-footer { background-color: #1a1a1a !important; border-top: 2px solid #333333 !important; }
    .borde-top-abierto { border-top: 4px solid #ffc107 !important; }
    .borde-top-encamino { border-top: 4px solid #0d6efd !important; }
    .lista-items-dark { background-color: #000000 !important; border: 2px solid #444444; border-radius: 6px; color: #ffffff; }
    .lista-items-dark li { border-bottom: 1px solid #333333 !important; font-size: 1.1rem; font-weight: bold; }
    .lista-items-dark li:last-child { border-bottom: none !important; }
    .modal-content.dark { background-color: #111111 !important; color: #ffffff !important; border: 2px solid #555555 !important; }
    .modal-content.dark .modal-header { border-bottom: 2px solid #333333 !important; background-color: #1a1a1a !important; }
    .modal-content.dark .modal-footer { border-top: 2px solid #333333 !important; background-color: #1a1a1a !important; }
    .modal-content.dark .form-control, .modal-content.dark .form-select { background-color: #000000 !important; color: #ffffff !important; border: 2px solid #555555 !important; font-size: 1.2rem; font-weight: bold; padding: 12px; }
    .modal-content.dark .form-control:focus, .modal-content.dark .form-select:focus { border-color: #0d6efd !important; box-shadow: none; }
    .modal-content.dark .form-label { color: #00ffff !important; font-weight: 900; text-transform: uppercase; }
    .form-check-input { width: 1.5rem; height: 1.5rem; background-color: #000; border: 2px solid #777; cursor: pointer; }
    .form-check-input:checked { background-color: #10b981; border-color: #10b981; }
    .table-dark-custom { width: 100%; color: #ffffff; border-collapse: collapse; }
    .table-dark-custom thead th { background-color: #222222 !important; color: #00ffff !important; border-bottom: 3px solid #555555 !important; font-size: 1.1rem; font-weight: 900; text-transform: uppercase; padding: 15px 10px; position: sticky; top: 0; z-index: 10; }
    .table-dark-custom tbody tr:nth-of-type(odd) td { background-color: #111111 !important; }
    .table-dark-custom tbody tr:nth-of-type(even) td { background-color: #1a1a1a !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #333333 !important; vertical-align: middle; padding: 15px 10px; }
    .alert-dark-custom { background-color: #111111; border: 2px solid #198754; color: #fff; font-weight: bold; font-size: 1.2rem; }
    .text-success-fluor { color: #00ff00 !important; }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4 border-bottom border-secondary pb-3">
        <h2 class="fw-bold text-white m-0" style="font-size: 2.2rem;">🛵 PANEL DE DELIVERY Y MOSTRADOR</h2>
        <button type="button" class="btn btn-warning fw-bold fs-5 shadow-sm px-4 py-2" data-bs-toggle="modal" data-bs-target="#modalNuevoDelivery">+ NUEVO PEDIDO</button>
    </div>

    <?php if(isset($_GET['pago']) && $_GET['pago'] == 'exitoso'): ?>
        <div class="alert alert-dark-custom alert-dismissible fade show shadow-sm rounded-3" role="alert">
            <i class="fas fa-check-circle text-success-fluor me-2"></i> <strong>¡COBRO REGISTRADO!</strong> La venta se cerró correctamente.
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <?php if(empty($pedidos)): ?>
            <div class="col-12 text-center mt-5"><h3 class="text-secondary fw-bold">NO HAY PEDIDOS ACTIVOS.</h3></div>
        <?php endif; ?>

        <?php foreach($pedidos as $p): 
            $es_delivery = (strtolower($p['tipo_pedido']) == 'delivery' || strtolower($p['tipo_pedido']) == 'moto');
            $estado = $p['estado'] ?? 'abierto';
            $es_mostrador = (strtolower($p['tipo_pedido']) == 'mostrador');
            
            // ANALIZAMOS EL MÉTODO DE PAGO
            $metodo_pago = $p['metodo_pago'] ?? 'efectivo';
            $esta_pagado_anticipado = in_array($metodo_pago, ['transferencia', 'mercadopago']);

            $clase_borde = "borde-top-abierto"; 
            $badge_estado = '<span class="badge bg-dark border border-secondary fs-6">' . strtoupper($p['tipo_pedido']) . '</span>';

            if ($estado === 'en_camino') {
                $clase_borde = "borde-top-encamino"; 
                $badge_estado = '<span class="badge bg-primary text-white border border-primary fs-6">🛵 EN CAMINO</span>';
            }
        ?>
            <div class="col-12 col-md-6 col-lg-4 col-xl-3">
                <div class="card panel-pedido h-100 <?php echo $clase_borde; ?>">
                    <div class="card-header d-flex justify-content-between align-items-center py-3">
                        <?php echo $badge_estado; ?>
                        <span class="text-info fw-bold fs-5">#<?php echo $p['id']; ?></span>
                    </div>
                    
                    <div class="card-body pb-2">
                        <h3 class="fw-bold text-white mb-2 text-uppercase"><?php echo htmlspecialchars($p['cliente_nombre'] ?? 'SIN NOMBRE'); ?></h3>
                        <?php if(!empty($p['cliente_direccion'])): ?>
                            <p class="text-white fs-6 mb-1"><i class="fas fa-map-marker-alt text-danger me-2"></i><?php echo htmlspecialchars($p['cliente_direccion']); ?></p>
                        <?php endif; ?>
                        <?php if(!empty($p['cliente_telefono'])): ?>
                            <p class="text-warning fs-6 fw-bold mb-3"><i class="fas fa-phone-alt me-2"></i><?php echo htmlspecialchars($p['cliente_telefono']); ?></p>
                        <?php endif; ?>

                        <h2 class="fw-bold text-success-fluor mb-3" style="font-size: 2.5rem;">$<?php echo number_format($p['total'], 0, ',', '.'); ?></h2>

                        <?php if($es_delivery): ?>
                            <?php if($estado === 'abierto'): ?>
                                <?php if($esta_pagado_anticipado): ?>
                                    <div class="mb-3 border-bottom border-secondary pb-3">
                                        <div class="bg-success text-white text-center fw-bold py-2 rounded fs-5 border border-light shadow-sm">✅ PAGO ANTICIPADO (<?php echo strtoupper($metodo_pago); ?>)</div>
                                    </div>
                                <?php else: ?>
                                    <div class="mb-3 border-bottom border-secondary pb-3">
                                        <div class="bg-danger text-white text-center fw-bold py-2 rounded fs-5 border border-light shadow-sm">⚠️ A COBRAR EN DOMICILIO</div>
                                    </div>
                                <?php endif; ?>
                            <?php elseif ($estado === 'en_camino'): ?>
                                <div class="mb-3 border-bottom border-secondary pb-3">
                                    <div class="bg-primary text-white text-center fw-bold py-2 rounded fs-5 border border-light">🛵 MOTORISTA DESPACHADO</div>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="border-bottom border-secondary pb-2 mb-3"></div>
                        <?php endif; ?>

                        <div class="lista-items-dark p-2 mb-2" style="max-height: 150px; overflow-y: auto; scrollbar-width: thin;">
                            <ul class="list-unstyled m-0">
                                <?php 
                                if(isset($items_por_pedido[$p['id']])) {
                                    foreach($items_por_pedido[$p['id']] as $it) {
                                        echo "<li class='pb-2 mb-2'><span class='text-info me-2'>{$it['cantidad']}x</span> " . htmlspecialchars($it['nombre']) . "</li>";
                                    }
                                } else {
                                    echo "<li class='text-secondary fst-italic'>Comanda vacía...</li>";
                                }
                                ?>
                            </ul>
                        </div>
                    </div>
                    
                    <div class="card-footer py-3">
                        <div class="row g-2">
                            <?php if($estado === 'abierto'): ?>
                                <div class="col-6">
                                    <a href="comanda.php?pedido_id=<?php echo $p['id']; ?>" class="btn btn-outline-info w-100 fw-bold fs-5 py-2">MODIFICAR</a>
                                </div>
                                <div class="col-6">
                                    <button type="button" class="btn btn-secondary w-100 fw-bold fs-5 py-2" data-bs-toggle="collapse" data-bs-target="#opciones_pago_<?php echo $p['id']; ?>">GESTIONAR ▼</button>
                                </div>

                                <div class="col-12 collapse mt-2" id="opciones_pago_<?php echo $p['id']; ?>">
                                    <div class="p-3 bg-black rounded-3 border border-secondary">
                                        <?php if($es_delivery): ?>
                                            <?php if($esta_pagado_anticipado): ?>
                                                <button type="button" class="btn btn-success w-100 fw-bold fs-5 py-3" onclick="abrirCobroRapido(<?php echo $p['id']; ?>, <?php echo $p['total']; ?>, '<?php echo $metodo_pago; ?>', true)">✅ IMPRIMIR Y CERRAR VENTA</button>
                                            <?php else: ?>
                                                <button type="button" onclick="despacharPedido(<?php echo $p['id']; ?>)" class="btn btn-danger w-100 fw-bold mb-3 fs-5 py-2">🛵 DESPACHAR (A Cobrar)</button>
                                            <?php endif; ?>
                                        <?php elseif($es_mostrador): ?>
                                            <button type="button" class="btn btn-success w-100 fw-bold fs-5 py-2" onclick="abrirCobroRapido(<?php echo $p['id']; ?>, <?php echo $p['total']; ?>, '<?php echo $metodo_pago; ?>', true)">💲 COBRAR Y CERRAR</button>
                                        <?php endif; ?>
                                    </div>
                                </div>

                            <?php elseif($estado === 'en_camino'): ?>
                                <div class="col-12 col-md-4">
                                    <a href="comanda.php?pedido_id=<?php echo $p['id']; ?>" class="btn btn-outline-secondary w-100 fw-bold fs-5 py-2">MODIFICAR</a>
                                </div>
                                <div class="col-12 col-md-8">
                                    <button type="button" class="btn btn-success w-100 fw-bold fs-5 py-2" onclick="abrirCobroRapido(<?php echo $p['id']; ?>, <?php echo $p['total']; ?>, 'efectivo', false)">💲 RINDIÓ DINERO</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="modal fade" id="modalNuevoDelivery" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="guardar_delivery.php" method="POST" class="modal-content dark shadow-lg">
            <div class="modal-header border-0 py-3">
                <h4 class="modal-title fw-bold text-warning m-0">🛵 CARGAR NUEVO PEDIDO</h4>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body p-4">
                <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">

                <button type="button" class="btn btn-primary w-100 fw-bold shadow-sm mb-4 fs-5 py-3" data-bs-target="#modalBuscarCliente" data-bs-toggle="modal">
                    <i class="fas fa-search me-2"></i> BUSCAR EN AGENDA DE CLIENTES
                </button>

                <div class="mb-4">
                    <label class="form-label">Tipo de Pedido</label>
                    <select name="tipo_pedido" class="form-select border-warning text-warning" required>
                        <option value="delivery" selected>MOTO / DELIVERY</option>
                        <option value="mostrador">RETIRA POR MOSTRADOR (TAKEAWAY)</option>
                    </select>
                </div>
                
                <div class="mb-4">
                    <label class="form-label">Nombre del Cliente</label>
                    <input type="text" id="input_nombre" name="cliente_nombre" class="form-control" required placeholder="EJ: JUAN PÉREZ">
                </div>
                
                <div class="mb-4">
                    <label class="form-label">Teléfono</label>
                    <input type="text" id="input_telefono" name="cliente_telefono" class="form-control text-warning" placeholder="OPCIONAL">
                </div>
                
                <div class="mb-4">
                    <label class="form-label">Dirección de Envío</label>
                    <textarea id="input_direccion" name="cliente_direccion" class="form-control" rows="2" placeholder="REQUERIDO SI ES POR MOTO..."></textarea>
                </div>

                <div class="form-check d-flex align-items-center bg-black p-3 border border-secondary rounded mt-4">
                    <input class="form-check-input mt-0 me-3" type="checkbox" name="guardar_cliente" value="1" id="chkGuardarCliente">
                    <div>
                        <label class="form-check-label fw-bold text-white fs-5" for="chkGuardarCliente" style="cursor: pointer;">
                            💾 GUARDAR COMO CLIENTE FRECUENTE
                        </label>
                        <small class="d-block text-secondary mt-1 fw-bold">Quedará agendado para futuros pedidos.</small>
                    </div>
                </div>

            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary fw-bold fs-5 px-4" data-bs-dismiss="modal">CANCELAR</button>
                <button type="submit" class="btn btn-warning text-black fw-bold fs-5 px-4">CREAR COMANDA</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalBuscarCliente" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content dark shadow-lg">
            <div class="modal-header py-3">
                <h4 class="modal-title fw-bold text-info m-0"><i class="fas fa-address-book me-2"></i> AGENDA DE CLIENTES</h4>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                
                <input type="text" id="buscadorClientes" class="form-control mb-4 border-info text-info" placeholder="TIPEÁ UN NOMBRE O TELÉFONO..." onkeyup="filtrarClientes()">
                
                <div class="table-responsive border border-secondary rounded" style="max-height: 400px; overflow-y: auto; scrollbar-width: thin;">
                    <table class="table-dark-custom">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>NOMBRE</th>
                                <th>TELÉFONO</th>
                                <th>DIRECCIÓN</th>
                                <th class="text-end pe-3">ACCIÓN</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($clientes_agenda)): ?>
                                <tr><td colspan="5" class="text-center py-5 fw-bold fs-4 text-secondary">LA AGENDA ESTÁ VACÍA.</td></tr>
                            <?php else: ?>
                                <?php foreach($clientes_agenda as $c): ?>
                                <tr class="fila-cliente">
                                    <td class="fw-bold text-info fs-5">#<?php echo $c['id']; ?></td>
                                    <td class="fw-bold text-white fs-5"><?php echo htmlspecialchars($c['nombre']); ?></td>
                                    <td class="text-warning fw-bold fs-5"><?php echo htmlspecialchars($c['telefono']); ?></td>
                                    <td class="text-light"><?php echo htmlspecialchars($c['direccion']); ?></td>
                                    <td class="text-end pe-3">
                                        <button type="button" class="btn btn-success fw-bold fs-6 px-4" 
                                            onclick='seleccionarCliente(<?php echo js($c["nombre"]); ?>, <?php echo js($c["telefono"]); ?>, <?php echo js($c["direccion"]); ?>)'>
                                            ✔ ELEGIR
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary fw-bold fs-5" data-bs-target="#modalNuevoDelivery" data-bs-toggle="modal">⬅ VOLVER AL PEDIDO</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCobroRapido" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content dark border-success">
            <form id="form_cobro_rapido" class="m-0">
                <div class="modal-header border-0 py-3">
                    <h4 class="modal-title fw-bold text-success-fluor m-0">✅ CONFIRMAR COBRO</h4>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4 text-center">
                    <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                    <input type="hidden" name="pedido_id" id="cobro_rapido_pedido_id">
                    <input type="hidden" name="origen" value="delivery">
                    <input type="hidden" name="propina" value="0">
                    <input type="hidden" name="propina_para" value="comun">

                    <h1 class="fw-bold text-success-fluor mb-4" id="cobro_rapido_total_txt" style="font-size: 3rem;">$0</h1>

                    <label class="form-label">Rendir con:</label>
                    <select name="metodo_pago" id="cobro_rapido_metodo_pago" class="form-select border-success text-success-fluor text-center mb-3">
                        <option value="transferencia">📲 TRANSFERENCIA BANCARIA</option>
                        <option value="mercadopago">📱 MERCADOPAGO</option>
                        <option value="efectivo" selected>💵 EFECTIVO EN MANO</option>
                    </select>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" id="btn_ejecutar_cobro" onclick="ejecutarCobroRapido()" class="btn btn-success w-100 fw-bold fs-5 py-3 shadow-sm">CERRAR VENTA</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function filtrarClientes() {
    let input = document.getElementById('buscadorClientes').value.toLowerCase();
    let filas = document.querySelectorAll('.fila-cliente');
    filas.forEach(fila => {
        let texto = fila.innerText.toLowerCase();
        fila.style.display = texto.includes(input) ? '' : 'none';
    });
}

function seleccionarCliente(nombre, telefono, direccion) {
    document.getElementById('input_nombre').value = nombre;
    document.getElementById('input_telefono').value = telefono;
    document.getElementById('input_direccion').value = direccion;
    document.getElementById('chkGuardarCliente').checked = false;

    var modalBuscar = bootstrap.Modal.getInstance(document.getElementById('modalBuscarCliente'));
    modalBuscar.hide();
    var modalNuevo = new bootstrap.Modal(document.getElementById('modalNuevoDelivery'));
    modalNuevo.show();
}

function despacharPedido(idPedido) {
    if (confirm('¿Confirmás el despacho? El pedido pasará a estado \'En Camino\' y se abrirá el ticket.')) {
        window.open('imprimir_ticket.php?pedido_id=' + idPedido + '&estado_delivery=cobrar', '_blank');
        let form = new FormData();
        form.append('accion', 'despachar');
        form.append('pedido_id', idPedido);
        form.append('csrf_token', '<?php echo $token_seguridad; ?>');
        fetch('ajax_delivery.php', { method: 'POST', body: form })
        .then(response => response.json())
        .then(data => {
            if (data.exito) { setTimeout(() => { window.location.href = 'delivery.php'; }, 400); } 
            else { alert('Error: ' + data.mensaje); }
        }).catch(error => { alert('Error: ' + error); });
    }
}

// VARIABLE GLOBAL PARA SABER SI HAY QUE IMPRIMIR
let ticketParaImprimir = true;

function abrirCobroRapido(id, total, metodoDefecto, imprimirTicket) {
    document.getElementById('cobro_rapido_pedido_id').value = id;
    document.getElementById('cobro_rapido_total_txt').innerText = '$' + total.toLocaleString('es-AR');
    document.getElementById('cobro_rapido_metodo_pago').value = metodoDefecto;
    
    // Asignamos a la variable global lo que nos pasaron desde el botón
    ticketParaImprimir = imprimirTicket; 

    new bootstrap.Modal(document.getElementById('modalCobroRapido')).show();
}

function ejecutarCobroRapido() {
    let id = document.getElementById('cobro_rapido_pedido_id').value;
    let metodo = document.getElementById('cobro_rapido_metodo_pago').value;
    let form = document.getElementById('form_cobro_rapido');
    let formData = new FormData(form);
    
    let btn = document.getElementById('btn_ejecutar_cobro');
    if(btn) btn.disabled = true;

    fetch('procesar_pago.php', {
        method: 'POST',
        body: formData,
        headers: {'X-Requested-With': 'fetch'}
    })
    .then(async response => {
        if (!response.ok) {
            const texto = await response.text();
            throw new Error(texto || 'No se pudo registrar el cobro.');
        }
        // SI ES VERDADERO, ABRE LA PESTAÑA DEL TICKET. SI ES FALSO, LO IGNORA
        if (ticketParaImprimir) {
            window.open('imprimir_ticket.php?pedido_id=' + id + '&estado_delivery=pagado&metodo=' + metodo, '_blank');
        }
        window.location.href = 'delivery.php?pago=exitoso';
    })
    .catch(error => {
        alert('Error al registrar el cobro: ' + error.message);
        if(btn) btn.disabled = false;
    });
}
</script>

<?php if(isset($_GET['print_id'])): ?>
<script>
    window.addEventListener('DOMContentLoaded', (event) => {
        window.open('imprimir_ticket.php?pedido_id=<?php echo isset($_GET['print_id']) ? (int)$_GET['print_id'] : 0; ?>&estado_delivery=pagado', '_blank');
    });
</script>
<?php endif; ?>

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
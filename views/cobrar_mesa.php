<?php
// /views/cobrar_mesa.php
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

requirePermission('caja_operativa', $conn);

$stmtTurnoCajero = $conn->prepare("SELECT id FROM turnos_caja WHERE usuario_id = ? AND estado = 'abierto' ORDER BY id DESC LIMIT 1");
$stmtTurnoCajero->execute([(int)$_SESSION['usuario_id']]);
$hay_turno_abierto = (bool)$stmtTurnoCajero->fetchColumn();

require_once '../includes/header.php'; 

if (!isset($_GET['pedido_id']) || !is_numeric($_GET['pedido_id'])) { 
    die("<div class='container mt-5'><div class='alert alert-danger bg-dark text-white border-danger'>Error: Pedido no válido.</div></div>"); 
}

$pedido_id = (int)$_GET['pedido_id'];

try {
    $stmt = $conn->prepare("SELECT p.*, m.numero as mesa_numero FROM pedidos p LEFT JOIN mesas m ON p.mesa_id = m.id WHERE p.id = :pid");
    $stmt->execute([':pid' => $pedido_id]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) { die("<div class='container mt-5'><div class='alert alert-danger bg-dark text-white border-danger'>Pedido no encontrado.</div></div>"); }
    
    if (in_array($pedido['estado'], ['cerrado', 'pagado'])) {
        header("Location: salon.php");
        exit;
    }

    $stmtItems = $conn->prepare("SELECT dp.*, prod.nombre as producto_nombre, prod.precio as precio_actual 
                                 FROM detalle_pedidos dp 
                                 JOIN productos prod ON dp.producto_id = prod.id 
                                 WHERE dp.pedido_id = :pid AND dp.estado_cocina != 'cancelado'");
    $stmtItems->execute([':pid' => $pedido_id]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    $stmtUsers = $conn->query("SELECT username FROM usuarios WHERE estado = 'activo' ORDER BY username ASC");
    $lista_usuarios = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Error de base de datos.");
}
?>

<style>
    /* --- FONDO NEGRO PURO --- */
    body, html, main, .bg-light, .bg-white {
        background-color: #000000 !important; 
        color: #ffffff !important;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    }

    .panel-oscuro {
        background-color: #111111; 
        border-radius: 8px;
        border: 1px solid #333;
    }

    /* Ticket Izquierdo */
    .ticket-item {
        border-bottom: 1px dashed #333;
        padding: 10px 0;
        font-size: 1.1rem;
    }

    /* --- BOTONES GIGANTES DE MÉTODO DE PAGO --- */
    .btn-metodo {
        background-color: #1a1a1a;
        border: 2px solid #444;
        color: #fff;
        padding: 15px;
        border-radius: 8px;
        font-size: 1.1rem;
        font-weight: 900;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s;
        text-transform: uppercase;
    }
    .btn-metodo:hover { border-color: #0d6efd; }
    .btn-metodo.active {
        background-color: #0d6efd;
        border-color: #0d6efd;
        color: #fff;
        box-shadow: 0 0 15px rgba(13, 110, 253, 0.4);
    }

    /* Inputs Tácticos */
    .input-rapido {
        background-color: #000000 !important;
        color: #ffffff !important;
        border: 2px solid #444 !important;
        font-size: 1.5rem !important;
        font-weight: 900 !important;
        text-align: center;
    }
    .input-rapido:focus { box-shadow: none; border-color: #0d6efd !important; }

    /* Total Gigante */
    .total-display {
        font-size: 5rem;
        font-weight: 900;
        color: #00ff00; /* Verde Flúor */
        line-height: 1;
        text-shadow: 0 0 20px rgba(0, 255, 0, 0.2);
    }

    .btn-accion-gigante {
        font-size: 1.5rem;
        font-weight: 900;
        padding: 20px;
        text-transform: uppercase;
        border-radius: 8px;
        letter-spacing: 1px;
    }
</style>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<div class="container-fluid px-4 py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro p-3 border-secondary">
        <h2 class="fw-bold m-0 text-white">
            <i class="fas fa-cash-register text-primary me-2"></i>
            <?php echo ($pedido['tipo_pedido'] == 'salon') ? "COBRANDO MESA " . $pedido['mesa_numero'] : "COBRANDO " . strtoupper($pedido['tipo_pedido']); ?>
        </h2>
        <a href="<?php echo ($pedido['tipo_pedido'] == 'salon') ? 'salon.php' : 'delivery.php'; ?>" class="btn btn-outline-secondary text-white fw-bold fs-5 px-4">⬅ CANCELAR</a>
    </div>

    <?php if(!$hay_turno_abierto): ?>
        <div class="alert bg-black border border-danger text-danger fw-bold fs-5">
            ⚠️ Para cobrar primero tenés que abrir tu turno en Caja.
            <a href="caja.php" class="btn btn-danger btn-sm fw-bold ms-2">ABRIR CAJA</a>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="panel-oscuro p-4 h-100 d-flex flex-column">
                <h5 class="fw-bold text-secondary text-center mb-3 border-bottom border-dark pb-2">DETALLE DEL CONSUMO</h5>
                
                <div class="flex-grow-1 overflow-auto" style="max-height: 500px; scrollbar-width: none;">
                    <?php foreach($items as $it): $subt = $it['cantidad'] * $it['precio_unitario']; ?>
                        <div class="ticket-item d-flex justify-content-between">
                            <div>
                                <span class="text-info fw-bold me-1"><?php echo $it['cantidad']; ?>x</span>
                                <span class="fw-bold text-white"><?php echo htmlspecialchars($it['producto_nombre']); ?></span>
                            </div>
                            <span class="fw-bold text-white">$<?php echo number_format($subt, 0, ',', '.'); ?></span>
                        </div>
                    <?php endforeach; ?>
                    
                    <div id="renglon_descuento" class="ticket-item d-flex justify-content-between text-warning d-none">
                        <span class="fw-bold"><i class="fas fa-tags me-1"></i> Descuento</span>
                        <span class="fw-bold" id="txt_ticket_desc">-$0</span>
                    </div>
                    <div id="renglon_propina" class="ticket-item d-flex justify-content-between text-info d-none">
                        <span class="fw-bold"><i class="fas fa-star me-1"></i> Propina</span>
                        <span class="fw-bold" id="txt_ticket_prop">+$0</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <form id="form_cobro" action="procesar_pago.php" method="POST" class="panel-oscuro p-4 h-100 d-flex flex-column border-0">
                <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                <input type="hidden" name="pedido_id" value="<?php echo $pedido_id; ?>">
                <input type="hidden" name="origen" value="mesa">
                <input type="hidden" name="metodo_pago" id="metodo_pago" value="efectivo"> 
                <input type="hidden" name="descuento" id="input_descuento_hidden" value="0">
                <input type="hidden" name="propina" id="input_propina_hidden" value="0">

                <div class="text-center mb-4 pb-4 border-bottom border-dark">
                    <span class="text-secondary fw-bold fs-4 d-block mb-1">TOTAL A COBRAR</span>
                    <div class="total-display">$<span id="monto_total"><?php echo number_format($pedido['total'], 0, ',', '.'); ?></span></div>
                </div>

                <div class="mb-4 pb-4 border-bottom border-dark">
                    <label class="text-secondary fw-bold mb-3 fs-6 d-block">1. SELECCIONAR MÉTODO DE PAGO</label>
                    <div class="row g-2">
                        <div class="col-6 col-md-3">
                            <div class="btn-metodo active" id="btn_efectivo" onclick="seleccionarMetodo('efectivo')">
                                <i class="fas fa-money-bill-wave d-block fs-3 mb-1"></i> EFECTIVO
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="btn-metodo" id="btn_transferencia" onclick="seleccionarMetodo('transferencia')">
                                <i class="fas fa-exchange-alt d-block fs-3 mb-1"></i> TRANSF.
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="btn-metodo" id="btn_mercadopago" onclick="seleccionarMetodo('mercadopago')">
                                <i class="fas fa-mobile-alt d-block fs-3 mb-1"></i> MPAGO
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="btn-metodo" id="btn_tarjeta" onclick="seleccionarMetodo('tarjeta')">
                                <i class="fas fa-credit-card d-block fs-3 mb-1"></i> TARJETA
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-4 pb-4 border-bottom border-dark">
                    <label class="text-secondary fw-bold mb-3 fs-6 d-block">2. AJUSTES EXTRAS (Opcional)</label>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="input-group">
                                <button class="btn btn-warning fw-bold fs-5 px-3" type="button" onclick="aplicarDescuento(10)">10% OFF</button>
                                <input type="number" id="input_desc" class="form-control input-rapido border-warning text-warning" placeholder="% Desc." oninput="calcularTodo()" min="0" max="100">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="input-group mb-1">
                                <button class="btn btn-info fw-bold fs-5 px-3" type="button" onclick="aplicarPropina(10)">+ 10%</button>
                                <input type="number" id="input_prop" class="form-control input-rapido border-info text-info" placeholder="Propina libre $" oninput="calcularTodo()" min="0">
                            </div>
                            <select name="propina_para" id="propina_para" class="form-select form-select-sm bg-black text-white fw-bold border-secondary w-100 mt-2" onchange="calcularTodo()">
                                <option value="comun">🌟 Fondo Común (Se reparte)</option>
                                <option value="delivery">🛵 Delivery / App Externa</option>
                                <?php if(!empty($pedido['mozo_nombre'])): ?>
                                    <option value="<?php echo htmlspecialchars($pedido['mozo_nombre']); ?>" selected>👤 Mozo: <?php echo htmlspecialchars($pedido['mozo_nombre']); ?></option>
                                <?php endif; ?>
                                <optgroup label="Asignar a un empleado específico:">
                                    <?php foreach($lista_usuarios as $u): ?>
                                        <option value="<?php echo htmlspecialchars($u['username']); ?>">👉 <?php echo htmlspecialchars($u['username']); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row align-items-center mb-4">
                    <div class="col-md-6">
                        <input type="text" id="paga_con" class="form-control input-rapido py-3" placeholder="Paga con: $..." oninput="calcularTodo()">
                    </div>
                    <div class="col-md-6 text-center">
                        <span class="text-secondary fw-bold fs-5 me-2">Vuelto:</span>
                        <span id="vuelto_txt" class="text-white fw-bold" style="font-size: 2.5rem;">$0</span>
                    </div>
                </div>

                <div class="mt-auto row g-3">
                    <div class="col-md-4">
                        <a href="#" id="link_imprimir" target="_blank" class="btn btn-outline-secondary text-white w-100 btn-accion-gigante border-2">
                            <i class="fas fa-print"></i> TICKET
                        </a>
                    </div>
                    <div class="col-md-8">
                        <button type="submit" id="btn_ejecutar_cobro" class="btn btn-success w-100 btn-accion-gigante border-0 shadow" <?php echo !$hay_turno_abierto ? 'disabled' : ''; ?>>
                            <i class="fas fa-check-circle me-2"></i> COBRAR
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const subtotalBase = <?php echo $pedido['total']; ?>;

// --- 1. SELECCIÓN DE MÉTODO DE PAGO CON 1 CLIC ---
function seleccionarMetodo(metodo) {
    document.querySelectorAll('.btn-metodo').forEach(b => b.classList.remove('active'));
    document.getElementById('btn_' + metodo).classList.add('active');
    document.getElementById('metodo_pago').value = metodo;
    calcularTodo();
}

// --- 2. BOTONES RÁPIDOS ---
function aplicarDescuento(porcentaje) {
    // Ahora simplemente escribimos el número en la caja de texto
    document.getElementById('input_desc').value = porcentaje;
    calcularTodo();
}

function aplicarPropina(porcentaje) {
    let propinaCalc = subtotalBase * (porcentaje / 100);
    document.getElementById('input_prop').value = Math.round(propinaCalc);
    calcularTodo();
}

// Formatear visualmente el campo de "Paga Con"
document.getElementById('paga_con').addEventListener('keyup', function(e) {
    let val = this.value.replace(/\D/g, '');
    if(val) { this.value = '$ ' + parseInt(val).toLocaleString('es-AR'); } 
    else { this.value = ''; }
});

// --- 3. EL CEREBRO MATEMÁTICO CENTRAL ---
function calcularTodo() {
    // --- LÓGICA DE DESCUENTO (AHORA POR PORCENTAJE) ---
    let desc_porcentaje = parseFloat(document.getElementById('input_desc').value) || 0;
    
    // Evitamos que pasen el 100% de descuento
    if (desc_porcentaje > 100) {
        desc_porcentaje = 100;
        document.getElementById('input_desc').value = 100;
    }

    // Calculamos cuánta plata es el descuento para el backend
    let desc_monto = Math.round(subtotalBase * (desc_porcentaje / 100));

    let prop = parseFloat(document.getElementById('input_prop').value) || 0;
    
    // Calcular el Gran Total
    let totalFinal = subtotalBase - desc_monto + prop;

    // Actualizar el número verde gigante
    document.getElementById('monto_total').innerText = totalFinal.toLocaleString('es-AR');
    
    // Guardar para PHP (Se manda el monto en plata a la BD, como siempre)
    document.getElementById('input_descuento_hidden').value = desc_monto;
    document.getElementById('input_propina_hidden').value = prop;

    // Mostrar/Ocultar Renglones en el Ticket Visual
    let divDesc = document.getElementById('renglon_descuento');
    if (desc_monto > 0) {
        divDesc.classList.remove('d-none');
        // Le mostramos la plata al cajero en el resumen
        document.getElementById('txt_ticket_desc').innerText = '-$' + desc_monto.toLocaleString('es-AR') + ' (' + desc_porcentaje + '%)';
    } else { divDesc.classList.add('d-none'); }

    let divProp = document.getElementById('renglon_propina');
    if (prop > 0) {
        divProp.classList.remove('d-none');
        document.getElementById('txt_ticket_prop').innerText = '+$' + prop.toLocaleString('es-AR');
    } else { divProp.classList.add('d-none'); }

    // Calcular Vuelto instantáneo
    let pagaConRaw = document.getElementById('paga_con').value.replace(/\D/g, '');
    let pagaCon = parseFloat(pagaConRaw) || 0;
    let vuelto = pagaCon - totalFinal;
    
    if (pagaCon > 0 && vuelto >= 0) {
        document.getElementById('vuelto_txt').innerText = vuelto.toLocaleString('es-AR');
        document.getElementById('vuelto_txt').classList.replace('text-white', 'text-info');
    } else {
        document.getElementById('vuelto_txt').innerText = '0';
        document.getElementById('vuelto_txt').classList.replace('text-info', 'text-white');
    }

    // Actualizar link del ticket de papel
    let metodo = document.getElementById('metodo_pago').value;
    let pPara = document.getElementById('propina_para').value;
    document.getElementById('link_imprimir').href = `imprimir_ticket.php?pedido_id=<?php echo $pedido_id; ?>&propina=${prop}&propina_para=${pPara}&metodo=${metodo}&descuento=${desc_monto}`;
}

// Bloquear botón al enviar para evitar doble cobro
document.getElementById('form_cobro').addEventListener('submit', function() {
    let btn = document.getElementById('btn_ejecutar_cobro');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> COBRANDO...';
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
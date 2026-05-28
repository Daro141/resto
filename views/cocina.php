<?php
// /views/cocina.php
// --- FIX SEGURIDAD: Inyectamos auth y conectamos a la BD primero ---
require_once '../includes/auth.php';
require_once '../config/database.php';
require_once '../includes/funciones.php';

$db = new Database();
$conn = $db->getConnection();
asegurarColumna($conn, 'detalle_pedidos', 'fecha_envio_cocina', 'DATETIME DEFAULT NULL');

// 🛡️ EL GUARDIÁN: Admin, Cajero, Mozo y Cocina pueden VER el monitor. Solo Admin/Cajero/Cocina pueden despachar.
requirePermission('cocina_operativa', $conn);
// -------------------------------------------------------------------

require_once '../includes/header.php';

try {
    $stmtPedidos = $conn->query("
        SELECT p.id as pedido_id, p.tipo_pedido, p.cliente_nombre, m.numero as mesa_numero, 
               u.username as responsable_nombre,
               TIMESTAMPDIFF(MINUTE, COALESCE(MIN(dp.fecha_envio_cocina), NOW()), NOW()) as minutos_espera, COALESCE(MIN(dp.fecha_envio_cocina), NOW()) as fecha_entrada_cocina
        FROM pedidos p
        LEFT JOIN mesas m ON p.mesa_id = m.id
        LEFT JOIN usuarios u ON p.mozo_id = u.id
        JOIN detalle_pedidos dp ON p.id = dp.pedido_id
        JOIN productos prod ON prod.id = dp.producto_id
        WHERE dp.estado_cocina = 'preparando'
          AND COALESCE(prod.va_a_cocina, 1) = 1
        GROUP BY p.id, p.tipo_pedido, p.cliente_nombre, m.numero, u.username ORDER BY fecha_entrada_cocina ASC
    ");
    $pedidos_activos = $stmtPedidos->fetchAll(PDO::FETCH_ASSOC);

    $stmtItems = $conn->query("
        SELECT dp.id, dp.pedido_id, dp.cantidad, prod.nombre, prod.categoria, dp.notas_cocina 
        FROM detalle_pedidos dp
        JOIN productos prod ON dp.producto_id = prod.id
        WHERE dp.estado_cocina = 'preparando'
          AND COALESCE(prod.va_a_cocina, 1) = 1
    ");
    $items_crudos = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    $comandas = [];
    foreach($items_crudos as $item) {
        $comandas[$item['pedido_id']][] = $item;
    }

} catch (PDOException $e) { die("Error al cargar el monitor de cocina."); }
?>

<audio id="audioAlerta" src="https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3" preload="auto"></audio>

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
    }

    /* Diseño del Ticket de Cocina Premium */
    .ticket-cocina {
        background-color: #111111;
        border: 2px solid #222222;
        border-radius: 10px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.8);
        display: flex;
        flex-direction: column;
        height: 100%;
        transition: all 0.3s ease;
    }
    
    .ticket-header {
        background-color: #0a0a0a;
        padding: 15px 20px;
        border-bottom: 2px dashed #333333;
        border-radius: 8px 8px 0 0;
    }
    
    .ticket-body { 
        padding: 15px 20px; 
        flex-grow: 1; 
    }
    
    .item-fila {
        font-size: 1.3rem;
        padding: 12px 0;
        border-bottom: 1px dashed #222222;
    }
    .item-fila:last-child { border-bottom: none; }
    
    /* El número de la cantidad resalta como Neón */
    .cant-badge {
        font-size: 1.4rem;
        background-color: #00ffff; /* Cyan Flúor */
        color: #000000;
        font-weight: 900;
        padding: 4px 12px;
        border-radius: 6px;
        margin-right: 15px;
        box-shadow: 0 0 10px rgba(0, 255, 255, 0.3);
    }
    
    /* Nota de cocina (Alergias, puntos de cocción) */
    .nota-alerta {
        display: block;
        color: #ffcc00;
        background: rgba(255, 204, 0, 0.1);
        border-left: 4px solid #ffcc00;
        padding: 8px 12px;
        font-size: 1.05rem;
        font-weight: 900;
        margin-top: 10px;
        margin-left: 50px; /* Para que quede alineado con el texto, saltando el badge */
        border-radius: 0 6px 6px 0;
        letter-spacing: 0.5px;
        text-transform: uppercase;
    }

    .ticket-footer {
        background-color: #0a0a0a;
        padding: 20px;
        border-top: 2px dashed #333333;
        border-radius: 0 0 8px 8px;
    }

    /* Botón Gigante de Despacho */
    .btn-despachar {
        font-weight: 900;
        font-size: 1.3rem;
        padding: 18px;
        text-transform: uppercase;
        border-radius: 8px;
        border: none;
        letter-spacing: 2px;
        box-shadow: 0 0 15px rgba(0, 255, 102, 0.2);
    }

    /* --- SISTEMA DE SEMÁFORO Y ANIMACIONES --- */
    .tiempo-normal { color: #00ff66; text-shadow: 0 0 10px rgba(0, 255, 102, 0.3); }
    .tiempo-alerta { color: #ffcc00; text-shadow: 0 0 10px rgba(255, 204, 0, 0.4); }
    .tiempo-critico { 
        color: #ff3333; 
        text-shadow: 0 0 15px rgba(255, 51, 51, 0.6); 
        animation: latido 1.2s infinite; 
    }
    
    @keyframes latido { 
        0% { transform: scale(1); } 
        50% { transform: scale(1.15); color: #ff0000; } 
        100% { transform: scale(1); } 
    }
</style>

<div class="container-fluid px-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 mt-3 panel-oscuro py-3 px-4">
        <h2 class="fw-bold text-white m-0"><i class="fas fa-fire text-danger me-3"></i> MONITOR DE COCINA</h2>
        <div class="d-flex align-items-center gap-3">
            <div class="border border-info rounded px-4 py-2 bg-black text-info fw-bold fs-4" id="reloj" style="letter-spacing: 2px;"></div>
            <button class="btn btn-outline-secondary fw-bold fs-5 px-4 py-2" onclick="location.reload();"><i class="fas fa-sync-alt me-2"></i> Actualizar</button>
        </div>
    </div>

    <div class="row g-4">
        <?php if(empty($pedidos_activos)): ?>
            <div class="col-12 text-center mt-5">
                <i class="fas fa-check-double text-success mb-3" style="font-size: 6rem; opacity: 0.5;"></i>
                <h2 class="text-secondary fw-bold">NO HAY COMANDAS PENDIENTES.</h2>
                <h4 class="text-muted">¡Cocina Limpia!</h4>
            </div>
        <?php endif; ?>

        <?php foreach($pedidos_activos as $pedido): 
            $titulo = ($pedido['tipo_pedido'] == 'salon') 
                ? "MESA " . $pedido['mesa_numero'] 
                : strtoupper($pedido['tipo_pedido']) . " - " . htmlspecialchars($pedido['cliente_nombre']);
            
            $minutos_espera = (int)$pedido['minutos_espera'];
            if ($minutos_espera < 0) $minutos_espera = 0;
            
            // Lógica Inteligente del Semáforo
            $borde_top = "#0d6efd"; // Azul normal (< 10m)
            $clase_tiempo = "tiempo-normal";
            
            if ($minutos_espera >= 10 && $minutos_espera < 15) { 
                $borde_top = "#ffcc00"; // Amarillo Alerta
                $clase_tiempo = "tiempo-alerta"; 
            }
            if ($minutos_espera >= 15) { 
                $borde_top = "#ff3333"; // Rojo Sangre Crítico
                $clase_tiempo = "tiempo-critico"; 
            }
        ?>
            <div class="col-12 col-md-6 col-lg-4 col-xl-3">
                <div class="ticket-cocina" style="border-top: 6px solid <?php echo $borde_top; ?>;">
                    
                    <div class="ticket-header">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="fw-bold m-0 text-white"><?php echo $titulo; ?></h4>
                            <div class="fw-bold fs-4 <?php echo $clase_tiempo; ?>">
                                ⏱ <?php echo $minutos_espera; ?>'
                            </div>
                        </div>
                        <div class="text-info fw-bold mt-2" style="font-size:0.95rem;"><i class="fas fa-user-tag me-2"></i>Tomó el pedido: <?php echo htmlspecialchars($pedido['responsable_nombre'] ?? 'Sin dato'); ?></div>
                    </div>
                    
                    <div class="ticket-body">
                        <?php 
                        $items_pedido = $comandas[$pedido['pedido_id']] ?? [];
                        foreach($items_pedido as $item): 
                        ?>
                            <div class="item-fila">
                                <div class="d-flex align-items-start">
                                    <div class="cant-badge"><?php echo $item['cantidad']; ?>x</div>
                                    <div class="fw-bold text-white pt-1" style="line-height: 1.2;">
                                        <small class="text-secondary fw-bold text-uppercase d-block mb-1" style="font-size: 0.85rem;">
                                            <?php echo htmlspecialchars($item['categoria']); ?>
                                        </small>
                                        <?php echo htmlspecialchars($item['nombre']); ?>
                                    </div>
                                </div>
                                <?php if(!empty($item['notas_cocina'])): ?>
                                    <div class="nota-alerta">
                                        <i class="fas fa-exclamation-triangle me-1"></i> <?php echo htmlspecialchars($item['notas_cocina']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="ticket-footer">
                        <?php if (hasPermission('cocina_despacho')): ?>
                            <form action="entregar_pedido_completo.php" method="POST" class="m-0">
                                <input type="hidden" name="pedido_id" value="<?php echo $pedido['pedido_id']; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                                <button type="submit" class="btn btn-success btn-despachar w-100">
                                    ✔ DESPACHAR LISTO
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="alert alert-info mb-0 fw-bold text-center">
                                👀 Vista de control: la comanda llegó a cocina.
                                <br><small>Solo cocina/admin/cajero puede marcarla como lista.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
// FIX TIEMPO REAL: Polling inteligente con alerta sonora
let countActual = <?php echo count($pedidos_activos); ?>;

function verificarNuevosPedidos() {
    fetch('check_cocina.php')
        .then(response => response.text())
        .then(count => {
            let nuevoCount = parseInt(count);
            if (nuevoCount > countActual) {
                // Hay un pedido nuevo: tocar sonido y recargar la pantalla
                document.getElementById('audioAlerta').play();
                setTimeout(() => { location.reload(); }, 1500); 
            } else if (nuevoCount < countActual) {
                // Se despachó algo en otra pantalla: recargar sin hacer ruido
                location.reload();
            }
            countActual = nuevoCount;
        })
        .catch(err => console.error('Error en polling:', err));
}

// Chequear la base de datos de forma silenciosa cada 8 segundos
setInterval(verificarNuevosPedidos, 8000);

// Reloj digital en vivo para el encabezado
function actualizarReloj() {
    const ahora = new Date();
    let horas = ahora.getHours().toString().padStart(2, '0');
    let minutos = ahora.getMinutes().toString().padStart(2, '0');
    let segundos = ahora.getSeconds().toString().padStart(2, '0');
    document.getElementById('reloj').innerText = horas + ':' + minutos + ':' + segundos;
}
setInterval(actualizarReloj, 1000);
actualizarReloj();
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
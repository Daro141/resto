<?php
// /views/admin_auditoria.php
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();
requirePermission('admin_total', $conn);

require_once '../includes/header.php';

// Traemos los últimos 100 movimientos del local con rol del usuario que ejecutó la acción.
$logs = $conn->query("
    SELECT a.*, u.username, r.nombre AS rol_nombre
    FROM auditoria a
    JOIN usuarios u ON a.usuario_id = u.id
    LEFT JOIN roles r ON u.rol_id = r.id
    ORDER BY a.fecha DESC
    LIMIT 100
")->fetchAll(PDO::FETCH_ASSOC);

/**
 * Extrae el número de pedido/ticket desde el texto de auditoría.
 * Sirve para logs viejos y nuevos: "Pedido #123", "ticket #123", etc.
 */
function extraerPedidoIdAuditoria(string $texto): int {
    if (preg_match('/(?:pedido|ticket|orden)\s*#?\s*(\d+)/i', $texto, $m)) {
        return (int)$m[1];
    }
    if (preg_match('/#\s*(\d+)/', $texto, $m)) {
        return (int)$m[1];
    }
    return 0;
}

/**
 * Carga contexto operativo del pedido para que auditoría muestre:
 * mesa/tipo, mozo que tomó, rol del mozo, cajero que cobró, método y total.
 */
function contextoPedidoAuditoria(PDO $conn, int $pedido_id): ?array {
    if ($pedido_id <= 0) {
        return null;
    }

    try {
        $stmt = $conn->prepare("
            SELECT
                p.id,
                p.tipo_pedido,
                p.cliente_nombre,
                p.total,
                p.metodo_pago,
                p.estado,
                p.fecha_apertura,
                p.fecha_cierre,
                m.numero AS mesa_numero,
                mozo.username AS mozo_nombre,
                rol_mozo.nombre AS mozo_rol,
                cajero.username AS cajero_nombre,
                rol_cajero.nombre AS cajero_rol
            FROM pedidos p
            LEFT JOIN mesas m ON p.mesa_id = m.id
            LEFT JOIN usuarios mozo ON p.mozo_id = mozo.id
            LEFT JOIN roles rol_mozo ON mozo.rol_id = rol_mozo.id
            LEFT JOIN usuarios cajero ON p.cajero_id = cajero.id
            LEFT JOIN roles rol_cajero ON cajero.rol_id = rol_cajero.id
            WHERE p.id = ?
            LIMIT 1
        ");
        $stmt->execute([$pedido_id]);
        $ctx = $stmt->fetch(PDO::FETCH_ASSOC);
        return $ctx ?: null;
    } catch (Throwable $e) {
        error_log('Contexto auditoría pedido #' . $pedido_id . ': ' . $e->getMessage());
        return null;
    }
}

foreach ($logs as &$log) {
    $pedidoId = extraerPedidoIdAuditoria((string)($log['detalles'] ?? ''));
    $log['pedido_contexto'] = $pedidoId > 0 ? contextoPedidoAuditoria($conn, $pedidoId) : null;
}
unset($log);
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
        color: #ffcc00 !important; /* Dorado para auditoría */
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
    .table-dark-custom tbody tr.fila-log { transition: background-color 0.2s ease; }
    .table-dark-custom tbody tr.fila-log:nth-of-type(odd) td { background-color: #0a0a0a !important; }
    .table-dark-custom tbody tr.fila-log:nth-of-type(even) td { background-color: #111111 !important; }
    .table-dark-custom tbody td { border-bottom: 1px solid #222222 !important; vertical-align: middle; padding: 15px; }
    .table-dark-custom tbody tr.fila-log:hover td { background-color: #1f1f1f !important; }

    /* Badges de Acción Tácticos */
    .badge-audit {
        font-weight: 900;
        padding: 6px 12px;
        border-radius: 6px;
        text-transform: uppercase;
        font-size: 0.85rem;
        letter-spacing: 0.5px;
        box-shadow: 0 4px 10px rgba(0,0,0,0.3);
        display: inline-block;
    }
    .b-danger { background-color: #440000; color: #ff3333; border: 1px solid #ff3333; }
    .b-success { background-color: #003311; color: #00ff66; border: 1px solid #00ff66; }
    .b-info { background-color: #002233; color: #00ffff; border: 1px solid #00ffff; }
    .b-warning { background-color: #332200; color: #ffcc00; border: 1px solid #ffcc00; }
    .b-secondary { background-color: #222222; color: #aaaaaa; border: 1px solid #555555; }

    .ctx-pedido {
        margin-top: 10px;
        padding: 10px 12px;
        border-radius: 8px;
        border: 1px solid #333333;
        background: #060606;
        color: #d9f99d;
        font-size: 0.88rem;
        line-height: 1.35;
    }
    .ctx-pedido .ctx-label {
        color: #ffcc00;
        font-weight: 900;
        text-transform: uppercase;
        font-size: 0.72rem;
        letter-spacing: 0.5px;
    }
    .ctx-pedido .ctx-value { color: #ffffff; font-weight: 800; }
    .balance-box {
        background: #050505;
        border: 1px solid #333;
        border-radius: 10px;
        padding: 14px;
    }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4 panel-oscuro py-3 px-4 border-secondary flex-wrap gap-3">
        <h2 class="fw-bold m-0 text-white"><i class="fas fa-user-secret text-warning me-3"></i> AUDITORÍA Y SEGURIDAD (MODO DIOS)</h2>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <a href="admin_balance_print.php?periodo=semana&print=1" target="_blank" class="btn btn-outline-warning fw-bold fs-6 px-3 py-2 border-2">
                🖨️ Balance semanal
            </a>
            <a href="admin_balance_print.php?periodo=mes&print=1" target="_blank" class="btn btn-outline-info fw-bold fs-6 px-3 py-2 border-2">
                🖨️ Balance mensual
            </a>
            <a href="salon.php" class="btn btn-outline-secondary text-white fw-bold fs-6 px-4 py-2 border-2">
                ⬅ VOLVER AL INICIO
            </a>
        </div>
    </div>

    <form action="admin_balance_print.php" method="GET" target="_blank" class="balance-box mb-4 d-flex align-items-end gap-3 flex-wrap">
        <input type="hidden" name="print" value="1">
        <div>
            <label class="text-warning fw-bold small mb-1">Balance personalizado desde</label>
            <input type="date" name="desde" class="form-control bg-black text-white border-secondary" required>
        </div>
        <div>
            <label class="text-warning fw-bold small mb-1">Hasta</label>
            <input type="date" name="hasta" class="form-control bg-black text-white border-secondary" required>
        </div>
        <button type="submit" class="btn btn-success fw-bold px-4">🖨️ Imprimir balance</button>
    </form>

    <div class="panel-oscuro p-0 overflow-hidden h-100 border-warning" style="box-shadow: 0 0 20px rgba(255, 204, 0, 0.1);">
        <div class="p-3 bg-black border-bottom border-secondary d-flex justify-content-between align-items-center">
            <h5 class="m-0 fw-bold text-white"><i class="fas fa-clipboard-list text-warning me-2"></i> REGISTRO INMUTABLE DE ACTIVIDAD</h5>
            <span class="badge bg-secondary fs-6">Últimos 100 movimientos</span>
        </div>
        <div style="max-height: 700px; overflow-y: auto; scrollbar-width: thin;">
            <table class="table-dark-custom">
                <thead>
                    <tr>
                        <th class="ps-4">FECHA Y HORA</th>
                        <th>USUARIO RESPONSABLE</th>
                        <th class="text-center">TIPO DE ACCIÓN</th>
                        <th>DETALLE DEL MOVIMIENTO</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($logs)): ?>
                        <tr><td colspan="4" class="text-center py-5 text-secondary fw-bold fs-5">NO HAY REGISTROS DE AUDITORÍA AÚN.</td></tr>
                    <?php endif; ?>

                    <?php foreach($logs as $l): 
                        // Lógica de colores para los badges de auditoría
                        $clase_badge = 'b-secondary';
                        $accion_up = strtoupper($l['accion']);
                        
                        // Peligro / Borrados / Gastos
                        if(strpos($accion_up, 'GASTO') !== false || strpos($accion_up, 'ELIMINAR') !== false || strpos($accion_up, 'CANCELAR') !== false || strpos($accion_up, 'BAJA') !== false || strpos($accion_up, 'RETIRO') !== false || strpos($accion_up, 'INTRUSION') !== false) {
                            $clase_badge = 'b-danger';
                        }
                        // Plata a favor / Éxitos
                        elseif(strpos($accion_up, 'COBRO') !== false || strpos($accion_up, 'PAGO') !== false || strpos($accion_up, 'APERTURA') !== false) {
                            $clase_badge = 'b-success';
                        }
                        // Creaciones / Stock
                        elseif(strpos($accion_up, 'STOCK') !== false || strpos($accion_up, 'ALTA') !== false || strpos($accion_up, 'CREAR') !== false || strpos($accion_up, 'NUEVO') !== false || strpos($accion_up, 'NUEVA') !== false) {
                            $clase_badge = 'b-info';
                        }
                        // Modificaciones / Cierres / Envios
                        elseif(strpos($accion_up, 'CIERRE') !== false || strpos($accion_up, 'ENVIO') !== false || strpos($accion_up, 'CAMBIO') !== false || strpos($accion_up, 'ABRIR') !== false) {
                            $clase_badge = 'b-warning';
                        }
                    ?>
                    <tr class="fila-log">
                        <td class="ps-4 text-secondary fw-bold fs-6">
                            <i class="fas fa-clock me-1"></i> <?php echo date('d/m/Y', strtotime($l['fecha'])); ?> <br>
                            <span class="text-white ms-4"><?php echo date('H:i:s', strtotime($l['fecha'])); ?> hs</span>
                        </td>
                        
                        <td>
                            <span class="fw-bold text-info fs-5">
                                <i class="fas fa-user-shield me-2 text-secondary"></i><?php echo htmlspecialchars($l['username']); ?>
                            </span>
                            <div class="text-secondary fw-bold small mt-1">
                                Rol: <?php echo htmlspecialchars($l['rol_nombre'] ?? 'Sin rol'); ?>
                            </div>
                        </td>
                        
                        <td class="text-center">
                            <span class="badge-audit <?php echo $clase_badge; ?>">
                                <?php echo htmlspecialchars($l['accion']); ?>
                            </span>
                        </td>
                        
                        <td class="fw-bold text-light" style="font-size: 0.95rem;">
                            <?php echo htmlspecialchars($l['detalles']); ?>

                            <?php if (!empty($l['pedido_contexto'])): 
                                $ctx = $l['pedido_contexto'];
                                $tipoVenta = strtolower((string)($ctx['tipo_pedido'] ?? 'salon'));
                                $origenPedido = ($tipoVenta === 'salon')
                                    ? 'Mesa ' . ($ctx['mesa_numero'] ?? 's/n')
                                    : strtoupper($tipoVenta) . (!empty($ctx['cliente_nombre']) ? ' - ' . $ctx['cliente_nombre'] : '');
                            ?>
                                <div class="ctx-pedido">
                                    <div class="row g-2">
                                        <div class="col-md-3">
                                            <div class="ctx-label">Pedido / venta</div>
                                            <div class="ctx-value">#<?php echo (int)$ctx['id']; ?> · <?php echo htmlspecialchars($origenPedido); ?></div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="ctx-label">Tomó el pedido</div>
                                            <div class="ctx-value">
                                                <?php echo htmlspecialchars($ctx['mozo_nombre'] ?? 'Sin dato'); ?>
                                                <span class="text-secondary">(<?php echo htmlspecialchars($ctx['mozo_rol'] ?? 'Sin rol'); ?>)</span>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="ctx-label">Cajero/a</div>
                                            <div class="ctx-value">
                                                <?php echo htmlspecialchars($ctx['cajero_nombre'] ?? 'Pendiente / sin cobro'); ?>
                                                <?php if (!empty($ctx['cajero_rol'])): ?>
                                                    <span class="text-secondary">(<?php echo htmlspecialchars($ctx['cajero_rol']); ?>)</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="ctx-label">Cobro</div>
                                            <div class="ctx-value">
                                                <?php echo htmlspecialchars(strtoupper($ctx['metodo_pago'] ?? 'S/M')); ?>
                                                · $<?php echo number_format((float)($ctx['total'] ?? 0), 0, ',', '.'); ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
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
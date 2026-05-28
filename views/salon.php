<?php
// /views/salon.php

// --- FIX SEGURIDAD ---
require_once '../includes/auth.php';
require_once '../config/database.php';

$db = new Database();
$conn = $db->getConnection();

// 🛡️ EL GUARDIÁN: Solo el equipo de salón y administración accede
requirePermission('salon_operativo', $conn);
// -------------------------------------------------------------------

require_once '../includes/header.php';

date_default_timezone_set('America/Argentina/Buenos_Aires');
$hoy = date('Y-m-d');

$mesas = [];
$reservasMap = [];

// BLOQUE 1: CARGA DE MESAS (Aislado y Blindado)
try {
    // Usamos una subconsulta para garantizar que nunca se dupliquen las mesas en pantalla
    $stmtMesas = $conn->query("
        SELECT m.id, m.numero, m.capacidad, m.estado, 
               (SELECT id FROM pedidos WHERE mesa_id = m.id AND estado = 'abierto' ORDER BY id DESC LIMIT 1) as pedido_id 
        FROM mesas m 
        WHERE m.estado IN ('libre', 'ocupada', 'cerrando')
        ORDER BY m.numero ASC
    ");
    $mesas = $stmtMesas->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Error cargando mesas en salon.php: " . $e->getMessage());
}

// BLOQUE 2: CARGA DE RESERVAS (Aislado. Si la tabla no existe, no rompe el salón)
try {
    $stmtReservas = $conn->prepare("
        SELECT mesa_id, hora_reserva, cliente_nombre 
        FROM reservas 
        WHERE (fecha_reserva = CURDATE() OR fecha_reserva = :hoy)
        AND TRIM(LOWER(estado)) IN ('pendiente', 'confirmada') 
        AND mesa_id IS NOT NULL AND mesa_id > 0
        ORDER BY hora_reserva ASC
    ");
    $stmtReservas->execute([':hoy' => $hoy]);
    $reservas = $stmtReservas->fetchAll(PDO::FETCH_ASSOC);

    foreach ($reservas as $res) {
        $reservasMap[(string)$res['mesa_id']] = $res;
    }
} catch (PDOException $e) {
    // Silencioso: Si la tabla de reservas no está configurada, el salón sigue funcionando perfecto.
}
?>

<style>
    /* --- FONDO ANIMADO Y GENERAL --- */
    body {
        background: linear-gradient(135deg, #000000 0%, #111111 100%);
        color: #f8fafc !important;
        min-height: 100vh;
    }

    .navbar { 
        background-color: rgba(10, 10, 10, 0.9) !important; 
        border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        backdrop-filter: blur(15px);
    }
    
    /* --- PANELES SUPERIORES (RELOJ Y LEYENDA) --- */
    .glass-panel {
        background: rgba(20, 20, 20, 0.8);
        border: 1px solid #333;
        border-radius: 12px;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
        padding: 15px 20px;
    }

    #reloj {
        color: #00ffff !important;
        text-shadow: 0 0 15px rgba(0, 255, 255, 0.5);
        letter-spacing: 2px;
    }

    .ref-item { display: flex; align-items: center; font-size: 0.9rem; font-weight: 700; color: #cbd5e1; text-transform: uppercase;}
    .ref-color { width: 14px; height: 14px; border-radius: 50%; margin-right: 10px; }
    
    .color-libre { background: #00ff66; box-shadow: 0 0 10px #00ff66; }
    .color-ocupada { background: #ff3333; box-shadow: 0 0 10px #ff3333; }
    .color-cerrando { background: #ffcc00; box-shadow: 0 0 10px #ffcc00; }
    .color-reservada { background: #00ffff; box-shadow: 0 0 10px #00ffff; }

    /* --- TARJETAS DE MESAS TÁCTICAS --- */
    .mesa-card {
        background: #111111;
        border: 1px solid #333333;
        border-radius: 15px;
        transition: all 0.2s ease;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 30px 15px;
        position: relative;
        overflow: hidden;
        text-decoration: none !important;
        height: 100%;
        box-shadow: 0 5px 15px rgba(0,0,0,0.5);
    }

    .mesa-card::before {
        content: '';
        position: absolute;
        top: 0; left: 0; width: 100%; height: 6px;
        transition: all 0.3s ease;
    }

    .mesa-card:hover { transform: translateY(-5px); background: #1a1a1a; }

    /* Estados de las Mesas */
    .mesa-libre::before { background: #00ff66; }
    .mesa-libre .badge-estado { background: rgba(0, 255, 102, 0.1); color: #00ff66; border: 1px solid #00ff66; }

    .mesa-ocupada::before { background: #ff3333; }
    .mesa-ocupada .badge-estado { background: rgba(255, 51, 51, 0.1); color: #ff3333; border: 1px solid #ff3333; }

    .mesa-cerrando::before { background: #ffcc00; }
    .mesa-cerrando .badge-estado { background: rgba(255, 204, 0, 0.1); color: #ffcc00; border: 1px solid #ffcc00; }

    /* Textos dentro de la tarjeta */
    .mesa-numero {
        font-size: 3rem;
        font-weight: 900;
        color: #ffffff;
        margin-bottom: 5px;
        line-height: 1;
    }

    .mesa-capacidad {
        font-size: 0.9rem;
        color: #888888;
        font-weight: 900;
        letter-spacing: 1px;
        margin-bottom: 20px;
    }

    .badge-estado {
        padding: 8px 18px;
        border-radius: 30px;
        font-size: 0.85rem;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .reserva-badge {
        background: #00ffff;
        color: #000;
        box-shadow: 0 0 10px rgba(0, 255, 255, 0.5);
        border: none;
        position: absolute;
        top: 15px;
        font-size: 0.8rem;
    }

    .mesa-bg-icon {
        position: absolute;
        font-size: 7rem;
        opacity: 0.05;
        z-index: 0;
        transform: rotate(-15deg);
        right: -15px;
        bottom: -25px;
    }
</style>

<div class="container-fluid px-4 py-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-5 flex-wrap gap-4">
        <div>
            <h1 class="fw-bold mb-1 text-white display-5 text-uppercase"><i class="fas fa-th-large text-info me-3"></i> Salón Operativo</h1>
            <p class="text-secondary mb-0 fw-bold fs-5">Monitor de estado en tiempo real</p>
        </div>
        
        <div class="d-flex align-items-center gap-4">
            <div class="glass-panel d-none d-xl-flex gap-4">
                <div class="ref-item"><div class="ref-color color-libre"></div> LIBRE</div>
                <div class="ref-item"><div class="ref-color color-ocupada"></div> OCUPADA</div>
                <div class="ref-item"><div class="ref-color color-reservada"></div> RESERVA</div>
                <div class="ref-item"><div class="ref-color color-cerrando"></div> COBRANDO</div>
            </div>
            
            <div class="glass-panel text-end text-center px-4">
                <div id="reloj" class="h3 fw-bold mb-1">00:00:00</div>
                <div class="text-secondary small fw-bold text-uppercase" style="letter-spacing: 1px;"><?php echo date('d / m / Y'); ?></div>
            </div>
        </div>
    </div>

    <?php if(empty($mesas)): ?>
        <div class="alert bg-black border border-warning text-warning text-center p-5 rounded-4 shadow">
            <i class="fas fa-exclamation-triangle d-block mb-3" style="font-size: 4rem;"></i>
            <h3 class="fw-bold">EL SALÓN ESTÁ VACÍO</h3>
            <p class="fs-5 text-secondary">Aún no se ha creado ninguna mesa. Andá a "Administración > Mesas" para armar el salón.</p>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-5">
        <?php foreach ($mesas as $mesa): 
            $m_id = $mesa['id'];
            $estado = strtolower(trim($mesa['estado']));
            $pedido_id = $mesa['pedido_id'];
            $m_id_str = (string)$m_id;
            $tiene_reserva = isset($reservasMap[$m_id_str]);

            // Lógica de seguridad para enlaces (Si figura ocupada pero hubo error de pedido, te deja entrar igual)
            $clase_estado = 'mesa-libre';
            $estado_texto = 'LIBRE';
            $link = '';

            if ($estado === 'ocupada') {
                $clase_estado = 'mesa-ocupada';
                $estado_texto = 'OCUPADA';
                $link = !empty($pedido_id) ? "comanda.php?pedido_id=" . $pedido_id : '';
            } elseif ($estado === 'cerrando') {
                $clase_estado = 'mesa-cerrando';
                $estado_texto = 'CUENTA PID.';
                $link = !empty($pedido_id) ? "comanda.php?pedido_id=" . $pedido_id : '';
            }
        ?>
            <div class="col-6 col-md-4 col-lg-3 col-xl-2">
                <?php if ($link !== ''): ?>
                    <a href="<?php echo htmlspecialchars($link); ?>" class="mesa-card <?php echo $clase_estado; ?>">
                <?php else: ?>
                    <form action="accion_mesa.php" method="POST" class="m-0 p-0">
                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                        <input type="hidden" name="id" value="<?php echo (int)$m_id; ?>">
                        <button type="submit" class="mesa-card <?php echo $clase_estado; ?> border-0 w-100 text-start">
                <?php endif; ?>
                    <div class="mesa-bg-icon">🍽️</div>
                    
                    <?php if($tiene_reserva): 
                        $horaRes = date("H:i", strtotime($reservasMap[$m_id_str]['hora_reserva']));
                        $nomRes = htmlspecialchars($reservasMap[$m_id_str]['cliente_nombre']);
                    ?>
                        <span class="badge reserva-badge rounded-pill px-3 py-2 fw-bold">
                            <i class="fas fa-clock me-1"></i> <?php echo $horaRes; ?> - <?php echo mb_strimwidth($nomRes, 0, 10, ".."); ?>
                        </span>
                    <?php endif; ?>

                    <div style="z-index: 1;" class="text-center mt-3">
                        <div class="mesa-numero"><?php echo htmlspecialchars($mesa['numero']); ?></div>
                        <div class="mesa-capacidad"><i class="fas fa-user-friends me-1 text-secondary"></i> <?php echo htmlspecialchars($mesa['capacidad']); ?> PAX</div>
                        <div class="badge-estado"><?php echo $estado_texto; ?></div>
                    </div>
                <?php if ($link !== ''): ?>
                    </a>
                <?php else: ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
// Refresco inteligente cada 30 seg para que los mozos vean los cambios de color
setTimeout(function() { window.location.reload(); }, 30000);

function actualizarReloj() {
    const ahora = new Date();
    const h = ahora.getHours().toString().padStart(2, '0');
    const m = ahora.getMinutes().toString().padStart(2, '0');
    const s = ahora.getSeconds().toString().padStart(2, '0');
    const elReloj = document.getElementById('reloj');
    if(elReloj) elReloj.innerText = h + ':' + m + ':' + s;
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
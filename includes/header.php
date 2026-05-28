<?php
// /includes/header.php
require_once __DIR__ . '/auth.php';
requireLogin();
$token_seguridad = generarCSRF();

require_once __DIR__ . '/../config/database.php';
$db_header = new Database();
$conn_header = $db_header->getConnection();

$config_sistema = $conn_header->query("SELECT * FROM configuracion_sistema WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$nombre_local = $config_sistema['nombre_local'] ?? 'RestoPOS';
$rol_actual = (int)($_SESSION['rol_id'] ?? 0);

// Notificaciones internas
$notificaciones_pendientes = [];
$notificaciones_count = 0;
$conn_notificaciones = (isset($conn) && $conn instanceof PDO) ? $conn : $conn_header;
if ($conn_notificaciones instanceof PDO && !empty($_SESSION['usuario_id'])) {
    try {
        require_once __DIR__ . '/funciones.php';
        asegurarNotificacionesRuntime($conn_notificaciones);
        $stmtNotifCount = $conn_notificaciones->prepare("SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND leida = 0");
        $stmtNotifCount->execute([(int)$_SESSION['usuario_id']]);
        $notificaciones_count = (int)$stmtNotifCount->fetchColumn();

        $stmtNotif = $conn_notificaciones->prepare("
            SELECT id, pedido_id, tipo, titulo, mensaje, link, fecha
            FROM notificaciones
            WHERE usuario_id = ? AND leida = 0
            ORDER BY fecha DESC, id DESC
            LIMIT 6
        ");
        $stmtNotif->execute([(int)$_SESSION['usuario_id']]);
        $notificaciones_pendientes = $stmtNotif->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Header notificaciones: ' . $e->getMessage());
    }
}

$pagina_actual = basename($_SERVER['PHP_SELF']);

function navActive($paginas, string $actual): string {
    $lista = is_array($paginas) ? $paginas : [$paginas];
    return in_array($actual, $lista, true) ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($nombre_local, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> - Sistema de Gestión</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="manifest" href="../manifest.json">
    <meta name="theme-color" content="#1a1c23">
    
    <style>
        .navbar-dark .nav-link { font-weight: 600; letter-spacing: 0.5px; }
        .navbar-dark .nav-link.active { color: #38bdf8 !important; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold text-white d-flex align-items-center" href="<?php echo htmlspecialchars(roleHomePath($rol_actual), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            <span class="fs-4 me-2">🍽️</span> <?php echo htmlspecialchars($nombre_local, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
        </a>
        
        <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-1">
                
                <?php if (hasPermission('salon_operativo', $rol_actual)): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo navActive('salon.php', $pagina_actual); ?>" href="salon.php">🏠 Salón</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo navActive('reservas.php', $pagina_actual); ?>" href="reservas.php">📅 Reservas</a>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('caja_operativa', $rol_actual)): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo navActive('delivery.php', $pagina_actual); ?>" href="delivery.php">🛵 Delivery</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo navActive('caja.php', $pagina_actual); ?>" href="caja.php">💵 Caja</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo navActive('admin_stock.php', $pagina_actual); ?>" href="admin_stock.php">📦 Stock</a>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('cocina_operativa', $rol_actual)): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo navActive('cocina.php', $pagina_actual); ?>" href="cocina.php">👨‍🍳 Cocina</a>
                </li>
                <?php endif; ?>

                <?php if (hasPermission('admin_total', $rol_actual)): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?php echo navActive(['reportes.php', 'admin_categorias.php', 'admin_productos.php', 'admin_usuarios.php', 'admin_configuracion.php', 'admin_fiscal.php', 'admin_auditoria.php', 'admin_mesas.php', 'admin_gastos.php', 'backup.php'], $pagina_actual); ?>" href="#" data-bs-toggle="dropdown">
                        ⚙️ Administración
                    </a>
                    <ul class="dropdown-menu dropdown-menu-dark border-0 shadow">
                        <li><a class="dropdown-item" href="reportes.php">📊 Reportes y Finanzas</a></li>
                        <li><a class="dropdown-item" href="admin_gastos.php">💸 Gastos del Local</a></li>
                        <li><a class="dropdown-item" href="admin_categorias.php">📂 Categorías de Menú</a></li>
                        <li><a class="dropdown-item" href="admin_productos.php">🍔 Productos y Precios</a></li>
                        <li><a class="dropdown-item" href="admin_usuarios.php">👥 Personal y Accesos</a></li>
                        <li><a class="dropdown-item" href="admin_mesas.php">🪑 Gestión de Mesas</a></li>
                        <li><a class="dropdown-item" href="admin_configuracion.php">⚙️ Configurar Local</a></li>
                        <li><a class="dropdown-item text-warning fw-bold" href="admin_fiscal.php">🧾 Fiscal ARCA</a></li>
                        <li><hr class="dropdown-divider border-secondary"></li>
                        <li><a class="dropdown-item text-warning fw-bold" href="admin_auditoria.php">🛡️ Log de Auditoría</a></li>
                        <li><a class="dropdown-item text-info fw-bold" href="backup.php">💾 Descargar Backup</a></li>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center mt-3 mt-lg-0">
                <div class="text-light me-3 d-none d-md-block text-end">
                    <small class="text-muted d-block" style="font-size: 0.7rem;">USUARIO ACTIVO</small>
                    <div class="dropdown me-3">
                        <button class="btn btn-outline-warning position-relative fw-bold" type="button" id="notificacionesDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="Avisos internos">
                            <i class="fas fa-bell"></i>
                            <?php if ($notificaciones_count > 0): ?>
                                <span id="notifBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?php echo $notificaciones_count; ?></span>
                            <?php endif; ?>
                            <span id="notifBadgeZero" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none">0</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end dropdown-menu-dark shadow" aria-labelledby="notificacionesDropdown" style="min-width: 340px; max-width: 420px;">
                            <li class="dropdown-header text-warning fw-bold">Avisos internos</li>
                            <?php if (empty($notificaciones_pendientes)): ?>
                                <li><span class="dropdown-item-text text-secondary">Sin avisos pendientes.</span></li>
                            <?php else: ?>
                                <?php foreach ($notificaciones_pendientes as $notif): ?>
                                    <li>
                                        <a class="dropdown-item text-wrap" href="notificaciones_leer.php?id=<?php echo (int)$notif['id']; ?>">
                                            <div class="fw-bold text-white"><?php echo htmlspecialchars($notif['titulo'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
                                            <small class="text-secondary d-block"><?php echo htmlspecialchars($notif['mensaje'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></small>
                                            <small class="text-warning"><?php echo date('H:i', strtotime($notif['fecha'])); ?></small>
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                <?php endforeach; ?>
                                <li>
                                    <form action="notificaciones_marcar_leida.php" method="POST" class="px-3 pb-2">
                                        <input type="hidden" name="csrf_token" value="<?php echo $token_seguridad; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-light w-100 fw-bold">Marcar todas como leídas</button>
                                    </form>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    <span class="fw-bold"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Usuario', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                </div>
                <a href="../logout.php" class="btn btn-outline-danger btn-sm px-3 shadow-sm fw-bold">Salir</a>
            </div>
        </div>
    </div>
</nav>

<div class="position-fixed top-0 end-0 p-3" style="z-index: 2000;">
    <div id="toastNotificacionCocina" class="toast text-bg-dark border border-warning shadow" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header bg-warning text-dark">
            <i class="fas fa-bell me-2"></i>
            <strong class="me-auto">Aviso de cocina</strong>
            <small>Ahora</small>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Cerrar"></button>
        </div>
        <div class="toast-body fw-bold" id="toastNotificacionTexto">Nueva comanda lista.</div>
    </div>
</div>

<script>
// REGISTRO DEL SERVICE WORKER PARA LA PWA
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('../sw.js')
      .then(reg => console.log('App lista para instalar'))
      .catch(err => console.log('Error en PWA:', err));
  });
}


// Avisos internos en vivo: consulta cada 10 segundos si cocina despachó algo.
let notifCountActual = <?php echo (int)$notificaciones_count; ?>;
function actualizarBadgeNotificaciones(nuevoCount) {
    const badge = document.getElementById('notifBadge') || document.getElementById('notifBadgeZero');
    if (!badge) return;
    badge.textContent = String(nuevoCount);
    if (nuevoCount > 0) {
        badge.classList.remove('d-none');
    } else {
        badge.classList.add('d-none');
    }
}

function clinkCocinaDiscreto() {
    try {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        const ctx = new Ctx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.value = 1046;
        gain.gain.setValueAtTime(0.0001, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.12, ctx.currentTime + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.22);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.25);
        setTimeout(() => ctx.close && ctx.close(), 400);
    } catch (e) {}
}

function mostrarToastNotificacion(texto) {
    clinkCocinaDiscreto();
    const textoEl = document.getElementById('toastNotificacionTexto');
    if (textoEl) textoEl.textContent = texto || 'Nueva comanda lista.';
    const toastEl = document.getElementById('toastNotificacionCocina');
    if (toastEl && window.bootstrap && bootstrap.Toast) {
        new bootstrap.Toast(toastEl, { delay: 7000 }).show();
    } else if (texto) {
        console.log(texto);
    }
}
setInterval(() => {
    fetch('notificaciones_poll.php', { cache: 'no-store' })
        .then(r => r.ok ? r.json() : null)
        .then(data => {
            if (!data || typeof data.count === 'undefined') return;
            const nuevo = parseInt(data.count, 10) || 0;
            if (nuevo > notifCountActual) {
                mostrarToastNotificacion(data.latest_title || 'Nueva comanda lista.');
            }
            notifCountActual = nuevo;
            actualizarBadgeNotificaciones(nuevo);
        })
        .catch(() => {});
}, 10000);

// Bloqueo global de doble envío de formularios.
document.addEventListener('submit', function(event) {
    const form = event.target;
    if (!form || form.dataset.allowDoubleSubmit === '1') return;

    const btn = form.querySelector('button[type="submit"]');
    if (btn && !btn.classList.contains('no-block')) {
        setTimeout(() => {
            btn.disabled = true;
            btn.dataset.originalText = btn.innerHTML;
            btn.innerHTML = '⏳...';
        }, 0);
    }
}, true);
</script>

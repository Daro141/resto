<?php
// /includes/auth.php
// Guardia central de autenticación, sesión, permisos, CSRF y rate limit.

declare(strict_types=1);

const SESSION_IDLE_TIMEOUT = 1800; // 30 minutos
const PERMISOS = [
    // 1 = Administrador, 2 = Cajero, 3 = Mozo, 4 = Cocina
    'admin_total'      => [1],
    'caja_operativa'   => [1, 2],
    'salon_operativo'  => [1, 2, 3],
    // Ver monitor de cocina: admin, cajero, mozo y cocina.
    // El mozo puede controlar que su comanda llegó, pero no despachar.
    'cocina_operativa' => [1, 2, 3, 4],
    // Despacho/cambio de estado de cocina: solo admin, cajero y cocina.
    'cocina_despacho'  => [1, 2, 4],
];

function appIsHttps(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
}

function enviarCabecerasSeguridad(): void {
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header('X-Permitted-Cross-Domain-Policies: none');
    if (appIsHttps()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function iniciarSesionSegura(): void {
    if (session_status() !== PHP_SESSION_NONE) {
        enviarCabecerasSeguridad();
        return;
    }

    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => appIsHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
    enviarCabecerasSeguridad();

    if (!isset($_SESSION['created_at'])) {
        $_SESSION['created_at'] = time();
    }
}

iniciarSesionSegura();

function destruirSesionYRedirigir(string $url = '../index.php'): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
    header("Location: $url");
    exit;
}

function estaEnCarpetaViews(): bool {
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    return strpos($script, '/views/') !== false;
}

function loginPath(): string {
    return estaEnCarpetaViews() ? '../index.php' : 'index.php';
}

function roleHomePath(?int $rol = null): string {
    $rol = $rol ?? (int)($_SESSION['rol_id'] ?? 0);
    $prefix = estaEnCarpetaViews() ? '' : 'views/';

    if ($rol === 4) {
        return $prefix . 'cocina.php';
    }

    if (in_array($rol, [1, 2, 3], true)) {
        return $prefix . 'salon.php';
    }

    return loginPath();
}

function requireLogin(): void {
    if (!isset($_SESSION['usuario_id'])) {
        header('Location: ' . loginPath());
        exit;
    }

    if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT) {
        destruirSesionYRedirigir(loginPath() . '?error=sesion_expirada');
    }

    $_SESSION['last_activity'] = time();
}

function generarCSRF(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function obtenerCSRFRequest(): string {
    if (isset($_POST['csrf_token'])) {
        return (string)$_POST['csrf_token'];
    }
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    foreach ($headers as $k => $v) {
        if (strtolower((string)$k) === 'x-csrf-token') {
            return (string)$v;
        }
    }
    return '';
}

function validarCSRF(): void {
    $tokenSesion = (string)($_SESSION['csrf_token'] ?? '');
    $tokenRequest = obtenerCSRFRequest();

    if ($tokenSesion === '' || $tokenRequest === '' || !hash_equals($tokenSesion, $tokenRequest)) {
        error_log('Intento CSRF bloqueado. IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'desconocida') . ' URL: ' . ($_SERVER['REQUEST_URI'] ?? ''));
        http_response_code(403);
        die('Error de validación de seguridad. Operación denegada.');
    }
}

function requirePost(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        die('Método no permitido.');
    }
}

function limpiarDato($dato): string {
    return htmlspecialchars(trim((string)$dato), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function textoPlano($dato, int $max = 255): string {
    $valor = trim((string)$dato);
    $valor = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $valor) ?? '';
    $valor = preg_replace('/\s+/u', ' ', $valor) ?? '';

    if (function_exists('mb_substr')) {
        return mb_substr($valor, 0, $max, 'UTF-8');
    }

    return substr($valor, 0, $max);
}

function js($valor): string {
    return json_encode($valor, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
}

function hasPermission(string $modulo, ?int $rol = null): bool {
    $rol = $rol ?? (int)($_SESSION['rol_id'] ?? 0);
    return isset(PERMISOS[$modulo]) && in_array($rol, PERMISOS[$modulo], true);
}

function auditarAccesoDenegado(?PDO $conn = null): void {
    if (!$conn instanceof PDO || !isset($_SESSION['usuario_id'])) {
        return;
    }

    try {
        $stmt = $conn->prepare("INSERT INTO auditoria (usuario_id, accion, detalles) VALUES (?, 'INTRUSION_BLOQUEADA', ?)");
        $stmt->execute([
            (int)$_SESSION['usuario_id'],
            'Intentó acceder sin permisos a ' . ($_SERVER['REQUEST_URI'] ?? 'desconocido') . '. IP: ' . ($_SERVER['REMOTE_ADDR'] ?? 'desconocida')
        ]);
    } catch (Exception $e) {
        error_log('No se pudo auditar acceso denegado: ' . $e->getMessage());
    }
}

function requirePermission(string $modulo, ?PDO $conn = null): void {
    requireLogin();

    if (!hasPermission($modulo)) {
        auditarAccesoDenegado($conn);
        header('Location: ' . roleHomePath() . '?error=acceso_denegado');
        exit;
    }
}

function rateLimitFile(): string {
    $ip = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    return sys_get_temp_dir() . '/resto_login_fail_' . $ip . '.json';
}

function verificarRateLimit(): void {
    $archivo = rateLimitFile();
    if (!is_file($archivo)) {
        return;
    }

    $data = json_decode((string)file_get_contents($archivo), true);
    $intentos = (int)($data['intentos'] ?? 0);
    $ultimo = (int)($data['ultimo'] ?? filemtime($archivo));
    $tiempo_bloqueo = 15 * 60;

    if ($intentos >= 5 && (time() - $ultimo) < $tiempo_bloqueo) {
        $faltan = (int)ceil(($tiempo_bloqueo - (time() - $ultimo)) / 60);
        http_response_code(429);
        die("<div style='font-family:sans-serif; text-align:center; margin-top:50px; color:#dc3545;'>
                <h2>Acceso bloqueado</h2>
                <p>Demasiados intentos fallidos. Espere <b>$faltan minutos</b> antes de volver a intentar.</p>
             </div>");
    }

    if ((time() - $ultimo) >= $tiempo_bloqueo) {
        @unlink($archivo);
    }
}

function registrarIntentoFallido(): void {
    $archivo = rateLimitFile();
    $data = is_file($archivo) ? json_decode((string)file_get_contents($archivo), true) : [];
    $intentos = (int)($data['intentos'] ?? 0) + 1;
    file_put_contents($archivo, json_encode(['intentos' => $intentos, 'ultimo' => time()], JSON_THROW_ON_ERROR), LOCK_EX);
}

function limpiarRateLimit(): void {
    $archivo = rateLimitFile();
    if (is_file($archivo)) {
        @unlink($archivo);
    }
}

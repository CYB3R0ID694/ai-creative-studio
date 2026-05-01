<?php
/**
 * AI Creative Studio — Bootstrap
 * Loads config, starts session, wires up core services.
 */
declare(strict_types=1);

// ── Config ────────────────────────────────────────────────────────────────────
require_once __DIR__ . '/config/config.php';

// ── PSR-4-style Autoloader ────────────────────────────────────────────────────
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    $base   = __DIR__ . '/src/';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file     = $base . str_replace('\\', '/', $relative) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

// ── Error Handling ────────────────────────────────────────────────────────────
if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
    set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
        error_log("[$errno] $errstr in $errfile:$errline");
        return true;
    });
}

// ── Session ───────────────────────────────────────────────────────────────────
session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path'     => '/',
    'secure'   => SESSION_SECURE,
    'httponly' => true,
    'samesite' => SESSION_SAMESITE,
]);

if (session_status() === PHP_SESSION_NONE) {
    session_name('AICS_SID');
    session_start();
}

// ── Security Headers ──────────────────────────────────────────────────────────
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob:;");
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
}

// ── Service Container (simple) ────────────────────────────────────────────────
use App\Database\Database;
use App\Auth\AuthService;
use App\Auth\CaptchaService;
use App\Api\ApiVault;
use App\Api\ApiRouter;
use App\Storage\StorageService;

$db      = Database::getInstance();
$auth    = new AuthService($db);
$captcha = new CaptchaService($db);
$vault   = new ApiVault($db);
$storage = new StorageService();

// Periodic cleanup (1% chance per request — lightweight)
if (random_int(1, 100) === 1) {
    $db->purgeExpired();
    $storage->purgeOldFiles();
}

// ── Routing Helper ─────────────────────────────────────────────────────────────
function redirect(string $path, int $code = 302): never
{
    header("Location: " . APP_URL . $path, true, $code);
    exit;
}

function requireAuth(AuthService $auth): int
{
    if (!$auth->isAuthenticated()) {
        redirect('/login.php');
    }
    return $auth->currentUserId();
}

function jsonResponse(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function csrfField(AuthService $auth): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($auth->getCsrfToken()) . '">';
}

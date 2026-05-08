<?php
/**
 * AI Creative Studio — Configuration Loader
 * Parses .env and exposes typed constants throughout the app.
 */
declare(strict_types=1);

// ── Locate & parse .env ──────────────────────────────────────────────────────
$envFile = dirname(__DIR__) . '/.env';
if (!file_exists($envFile)) {
    throw new RuntimeException('.env file not found. Copy .env.example to .env and configure it.');
}

$lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
foreach ($lines as $line) {
    if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $key   = trim($key);
    $value = trim($value);
    // Strip inline comments
    if (str_contains($value, ' #')) {
        $value = trim(explode(' #', $value, 2)[0]);
    }
    // Strip surrounding quotes
    if (
        (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
        (str_starts_with($value, "'") && str_ends_with($value, "'"))
    ) {
        $value = substr($value, 1, -1);
    }
    putenv("$key=$value");
    $_ENV[$key] = $value;
}

// ── Helper ───────────────────────────────────────────────────────────────────
function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

// ── Required key validation ───────────────────────────────────────────────────
$requiredKeys = ['MASTER_KEY', 'APP_SECRET', 'DB_PATH'];
foreach ($requiredKeys as $required) {
    if (!env($required)) {
        throw new RuntimeException("Required env key '$required' is not set.");
    }
}

$masterKey = env('MASTER_KEY');
if (strlen($masterKey) < 32) {
    throw new RuntimeException('MASTER_KEY must be at least 32 hex characters (64 recommended). Generate: php -r "echo bin2hex(random_bytes(32));"');
}

// ── Constants ─────────────────────────────────────────────────────────────────
define('APP_NAME',     env('APP_NAME', 'AI Creative Studio'));
define('APP_URL',      rtrim((string) env('APP_URL', 'http://localhost'), '/'));
define('APP_ENV',      env('APP_ENV', 'production'));
define('APP_DEBUG',    filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN));

define('MASTER_KEY',   env('MASTER_KEY'));          // AES vault key — never expose
define('APP_SECRET',   env('APP_SECRET'));          // Session/HMAC signing

define('DB_PATH',      env('DB_PATH'));
define('STORAGE_BASE', env('STORAGE_BASE', dirname(__DIR__) . '/storage'));
define('STORAGE_MAX_AGE_DAYS', (int) env('STORAGE_MAX_AGE_DAYS', 180));

define('SESSION_LIFETIME', (int) env('SESSION_LIFETIME', 28800));
define('SESSION_SECURE',   filter_var(env('SESSION_SECURE', true),  FILTER_VALIDATE_BOOLEAN));
define('SESSION_SAMESITE', env('SESSION_SAMESITE', 'Strict'));

define('CIPHER_ALGO',  'aes-256-cbc');
define('HASH_ALGO',    'sha256');
define('TOTP_ISSUER',  APP_NAME);
define('TOTP_DIGITS',  6);
define('TOTP_PERIOD',  30);

define('CAPTCHA_TTL',  600); // seconds a CAPTCHA answer is valid

// Supported AI providers (display name => internal slug)
define('AI_PROVIDERS', [
    'Google Gemini Flash'  => 'gemini_flash',
    'Google Gemini Pro'    => 'gemini_pro',
    'Google Gemini Nano'   => 'gemini_nano',
    'Nano Banana Pro'      => 'nano_banana_pro',
    'DeepMind Imagen'      => 'google_imagen',
    'OpenAI GPT-4o'        => 'openai_gpt4o',
    'OpenAI DALL-E 3'      => 'openai_dalle3',
    'Adobe Firefly'        => 'adobe_firefly',
    'HuggingFace SDXL'     => 'huggingface_sdxl',
    'Pollinations (FLUX)'  => 'pollinations_flux',
    'Pollinations (Turbo)' => 'pollinations_turbo',
    'Pollinations (Realism)' => 'pollinations_realism',
    'Pollinations (Anime)' => 'pollinations_anime',
    'Pollinations (3D)'    => 'pollinations_3d',
    'Together AI'          => 'together_ai',
    'Prodia API'           => 'prodia_ai',
    'Canva AI'             => 'canva_ai',
    'Robohash'             => 'robohash',
    'Lorem Picsum'         => 'lorem_picsum',
    'Lorem Flickr'         => 'lorem_flickr',
    'Placebear'            => 'placebear',
    'Placebeard'           => 'placebeard',
    'DummyImage'           => 'dummyimage',
    'PlaceDog'             => 'placedog',
]);

// Providers that do not require any API Key
define('FREE_PROVIDERS', [
    'pollinations_flux',
    'pollinations_turbo',
    'pollinations_realism',
    'pollinations_anime',
    'pollinations_3d',
    'robohash',
    'lorem_picsum',
    'lorem_flickr',
    'placebear',
    'placebeard',
    'dummyimage',
    'placedog',
]);

// Aspect ratio presets [label => [w, h]]
define('ASPECT_RATIOS', [
    '1:1'  => [1024, 1024],
    '4:3'  => [1024,  768],
    '3:4'  => [ 768, 1024],
    '16:9' => [1920, 1080],
    '9:16' => [1080, 1920],
]);

<?php
/**
 * Application Global Configuration
 * Smart Immunization Management System
 */

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

define('APP_NAME', 'CareShield — Smart Immunization Management System');
define('APP_SHORT_NAME', 'CareShield');
define('APP_VERSION', '1.0.0');
define('ROOT_PATH', dirname(__DIR__));
define('QR_UPLOAD_DIR', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'qrcodes');
define('CERT_SECRET_KEY', 'CareShield_IMM_2026_Secure_HMAC_Key_Change_In_Prod');

// Supported official national immunization schedules
define('SUPPORTED_COUNTRIES', [
    'US' => 'United States (CDC 2025 Schedule)',
    'IN' => 'India (MoHFW UIP 2025 Schedule)',
]);

/**
 * Dynamically resolve the application's base URL (works in XAMPP subdirectories and php -S).
 */
function app_base_url(): string
{
    static $baseUrl = null;
    if ($baseUrl !== null) {
        return $baseUrl;
    }

    if (php_sapi_name() === 'cli') {
        $baseUrl = 'http://localhost/smart-immunization-system';
        return $baseUrl;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(ROOT_PATH) ?: '');

    $subPath = '';
    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $subPath = substr($appRoot, strlen($docRoot));
    } elseif (!empty($_SERVER['SCRIPT_NAME'])) {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        $subPath = ($dir === '/' || $dir === '.') ? '' : $dir;
    }

    $subPath = '/' . trim($subPath, '/');
    if ($subPath === '/') {
        $subPath = '';
    }

    $baseUrl = $scheme . '://' . $host . $subPath;
    return $baseUrl;
}

function url(string $path = ''): string
{
    $base = rtrim(app_base_url(), '/');
    $path = ltrim($path, '/');
    return $path === '' ? $base . '/' : $base . '/' . $path;
}

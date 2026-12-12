<?php
/**
 * Authentication, Session Security, CSRF Protection & Role-Based Access Control
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function verify_csrf_or_die(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf()) {
        http_response_code(403);
        die('Invalid or expired security token (CSRF verification failed). Please refresh and try again.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    static $cachedUser = null;
    if ($cachedUser !== null && (int)$cachedUser['id'] === (int)$_SESSION['user_id']) {
        return $cachedUser;
    }

    $pdo = get_db_connection();
    $stmt = $pdo->prepare('SELECT id, full_name, email, role, phone, license_number, specialization, is_verified, is_active, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || !(int)$user['is_active']) {
        logout_user();
        return null;
    }

    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['full_name'];
    $cachedUser = $user;
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['login_time'] = time();
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function has_role($roles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $roles = is_array($roles) ? $roles : [$roles];
    return in_array($user['role'], $roles, true);
}

/**
 * Only a verified healthcare professional (doctor or clinician-admin with license & verification)
 * may record administered vaccines or issue official vaccination certificates.
 */
function is_verified_clinician(?array $user = null): bool
{
    $user = $user ?? current_user();
    if (!$user) {
        return false;
    }
    return in_array($user['role'], ['doctor', 'admin'], true)
        && (int)$user['is_verified'] === 1
        && !empty($user['license_number']);
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('warning', 'Please sign in to access that page.');
        header('Location: ' . url('login.php'));
        exit;
    }
    return $user;
}

function require_role($roles): array
{
    $user = require_login();
    if (!has_role($roles)) {
        http_response_code(403);
        set_flash('danger', 'Access denied: insufficient permissions for your account role.');
        header('Location: ' . url('dashboard.php'));
        exit;
    }
    return $user;
}

function require_verified_clinician(): array
{
    $user = require_login();
    if (!is_verified_clinician($user)) {
        http_response_code(403);
        set_flash('danger', 'Healthcare professional verification is required to administer vaccines or issue official certificates.');
        header('Location: ' . url('dashboard.php'));
        exit;
    }
    return $user;
}

/**
 * Enforce strict patient medical data access control (prevents IDOR).
 */
function can_access_patient(array $patient, ?array $user = null): bool
{
    $user = $user ?? current_user();
    if (!$user) {
        return false;
    }
    if (in_array($user['role'], ['admin', 'doctor'], true)) {
        return true;
    }
    return (int)$patient['user_id'] === (int)$user['id'];
}

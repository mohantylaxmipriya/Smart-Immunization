<?php
/**
 * MySQL Database Connection (PDO with Prepared Statements)
 * Configured for XAMPP default MySQL (root / empty password).
 */

define('DB_HOST', getenv('SIMS_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('SIMS_DB_PORT') ?: '3306');
define('DB_NAME', getenv('SIMS_DB_NAME') ?: 'smart_immunization_db');
define('DB_USER', getenv('SIMS_DB_USER') ?: 'root');
define('DB_PASS', getenv('SIMS_DB_PASS') !== false ? getenv('SIMS_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Return singleton PDO connection.
 */
function get_db_connection(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        ensure_demo_passwords_initialized($pdo);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        $safeMsg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        die(
            '<div style="font-family:system-ui,sans-serif;max-width:680px;margin:40px auto;padding:24px;border:1px solid #bae6fd;border-radius:12px;background:#f0f9ff;color:#0c4a6e;">'
            . '<h2 style="margin-top:0;">Database Connection Error</h2>'
            . '<p>Could not connect to MySQL database <strong>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
            . '<p><strong>Please verify in XAMPP:</strong></p>'
            . '<ol><li>Apache and MySQL services are running in XAMPP Control Panel.</li>'
            . '<li>You imported <code>database/smart_immunization.sql</code> via phpMyAdmin.</li>'
            . '<li>Credentials in <code>config/database.php</code> match your MySQL user.</li></ol>'
            . '<p style="font-size:13px;color:#0369a1;">Technical details: ' . $safeMsg . '</p>'
            . '</div>'
        );
    }
}

/**
 * Replace sentinel hashes on seeded demo accounts with real PHP password_hash() bcrypt hashes.
 */
function ensure_demo_passwords_initialized(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE password_hash = '__DEMO_SEED_PENDING__'");
        $stmt->execute();
        $rows = $stmt->fetchAll();
        if (!empty($rows)) {
            $demoHash = password_hash('Demo@1234', PASSWORD_BCRYPT);
            $upd = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = '__DEMO_SEED_PENDING__'");
            foreach ($rows as $row) {
                $upd->execute([$demoHash, $row['id']]);
            }
        }
    } catch (Throwable $e) {
        // Ignore if schema not yet initialized
    }
}

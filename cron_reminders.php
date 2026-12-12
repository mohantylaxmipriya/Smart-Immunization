<?php
/**
 * Automated Reminder Job Runner
 * Can be executed via CLI (`php cron_reminders.php`) or Task Scheduler / Cron.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/mailer.php';

if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/includes/auth.php';
    require_role('admin');
}

$pdo = get_db_connection();
$summary = run_automated_reminder_scan($pdo);

if (php_sapi_name() === 'cli') {
    echo sprintf(
        "[%s] Reminder scan complete: upcoming=%d, overdue=%d, appointments=%d, inventory=%d\n",
        date('Y-m-d H:i:s'),
        $summary['upcoming'],
        $summary['overdue'],
        $summary['appointments'],
        $summary['inventory']
    );
} else {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'summary' => $summary]);
}

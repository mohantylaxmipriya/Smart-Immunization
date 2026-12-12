<?php
/**
 * Email / Notification Configuration
 * Supports PHP mail() or optional SMTP relay, and always logs reminders to the database.
 */

define('MAIL_FROM_EMAIL', 'notifications@careshieldclinic.local');
define('MAIL_FROM_NAME', 'CareShield Immunization Clinic');
define('MAIL_TRANSPORT', 'php_mail'); // 'php_mail' or 'log_only'

/**
 * Load dynamic clinic settings from database with safe defaults.
 */
function get_clinic_settings(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $defaults = [
        'clinic_name' => 'CareShield Smart Immunization Clinic',
        'clinic_email' => MAIL_FROM_EMAIL,
        'clinic_phone' => '+1 (555) 234-8910',
        'clinic_address' => '420 Medical Plaza Suite 300, Healthcare District',
        'default_country_code' => 'US',
        'reminder_days_before' => '7',
        'expiry_alert_days' => '45',
        'email_notifications_enabled' => '1',
        'send_overdue_alerts' => '1',
    ];

    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM clinic_settings')->fetchAll();
        foreach ($rows as $r) {
            $defaults[$r['setting_key']] = $r['setting_value'];
        }
    } catch (Throwable $e) {
        // Fallback to defaults
    }

    $cache = $defaults;
    return $cache;
}

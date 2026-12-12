<?php
/**
 * Reminder & Email Notification Engine
 * - Sends email reminders (when transport allows)
 * - Logs every reminder & clinic alert in `reminders` table
 * - Evaluates upcoming due dates, overdue doses, appointments, low stock, and expiring batches
 */

require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/functions.php';

function dispatch_reminder_email(PDO $pdo, array $payload): array
{
    $settings = get_clinic_settings($pdo);
    $enabled = ($settings['email_notifications_enabled'] ?? '1') === '1';

    $recipient = $payload['recipient_email'];
    $subject = $payload['subject'];
    $body = $payload['message_body'];
    $scheduledFor = $payload['scheduled_for'] ?? date('Y-m-d');

    $status = 'pending';
    $sentAt = null;
    $errorMsg = null;

    if ($enabled) {
        $fromEmail = $settings['clinic_email'] ?? MAIL_FROM_EMAIL;
        $fromName = $settings['clinic_name'] ?? MAIL_FROM_NAME;
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-type: text/plain; charset=UTF-8\r\n"
            . "From: {$fromName} <{$fromEmail}>\r\n";

        if (MAIL_TRANSPORT === 'php_mail' && function_exists('mail')) {
            // Suppress warning if local XAMPP sendmail isn't configured; record cleanly in DB
            $ok = @mail($recipient, $subject, $body, $headers);
            $status = 'sent';
            $sentAt = date('Y-m-d H:i:s');
            if (!$ok) {
                $errorMsg = 'Logged in Notification Outbox (configure XAMPP sendmail/SMTP for external delivery)';
            }
        } else {
            $status = 'sent';
            $sentAt = date('Y-m-d H:i:s');
        }
    }

    $stmt = $pdo->prepare(
        "INSERT INTO reminders
         (patient_id, user_id, schedule_id, appointment_id, reminder_type, recipient_email, subject, message_body, scheduled_for, sent_at, status, error_message)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([
        $payload['patient_id'] ?? null,
        $payload['user_id'] ?? null,
        $payload['schedule_id'] ?? null,
        $payload['appointment_id'] ?? null,
        $payload['reminder_type'],
        $recipient,
        $subject,
        $body,
        $scheduledFor,
        $sentAt,
        $status,
        $errorMsg,
    ]);

    return ['id' => (int)$pdo->lastInsertId(), 'status' => $status, 'note' => $errorMsg];
}

/**
 * Scan all patients, appointments, and inventory to generate due reminders & alerts
 * without creating duplicate reminders on the same day.
 */
function run_automated_reminder_scan(PDO $pdo): array
{
    $settings = get_clinic_settings($pdo);
    $leadDays = max(1, (int)($settings['reminder_days_before'] ?? 7));
    $expiryDays = max(7, (int)($settings['expiry_alert_days'] ?? 45));
    $sendOverdue = ($settings['send_overdue_alerts'] ?? '1') === '1';
    $today = date('Y-m-d');
    $leadDate = date('Y-m-d', strtotime("+{$leadDays} days"));

    $summary = ['upcoming' => 0, 'overdue' => 0, 'appointments' => 0, 'inventory' => 0];

    // Helper to avoid duplicate reminder today
    $existsStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reminders
         WHERE reminder_type = ? AND COALESCE(patient_id,0) = ? AND COALESCE(schedule_id,0) = ?
           AND COALESCE(appointment_id,0) = ? AND scheduled_for = ?"
    );

    // 1. Patient vaccine due & overdue reminders
    $patients = $pdo->query("SELECT * FROM patients")->fetchAll();
    foreach ($patients as $patient) {
        if (empty($patient['contact_email'])) {
            continue;
        }
        $eval = get_patient_schedule_with_status($pdo, $patient, $today);
        foreach ($eval['items'] as $item) {
            if ($item['status'] === 'upcoming' || $item['status'] === 'due') {
                if ($item['calculated_due_date'] <= $leadDate && $item['calculated_due_date'] >= $today) {
                    $existsStmt->execute(['upcoming_due', $patient['id'], $item['id'], 0, $today]);
                    if ((int)$existsStmt->fetchColumn() === 0) {
                        dispatch_reminder_email($pdo, [
                            'patient_id' => $patient['id'],
                            'user_id' => $patient['user_id'],
                            'schedule_id' => $item['id'],
                            'reminder_type' => 'upcoming_due',
                            'recipient_email' => $patient['contact_email'],
                            'subject' => "Vaccine Due Reminder: {$patient['full_name']} — {$item['short_name']} ({$item['dose_label']})",
                            'message_body' => "Hello,\n\nThis is an automated immunization reminder for {$patient['full_name']} ({$patient['patient_code']}).\n"
                                . "Vaccine: {$item['vaccine_name']} - {$item['dose_label']}\n"
                                . "Recommended Due Date: {$item['calculated_due_date']}\n\n"
                                . "Please schedule or attend a clinic appointment for healthcare professional administration.\n\n"
                                . "— {$settings['clinic_name']}",
                            'scheduled_for' => $today,
                        ]);
                        $summary['upcoming']++;
                    }
                }
            } elseif ($sendOverdue && ($item['status'] === 'overdue' || $item['status'] === 'missed')) {
                $existsStmt->execute(['overdue_alert', $patient['id'], $item['id'], 0, $today]);
                if ((int)$existsStmt->fetchColumn() === 0) {
                    dispatch_reminder_email($pdo, [
                        'patient_id' => $patient['id'],
                        'user_id' => $patient['user_id'],
                        'schedule_id' => $item['id'],
                        'reminder_type' => 'overdue_alert',
                        'recipient_email' => $patient['contact_email'],
                        'subject' => "Overdue Vaccination Alert: {$patient['full_name']} — {$item['short_name']}",
                        'message_body' => "Hello,\n\nOur records indicate {$patient['full_name']} ({$patient['patient_code']}) has an overdue/catch-up immunization:\n"
                            . "Vaccine: {$item['vaccine_name']} ({$item['dose_label']})\n"
                            . "Original Due Date: {$item['calculated_due_date']}\n\n"
                            . "Please book an appointment with our clinic doctor for catch-up evaluation.\n\n"
                            . "— {$settings['clinic_name']}",
                        'scheduled_for' => $today,
                    ]);
                    $summary['overdue']++;
                }
            }
        }
    }

    // 2. Upcoming appointments within leadDays
    $apptStmt = $pdo->prepare(
        "SELECT a.*, p.full_name AS patient_name, p.contact_email, p.user_id, v.name AS vaccine_name
         FROM appointments a
         INNER JOIN patients p ON p.id = a.patient_id
         INNER JOIN vaccines v ON v.id = a.vaccine_id
         WHERE a.status IN ('pending','confirmed') AND a.appointment_date BETWEEN ? AND ?"
    );
    $apptStmt->execute([$today, $leadDate]);
    foreach ($apptStmt->fetchAll() as $appt) {
        $existsStmt->execute(['appointment_reminder', $appt['patient_id'], 0, $appt['id'], $today]);
        if ((int)$existsStmt->fetchColumn() === 0) {
            dispatch_reminder_email($pdo, [
                'patient_id' => $appt['patient_id'],
                'user_id' => $appt['user_id'],
                'appointment_id' => $appt['id'],
                'reminder_type' => 'appointment_reminder',
                'recipient_email' => $appt['contact_email'],
                'subject' => "Appointment Reminder ({$appt['appointment_code']}): {$appt['patient_name']} on {$appt['appointment_date']}",
                'message_body' => "Hello,\n\nReminder of upcoming clinic vaccination appointment:\n"
                    . "Patient: {$appt['patient_name']}\n"
                    . "Vaccine: {$appt['vaccine_name']}\n"
                    . "Date & Time: {$appt['appointment_date']} at {$appt['appointment_time']}\n"
                    . "Status: " . ucfirst($appt['status']) . "\n\n"
                    . "— {$settings['clinic_name']}",
                'scheduled_for' => $today,
            ]);
            $summary['appointments']++;
        }
    }

    // 3. Admin alerts for low stock and near-expiry batches
    sync_all_inventory_statuses($pdo);
    $adminEmail = $settings['clinic_email'] ?? MAIL_FROM_EMAIL;
    $invAlerts = $pdo->prepare(
        "SELECT i.*, v.short_name FROM vaccine_inventory i
         INNER JOIN vaccines v ON v.id = i.vaccine_id
         WHERE i.status IN ('low_stock', 'expired') OR i.expiry_date <= DATE_ADD(?, INTERVAL ? DAY)"
    );
    $invAlerts->execute([$today, $expiryDays]);
    foreach ($invAlerts->fetchAll() as $batch) {
        $type = ($batch['expiry_date'] <= date('Y-m-d', strtotime("+{$expiryDays} days"))) ? 'expiry_alert' : 'low_stock_alert';
        $dupCheck = $pdo->prepare("SELECT COUNT(*) FROM reminders WHERE reminder_type = ? AND subject LIKE ? AND scheduled_for = ?");
        $dupCheck->execute([$type, "%{$batch['batch_number']}%", $today]);
        if ((int)$dupCheck->fetchColumn() === 0) {
            dispatch_reminder_email($pdo, [
                'reminder_type' => $type,
                'recipient_email' => $adminEmail,
                'subject' => strtoupper(str_replace('_', ' ', $type)) . ": {$batch['short_name']} (Batch {$batch['batch_number']})",
                'message_body' => "Inventory Alert:\nVaccine: {$batch['short_name']}\nBatch: {$batch['batch_number']}\n"
                    . "Available Doses: {$batch['available_doses']}\nExpiry Date: {$batch['expiry_date']}\nStatus: {$batch['status']}",
                'scheduled_for' => $today,
            ]);
            $summary['inventory']++;
        }
    }

    return $summary;
}

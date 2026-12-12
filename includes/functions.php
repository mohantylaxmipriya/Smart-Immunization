<?php
/**
 * Core Domain Functions:
 * - Sanitization & formatting
 * - Age calculation
 * - Configurable Vaccine Due-Date & Status Engine
 * - Inventory status synchronization
 */

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function sanitize_string(?string $value): string
{
    return trim(strip_tags((string)$value));
}

function valid_date(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt && $dt->format('Y-m-d') === $date;
}

/**
 * Automatically calculate patient's current age from DOB.
 */
function calculate_age_details(string $dob, ?string $refDate = null): array
{
    $birth = new DateTime($dob);
    $now = $refDate ? new DateTime($refDate) : new DateTime('today');
    if ($birth > $now) {
        return [
            'years' => 0,
            'months' => 0,
            'days' => 0,
            'total_days' => 0,
            'label' => '0 days',
        ];
    }

    $diff = $birth->diff($now);
    $totalDays = (int)$diff->days;

    if ($diff->y >= 2) {
        $label = $diff->y . ' yrs' . ($diff->m > 0 ? ', ' . $diff->m . ' mo' : '');
    } elseif ($diff->y === 1) {
        $totalMonths = ($diff->y * 12) + $diff->m;
        $label = $totalMonths . ' months';
    } elseif ($diff->m >= 1) {
        $label = $diff->m . ' mo, ' . $diff->d . ' days';
    } else {
        $weeks = intdiv($totalDays, 7);
        $label = $weeks >= 1 ? "{$weeks} wks ({$totalDays} days)" : "{$totalDays} days";
    }

    return [
        'years' => $diff->y,
        'months' => $diff->m,
        'days' => $diff->d,
        'total_days' => $totalDays,
        'label' => $label,
    ];
}

/**
 * Compute full vaccination schedule and due-date status for a patient
 * using the approved, configurable country + age-group schedule.
 */
function get_patient_schedule_with_status(PDO $pdo, array $patient, ?string $todayStr = null): array
{
    $today = new DateTime($todayStr ?: 'today');
    $dob = new DateTime($patient['date_of_birth']);
    $country = $patient['country_code'] ?: 'US';
    $ageGroup = $patient['patient_type'] === 'adult' ? 'adult' : 'child';

    $schedStmt = $pdo->prepare(
        "SELECT s.*, v.code AS vaccine_code, v.name AS vaccine_name, v.short_name,
                v.disease_prevented, v.route, v.standard_dosage
         FROM vaccination_schedules s
         INNER JOIN vaccines v ON v.id = s.vaccine_id
         WHERE s.country_code = ? AND s.age_group = ? AND s.is_active = 1 AND v.is_active = 1
         ORDER BY s.recommended_age_days ASC, v.short_name ASC, s.dose_number ASC"
    );
    $schedStmt->execute([$country, $ageGroup]);
    $schedules = $schedStmt->fetchAll();

    // Fetch verified vaccination records for this patient
    $recStmt = $pdo->prepare(
        "SELECT r.*, u.full_name AS doctor_name, u.license_number AS doctor_license
         FROM vaccination_records r
         INNER JOIN users u ON u.id = r.verified_by
         WHERE r.patient_id = ? AND r.verification_status = 'verified'
         ORDER BY r.administered_date ASC"
    );
    $recStmt->execute([$patient['id']]);
    $records = $recStmt->fetchAll();

    // Index records by schedule_id and by vaccine_id+dose_number
    $byScheduleId = [];
    $byVaccineDose = [];
    $latestByVaccine = [];
    foreach ($records as $rec) {
        if (!empty($rec['schedule_id'])) {
            $byScheduleId[(int)$rec['schedule_id']] = $rec;
        }
        $key = (int)$rec['vaccine_id'] . ':' . (int)$rec['dose_number'];
        $byVaccineDose[$key] = $rec;
        $latestByVaccine[(int)$rec['vaccine_id']][(int)$rec['dose_number']] = $rec;
    }

    $items = [];
    $counts = [
        'total' => 0,
        'completed' => 0,
        'due' => 0,
        'upcoming' => 0,
        'overdue' => 0,
        'missed' => 0,
    ];
    $nextVaccinationDate = null;
    $nextVaccineItem = null;

    foreach ($schedules as $s) {
        $counts['total']++;
        $sid = (int)$s['id'];
        $vid = (int)$s['vaccine_id'];
        $doseNo = (int)$s['dose_number'];

        $matchedRecord = $byScheduleId[$sid] ?? ($byVaccineDose["{$vid}:{$doseNo}"] ?? null);

        // Base recommended due date from DOB
        $dueDate = (clone $dob)->modify('+' . (int)$s['recommended_age_days'] . ' days');

        // Respect minimum interval from previous dose if previous dose was administered late
        if ($doseNo > 1 && (int)$s['min_interval_days'] > 0 && isset($latestByVaccine[$vid][$doseNo - 1])) {
            $prevAdminDate = new DateTime($latestByVaccine[$vid][$doseNo - 1]['administered_date']);
            $minNextDate = $prevAdminDate->modify('+' . (int)$s['min_interval_days'] . ' days');
            if ($minNextDate > $dueDate) {
                $dueDate = $minNextDate;
            }
        }

        $graceEnd = (clone $dueDate)->modify('+' . (int)$s['grace_window_days'] . ' days');
        $missedStart = (clone $dueDate)->modify('+' . (int)$s['missed_after_days'] . ' days');

        if ($matchedRecord) {
            $status = 'completed';
            $counts['completed']++;
        } elseif ($today < $dueDate) {
            $daysUntil = (int)$today->diff($dueDate)->days;
            $status = ($daysUntil <= 14) ? 'due' : 'upcoming';
            $counts[$status]++;
        } elseif ($today <= $graceEnd) {
            $status = 'due';
            $counts['due']++;
        } elseif ($today <= $missedStart) {
            $status = 'overdue';
            $counts['overdue']++;
        } else {
            $status = 'missed';
            $counts['missed']++;
        }

        $dueDateStr = $dueDate->format('Y-m-d');
        if ($status !== 'completed') {
            if ($nextVaccinationDate === null || $dueDateStr < $nextVaccinationDate) {
                $nextVaccinationDate = $dueDateStr;
                $nextVaccineItem = [
                    'vaccine_name' => $s['short_name'],
                    'dose_label' => $s['dose_label'],
                    'due_date' => $dueDateStr,
                    'status' => $status,
                ];
            }
        }

        $daysDiff = (int)$today->diff($dueDate)->format('%r%a');

        $items[] = array_merge($s, [
            'calculated_due_date' => $dueDateStr,
            'grace_end_date' => $graceEnd->format('Y-m-d'),
            'status' => $status,
            'days_diff' => $daysDiff,
            'record' => $matchedRecord,
        ]);
    }

    $completionRate = $counts['total'] > 0
        ? (int)round(($counts['completed'] / $counts['total']) * 100)
        : 0;

    return [
        'items' => $items,
        'counts' => $counts,
        'completion_rate' => $completionRate,
        'next_vaccination_date' => $nextVaccinationDate,
        'next_vaccine' => $nextVaccineItem,
    ];
}

/**
 * Recompute inventory status ('available', 'low_stock', 'expired', 'depleted') based on doses & expiry.
 */
function compute_inventory_status(int $availableDoses, int $lowStockThreshold, string $expiryDate): string
{
    if ($expiryDate < date('Y-m-d')) {
        return 'expired';
    }
    if ($availableDoses <= 0) {
        return 'depleted';
    }
    if ($availableDoses <= $lowStockThreshold) {
        return 'low_stock';
    }
    return 'available';
}

function sync_all_inventory_statuses(PDO $pdo): void
{
    $rows = $pdo->query('SELECT id, available_doses, low_stock_threshold, expiry_date, status FROM vaccine_inventory')->fetchAll();
    $upd = $pdo->prepare('UPDATE vaccine_inventory SET status = ? WHERE id = ?');
    foreach ($rows as $row) {
        $newStatus = compute_inventory_status(
            (int)$row['available_doses'],
            (int)$row['low_stock_threshold'],
            $row['expiry_date']
        );
        if ($newStatus !== $row['status']) {
            $upd->execute([$newStatus, $row['id']]);
        }
    }
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'completed', 'verified', 'valid', 'available', 'confirmed', 'sent' => 'badge-soft-success',
        'due', 'pending', 'low_stock' => 'badge-soft-warning',
        'upcoming' => 'badge-soft-info',
        'overdue', 'missed', 'expired', 'depleted', 'cancelled', 'revoked', 'failed' => 'badge-soft-danger',
        default => 'badge-soft-secondary',
    };
}

function format_readable_date(?string $date): string
{
    if (empty($date)) {
        return '—';
    }
    return date('M d, Y', strtotime($date));
}

function generate_code(string $prefix): string
{
    return $prefix . '-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

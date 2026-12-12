<?php
$pageTitle = 'Admin Dashboard — CareShield Smart Immunization';
$activePage = 'admin';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer.php';

$admin = require_role('admin');
$pdo = get_db_connection();

// CSV Report Export
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="immunization_report_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Patient Code', 'Patient Name', 'Type', 'Country Schedule', 'Vaccine', 'Dose', 'Administered Date', 'Batch Number', 'Verified Clinician', 'License No']);
    $rows = $pdo->query(
        "SELECT p.patient_code, p.full_name, p.patient_type, p.country_code, v.name, r.dose_number,
                r.administered_date, r.batch_number, u.full_name AS doc_name, u.license_number
         FROM vaccination_records r
         INNER JOIN patients p ON p.id = r.patient_id
         INNER JOIN vaccines v ON v.id = r.vaccine_id
         INNER JOIN users u ON u.id = r.verified_by
         WHERE r.verification_status = 'verified'
         ORDER BY r.administered_date DESC"
    )->fetchAll(PDO::FETCH_NUM);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $action = $_POST['action'] ?? '';

    if ($action === 'verify_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $pdo->prepare('UPDATE users SET is_verified = 1 WHERE id = ?')->execute([$uid]);
        set_flash('success', 'Healthcare professional license verified successfully.');
    } elseif ($action === 'toggle_user_active') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid !== (int)$admin['id']) {
            $pdo->prepare('UPDATE users SET is_active = NOT is_active WHERE id = ?')->execute([$uid]);
            set_flash('info', 'User account status updated.');
        }
    } elseif ($action === 'add_schedule') {
        $vaccineId = (int)($_POST['vaccine_id'] ?? 0);
        $country = $_POST['country_code'] ?? 'US';
        $ageGroup = $_POST['age_group'] ?? 'child';
        $source = sanitize_string($_POST['schedule_source'] ?? '');
        $doseNo = max(1, (int)($_POST['dose_number'] ?? 1));
        $doseLabel = sanitize_string($_POST['dose_label'] ?? '');
        $ageDays = max(0, (int)($_POST['recommended_age_days'] ?? 0));
        $graceDays = max(1, (int)($_POST['grace_window_days'] ?? 30));
        $missedDays = max($graceDays + 1, (int)($_POST['missed_after_days'] ?? 120));
        $minInterval = max(0, (int)($_POST['min_interval_days'] ?? 0));
        $notes = sanitize_string($_POST['notes'] ?? '');

        if ($vaccineId > 0 && $source !== '' && $doseLabel !== '') {
            $ins = $pdo->prepare(
                "INSERT INTO vaccination_schedules
                 (vaccine_id, country_code, schedule_source, age_group, dose_number, dose_label, recommended_age_days, grace_window_days, missed_after_days, min_interval_days, notes, updated_by, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)"
            );
            $ins->execute([$vaccineId, $country, $source, $ageGroup, $doseNo, $doseLabel, $ageDays, $graceDays, $missedDays, $minInterval, $notes, $admin['id']]);
            set_flash('success', 'Schedule rule added.');
        }
    } elseif ($action === 'toggle_schedule') {
        $sid = (int)($_POST['schedule_id'] ?? 0);
        $pdo->prepare('UPDATE vaccination_schedules SET is_active = NOT is_active, updated_by = ? WHERE id = ?')->execute([$admin['id'], $sid]);
        set_flash('info', 'Schedule rule visibility updated.');
    } elseif ($action === 'run_reminders') {
        $res = run_automated_reminder_scan($pdo);
        set_flash('success', "Reminder scan complete! Queued/sent: {$res['upcoming']} upcoming, {$res['overdue']} overdue, {$res['appointments']} appointment, {$res['inventory']} inventory alerts.");
    } elseif ($action === 'save_settings') {
        $keys = ['clinic_name', 'clinic_email', 'clinic_phone', 'reminder_days_before', 'expiry_alert_days'];
        $upd = $pdo->prepare('INSERT INTO clinic_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($keys as $k) {
            if (isset($_POST[$k])) {
                $upd->execute([$k, sanitize_string($_POST[$k])]);
            }
        }
        $upd->execute(['email_notifications_enabled', isset($_POST['email_notifications_enabled']) ? '1' : '0']);
        $upd->execute(['send_overdue_alerts', isset($_POST['send_overdue_alerts']) ? '1' : '0']);
        set_flash('success', 'Clinic reminder & notification settings saved.');
    }

    header('Location: ' . url('admin_dashboard.php'));
    exit;
}

sync_all_inventory_statuses($pdo);
$settings = get_clinic_settings($pdo);

$kpis = [
    'users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'patients' => (int)$pdo->query('SELECT COUNT(*) FROM patients')->fetchColumn(),
    'verified_doses' => (int)$pdo->query("SELECT COUNT(*) FROM vaccination_records WHERE verification_status = 'verified'")->fetchColumn(),
    'low_or_expiring' => (int)$pdo->query("SELECT COUNT(*) FROM vaccine_inventory WHERE status IN ('low_stock','expired','depleted') OR expiry_date <= DATE_ADD(CURDATE(), INTERVAL 45 DAY)")->fetchColumn(),
    'pending_doctors' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'doctor' AND is_verified = 0")->fetchColumn(),
];

$users = $pdo->query('SELECT * FROM users ORDER BY is_verified ASC, created_at DESC')->fetchAll();
$vaccines = $pdo->query('SELECT id, short_name, name FROM vaccines ORDER BY short_name ASC')->fetchAll();
$schedules = $pdo->query(
    "SELECT s.*, v.short_name FROM vaccination_schedules s
     INNER JOIN vaccines v ON v.id = s.vaccine_id
     ORDER BY s.country_code ASC, s.age_group ASC, s.recommended_age_days ASC"
)->fetchAll();
$reminders = $pdo->query('SELECT * FROM reminders ORDER BY created_at DESC LIMIT 25')->fetchAll();
$messages = $pdo->query('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 15')->fetchAll();

// Chart data: doses administered by vaccine
$chartRows = $pdo->query(
    "SELECT v.short_name, COUNT(r.id) AS total
     FROM vaccination_records r
     INNER JOIN vaccines v ON v.id = r.vaccine_id
     WHERE r.verification_status = 'verified'
     GROUP BY v.id, v.short_name
     ORDER BY total DESC LIMIT 8"
)->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 animate-in">
    <div>
      <h2 class="fw-bold text-dark mb-1">Clinic Administration &amp; Reports</h2>
      <p class="text-muted small mb-0">Manage users, verify healthcare professionals, configure schedules, and monitor reminders.</p>
    </div>
    <div class="d-flex gap-2">
      <form method="POST" class="d-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="run_reminders">
        <button type="submit" class="btn btn-medical"><i class="bi bi-bell-fill me-2"></i>Run Automated Reminder Scan</button>
      </form>
      <a href="<?= e(url('admin_dashboard.php?export=csv')) ?>" class="btn btn-outline-medical">
        <i class="bi bi-download me-1"></i>Export CSV Report
      </a>
    </div>
  </div>

  <!-- Admin KPIs -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="small text-muted fw-semibold">Total Users</div><div class="fs-2 fw-bolder text-dark"><?= $kpis['users'] ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="small text-muted fw-semibold">Patients Managed</div><div class="fs-2 fw-bolder text-primary"><?= $kpis['patients'] ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="small text-muted fw-semibold">Verified Vaccinations</div><div class="fs-2 fw-bolder text-success"><?= $kpis['verified_doses'] ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="small text-muted fw-semibold">Inventory / Doctor Alerts</div><div class="fs-2 fw-bolder text-danger"><?= $kpis['low_or_expiring'] + $kpis['pending_doctors'] ?></div></div></div>
  </div>

  <!-- Navigation Tabs -->
  <ul class="nav nav-pills gap-2 mb-4" id="adminTabs" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabUsers" type="button">Users &amp; Clinician Verification <?= $kpis['pending_doctors'] > 0 ? '<span class="badge bg-danger ms-1">' . $kpis['pending_doctors'] . '</span>' : '' ?></button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabSchedules" type="button">Immunization Schedules</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabReminders" type="button">Reminders &amp; Settings</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabReports" type="button">Reports &amp; Inquiries</button></li>
  </ul>

  <div class="tab-content">
    <!-- TAB 1: Users & Clinician Verification -->
    <div class="tab-pane fade show active" id="tabUsers">
      <div class="card-medical p-4">
        <h5 class="fw-bold mb-3">Registered Users &amp; Healthcare Professional Verification</h5>
        <div class="table-responsive">
          <table class="table table-medical align-middle mb-0">
            <thead>
              <tr><th>Name &amp; Email</th><th>Role</th><th>License / Spec</th><th>Verification</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <tr>
                  <td><div class="fw-bold"><?= e($u['full_name']) ?></div><div class="small text-muted"><?= e($u['email']) ?></div></td>
                  <td><span class="badge bg-primary-subtle text-primary text-uppercase"><?= e($u['role']) ?></span></td>
                  <td class="small"><?= e($u['license_number'] ?: '—') ?><div class="text-muted"><?= e($u['specialization']) ?></div></td>
                  <td>
                    <?php if ((int)$u['is_verified'] === 1): ?>
                      <span class="status-pill badge-soft-success">Verified</span>
                    <?php else: ?>
                      <span class="status-pill badge-soft-warning">Pending License Check</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="status-pill <?= (int)$u['is_active'] ? 'badge-soft-success' : 'badge-soft-danger' ?>">
                      <?= (int)$u['is_active'] ? 'Active' : 'Disabled' ?>
                    </span>
                  </td>
                  <td class="text-end">
                    <?php if ($u['role'] === 'doctor' && (int)$u['is_verified'] === 0): ?>
                      <form method="POST" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="verify_user">
                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                        <button class="btn btn-sm btn-success rounded-3">Verify License</button>
                      </form>
                    <?php endif; ?>
                    <?php if ((int)$u['id'] !== (int)$admin['id']): ?>
                      <form method="POST" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_user_active">
                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                        <button class="btn btn-sm btn-outline-secondary rounded-3"><?= (int)$u['is_active'] ? 'Disable' : 'Enable' ?></button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- TAB 2: Configurable Schedules -->
    <div class="tab-pane fade" id="tabSchedules">
      <div class="card-medical p-4 mb-4">
        <h5 class="fw-bold mb-3">Add Approved Schedule Rule</h5>
        <form method="POST" class="row g-2 align-items-end">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_schedule">
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Country</label>
            <select name="country_code" class="form-select form-select-sm">
              <?php foreach (SUPPORTED_COUNTRIES as $c => $lbl): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Group</label>
            <select name="age_group" class="form-select form-select-sm">
              <option value="child">Child</option>
              <option value="adult">Adult</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Vaccine</label>
            <select name="vaccine_id" class="form-select form-select-sm">
              <?php foreach ($vaccines as $v): ?><option value="<?= (int)$v['id'] ?>"><?= e($v['short_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Dose #</label>
            <input type="number" name="dose_number" class="form-control form-control-sm" min="1" value="1" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Dose Label</label>
            <input type="text" name="dose_label" class="form-control form-control-sm" placeholder="e.g., Booster (10 Years)" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Official Source</label>
            <input type="text" name="schedule_source" class="form-control form-control-sm" value="CDC 2025 Schedule" required>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Age (Days)</label>
            <input type="number" name="recommended_age_days" class="form-control form-control-sm" min="0" value="365" required>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Grace (Days)</label>
            <input type="number" name="grace_window_days" class="form-control form-control-sm" min="1" value="30" required>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Missed (Days)</label>
            <input type="number" name="missed_after_days" class="form-control form-control-sm" min="2" value="120" required>
          </div>
          <div class="col-md-3">
            <button type="submit" class="btn btn-medical btn-sm w-100">Add Schedule Rule</button>
          </div>
        </form>
      </div>

      <div class="card-medical p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="fw-bold mb-0">Configured Immunization Rules (<?= count($schedules) ?>)</h5>
          <input type="text" class="form-control form-control-sm w-auto" placeholder="Filter..." data-table-filter="#schedAdminTable">
        </div>
        <div class="table-responsive" style="max-height:460px;">
          <table class="table table-medical table-sm align-middle mb-0" id="schedAdminTable">
            <thead>
              <tr><th>Country</th><th>Group</th><th>Vaccine</th><th>Dose Label</th><th>Age (Days)</th><th>Source</th><th>Status</th><th class="text-end">Toggle</th></tr>
            </thead>
            <tbody>
              <?php foreach ($schedules as $s): ?>
                <tr>
                  <td><strong><?= e($s['country_code']) ?></strong></td>
                  <td class="text-capitalize"><?= e($s['age_group']) ?></td>
                  <td class="fw-semibold text-primary"><?= e($s['short_name']) ?></td>
                  <td><?= e($s['dose_label']) ?></td>
                  <td><?= (int)$s['recommended_age_days'] ?>d</td>
                  <td class="small text-muted"><?= e($s['schedule_source']) ?></td>
                  <td><span class="status-pill <?= (int)$s['is_active'] ? 'badge-soft-success' : 'badge-soft-secondary' ?>"><?= (int)$s['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                  <td class="text-end">
                    <form method="POST" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle_schedule">
                      <input type="hidden" name="schedule_id" value="<?= (int)$s['id'] ?>">
                      <button class="btn btn-sm btn-outline-secondary rounded-3"><?= (int)$s['is_active'] ? 'Disable' : 'Enable' ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- TAB 3: Reminders & Notification Settings -->
    <div class="tab-pane fade" id="tabReminders">
      <div class="row g-4">
        <div class="col-lg-4">
          <div class="card-medical p-4">
            <h5 class="fw-bold mb-3">Reminder &amp; Clinic Settings</h5>
            <form method="POST">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="save_settings">
              <div class="mb-2">
                <label class="form-label small fw-semibold">Clinic Name</label>
                <input type="text" name="clinic_name" class="form-control form-control-sm" value="<?= e($settings['clinic_name']) ?>">
              </div>
              <div class="mb-2">
                <label class="form-label small fw-semibold">Notification Sender Email</label>
                <input type="email" name="clinic_email" class="form-control form-control-sm" value="<?= e($settings['clinic_email']) ?>">
              </div>
              <div class="mb-2">
                <label class="form-label small fw-semibold">Clinic Phone</label>
                <input type="text" name="clinic_phone" class="form-control form-control-sm" value="<?= e($settings['clinic_phone']) ?>">
              </div>
              <div class="row g-2 mb-3">
                <div class="col-6">
                  <label class="form-label small fw-semibold">Remind Days Before</label>
                  <input type="number" name="reminder_days_before" class="form-control form-control-sm" value="<?= e($settings['reminder_days_before']) ?>">
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold">Expiry Alert Days</label>
                  <input type="number" name="expiry_alert_days" class="form-control form-control-sm" value="<?= e($settings['expiry_alert_days']) ?>">
                </div>
              </div>
              <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="email_notifications_enabled" id="chkEmail" <?= ($settings['email_notifications_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                <label class="form-check-label small" for="chkEmail">Enable Email Reminders</label>
              </div>
              <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="send_overdue_alerts" id="chkOverdue" <?= ($settings['send_overdue_alerts'] ?? '1') === '1' ? 'checked' : '' ?>>
                <label class="form-check-label small" for="chkOverdue">Send Overdue Vaccination Alerts</label>
              </div>
              <button type="submit" class="btn btn-medical btn-sm w-100">Save Settings</button>
            </form>
          </div>
        </div>
        <div class="col-lg-8">
          <div class="card-medical p-4">
            <h5 class="fw-bold mb-3">Automated Notification &amp; Reminder Outbox</h5>
            <div class="table-responsive" style="max-height:420px;">
              <table class="table table-medical table-sm align-middle mb-0">
                <thead><tr><th>Type</th><th>Recipient</th><th>Subject</th><th>Date</th><th>Status</th></tr></thead>
                <tbody>
                  <?php foreach ($reminders as $rem): ?>
                    <tr>
                      <td><span class="badge bg-light text-dark border small"><?= e($rem['reminder_type']) ?></span></td>
                      <td class="small"><?= e($rem['recipient_email']) ?></td>
                      <td class="small"><?= e($rem['subject']) ?></td>
                      <td class="small text-muted"><?= e($rem['scheduled_for']) ?></td>
                      <td><span class="status-pill <?= e(status_badge_class($rem['status'])) ?>"><?= e($rem['status']) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- TAB 4: Reports & Contact Inquiries -->
    <div class="tab-pane fade" id="tabReports">
      <div class="row g-4">
        <div class="col-lg-6">
          <div class="card-medical p-4 h-100">
            <h5 class="fw-bold mb-3">Administered Vaccines Breakdown</h5>
            <div style="height:260px;"><canvas id="adminVaccineChart"></canvas></div>
          </div>
        </div>
        <div class="col-lg-6">
          <div class="card-medical p-4 h-100">
            <h5 class="fw-bold mb-3">Recent Contact Us Inquiries</h5>
            <?php if (empty($messages)): ?>
              <p class="small text-muted mb-0">No contact inquiries submitted yet.</p>
            <?php else: ?>
              <div class="list-group list-group-flush">
                <?php foreach ($messages as $m): ?>
                  <div class="list-group-item px-0">
                    <div class="d-flex justify-content-between">
                      <strong class="small"><?= e($m['subject']) ?></strong>
                      <span class="small text-muted"><?= e(date('M d', strtotime($m['created_at']))) ?></span>
                    </div>
                    <div class="small text-primary"><?= e($m['name']) ?> (<?= e($m['email']) ?>)</div>
                    <div class="small text-muted mt-1"><?= e($m['message']) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const c = document.getElementById('adminVaccineChart');
  if (!c || typeof Chart === 'undefined') return;
  new Chart(c, {
    type: 'bar',
    data: {
      labels: <?= json_encode(array_column($chartRows, 'short_name')) ?>,
      datasets: [{
        label: 'Verified Doses Administered',
        data: <?= json_encode(array_map('intval', array_column($chartRows, 'total'))) ?>,
        backgroundColor: '#0ea5e9',
        borderRadius: 8
      }]
    },
    options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

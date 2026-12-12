<?php
$pageTitle = 'Appointments — CareShield Smart Immunization';
$activePage = 'appointments';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/mailer.php';

$user = require_login();
$pdo = get_db_connection();
$isStaff = in_array($user['role'], ['doctor', 'admin'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $action = $_POST['action'] ?? '';

    if ($action === 'book_appointment') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        $vaccineId = (int)($_POST['vaccine_id'] ?? 0);
        $scheduleId = !empty($_POST['schedule_id']) ? (int)$_POST['schedule_id'] : null;
        $doctorId = !empty($_POST['doctor_id']) ? (int)$_POST['doctor_id'] : null;
        $date = trim($_POST['appointment_date'] ?? '');
        $time = trim($_POST['appointment_time'] ?? '');
        $notes = sanitize_string($_POST['notes'] ?? '');

        $ptStmt = $pdo->prepare('SELECT * FROM patients WHERE id = ? LIMIT 1');
        $ptStmt->execute([$patientId]);
        $patient = $ptStmt->fetch();

        if (!$patient || !can_access_patient($patient, $user)) {
            set_flash('danger', 'Invalid patient selected.');
        } elseif ($vaccineId <= 0 || !valid_date($date) || $date < date('Y-m-d') || $time === '') {
            set_flash('danger', 'Please select a valid vaccine, future/today date, and time.');
        } else {
            $code = generate_code('APT');
            $status = $isStaff ? 'confirmed' : 'pending';
            $ins = $pdo->prepare(
                "INSERT INTO appointments (appointment_code, patient_id, schedule_id, vaccine_id, doctor_id, appointment_date, appointment_time, status, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([$code, $patientId, $scheduleId, $vaccineId, $doctorId, $date, $time, $status, $notes, $user['id']]);
            $apptId = (int)$pdo->lastInsertId();

            $vName = $pdo->prepare('SELECT name FROM vaccines WHERE id = ?');
            $vName->execute([$vaccineId]);
            $vaccineTitle = $vName->fetchColumn() ?: 'Vaccination';

            dispatch_reminder_email($pdo, [
                'patient_id' => $patientId,
                'user_id' => $patient['user_id'],
                'appointment_id' => $apptId,
                'reminder_type' => 'appointment_reminder',
                'recipient_email' => $patient['contact_email'],
                'subject' => "Appointment Booked ({$code}): {$patient['full_name']} — {$vaccineTitle}",
                'message_body' => "Hello,\n\nYour vaccination appointment ({$code}) has been booked.\nPatient: {$patient['full_name']}\nVaccine: {$vaccineTitle}\nDate: {$date} at {$time}\nStatus: " . ucfirst($status),
                'scheduled_for' => date('Y-m-d'),
            ]);

            set_flash('success', "Appointment {$code} booked successfully and confirmation reminder queued!");
        }
        header('Location: ' . url('appointments.php'));
        exit;
    }

    if ($action === 'update_status') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';
        $allowed = $isStaff ? ['confirmed', 'cancelled', 'missed'] : ['cancelled'];

        if ($apptId > 0 && in_array($newStatus, $allowed, true)) {
            $aStmt = $pdo->prepare(
                "SELECT a.*, p.user_id, p.full_name AS patient_name, p.contact_email
                 FROM appointments a INNER JOIN patients p ON p.id = a.patient_id WHERE a.id = ?"
            );
            $aStmt->execute([$apptId]);
            $appt = $aStmt->fetch();
            if ($appt && ($isStaff || (int)$appt['user_id'] === (int)$user['id'])) {
                $upd = $pdo->prepare('UPDATE appointments SET status = ? WHERE id = ?');
                $upd->execute([$newStatus, $apptId]);
                set_flash('success', "Appointment {$appt['appointment_code']} marked as {$newStatus}.");
            }
        }
        header('Location: ' . url('appointments.php'));
        exit;
    }
}

// Accessible patients
if ($isStaff) {
    $patients = $pdo->query('SELECT id, full_name, patient_code, patient_type FROM patients ORDER BY full_name ASC')->fetchAll();
} else {
    $pStmt = $pdo->prepare('SELECT id, full_name, patient_code, patient_type FROM patients WHERE user_id = ? ORDER BY full_name ASC');
    $pStmt->execute([$user['id']]);
    $patients = $pStmt->fetchAll();
}

$vaccines = $pdo->query('SELECT id, short_name, name FROM vaccines WHERE is_active = 1 ORDER BY short_name ASC')->fetchAll();
$doctors = $pdo->query("SELECT id, full_name, specialization FROM users WHERE role = 'doctor' AND is_verified = 1 AND is_active = 1 ORDER BY full_name ASC")->fetchAll();

$prePatientId = isset($_GET['patient_id']) ? (int)$_GET['patient_id'] : 0;
$preVaccineId = isset($_GET['vaccine_id']) ? (int)$_GET['vaccine_id'] : 0;
$preScheduleId = isset($_GET['schedule_id']) ? (int)$_GET['schedule_id'] : 0;

if ($isStaff) {
    $appts = $pdo->query(
        "SELECT a.*, p.full_name AS patient_name, p.patient_code, v.short_name, v.name AS vaccine_name, doc.full_name AS doctor_name
         FROM appointments a
         INNER JOIN patients p ON p.id = a.patient_id
         INNER JOIN vaccines v ON v.id = a.vaccine_id
         LEFT JOIN users doc ON doc.id = a.doctor_id
         ORDER BY a.appointment_date DESC, a.appointment_time DESC"
    )->fetchAll();
} else {
    $aStmt = $pdo->prepare(
        "SELECT a.*, p.full_name AS patient_name, p.patient_code, v.short_name, v.name AS vaccine_name, doc.full_name AS doctor_name
         FROM appointments a
         INNER JOIN patients p ON p.id = a.patient_id
         INNER JOIN vaccines v ON v.id = a.vaccine_id
         LEFT JOIN users doc ON doc.id = a.doctor_id
         WHERE p.user_id = ?
         ORDER BY a.appointment_date DESC, a.appointment_time DESC"
    );
    $aStmt->execute([$user['id']]);
    $appts = $aStmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="row g-4">
    <!-- Book Appointment Form -->
    <div class="col-lg-4 animate-in">
      <div class="card-medical p-4">
        <h4 class="fw-bold text-dark mb-3"><i class="bi bi-calendar-plus text-primary me-2"></i>Book Appointment</h4>
        <?php if (empty($patients)): ?>
          <p class="small text-muted">Register a patient profile first to book a vaccination appointment.</p>
          <a href="<?= e(url('add_patient.php')) ?>" class="btn btn-medical btn-sm">Add Patient</a>
        <?php else: ?>
          <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="book_appointment">
            <?php if ($preScheduleId > 0): ?>
              <input type="hidden" name="schedule_id" value="<?= $preScheduleId ?>">
            <?php endif; ?>

            <div class="mb-3">
              <label class="form-label small fw-semibold">Patient *</label>
              <select name="patient_id" class="form-select rounded-3" required>
                <?php foreach ($patients as $p): ?>
                  <option value="<?= (int)$p['id'] ?>" <?= $prePatientId === (int)$p['id'] ? 'selected' : '' ?>>
                    <?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-semibold">Vaccine *</label>
              <select name="vaccine_id" class="form-select rounded-3" required>
                <?php foreach ($vaccines as $v): ?>
                  <option value="<?= (int)$v['id'] ?>" <?= $preVaccineId === (int)$v['id'] ? 'selected' : '' ?>>
                    <?= e($v['short_name']) ?> — <?= e($v['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-semibold">Preferred Verified Doctor</label>
              <select name="doctor_id" class="form-select rounded-3">
                <option value="">Any Available Verified Clinician</option>
                <?php foreach ($doctors as $d): ?>
                  <option value="<?= (int)$d['id'] ?>"><?= e($d['full_name']) ?> (<?= e($d['specialization'] ?: 'General') ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label small fw-semibold">Date *</label>
                <input type="date" name="appointment_date" class="form-control rounded-3" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+2 days')) ?>" required>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">Time *</label>
                <input type="time" name="appointment_time" class="form-control rounded-3" value="10:30" required>
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label small fw-semibold">Notes</label>
              <textarea name="notes" rows="2" class="form-control rounded-3" placeholder="Any symptoms, questions, or dose notes"></textarea>
            </div>

            <button type="submit" class="btn btn-medical w-100">Confirm Booking</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <!-- Appointments List -->
    <div class="col-lg-8 animate-in">
      <div class="card-medical p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h4 class="fw-bold text-dark mb-0"><i class="bi bi-calendar2-week text-primary me-2"></i>Scheduled Appointments</h4>
          <input type="text" class="form-control form-control-sm w-auto rounded-3" placeholder="Filter..." data-table-filter="#apptTable">
        </div>

        <?php if (empty($appts)): ?>
          <p class="text-muted small mb-0">No vaccination appointments scheduled yet.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-medical align-middle mb-0" id="apptTable">
              <thead>
                <tr>
                  <th>Code &amp; Patient</th>
                  <th>Vaccine</th>
                  <th>Date &amp; Time</th>
                  <th>Clinician</th>
                  <th>Status</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($appts as $a): ?>
                  <tr>
                    <td>
                      <div class="fw-bold"><?= e($a['patient_name']) ?></div>
                      <div class="small text-muted"><code><?= e($a['appointment_code']) ?></code></div>
                    </td>
                    <td><?= e($a['short_name']) ?></td>
                    <td>
                      <div class="fw-semibold"><?= e(format_readable_date($a['appointment_date'])) ?></div>
                      <div class="small text-muted"><?= e(date('h:i A', strtotime($a['appointment_time']))) ?></div>
                    </td>
                    <td class="small"><?= e($a['doctor_name'] ?: 'Clinic Assigned') ?></td>
                    <td><span class="status-pill <?= e(status_badge_class($a['status'])) ?>"><?= e($a['status']) ?></span></td>
                    <td class="text-end">
                      <?php if (in_array($a['status'], ['pending', 'confirmed'], true)): ?>
                        <div class="d-inline-flex gap-1">
                          <?php if ($isStaff && $a['status'] === 'pending'): ?>
                            <form method="POST" class="d-inline">
                              <?= csrf_field() ?>
                              <input type="hidden" name="action" value="update_status">
                              <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                              <input type="hidden" name="status" value="confirmed">
                              <button class="btn btn-sm btn-outline-success rounded-3" title="Confirm"><i class="bi bi-check2"></i></button>
                            </form>
                          <?php endif; ?>
                          <?php if (is_verified_clinician($user)): ?>
                            <a href="<?= e(url('schedule.php?patient_id=' . $a['patient_id'])) ?>" class="btn btn-sm btn-outline-primary rounded-3" title="Administer Dose">
                              <i class="bi bi-shield-check"></i>
                            </a>
                          <?php endif; ?>
                          <form method="POST" class="d-inline" onsubmit="return confirm('Cancel this appointment?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="appointment_id" value="<?= (int)$a['id'] ?>">
                            <input type="hidden" name="status" value="cancelled">
                            <button class="btn btn-sm btn-outline-danger rounded-3" title="Cancel"><i class="bi bi-x-lg"></i></button>
                          </form>
                        </div>
                      <?php else: ?>
                        <span class="small text-muted">—</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

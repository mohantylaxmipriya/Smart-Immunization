<?php
$pageTitle = 'Vaccination Dashboard — CareShield';
$activePage = 'dashboard';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pdo = get_db_connection();

$isStaff = in_array($user['role'], ['doctor', 'admin'], true);

if ($isStaff) {
    $patientsStmt = $pdo->query('SELECT p.*, u.full_name AS owner_name FROM patients p LEFT JOIN users u ON u.id = p.user_id ORDER BY p.created_at DESC');
    $patients = $patientsStmt->fetchAll();
} else {
    $patientsStmt = $pdo->prepare('SELECT p.*, u.full_name AS owner_name FROM patients p LEFT JOIN users u ON u.id = p.user_id WHERE p.user_id = ? ORDER BY p.created_at DESC');
    $patientsStmt->execute([$user['id']]);
    $patients = $patientsStmt->fetchAll();
}

$totals = [
    'patients' => count($patients),
    'completed' => 0,
    'upcoming' => 0,
    'overdue' => 0,
];

$patientSummaries = [];
foreach ($patients as $pt) {
    $age = calculate_age_details($pt['date_of_birth']);
    $eval = get_patient_schedule_with_status($pdo, $pt);
    $totals['completed'] += $eval['counts']['completed'];
    $totals['upcoming'] += $eval['counts']['upcoming'] + $eval['counts']['due'];
    $totals['overdue'] += $eval['counts']['overdue'] + $eval['counts']['missed'];

    $patientSummaries[] = [
        'patient' => $pt,
        'age' => $age,
        'eval' => $eval,
    ];
}

// Recently administered verified vaccines
if ($isStaff) {
    $recentRecs = $pdo->query(
        "SELECT r.*, p.full_name AS patient_name, p.patient_code, v.short_name, v.name AS vaccine_name, doc.full_name AS doctor_name
         FROM vaccination_records r
         INNER JOIN patients p ON p.id = r.patient_id
         INNER JOIN vaccines v ON v.id = r.vaccine_id
         INNER JOIN users doc ON doc.id = r.verified_by
         WHERE r.verification_status = 'verified'
         ORDER BY r.administered_date DESC, r.id DESC LIMIT 8"
    )->fetchAll();
} else {
    $recStmt = $pdo->prepare(
        "SELECT r.*, p.full_name AS patient_name, p.patient_code, v.short_name, v.name AS vaccine_name, doc.full_name AS doctor_name
         FROM vaccination_records r
         INNER JOIN patients p ON p.id = r.patient_id
         INNER JOIN vaccines v ON v.id = r.vaccine_id
         INNER JOIN users doc ON doc.id = r.verified_by
         WHERE p.user_id = ? AND r.verification_status = 'verified'
         ORDER BY r.administered_date DESC, r.id DESC LIMIT 8"
    );
    $recStmt->execute([$user['id']]);
    $recentRecs = $recStmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 animate-in">
    <div>
      <h2 class="fw-bold text-dark mb-1">Vaccination Dashboard</h2>
      <p class="text-muted small mb-0">
        <?= $isStaff ? 'Clinic-wide patient immunization overview and verified records' : 'Track child & adult immunization schedules, due dates, and certificates' ?>
      </p>
    </div>
    <div class="d-flex gap-2">
      <a href="<?= e(url('add_patient.php')) ?>" class="btn btn-medical">
        <i class="bi bi-person-plus me-1"></i>Add Patient
      </a>
      <a href="<?= e(url('appointments.php')) ?>" class="btn btn-outline-medical">
        <i class="bi bi-calendar-plus me-1"></i>Book Appointment
      </a>
    </div>
  </div>

  <!-- Summary KPI Cards -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3 animate-in">
      <div class="stat-card">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Registered Patients</div>
            <div class="fs-2 fw-bolder text-dark mt-1"><?= $totals['patients'] ?></div>
          </div>
          <span class="stat-icon bg-sky-soft"><i class="bi bi-people-fill"></i></span>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3 animate-in">
      <div class="stat-card">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Completed Doses</div>
            <div class="fs-2 fw-bolder text-success mt-1"><?= $totals['completed'] ?></div>
          </div>
          <span class="stat-icon bg-emerald-soft"><i class="bi bi-check-circle-fill"></i></span>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3 animate-in">
      <div class="stat-card">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Due / Upcoming</div>
            <div class="fs-2 fw-bolder text-primary mt-1"><?= $totals['upcoming'] ?></div>
          </div>
          <span class="stat-icon bg-indigo-soft"><i class="bi bi-calendar-event-fill"></i></span>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3 animate-in">
      <div class="stat-card">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Overdue / Missed</div>
            <div class="fs-2 fw-bolder text-danger mt-1"><?= $totals['overdue'] ?></div>
          </div>
          <span class="stat-icon bg-rose-soft"><i class="bi bi-exclamation-octagon-fill"></i></span>
        </div>
      </div>
    </div>
  </div>

  <!-- Charts + Patient Progress -->
  <div class="row g-4 mb-4">
    <div class="col-lg-5 animate-in">
      <div class="card-medical p-4 h-100">
        <h5 class="fw-bold text-dark mb-3"><i class="bi bi-pie-chart-fill text-primary me-2"></i>Overall Immunization Progress</h5>
        <div style="height: 250px; position: relative;">
          <canvas id="dashboardDoughnut"></canvas>
        </div>
        <div class="row text-center mt-3 small">
          <div class="col-4"><span class="fw-bold text-success"><?= $totals['completed'] ?></span><div class="text-muted">Completed</div></div>
          <div class="col-4"><span class="fw-bold text-primary"><?= $totals['upcoming'] ?></span><div class="text-muted">Upcoming</div></div>
          <div class="col-4"><span class="fw-bold text-danger"><?= $totals['overdue'] ?></span><div class="text-muted">Overdue</div></div>
        </div>
      </div>
    </div>

    <div class="col-lg-7 animate-in">
      <div class="card-medical p-4 h-100">
        <h5 class="fw-bold text-dark mb-3"><i class="bi bi-bar-chart-fill text-primary me-2"></i>Patient Schedule Completion (%)</h5>
        <div style="height: 280px; position: relative;">
          <canvas id="patientProgressBar"></canvas>
        </div>
      </div>
    </div>
  </div>

  <!-- Patient Profiles List -->
  <div class="card-medical p-4 mb-4 animate-in">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h5 class="fw-bold text-dark mb-0"><i class="bi bi-person-vcard text-primary me-2"></i>Tracked Patients &amp; Next Due Dates</h5>
      <input type="text" class="form-control form-control-sm w-auto rounded-3" placeholder="Filter patients..." data-table-filter="#patientsTable">
    </div>

    <?php if (empty($patientSummaries)): ?>
      <div class="text-center py-5">
        <i class="bi bi-person-plus display-4 text-primary opacity-50"></i>
        <h6 class="fw-bold mt-3">No Patients Registered Yet</h6>
        <p class="text-muted small">Add a child or adult patient to automatically calculate their approved immunization schedule.</p>
        <a href="<?= e(url('add_patient.php')) ?>" class="btn btn-medical btn-sm">Add First Patient</a>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-medical align-middle mb-0" id="patientsTable">
          <thead>
            <tr>
              <th>Patient</th>
              <th>Type / Age</th>
              <th>Schedule</th>
              <th>Progress</th>
              <th>Next Vaccine Due</th>
              <th>Alerts</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($patientSummaries as $row):
              $p = $row['patient'];
              $ev = $row['eval'];
              $overdueCount = $ev['counts']['overdue'] + $ev['counts']['missed'];
            ?>
              <tr>
                <td>
                  <div class="fw-bold text-dark"><?= e($p['full_name']) ?></div>
                  <div class="small text-muted"><?= e($p['patient_code']) ?> &bull; Blood: <?= e($p['blood_group']) ?></div>
                </td>
                <td>
                  <span class="badge bg-primary-subtle text-primary text-capitalize"><?= e($p['patient_type']) ?></span>
                  <div class="small text-dark fw-semibold mt-1"><?= e($row['age']['label']) ?></div>
                </td>
                <td>
                  <span class="small fw-semibold"><?= e($p['country_code']) ?></span>
                  <div class="small text-muted">DOB: <?= e($p['date_of_birth']) ?></div>
                </td>
                <td style="min-width:140px;">
                  <div class="d-flex justify-content-between small mb-1">
                    <span class="fw-semibold"><?= $ev['counts']['completed'] ?>/<?= $ev['counts']['total'] ?></span>
                    <span class="text-primary fw-bold"><?= $ev['completion_rate'] ?>%</span>
                  </div>
                  <div class="progress" style="height: 7px;">
                    <div class="progress-bar bg-primary" style="width: <?= $ev['completion_rate'] ?>%"></div>
                  </div>
                </td>
                <td>
                  <?php if ($ev['next_vaccine']): ?>
                    <div class="fw-semibold small text-dark"><?= e($ev['next_vaccine']['vaccine_name']) ?></div>
                    <div class="small text-muted"><?= e(format_readable_date($ev['next_vaccine']['due_date'])) ?></div>
                  <?php else: ?>
                    <span class="status-pill badge-soft-success">All Done</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($overdueCount > 0): ?>
                    <span class="status-pill badge-soft-danger"><i class="bi bi-exclamation-circle"></i><?= $overdueCount ?> Overdue</span>
                  <?php elseif ($ev['counts']['due'] > 0): ?>
                    <span class="status-pill badge-soft-warning"><?= $ev['counts']['due'] ?> Due Now</span>
                  <?php else: ?>
                    <span class="status-pill badge-soft-success">On Track</span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <div class="btn-group btn-group-sm">
                    <a href="<?= e(url('schedule.php?patient_id=' . $p['id'])) ?>" class="btn btn-outline-primary" title="Schedule"><i class="bi bi-calendar-check"></i> Schedule</a>
                    <a href="<?= e(url('certificate.php?patient_id=' . $p['id'])) ?>" class="btn btn-outline-secondary" title="Certificate"><i class="bi bi-qr-code"></i></a>
                    <a href="<?= e(url('add_patient.php?edit=' . $p['id'])) ?>" class="btn btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Recently Administered Vaccines -->
  <div class="card-medical p-4 animate-in">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="fw-bold text-dark mb-0"><i class="bi bi-shield-check text-success me-2"></i>Recently Administered &amp; Verified Vaccines</h5>
      <a href="<?= e(url('history.php')) ?>" class="btn btn-sm btn-outline-medical">View Full History</a>
    </div>
    <?php if (empty($recentRecs)): ?>
      <p class="text-muted small mb-0">No verified vaccination records logged yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-medical align-middle mb-0">
          <thead>
            <tr>
              <th>Patient</th>
              <th>Vaccine &amp; Dose</th>
              <th>Date Administered</th>
              <th>Batch Number</th>
              <th>Verified Clinician</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentRecs as $rec): ?>
              <tr>
                <td><span class="fw-semibold"><?= e($rec['patient_name']) ?></span> <span class="small text-muted">(<?= e($rec['patient_code']) ?>)</span></td>
                <td><span class="fw-semibold text-primary"><?= e($rec['short_name']) ?></span> <span class="badge bg-light text-dark border">Dose <?= (int)$rec['dose_number'] ?></span></td>
                <td><?= e(format_readable_date($rec['administered_date'])) ?></td>
                <td><code><?= e($rec['batch_number']) ?></code></td>
                <td><span class="status-pill badge-soft-success"><i class="bi bi-patch-check-fill"></i><?= e($rec['doctor_name']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  if (typeof Chart === 'undefined') return;

  const ctx1 = document.getElementById('dashboardDoughnut');
  if (ctx1) {
    new Chart(ctx1, {
      type: 'doughnut',
      data: {
        labels: ['Completed', 'Upcoming / Due', 'Overdue / Missed'],
        datasets: [{
          data: [<?= $totals['completed'] ?>, <?= $totals['upcoming'] ?>, <?= $totals['overdue'] ?>],
          backgroundColor: ['#10b981', '#0ea5e9', '#ef4444'],
          borderWidth: 2,
          borderColor: '#ffffff'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '66%',
        plugins: { legend: { position: 'bottom' } }
      }
    });
  }

  const ctx2 = document.getElementById('patientProgressBar');
  if (ctx2) {
    new Chart(ctx2, {
      type: 'bar',
      data: {
        labels: <?= json_encode(array_map(fn($r) => $r['patient']['full_name'], $patientSummaries)) ?>,
        datasets: [{
          label: 'Schedule Completion %',
          data: <?= json_encode(array_map(fn($r) => $r['eval']['completion_rate'], $patientSummaries)) ?>,
          backgroundColor: '#0284c7',
          borderRadius: 8
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: { y: { beginAtZero: true, max: 100 } },
        plugins: { legend: { display: false } }
      }
    });
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

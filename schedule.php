<?php
$pageTitle = 'Vaccination Schedule — CareShield Smart Immunization';
$activePage = 'schedule';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pdo = get_db_connection();
$isStaff = in_array($user['role'], ['doctor', 'admin'], true);
$canVerifyDose = is_verified_clinician($user);

// Handle Healthcare Professional Dose Administration + Inventory Deduction
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'administer_dose') {
    verify_csrf_or_die();
    $clinician = require_verified_clinician();

    $patientId = (int)($_POST['patient_id'] ?? 0);
    $scheduleId = (int)($_POST['schedule_id'] ?? 0);
    $inventoryId = (int)($_POST['inventory_id'] ?? 0);
    $adminDate = trim($_POST['administered_date'] ?? date('Y-m-d'));
    $injectionSite = sanitize_string($_POST['injection_site'] ?? 'Left Deltoid');
    $notes = sanitize_string($_POST['adverse_reaction_notes'] ?? '');

    if (!valid_date($adminDate) || $adminDate > date('Y-m-d')) {
        set_flash('danger', 'Administered date must be valid and cannot be in the future.');
        header('Location: ' . url('schedule.php?patient_id=' . $patientId));
        exit;
    }

    try {
        $pdo->beginTransaction();

        $sStmt = $pdo->prepare('SELECT * FROM vaccination_schedules WHERE id = ? LIMIT 1');
        $sStmt->execute([$scheduleId]);
        $sched = $sStmt->fetch();
        if (!$sched) {
            throw new RuntimeException('Selected schedule dose was not found.');
        }

        // Prevent duplicate verified administration of the same dose
        $dupStmt = $pdo->prepare("SELECT id FROM vaccination_records WHERE patient_id = ? AND vaccine_id = ? AND dose_number = ? AND verification_status = 'verified' LIMIT 1");
        $dupStmt->execute([$patientId, $sched['vaccine_id'], $sched['dose_number']]);
        if ($dupStmt->fetch()) {
            throw new RuntimeException('This dose is already verified as administered for this patient.');
        }

        // Validate & lock inventory batch
        $invStmt = $pdo->prepare('SELECT * FROM vaccine_inventory WHERE id = ? AND vaccine_id = ? FOR UPDATE');
        $invStmt->execute([$inventoryId, $sched['vaccine_id']]);
        $batch = $invStmt->fetch();

        if (!$batch) {
            throw new RuntimeException('Please select a valid vaccine inventory batch.');
        }
        if ($batch['expiry_date'] < date('Y-m-d')) {
            throw new RuntimeException('Cannot administer an expired vaccine batch (' . $batch['batch_number'] . ').');
        }
        if ((int)$batch['available_doses'] <= 0) {
            throw new RuntimeException('Selected batch has 0 available doses.');
        }

        // Determine next due date in the same vaccine series if any
        $nextStmt = $pdo->prepare(
            "SELECT recommended_age_days, min_interval_days FROM vaccination_schedules
             WHERE country_code = ? AND age_group = ? AND vaccine_id = ? AND dose_number > ? AND is_active = 1
             ORDER BY dose_number ASC LIMIT 1"
        );
        $nextStmt->execute([$sched['country_code'], $sched['age_group'], $sched['vaccine_id'], $sched['dose_number']]);
        $nextSched = $nextStmt->fetch();
        $nextDueDate = null;
        if ($nextSched) {
            $ptDob = $pdo->prepare('SELECT date_of_birth FROM patients WHERE id = ?');
            $ptDob->execute([$patientId]);
            $dobStr = $ptDob->fetchColumn();
            $d1 = (new DateTime($dobStr))->modify('+' . (int)$nextSched['recommended_age_days'] . ' days');
            $d2 = (new DateTime($adminDate))->modify('+' . max(28, (int)$nextSched['min_interval_days']) . ' days');
            $nextDueDate = ($d2 > $d1 ? $d2 : $d1)->format('Y-m-d');
        }

        // Insert verified vaccination record
        $recIns = $pdo->prepare(
            "INSERT INTO vaccination_records
             (patient_id, vaccine_id, schedule_id, inventory_id, dose_number, administered_date, next_due_date, batch_number, injection_site, administered_by, verified_by, verified_at, verification_status, adverse_reaction_notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'verified', ?)"
        );
        $recIns->execute([
            $patientId,
            $sched['vaccine_id'],
            $scheduleId,
            $inventoryId,
            $sched['dose_number'],
            $adminDate,
            $nextDueDate,
            $batch['batch_number'],
            $injectionSite,
            $clinician['id'],
            $clinician['id'],
            $notes ?: 'Verified & administered cleanly.',
        ]);

        // Deduct 1 dose from inventory & sync status
        $newAvailable = (int)$batch['available_doses'] - 1;
        $newStatus = compute_inventory_status($newAvailable, (int)$batch['low_stock_threshold'], $batch['expiry_date']);
        $invUpd = $pdo->prepare('UPDATE vaccine_inventory SET available_doses = ?, status = ? WHERE id = ?');
        $invUpd->execute([$newAvailable, $newStatus, $inventoryId]);

        // Mark matching open appointment completed if exists
        $apptUpd = $pdo->prepare(
            "UPDATE appointments SET status = 'completed'
             WHERE patient_id = ? AND vaccine_id = ? AND status IN ('pending','confirmed')
             ORDER BY appointment_date ASC LIMIT 1"
        );
        $apptUpd->execute([$patientId, $sched['vaccine_id']]);

        $pdo->commit();
        set_flash('success', "Dose verified & recorded cleanly! Inventory batch {$batch['batch_number']} updated ({$newAvailable} doses left).");
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', $ex->getMessage());
    }

    header('Location: ' . url('schedule.php?patient_id=' . $patientId));
    exit;
}

// Fetch accessible patients
if ($isStaff) {
    $patients = $pdo->query('SELECT * FROM patients ORDER BY full_name ASC')->fetchAll();
} else {
    $stmt = $pdo->prepare('SELECT * FROM patients WHERE user_id = ? ORDER BY full_name ASC');
    $stmt->execute([$user['id']]);
    $patients = $stmt->fetchAll();
}

$selectedPatient = null;
$requestedId = isset($_GET['patient_id']) ? (int)$_GET['patient_id'] : 0;
if (!empty($patients)) {
    foreach ($patients as $p) {
        if ((int)$p['id'] === $requestedId) {
            $selectedPatient = $p;
            break;
        }
    }
    if (!$selectedPatient) {
        $selectedPatient = $patients[0];
    }
}

$statusFilter = $_GET['status'] ?? 'all';
$eval = $selectedPatient ? get_patient_schedule_with_status($pdo, $selectedPatient) : null;
$age = $selectedPatient ? calculate_age_details($selectedPatient['date_of_birth']) : null;

// Preload active in-stock non-expired inventory batches by vaccine_id for clinician modal
$batchesByVaccine = [];
if ($canVerifyDose) {
    sync_all_inventory_statuses($pdo);
    $invRows = $pdo->query(
        "SELECT id, vaccine_id, batch_number, manufacturer, available_doses, expiry_date
         FROM vaccine_inventory
         WHERE available_doses > 0 AND expiry_date >= CURDATE()
         ORDER BY expiry_date ASC"
    )->fetchAll();
    foreach ($invRows as $b) {
        $batchesByVaccine[(int)$b['vaccine_id']][] = $b;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 animate-in">
    <div>
      <h2 class="fw-bold text-dark mb-1">Age-Based Vaccination Schedule</h2>
      <p class="text-muted small mb-0">Automatic due-date calculation using approved national immunization schedules.</p>
    </div>
    <?php if (!empty($patients)): ?>
      <form method="GET" class="d-flex gap-2 align-items-center">
        <select name="patient_id" class="form-select rounded-3" onchange="this.form.submit()">
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $selectedPatient && (int)$p['id'] === (int)$selectedPatient['id'] ? 'selected' : '' ?>>
              <?= e($p['full_name']) ?> (<?= e(ucfirst($p['patient_type'])) ?> &bull; <?= e($p['country_code']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
      </form>
    <?php endif; ?>
  </div>

  <?php if (!$selectedPatient): ?>
    <div class="card-medical p-5 text-center">
      <i class="bi bi-calendar2-x display-4 text-primary opacity-50"></i>
      <h5 class="fw-bold mt-3">No Patients Found</h5>
      <p class="text-muted small">Register a child or adult patient to view their recommended immunization schedule.</p>
      <a href="<?= e(url('add_patient.php')) ?>" class="btn btn-medical">Add Patient</a>
    </div>
  <?php else: ?>
    <!-- Patient Summary Banner -->
    <div class="card-medical p-4 mb-4 animate-in">
      <div class="row align-items-center g-3">
        <div class="col-lg-6">
          <div class="d-flex align-items-center gap-3">
            <div class="stat-icon bg-sky-soft" style="width:58px;height:58px;font-size:1.6rem;">
              <i class="bi bi-person-badge"></i>
            </div>
            <div>
              <h4 class="fw-bold text-dark mb-0"><?= e($selectedPatient['full_name']) ?></h4>
              <div class="small text-muted">
                <?= e($selectedPatient['patient_code']) ?> &bull;
                Age: <strong class="text-dark"><?= e($age['label']) ?></strong> &bull;
                DOB: <?= e($selectedPatient['date_of_birth']) ?> &bull;
                Blood: <?= e($selectedPatient['blood_group']) ?>
              </div>
              <div class="mt-1">
                <span class="badge bg-primary-subtle text-primary">
                  <i class="bi bi-globe me-1"></i><?= e(SUPPORTED_COUNTRIES[$selectedPatient['country_code']] ?? $selectedPatient['country_code']) ?>
                </span>
              </div>
            </div>
          </div>
        </div>
        <div class="col-lg-6">
          <div class="row g-2 text-center">
            <div class="col-3">
              <div class="p-2 rounded-3 bg-emerald-soft">
                <div class="fs-5 fw-bold"><?= $eval['counts']['completed'] ?></div>
                <div class="small">Completed</div>
              </div>
            </div>
            <div class="col-3">
              <div class="p-2 rounded-3 bg-sky-soft">
                <div class="fs-5 fw-bold"><?= $eval['counts']['upcoming'] + $eval['counts']['due'] ?></div>
                <div class="small">Upcoming</div>
              </div>
            </div>
            <div class="col-3">
              <div class="p-2 rounded-3 bg-rose-soft">
                <div class="fs-5 fw-bold"><?= $eval['counts']['overdue'] ?></div>
                <div class="small">Overdue</div>
              </div>
            </div>
            <div class="col-3">
              <div class="p-2 rounded-3 bg-amber-soft">
                <div class="fs-5 fw-bold"><?= $eval['counts']['missed'] ?></div>
                <div class="small">Missed</div>
              </div>
            </div>
          </div>
          <?php if ($eval['next_vaccine']): ?>
            <div class="mt-2 small text-end text-muted">
              Next Due: <strong class="text-primary"><?= e($eval['next_vaccine']['vaccine_name']) ?> (<?= e($eval['next_vaccine']['dose_label']) ?>)</strong> on <strong><?= e(format_readable_date($eval['next_vaccine']['due_date'])) ?></strong>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Status Filter Tabs -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div class="btn-group btn-group-sm" role="group">
        <?php foreach (['all' => 'All Doses', 'due' => 'Due Now', 'upcoming' => 'Upcoming', 'overdue' => 'Overdue', 'missed' => 'Missed', 'completed' => 'Completed'] as $k => $lbl): ?>
          <a href="<?= e(url("schedule.php?patient_id={$selectedPatient['id']}&status={$k}")) ?>"
             class="btn <?= $statusFilter === $k ? 'btn-primary' : 'btn-outline-primary bg-white' ?>">
            <?= e($lbl) ?>
          </a>
        <?php endforeach; ?>
      </div>
      <?php if (!$canVerifyDose): ?>
        <span class="small text-muted"><i class="bi bi-shield-lock text-primary me-1"></i>Healthcare professional verification is required to mark doses as administered.</span>
      <?php endif; ?>
    </div>

    <!-- Schedule Table -->
    <div class="card-medical p-0 overflow-hidden animate-in">
      <div class="table-responsive">
        <table class="table table-medical align-middle mb-0">
          <thead>
            <tr>
              <th>Vaccine &amp; Disease</th>
              <th>Dose &amp; Source</th>
              <th>Due Date</th>
              <th>Status</th>
              <th>Clinical Details</th>
              <th class="text-end">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $shown = 0;
            foreach ($eval['items'] as $item):
              if ($statusFilter !== 'all' && $item['status'] !== $statusFilter) {
                  continue;
              }
              $shown++;
              $vid = (int)$item['vaccine_id'];
              $availBatches = $batchesByVaccine[$vid] ?? [];
              $rowHighlight = in_array($item['status'], ['overdue', 'missed'], true) ? 'table-danger bg-opacity-10' : '';
            ?>
              <tr class="<?= $rowHighlight ?>">
                <td>
                  <div class="fw-bold text-dark"><?= e($item['vaccine_name']) ?></div>
                  <div class="small text-muted"><?= e($item['disease_prevented']) ?> &bull; <?= e($item['route']) ?></div>
                </td>
                <td>
                  <span class="fw-semibold text-primary"><?= e($item['dose_label']) ?></span>
                  <div class="small text-muted"><?= e($item['schedule_source']) ?></div>
                </td>
                <td>
                  <div class="fw-semibold"><?= e(format_readable_date($item['calculated_due_date'])) ?></div>
                  <?php if ($item['status'] === 'overdue' || $item['status'] === 'missed'): ?>
                    <div class="small text-danger fw-semibold"><?= abs((int)$item['days_diff']) ?> days past due</div>
                  <?php elseif ($item['status'] !== 'completed' && $item['days_diff'] >= 0): ?>
                    <div class="small text-muted">In <?= (int)$item['days_diff'] ?> days</div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="status-pill <?= e(status_badge_class($item['status'])) ?>">
                    <?= e(ucfirst($item['status'])) ?>
                  </span>
                </td>
                <td class="small">
                  <?php if ($item['record']): ?>
                    <div class="text-success fw-semibold">Given: <?= e(format_readable_date($item['record']['administered_date'])) ?></div>
                    <div class="text-muted">Batch: <code><?= e($item['record']['batch_number']) ?></code> &bull; By <?= e($item['record']['doctor_name']) ?></div>
                  <?php else: ?>
                    <span class="text-muted"><?= e($item['notes'] ?: $item['standard_dosage']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <?php if ($item['status'] === 'completed'): ?>
                    <a href="<?= e(url('certificate.php?patient_id=' . $selectedPatient['id'])) ?>" class="btn btn-sm btn-outline-success rounded-3">
                      <i class="bi bi-qr-code me-1"></i>Certificate
                    </a>
                  <?php elseif ($canVerifyDose): ?>
                    <button type="button"
                            class="btn btn-sm btn-medical administer-btn"
                            data-bs-toggle="modal"
                            data-bs-target="#administerModal"
                            data-schedule-id="<?= (int)$item['id'] ?>"
                            data-vaccine-id="<?= $vid ?>"
                            data-title="<?= e($item['short_name'] . ' — ' . $item['dose_label']) ?>">
                      <i class="bi bi-patch-check me-1"></i>Administer &amp; Verify
                    </button>
                  <?php else: ?>
                    <a href="<?= e(url('appointments.php?patient_id=' . $selectedPatient['id'] . '&vaccine_id=' . $vid . '&schedule_id=' . $item['id'])) ?>" class="btn btn-sm btn-outline-primary rounded-3">
                      <i class="bi bi-calendar-plus me-1"></i>Book Visit
                    </a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if ($shown === 0): ?>
              <tr><td colspan="6" class="text-center py-4 text-muted">No doses match the selected status filter.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php if ($canVerifyDose && $selectedPatient): ?>
<!-- Clinician Verification Modal -->
<div class="modal fade" id="administerModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content rounded-4 border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="administer_dose">
      <input type="hidden" name="patient_id" value="<?= (int)$selectedPatient['id'] ?>">
      <input type="hidden" name="schedule_id" id="modalScheduleId">

      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold"><i class="bi bi-shield-check me-2"></i>Verify &amp; Record Vaccination</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <div class="alert alert-info small rounded-3 py-2 mb-3">
          <strong>Patient:</strong> <?= e($selectedPatient['full_name']) ?><br>
          <strong>Dose:</strong> <span id="modalDoseTitle"></span><br>
          <strong>Verifying Clinician:</strong> <?= e($user['full_name']) ?> (<?= e($user['license_number']) ?>)
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold">Select In-Stock Vaccine Batch *</label>
          <select name="inventory_id" id="modalBatchSelect" class="form-select rounded-3" required></select>
          <div class="form-text small">Automatically deducts 1 dose from clinic inventory upon verification.</div>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Administered Date *</label>
            <input type="date" name="administered_date" class="form-control rounded-3" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Injection Site / Route *</label>
            <select name="injection_site" class="form-select rounded-3" required>
              <option value="Left Deltoid">Left Deltoid</option>
              <option value="Right Deltoid">Right Deltoid</option>
              <option value="Left Anterolateral Thigh">Left Anterolateral Thigh</option>
              <option value="Right Anterolateral Thigh">Right Anterolateral Thigh</option>
              <option value="Oral">Oral</option>
              <option value="Left Upper Arm (Intradermal)">Left Upper Arm (Intradermal)</option>
            </select>
          </div>
        </div>

        <div class="mb-0">
          <label class="form-label small fw-semibold">Clinical Observation / Notes</label>
          <textarea name="adverse_reaction_notes" rows="2" class="form-control rounded-3" placeholder="e.g., No immediate adverse reaction observed."></textarea>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0 px-4 pb-4">
        <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-medical" id="modalSubmitBtn">Confirm &amp; Verify Dose</button>
      </div>
    </form>
  </div>
</div>

<script>
const batchesByVaccine = <?= json_encode($batchesByVaccine) ?>;
document.querySelectorAll('.administer-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const sid = btn.dataset.scheduleId;
    const vid = btn.dataset.vaccineId;
    document.getElementById('modalScheduleId').value = sid;
    document.getElementById('modalDoseTitle').textContent = btn.dataset.title;

    const sel = document.getElementById('modalBatchSelect');
    const submitBtn = document.getElementById('modalSubmitBtn');
    sel.innerHTML = '';
    const list = batchesByVaccine[vid] || [];
    if (list.length === 0) {
      const opt = document.createElement('option');
      opt.value = '';
      opt.textContent = 'No non-expired stock available — add stock in Inventory first';
      sel.appendChild(opt);
      submitBtn.disabled = true;
    } else {
      list.forEach(b => {
        const opt = document.createElement('option');
        opt.value = b.id;
        opt.textContent = `${b.batch_number} (${b.manufacturer}) — ${b.available_doses} doses left (Exp: ${b.expiry_date})`;
        sel.appendChild(opt);
      });
      submitBtn.disabled = false;
    }
  });
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

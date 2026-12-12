<?php
$pageTitle = 'Vaccination History — CareShield Smart Immunization';
$activePage = 'history';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pdo = get_db_connection();
$isStaff = in_array($user['role'], ['doctor', 'admin'], true);

if ($isStaff) {
    $records = $pdo->query(
        "SELECT r.*, p.full_name AS patient_name, p.patient_code, p.patient_type,
                v.short_name, v.name AS vaccine_name, v.disease_prevented,
                doc.full_name AS doctor_name, doc.license_number AS doctor_license
         FROM vaccination_records r
         INNER JOIN patients p ON p.id = r.patient_id
         INNER JOIN vaccines v ON v.id = r.vaccine_id
         INNER JOIN users doc ON doc.id = r.verified_by
         ORDER BY r.administered_date DESC, r.id DESC"
    )->fetchAll();
} else {
    $stmt = $pdo->prepare(
        "SELECT r.*, p.full_name AS patient_name, p.patient_code, p.patient_type,
                v.short_name, v.name AS vaccine_name, v.disease_prevented,
                doc.full_name AS doctor_name, doc.license_number AS doctor_license
         FROM vaccination_records r
         INNER JOIN patients p ON p.id = r.patient_id
         INNER JOIN vaccines v ON v.id = r.vaccine_id
         INNER JOIN users doc ON doc.id = r.verified_by
         WHERE p.user_id = ?
         ORDER BY r.administered_date DESC, r.id DESC"
    );
    $stmt->execute([$user['id']]);
    $records = $stmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 animate-in">
    <div>
      <h2 class="fw-bold text-dark mb-1">Verified Vaccination History</h2>
      <p class="text-muted small mb-0">Complete clinician-verified immunization log with batch traceability.</p>
    </div>
    <input type="text" class="form-control w-auto rounded-3" placeholder="Search patient, vaccine, batch..." data-table-filter="#historyTable">
  </div>

  <div class="card-medical p-4 animate-in">
    <?php if (empty($records)): ?>
      <div class="text-center py-5 text-muted">
        <i class="bi bi-journal-medical display-4 text-primary opacity-50"></i>
        <p class="mt-3 mb-0">No verified vaccination records found yet.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-medical align-middle mb-0" id="historyTable">
          <thead>
            <tr>
              <th>Patient</th>
              <th>Vaccine &amp; Dose</th>
              <th>Administered Date</th>
              <th>Next Due</th>
              <th>Batch &amp; Site</th>
              <th>Verified Healthcare Pro</th>
              <th class="text-end">Certificate</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($records as $r): ?>
              <tr>
                <td>
                  <div class="fw-bold text-dark"><?= e($r['patient_name']) ?></div>
                  <div class="small text-muted"><?= e($r['patient_code']) ?> &bull; <?= e(ucfirst($r['patient_type'])) ?></div>
                </td>
                <td>
                  <div class="fw-semibold text-primary"><?= e($r['short_name']) ?> (Dose <?= (int)$r['dose_number'] ?>)</div>
                  <div class="small text-muted"><?= e($r['disease_prevented']) ?></div>
                </td>
                <td class="fw-semibold"><?= e(format_readable_date($r['administered_date'])) ?></td>
                <td class="small"><?= e(format_readable_date($r['next_due_date'])) ?></td>
                <td class="small">
                  <code><?= e($r['batch_number']) ?></code>
                  <div class="text-muted"><?= e($r['injection_site']) ?></div>
                </td>
                <td>
                  <span class="status-pill badge-soft-success"><i class="bi bi-patch-check-fill"></i><?= e($r['doctor_name']) ?></span>
                  <div class="small text-muted mt-1">Lic: <?= e($r['doctor_license'] ?: 'Verified') ?></div>
                </td>
                <td class="text-end">
                  <a href="<?= e(url('certificate.php?patient_id=' . $r['patient_id'])) ?>" class="btn btn-sm btn-outline-primary rounded-3">
                    <i class="bi bi-qr-code me-1"></i>View QR
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

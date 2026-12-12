<?php
$pageTitle = 'QR Vaccination Certificate — CareShield';
$activePage = 'certificate';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/qr_helper.php';
require_once __DIR__ . '/includes/pdf_helper.php';
require_once __DIR__ . '/config/mail.php';

$user = require_login();
$pdo = get_db_connection();
$isStaff = in_array($user['role'], ['doctor', 'admin'], true);
$canIssue = is_verified_clinician($user);

// Handle Issuing Official Certificate (Verified Healthcare Professional Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'issue_certificate') {
    verify_csrf_or_die();
    $clinician = require_verified_clinician();
    $patientId = (int)($_POST['patient_id'] ?? 0);

    $recCheck = $pdo->prepare(
        "SELECT id FROM vaccination_records
         WHERE patient_id = ? AND verification_status = 'verified'
         ORDER BY administered_date DESC, id DESC LIMIT 1"
    );
    $recCheck->execute([$patientId]);
    $latestRecordId = $recCheck->fetchColumn();

    if (!$latestRecordId) {
        set_flash('danger', 'Cannot issue certificate: patient has no healthcare-professional-verified vaccination records.');
    } else {
        $certNo = 'CERT-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $verId = 'VER-' . strtoupper(bin2hex(random_bytes(8)));
        $sig = compute_certificate_signature($certNo, $verId, $patientId);
        $qrData = generate_certificate_qr($verId);

        $ins = $pdo->prepare(
            "INSERT INTO certificates (certificate_number, verification_id, patient_id, record_id, issued_by, issue_date, qr_code_path, status, signature_hash)
             VALUES (?, ?, ?, ?, ?, NOW(), ?, 'valid', ?)"
        );
        $ins->execute([$certNo, $verId, $patientId, $latestRecordId, $clinician['id'], $qrData['relative_path'], $sig]);
        set_flash('success', "Official QR Vaccination Certificate {$certNo} issued and digitally signed!");
    }
    header('Location: ' . url('certificate.php?patient_id=' . $patientId));
    exit;
}

// Accessible patients
if ($isStaff) {
    $patients = $pdo->query('SELECT * FROM patients ORDER BY full_name ASC')->fetchAll();
} else {
    $pStmt = $pdo->prepare('SELECT * FROM patients WHERE user_id = ? ORDER BY full_name ASC');
    $pStmt->execute([$user['id']]);
    $patients = $pStmt->fetchAll();
}

$selectedPatient = null;
$reqPid = isset($_GET['patient_id']) ? (int)$_GET['patient_id'] : 0;
if (!empty($patients)) {
    foreach ($patients as $p) {
        if ((int)$p['id'] === $reqPid) {
            $selectedPatient = $p;
            break;
        }
    }
    if (!$selectedPatient) {
        $selectedPatient = $patients[0];
    }
}

$cert = null;
$records = [];
$issuer = null;
$qrInfo = null;

if ($selectedPatient) {
    $cStmt = $pdo->prepare(
        "SELECT c.*, u.full_name AS issuer_name, u.license_number AS issuer_license, u.specialization AS issuer_spec
         FROM certificates c
         INNER JOIN users u ON u.id = c.issued_by
         WHERE c.patient_id = ?
         ORDER BY c.issue_date DESC, c.id DESC LIMIT 1"
    );
    $cStmt->execute([$selectedPatient['id']]);
    $cert = $cStmt->fetch();

    $rStmt = $pdo->prepare(
        "SELECT r.*, v.short_name, v.name AS vaccine_name, doc.full_name AS doctor_name, doc.license_number AS doctor_license
         FROM vaccination_records r
         INNER JOIN vaccines v ON v.id = r.vaccine_id
         INNER JOIN users doc ON doc.id = r.verified_by
         WHERE r.patient_id = ? AND r.verification_status = 'verified'
         ORDER BY r.administered_date ASC"
    );
    $rStmt->execute([$selectedPatient['id']]);
    $records = $rStmt->fetchAll();

    if ($cert) {
        $qrInfo = generate_certificate_qr($cert['verification_id']);
        $issuer = [
            'full_name' => $cert['issuer_name'],
            'license_number' => $cert['issuer_license'],
        ];

        // Handle PDF Download
        if (($_GET['download'] ?? '') === 'pdf') {
            $clinic = get_clinic_settings($pdo);
            $pdfBytes = build_certificate_pdf($cert, $selectedPatient, $records, $issuer, $clinic);
            $filename = preg_replace('/[^A-Za-z0-9_-]/', '', $cert['certificate_number']) . '.pdf';
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($pdfBytes));
            echo $pdfBytes;
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 no-print animate-in">
    <div>
      <h2 class="fw-bold text-dark mb-1">QR Vaccination Certificate</h2>
      <p class="text-muted small mb-0">Official digitally verifiable immunization record with downloadable PDF.</p>
    </div>
    <?php if (!empty($patients)): ?>
      <form method="GET" class="d-flex gap-2">
        <select name="patient_id" class="form-select rounded-3" onchange="this.form.submit()">
          <?php foreach ($patients as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $selectedPatient && (int)$p['id'] === (int)$selectedPatient['id'] ? 'selected' : '' ?>>
              <?= e($p['full_name']) ?> (<?= e($p['patient_code']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    <?php endif; ?>
  </div>

  <?php if (!$selectedPatient): ?>
    <div class="card-medical p-5 text-center">
      <p class="text-muted mb-0">No patient profiles available.</p>
    </div>
  <?php elseif (!$cert): ?>
    <div class="card-medical p-5 text-center animate-in">
      <i class="bi bi-qr-code display-3 text-primary opacity-50"></i>
      <h4 class="fw-bold mt-3">No Official Certificate Issued Yet</h4>
      <p class="text-muted small mx-auto" style="max-width:520px;">
        Official vaccination certificates require at least one healthcare-professional-verified dose and must be issued by a verified doctor or clinician.
      </p>
      <?php if ($canIssue && !empty($records)): ?>
        <form method="POST" class="mt-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="issue_certificate">
          <input type="hidden" name="patient_id" value="<?= (int)$selectedPatient['id'] ?>">
          <button type="submit" class="btn btn-medical">
            <i class="bi bi-patch-check me-2"></i>Issue Official QR Certificate
          </button>
        </form>
      <?php elseif ($canIssue): ?>
        <a href="<?= e(url('schedule.php?patient_id=' . $selectedPatient['id'])) ?>" class="btn btn-outline-medical btn-sm mt-2">
          Go to Schedule to Verify a Dose First
        </a>
      <?php endif; ?>
    </div>
  <?php else:
    $age = calculate_age_details($selectedPatient['date_of_birth']);
  ?>
    <!-- Action Toolbar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
      <div class="d-flex gap-2">
        <a href="<?= e(url('certificate.php?patient_id=' . $selectedPatient['id'] . '&download=pdf')) ?>" class="btn btn-medical">
          <i class="bi bi-file-earmark-pdf me-2"></i>Download Official PDF
        </a>
        <button type="button" onclick="window.print()" class="btn btn-outline-medical">
          <i class="bi bi-printer me-2"></i>Print Certificate
        </button>
        <a href="<?= e($qrInfo['verify_url']) ?>" target="_blank" class="btn btn-light border rounded-3">
          <i class="bi bi-box-arrow-up-right me-1"></i>Open Verification Page
        </a>
      </div>
      <?php if ($canIssue): ?>
        <form method="POST" class="d-inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="issue_certificate">
          <input type="hidden" name="patient_id" value="<?= (int)$selectedPatient['id'] ?>">
          <button type="submit" class="btn btn-sm btn-outline-primary rounded-3">
            <i class="bi bi-arrow-clockwise me-1"></i>Re-issue Updated Certificate
          </button>
        </form>
      <?php endif; ?>
    </div>

    <!-- Certificate Display Frame -->
    <div class="certificate-frame animate-in">
      <div class="certificate-banner d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
          <div class="small text-uppercase opacity-75 fw-semibold">CareShield Smart Immunization System</div>
          <h3 class="fw-bold mb-1">Official Digital Vaccination Certificate</h3>
          <div class="small opacity-90">
            Certificate No: <strong><?= e($cert['certificate_number']) ?></strong> &bull;
            Issued: <strong><?= e(date('M d, Y', strtotime($cert['issue_date']))) ?></strong>
          </div>
        </div>
        <div>
          <span class="badge bg-white text-success px-3 py-2 rounded-pill fs-6">
            <i class="bi bi-patch-check-fill me-1"></i><?= strtoupper($cert['status']) === 'VALID' ? 'VERIFIED & VALID' : 'REVOKED' ?>
          </span>
        </div>
      </div>

      <div class="p-4 p-lg-5">
        <div class="row g-4 align-items-center mb-4">
          <div class="col-md-8">
            <div class="row g-3 bg-light p-3 rounded-4 border border-primary-subtle">
              <div class="col-sm-6">
                <div class="small text-muted">Patient Name</div>
                <div class="fw-bold fs-5 text-dark"><?= e($selectedPatient['full_name']) ?></div>
              </div>
              <div class="col-sm-6">
                <div class="small text-muted">Patient Code / Blood Group</div>
                <div class="fw-semibold"><?= e($selectedPatient['patient_code']) ?> &bull; <?= e($selectedPatient['blood_group']) ?></div>
              </div>
              <div class="col-sm-6">
                <div class="small text-muted">Date of Birth &amp; Age</div>
                <div class="fw-semibold"><?= e($selectedPatient['date_of_birth']) ?> (<?= e($age['label']) ?>)</div>
              </div>
              <div class="col-sm-6">
                <div class="small text-muted">Gender &amp; Schedule</div>
                <div class="fw-semibold"><?= e($selectedPatient['gender']) ?> &bull; <?= e(SUPPORTED_COUNTRIES[$selectedPatient['country_code']] ?? $selectedPatient['country_code']) ?></div>
              </div>
              <div class="col-12">
                <div class="small text-muted">Unique Verification ID</div>
                <code class="fs-6 text-primary fw-bold"><?= e($cert['verification_id']) ?></code>
              </div>
            </div>
          </div>

          <div class="col-md-4 text-center">
            <div class="p-3 bg-white border border-primary-subtle rounded-4 d-inline-block shadow-sm">
              <div style="width:160px;height:160px;" class="mx-auto">
                <?= str_replace('<svg ', '<svg style="width:100%;height:100%;" ', $qrInfo['svg']) ?>
              </div>
              <div class="small text-muted mt-2 fw-semibold"><i class="bi bi-qr-code-scan me-1"></i>Scan to Verify Authenticity</div>
            </div>
          </div>
        </div>

        <h5 class="fw-bold text-dark mb-3"><i class="bi bi-shield-check text-primary me-2"></i>Verified Immunizations Recorded</h5>
        <div class="table-responsive mb-4">
          <table class="table table-medical align-middle mb-0">
            <thead>
              <tr>
                <th>Vaccine</th>
                <th>Dose</th>
                <th>Date Administered</th>
                <th>Batch Number</th>
                <th>Verified Clinician</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($records as $r): ?>
                <tr>
                  <td class="fw-semibold"><?= e($r['vaccine_name']) ?></td>
                  <td>Dose <?= (int)$r['dose_number'] ?></td>
                  <td><?= e(format_readable_date($r['administered_date'])) ?></td>
                  <td><code><?= e($r['batch_number']) ?></code></td>
                  <td class="small"><?= e($r['doctor_name']) ?> (<?= e($r['doctor_license']) ?>)</td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="p-3 rounded-4 bg-sky-soft d-flex flex-wrap justify-content-between align-items-center gap-2 small">
          <div>
            <strong>Issued &amp; Digitally Signed By:</strong> <?= e($cert['issuer_name']) ?>
            (License: <code><?= e($cert['issuer_license'] ?: 'Verified') ?></code>)
          </div>
          <div class="text-muted">
            Signature: <code><?= e(substr($cert['signature_hash'], 0, 24)) ?>...</code>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

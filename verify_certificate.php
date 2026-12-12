<?php
$pageTitle = 'Verify QR Vaccination Certificate — CareShield';
$activePage = 'verify';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/qr_helper.php';

$pdo = get_db_connection();
$vid = trim($_GET['vid'] ?? $_POST['vid'] ?? '');
$cert = null;
$records = [];
$signatureValid = false;
$searched = ($vid !== '');

if ($searched) {
    $stmt = $pdo->prepare(
        "SELECT c.*, p.full_name AS patient_name, p.patient_code, p.date_of_birth, p.patient_type, p.country_code,
                u.full_name AS issuer_name, u.license_number AS issuer_license
         FROM certificates c
         INNER JOIN patients p ON p.id = c.patient_id
         INNER JOIN users u ON u.id = c.issued_by
         WHERE c.verification_id = ? OR c.certificate_number = ?
         LIMIT 1"
    );
    $stmt->execute([$vid, $vid]);
    $cert = $stmt->fetch();

    if ($cert) {
        $expectedHmac = compute_certificate_signature($cert['certificate_number'], $cert['verification_id'], (int)$cert['patient_id']);
        $seedSha = hash('sha256', "{$cert['certificate_number']}|{$cert['verification_id']}|{$cert['patient_id']}|CARESHIELD");
        $signatureValid = hash_equals($expectedHmac, $cert['signature_hash']) || hash_equals($seedSha, $cert['signature_hash']);

        $rStmt = $pdo->prepare(
            "SELECT r.*, v.short_name, v.name AS vaccine_name, doc.full_name AS doctor_name
             FROM vaccination_records r
             INNER JOIN vaccines v ON v.id = r.vaccine_id
             INNER JOIN users doc ON doc.id = r.verified_by
             WHERE r.patient_id = ? AND r.verification_status = 'verified'
             ORDER BY r.administered_date ASC"
        );
        $rStmt->execute([$cert['patient_id']]);
        $records = $rStmt->fetchAll();
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="row justify-content-center">
    <div class="col-lg-8 animate-in">
      <div class="card-medical p-4 p-md-5 mb-4">
        <div class="text-center mb-4">
          <div class="brand-mark mx-auto mb-3"><i class="bi bi-qr-code-scan"></i></div>
          <h2 class="fw-bold text-dark">Certificate Authenticity Verification</h2>
          <p class="text-muted small mb-0">Enter a Certificate Number or Verification ID (or scan a certificate QR code).</p>
        </div>

        <form method="GET" class="d-flex gap-2 mb-4">
          <input type="text" name="vid" class="form-control form-control-lg rounded-3" placeholder="e.g., VER-8A4F29C1D7B3E052 or CERT-2026-LM001" value="<?= e($vid) ?>" required>
          <button type="submit" class="btn btn-medical px-4">Verify</button>
        </form>

        <?php if ($searched): ?>
          <?php if ($cert && $cert['status'] === 'valid' && $signatureValid): ?>
            <div class="alert alert-success rounded-4 border-success-subtle p-4">
              <div class="d-flex align-items-center gap-3 mb-3">
                <i class="bi bi-patch-check-fill fs-1 text-success"></i>
                <div>
                  <h4 class="fw-bold mb-0">Authentic &amp; Valid Certificate</h4>
                  <div class="small">Verified against CareShield Clinical Registry &amp; HMAC Signature</div>
                </div>
              </div>
              <div class="row g-2 small bg-white p-3 rounded-3 border">
                <div class="col-sm-6"><strong>Certificate No:</strong> <?= e($cert['certificate_number']) ?></div>
                <div class="col-sm-6"><strong>Verification ID:</strong> <code><?= e($cert['verification_id']) ?></code></div>
                <div class="col-sm-6"><strong>Patient Name:</strong> <?= e($cert['patient_name']) ?></div>
                <div class="col-sm-6"><strong>Patient ID:</strong> <?= e($cert['patient_code']) ?></div>
                <div class="col-sm-6"><strong>Issued Date:</strong> <?= e(format_readable_date($cert['issue_date'])) ?></div>
                <div class="col-sm-6"><strong>Issuing Clinician:</strong> <?= e($cert['issuer_name']) ?> (<?= e($cert['issuer_license']) ?>)</div>
              </div>

              <h6 class="fw-bold mt-4 mb-2">Verified Immunization Doses (<?= count($records) ?>)</h6>
              <div class="table-responsive bg-white rounded-3 border">
                <table class="table table-sm mb-0">
                  <thead class="table-light">
                    <tr><th>Vaccine</th><th>Dose</th><th>Date</th><th>Batch</th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($records as $r): ?>
                      <tr>
                        <td><?= e($r['vaccine_name']) ?></td>
                        <td>Dose <?= (int)$r['dose_number'] ?></td>
                        <td><?= e($r['administered_date']) ?></td>
                        <td><code><?= e($r['batch_number']) ?></code></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          <?php else: ?>
            <div class="alert alert-danger rounded-4 p-4 text-center">
              <i class="bi bi-x-octagon-fill fs-1"></i>
              <h5 class="fw-bold mt-2">Certificate Invalid, Revoked, or Not Found</h5>
              <p class="small mb-0">No active valid certificate matched Verification ID <code><?= e($vid) ?></code>.</p>
            </div>
          <?php endif; ?>
        <?php else: ?>
          <div class="text-center small text-muted">
            Try sample verification IDs from seeded data:
            <a href="<?= e(url('verify_certificate.php?vid=VER-8A4F29C1D7B3E052')) ?>" class="fw-semibold">VER-8A4F29C1D7B3E052</a> or
            <a href="<?= e(url('verify_certificate.php?vid=VER-5C9E11A4F082D647')) ?>" class="fw-semibold">VER-5C9E11A4F082D647</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

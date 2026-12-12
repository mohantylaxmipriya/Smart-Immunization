<?php
$pageTitle = 'CareShield — Smart Immunization Management System';
$activePage = 'home';
require_once __DIR__ . '/includes/header.php';

$pdo = get_db_connection();
$stats = [
    'patients' => (int)$pdo->query('SELECT COUNT(*) FROM patients')->fetchColumn(),
    'verified_doses' => (int)$pdo->query("SELECT COUNT(*) FROM vaccination_records WHERE verification_status = 'verified'")->fetchColumn(),
    'certificates' => (int)$pdo->query("SELECT COUNT(*) FROM certificates WHERE status = 'valid'")->fetchColumn(),
    'schedules' => (int)$pdo->query('SELECT COUNT(*) FROM vaccination_schedules WHERE is_active = 1')->fetchColumn(),
];
?>

<section class="hero-medical py-5 mb-5">
  <div class="container py-lg-4">
    <div class="row align-items-center g-5">
      <div class="col-lg-7 animate-in">
        <span class="hero-badge mb-3">
          <i class="bi bi-patch-check-fill text-primary"></i>
          Approved CDC &amp; India UIP Configurable Schedules
        </span>
        <h1 class="display-5 fw-bolder text-dark mb-3 lh-sm">
          Smart Immunization Management for <span class="text-primary">Children, Adults &amp; Clinics</span>
        </h1>
        <p class="lead text-secondary mb-4">
          Track age-based vaccination schedules automatically, calculate exact due dates, manage clinic cold-chain inventory, receive email reminders, and verify official QR vaccination certificates.
        </p>
        <div class="d-flex flex-wrap gap-3">
          <?php if ($user): ?>
            <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-medical btn-lg px-4">
              <i class="bi bi-speedometer2 me-2"></i>Open My Dashboard
            </a>
          <?php else: ?>
            <a href="<?= e(url('register.php')) ?>" class="btn btn-medical btn-lg px-4">
              <i class="bi bi-person-plus me-2"></i>Get Started Free
            </a>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-medical btn-lg px-4">
              <i class="bi bi-box-arrow-in-right me-2"></i>Clinic &amp; Patient Login
            </a>
          <?php endif; ?>
          <a href="<?= e(url('verify_certificate.php')) ?>" class="btn btn-light border btn-lg px-4 rounded-3 fw-semibold">
            <i class="bi bi-qr-code-scan me-2 text-primary"></i>Verify QR Certificate
          </a>
        </div>
      </div>

      <div class="col-lg-5 animate-in">
        <div class="card-medical p-4">
          <div class="d-flex align-items-center justify-content-between mb-3">
            <h5 class="fw-bold mb-0 text-dark"><i class="bi bi-activity text-primary me-2"></i>Live System Snapshot</h5>
            <span class="status-pill badge-soft-success"><i class="bi bi-shield-check"></i>Clinician Verified</span>
          </div>
          <div class="row g-3">
            <div class="col-6">
              <div class="p-3 rounded-4 bg-light border border-primary-subtle">
                <div class="small text-muted fw-semibold">Registered Patients</div>
                <div class="fs-2 fw-bolder text-primary"><?= $stats['patients'] ?></div>
              </div>
            </div>
            <div class="col-6">
              <div class="p-3 rounded-4 bg-light border border-primary-subtle">
                <div class="small text-muted fw-semibold">Verified Doses</div>
                <div class="fs-2 fw-bolder text-success"><?= $stats['verified_doses'] ?></div>
              </div>
            </div>
            <div class="col-6">
              <div class="p-3 rounded-4 bg-light border border-primary-subtle">
                <div class="small text-muted fw-semibold">QR Certificates</div>
                <div class="fs-2 fw-bolder text-info"><?= $stats['certificates'] ?></div>
              </div>
            </div>
            <div class="col-6">
              <div class="p-3 rounded-4 bg-light border border-primary-subtle">
                <div class="small text-muted fw-semibold">Schedule Rules</div>
                <div class="fs-2 fw-bolder text-dark"><?= $stats['schedules'] ?></div>
              </div>
            </div>
          </div>
          <div class="mt-3 p-3 rounded-3 bg-sky-soft small">
            <i class="bi bi-info-circle-fill me-1"></i>
            <strong>Clinical Safeguard:</strong> Every administered vaccine and official QR certificate requires verification by a licensed healthcare professional.
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="container mb-5">
  <div class="text-center mb-4">
    <h2 class="fw-bold text-dark">Everything Needed for Modern Immunization Care</h2>
    <p class="text-muted">Built for parents, adult patients, doctors, and healthcare administrators.</p>
  </div>
  <div class="row g-4">
    <div class="col-md-6 col-lg-4">
      <div class="card-medical hover-lift p-4 h-100">
        <div class="stat-icon bg-sky-soft mb-3"><i class="bi bi-calendar2-heart"></i></div>
        <h5 class="fw-bold">Automatic Due-Date Engine</h5>
        <p class="text-muted small mb-0">Calculates age automatically from date of birth and maps upcoming, due, overdue, and missed doses against approved US CDC or India UIP schedules.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="card-medical hover-lift p-4 h-100">
        <div class="stat-icon bg-emerald-soft mb-3"><i class="bi bi-patch-check"></i></div>
        <h5 class="fw-bold">Clinician Verification Gate</h5>
        <p class="text-muted small mb-0">Only verified healthcare professionals can confirm vaccine administration, assign batch numbers, and issue digitally signed official certificates.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="card-medical hover-lift p-4 h-100">
        <div class="stat-icon bg-indigo-soft mb-3"><i class="bi bi-qr-code"></i></div>
        <h5 class="fw-bold">QR Certificate &amp; PDF Export</h5>
        <p class="text-muted small mb-0">Generates scannable QR certificates with unique HMAC-verified IDs and instant downloadable PDF vaccination records.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="card-medical hover-lift p-4 h-100">
        <div class="stat-icon bg-amber-soft mb-3"><i class="bi bi-box-seam"></i></div>
        <h5 class="fw-bold">Vial &amp; Cold-Chain Inventory</h5>
        <p class="text-muted small mb-0">Tracks vials, doses per vial, batch numbers, low-stock thresholds, near-expiry alerts, and auto-deducts doses on administration.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="card-medical hover-lift p-4 h-100">
        <div class="stat-icon bg-rose-soft mb-3"><i class="bi bi-bell"></i></div>
        <h5 class="fw-bold">Automated Email Reminders</h5>
        <p class="text-muted small mb-0">Sends scheduled reminders before due dates, appointment notifications, overdue alerts, and admin expiry warnings.</p>
      </div>
    </div>
    <div class="col-md-6 col-lg-4">
      <div class="card-medical hover-lift p-4 h-100">
        <div class="stat-icon bg-sky-soft mb-3"><i class="bi bi-bar-chart-line"></i></div>
        <h5 class="fw-bold">Interactive Analytics &amp; Admin</h5>
        <p class="text-muted small mb-0">Role-based dashboards with Chart.js immunization progress visualizations, configurable schedules, and audit-ready reports.</p>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

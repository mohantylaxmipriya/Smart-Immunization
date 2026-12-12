<?php
$pageTitle = 'About Us — CareShield Smart Immunization';
$activePage = 'about';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="card-medical p-4 p-lg-5 mb-4 animate-in">
    <div class="row align-items-center g-4">
      <div class="col-lg-8">
        <span class="hero-badge mb-3"><i class="bi bi-hospital text-primary"></i>Clinical Standards &amp; Mission</span>
        <h1 class="fw-bold text-dark mb-3">Built for Safe, Accurate &amp; Accessible Immunization Tracking</h1>
        <p class="text-secondary lead mb-0">
          CareShield helps families, adult patients, physicians, and healthcare clinics stay aligned with approved national immunization schedules while safeguarding medical records and vaccine supply chains.
        </p>
      </div>
      <div class="col-lg-4 text-center">
        <div class="p-4 rounded-4 bg-sky-soft">
          <i class="bi bi-shield-fill-check display-3 text-primary"></i>
          <div class="fw-bold mt-2 text-dark">100% Clinician Verified</div>
          <div class="small text-muted">No self-issued official records</div>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4 mb-4">
    <div class="col-md-6">
      <div class="card-medical p-4 h-100">
        <h4 class="fw-bold text-dark mb-3"><i class="bi bi-journal-medical text-primary me-2"></i>Approved Schedule Governance</h4>
        <p class="text-muted small">
          Rather than inventing arbitrary recommendations, CareShield stores configurable, official country-specific schedules in the database:
        </p>
        <ul class="small text-secondary mb-0">
          <li class="mb-2"><strong>United States (US):</strong> CDC 2025 Child &amp; Adolescent Immunization Schedule (Birth–18 yrs) and CDC 2025 Adult Immunization Schedule (19+ yrs, including Zoster 50+, PCV 65+, RSV 75+).</li>
          <li><strong>India (IN):</strong> Ministry of Health &amp; Family Welfare (MoHFW) Universal Immunization Programme (UIP) Schedule (BCG, bOPV, Pentavalent, RVV, fIPV, PCV, MR, DPT, Td) &amp; Adult boosters.</li>
        </ul>
      </div>
    </div>
    <div class="col-md-6">
      <div class="card-medical p-4 h-100">
        <h4 class="fw-bold text-dark mb-3"><i class="bi bi-lock-fill text-primary me-2"></i>Security &amp; Medical Integrity</h4>
        <ul class="small text-secondary mb-0">
          <li class="mb-2"><strong>Healthcare Professional Gate:</strong> Only verified doctors with registered medical license numbers can mark a vaccine as administered or issue an official QR certificate.</li>
          <li class="mb-2"><strong>Cryptographic QR Verification:</strong> Each certificate carries a unique Verification ID and HMAC-SHA256 signature verifiable publicly via QR scan.</li>
          <li class="mb-2"><strong>Patient Privacy (RBAC):</strong> Parents and adult patients can only access their own linked records; all SQL queries use PDO prepared statements.</li>
          <li><strong>Password Security:</strong> Industry-standard bcrypt password hashing with CSRF tokens on all state-changing forms.</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

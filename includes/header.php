<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? APP_NAME;
$activePage = $activePage ?? '';
$user = current_user();
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-medical sticky-top no-print">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-dark" href="<?= e(url('index.php')) ?>">
      <span class="brand-mark"><i class="bi bi-shield-plus"></i></span>
      <span>CareShield <span class="text-primary d-none d-sm-inline">Immunize</span></span>
    </a>

    <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-1">
        <li class="nav-item">
          <a class="nav-link <?= $activePage === 'home' ? 'active' : '' ?>" href="<?= e(url('index.php')) ?>">Home</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $activePage === 'about' ? 'active' : '' ?>" href="<?= e(url('about.php')) ?>">About Us</a>
        </li>
        <?php if ($user): ?>
          <li class="nav-item">
            <a class="nav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>" href="<?= e(url('dashboard.php')) ?>">
              <i class="bi bi-speedometer2 me-1"></i>Dashboard
            </a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $activePage === 'schedule' ? 'active' : '' ?>" href="<?= e(url('schedule.php')) ?>">Schedule</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $activePage === 'appointments' ? 'active' : '' ?>" href="<?= e(url('appointments.php')) ?>">Appointments</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $activePage === 'history' ? 'active' : '' ?>" href="<?= e(url('history.php')) ?>">History</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $activePage === 'certificate' ? 'active' : '' ?>" href="<?= e(url('certificate.php')) ?>">QR Certificates</a>
          </li>
          <?php if (in_array($user['role'], ['doctor', 'admin'], true)): ?>
            <li class="nav-item">
              <a class="nav-link <?= $activePage === 'inventory' ? 'active' : '' ?>" href="<?= e(url('inventory.php')) ?>">Inventory</a>
            </li>
          <?php endif; ?>
          <?php if ($user['role'] === 'admin'): ?>
            <li class="nav-item">
              <a class="nav-link <?= $activePage === 'admin' ? 'active' : '' ?>" href="<?= e(url('admin_dashboard.php')) ?>">Admin Panel</a>
            </li>
          <?php endif; ?>
        <?php else: ?>
          <li class="nav-item">
            <a class="nav-link <?= $activePage === 'verify' ? 'active' : '' ?>" href="<?= e(url('verify_certificate.php')) ?>">Verify QR</a>
          </li>
        <?php endif; ?>
        <li class="nav-item">
          <a class="nav-link <?= $activePage === 'contact' ? 'active' : '' ?>" href="<?= e(url('contact.php')) ?>">Contact Us</a>
        </li>
      </ul>

      <div class="d-flex align-items-center gap-2">
        <?php if ($user): ?>
          <div class="dropdown">
            <button class="btn btn-light border rounded-pill px-3 py-1 dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown">
              <i class="bi bi-person-circle text-primary fs-5"></i>
              <span class="small fw-semibold text-start">
                <?= e($user['full_name']) ?>
                <span class="badge bg-primary-subtle text-primary ms-1 text-uppercase" style="font-size:0.65rem;"><?= e($user['role']) ?></span>
              </span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 mt-2">
              <li><a class="dropdown-item" href="<?= e(url('profile.php')) ?>"><i class="bi bi-person-gear me-2"></i>My Profile</a></li>
              <li><a class="dropdown-item" href="<?= e(url('add_patient.php')) ?>"><i class="bi bi-person-plus me-2"></i>Add Patient</a></li>
              <li><a class="dropdown-item" href="<?= e(url('verify_certificate.php')) ?>"><i class="bi bi-qr-code-scan me-2"></i>Verify Certificate</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-danger" href="<?= e(url('logout.php')) ?>"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
            </ul>
          </div>
        <?php else: ?>
          <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-medical btn-sm px-3">Login</a>
          <a href="<?= e(url('register.php')) ?>" class="btn btn-medical btn-sm px-3">Register</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<?php if ($user && $user['role'] === 'doctor' && (int)$user['is_verified'] !== 1): ?>
  <div class="container mt-3 no-print">
    <div class="alert alert-warning border-warning-subtle d-flex align-items-center gap-2 rounded-3 shadow-sm mb-0">
      <i class="bi bi-shield-exclamation fs-5"></i>
      <div>
        <strong>Pending Healthcare Professional Verification:</strong> Your medical license (<code><?= e($user['license_number'] ?: 'Not provided') ?></code>) is awaiting clinic administrator verification before you can record administered vaccines or issue official QR certificates.
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($flashes)): ?>
  <div class="container mt-3 no-print">
    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show rounded-3 shadow-sm" role="alert">
        <?= e($f['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<main class="py-4">

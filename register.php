<?php
$pageTitle = 'Register — CareShield Smart Immunization';
$activePage = 'register';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header('Location: ' . url('dashboard.php'));
    exit;
}

$errors = [];
$formData = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'role' => 'parent',
    'license_number' => '',
    'specialization' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $pdo = get_db_connection();

    $formData['full_name'] = sanitize_string($_POST['full_name'] ?? '');
    $formData['email'] = strtolower(trim($_POST['email'] ?? ''));
    $formData['phone'] = sanitize_string($_POST['phone'] ?? '');
    $formData['role'] = $_POST['role'] ?? 'parent';
    $formData['license_number'] = sanitize_string($_POST['license_number'] ?? '');
    $formData['specialization'] = sanitize_string($_POST['specialization'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($formData['full_name']) < 2) {
        $errors[] = 'Full name must be at least 2 characters.';
    }
    if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (!in_array($formData['role'], ['parent', 'adult', 'doctor', 'admin'], true)) {
        $errors[] = 'Invalid account role selected.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Password confirmation does not match.';
    }
    if ($formData['role'] === 'doctor' && empty($formData['license_number'])) {
        $errors[] = 'Medical license / registration number is required for healthcare professionals.';
    }

    if (empty($errors)) {
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$formData['email']]);
        if ($check->fetch()) {
            $errors[] = 'An account with this email address already exists.';
        }
    }

    if (empty($errors)) {
        // Doctors require admin credential verification before administering/issuing certificates
        $isVerified = ($formData['role'] === 'doctor') ? 0 : 1;
        $hash = password_hash($password, PASSWORD_BCRYPT);

        $stmt = $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, phone, license_number, specialization, is_verified, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute([
            $formData['full_name'],
            $formData['email'],
            $hash,
            $formData['role'],
            $formData['phone'] ?: null,
            $formData['license_number'] ?: null,
            $formData['specialization'] ?: null,
            $isVerified,
        ]);

        $msg = ($formData['role'] === 'doctor')
            ? 'Doctor account registered! Please sign in. An administrator must verify your medical license before you can administer vaccines.'
            : 'Registration successful! You can now log in to your account.';
        set_flash('success', $msg);
        header('Location: ' . url('login.php'));
        exit;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="row justify-content-center">
    <div class="col-lg-7 col-xl-6 animate-in">
      <div class="card-medical p-4 p-md-5">
        <div class="text-center mb-4">
          <div class="brand-mark mx-auto mb-3"><i class="bi bi-person-plus-fill"></i></div>
          <h2 class="fw-bold text-dark">Create Your Account</h2>
          <p class="text-muted small mb-0">Register as a parent, adult patient, doctor, or clinic administrator</p>
        </div>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger rounded-3">
            <ul class="mb-0 ps-3 small">
              <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="POST" novalidate>
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold small">Account Role *</label>
              <select name="role" id="regRoleSelect" class="form-select rounded-3" required>
                <option value="parent" <?= $formData['role'] === 'parent' ? 'selected' : '' ?>>Parent / Guardian (Manage Children)</option>
                <option value="adult" <?= $formData['role'] === 'adult' ? 'selected' : '' ?>>Adult Patient (18+ Personal Schedule)</option>
                <option value="doctor" <?= $formData['role'] === 'doctor' ? 'selected' : '' ?>>Doctor / Healthcare Professional</option>
                <option value="admin" <?= $formData['role'] === 'admin' ? 'selected' : '' ?>>Clinic Administrator</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold small">Full Name *</label>
              <input type="text" name="full_name" class="form-control rounded-3" required value="<?= e($formData['full_name']) ?>" placeholder="e.g., Jane Doe">
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold small">Phone Number</label>
              <input type="text" name="phone" class="form-control rounded-3" value="<?= e($formData['phone']) ?>" placeholder="+1-555-0100">
            </div>

            <div class="col-12">
              <label class="form-label fw-semibold small">Email Address *</label>
              <input type="email" name="email" class="form-control rounded-3" required value="<?= e($formData['email']) ?>" placeholder="name@example.com">
            </div>

            <div class="col-12 doctor-fields" id="doctorFields" style="display: <?= in_array($formData['role'], ['doctor', 'admin'], true) ? 'block' : 'none' ?>;">
              <div class="p-3 rounded-3 bg-sky-soft border border-primary-subtle">
                <div class="small fw-bold text-primary mb-2"><i class="bi bi-hospital me-1"></i>Clinical Credential Details</div>
                <div class="row g-2">
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold">Medical License No. <span class="text-danger">*</span></label>
                    <input type="text" name="license_number" class="form-control form-control-sm rounded-3" value="<?= e($formData['license_number']) ?>" placeholder="e.g., MD-PED-44821">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold">Specialization</label>
                    <input type="text" name="specialization" class="form-control form-control-sm rounded-3" value="<?= e($formData['specialization']) ?>" placeholder="e.g., Pediatrics">
                  </div>
                </div>
                <div class="form-text small mt-1">Doctors require admin license verification before recording doses or issuing QR certificates.</div>
              </div>
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold small">Password * (min 8 chars)</label>
              <input type="password" name="password" class="form-control rounded-3" required minlength="8">
            </div>

            <div class="col-md-6">
              <label class="form-label fw-semibold small">Confirm Password *</label>
              <input type="password" name="confirm_password" class="form-control rounded-3" required minlength="8">
            </div>

            <div class="col-12 mt-4">
              <button type="submit" class="btn btn-medical w-100 py-2">
                <i class="bi bi-check2-circle me-2"></i>Create Account
              </button>
            </div>
          </div>
        </form>

        <div class="text-center mt-4 small text-muted">
          Already registered? <a href="<?= e(url('login.php')) ?>" class="fw-semibold text-primary text-decoration-none">Sign in here</a>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('regRoleSelect')?.addEventListener('change', function () {
  const box = document.getElementById('doctorFields');
  if (box) {
    box.style.display = (this.value === 'doctor' || this.value === 'admin') ? 'block' : 'none';
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

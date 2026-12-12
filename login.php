<?php
$pageTitle = 'Login — CareShield Smart Immunization';
$activePage = 'login';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header('Location: ' . url('dashboard.php'));
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $pdo = get_db_connection();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Please enter a valid email and password.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $userRow = $stmt->fetch();

        if (!$userRow || !password_verify($password, $userRow['password_hash'])) {
            $error = 'Invalid email address or password.';
        } elseif (!(int)$userRow['is_active']) {
            $error = 'This account has been deactivated. Please contact the clinic administrator.';
        } else {
            login_user($userRow);
            set_flash('success', 'Welcome back, ' . $userRow['full_name'] . '!');
            $target = ($userRow['role'] === 'admin') ? 'admin_dashboard.php' : 'dashboard.php';
            header('Location: ' . url($target));
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="row justify-content-center g-4 align-items-start">
    <div class="col-lg-5 animate-in">
      <div class="card-medical p-4 p-md-5">
        <div class="text-center mb-4">
          <div class="brand-mark mx-auto mb-3"><i class="bi bi-shield-lock-fill"></i></div>
          <h2 class="fw-bold text-dark">Welcome Back</h2>
          <p class="text-muted small mb-0">Sign in to manage immunization schedules &amp; certificates</p>
        </div>

        <?php if ($error): ?>
          <div class="alert alert-danger rounded-3 small"><i class="bi bi-exclamation-triangle me-1"></i><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" id="loginForm">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label fw-semibold small">Email Address</label>
            <input type="email" name="email" id="loginEmail" class="form-control rounded-3" required value="<?= e($email) ?>" placeholder="you@example.com">
          </div>
          <div class="mb-4">
            <label class="form-label fw-semibold small">Password</label>
            <input type="password" name="password" id="loginPassword" class="form-control rounded-3" required placeholder="Enter your password">
          </div>
          <button type="submit" class="btn btn-medical w-100 py-2">
            <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
          </button>
        </form>

        <div class="text-center mt-4 small text-muted">
          New to CareShield? <a href="<?= e(url('register.php')) ?>" class="fw-semibold text-primary text-decoration-none">Create an account</a>
        </div>
      </div>
    </div>

    <div class="col-lg-5 animate-in">
      <div class="card-medical p-4">
        <h5 class="fw-bold text-dark mb-2"><i class="bi bi-key-fill text-primary me-2"></i>Demo Accounts (XAMPP Testing)</h5>
        <p class="small text-muted mb-3">Click any role below to autofill demo credentials (Password: <code>Demo@1234</code>):</p>
        <div class="d-grid gap-2">
          <button type="button" class="btn btn-light border text-start rounded-3 p-2 demo-fill" data-email="parent@careshield.local">
            <div class="d-flex justify-content-between align-items-center">
              <div><strong class="text-dark">Parent Account</strong><div class="small text-muted">parent@careshield.local</div></div>
              <span class="badge bg-primary-subtle text-primary">Parent</span>
            </div>
          </button>
          <button type="button" class="btn btn-light border text-start rounded-3 p-2 demo-fill" data-email="adult@careshield.local">
            <div class="d-flex justify-content-between align-items-center">
              <div><strong class="text-dark">Adult Patient Account</strong><div class="small text-muted">adult@careshield.local</div></div>
              <span class="badge bg-info-subtle text-info">Adult</span>
            </div>
          </button>
          <button type="button" class="btn btn-light border text-start rounded-3 p-2 demo-fill" data-email="doctor@careshield.local">
            <div class="d-flex justify-content-between align-items-center">
              <div><strong class="text-dark">Verified Clinician (Dr. Chen)</strong><div class="small text-muted">doctor@careshield.local</div></div>
              <span class="badge bg-success-subtle text-success">Doctor</span>
            </div>
          </button>
          <button type="button" class="btn btn-light border text-start rounded-3 p-2 demo-fill" data-email="admin@careshield.local">
            <div class="d-flex justify-content-between align-items-center">
              <div><strong class="text-dark">Clinic Administrator</strong><div class="small text-muted">admin@careshield.local</div></div>
              <span class="badge bg-dark-subtle text-dark">Admin</span>
            </div>
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('.demo-fill').forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('loginEmail').value = btn.dataset.email;
    document.getElementById('loginPassword').value = 'Demo@1234';
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

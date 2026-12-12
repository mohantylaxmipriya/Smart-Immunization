<?php
$pageTitle = 'My Profile — CareShield Smart Immunization';
$activePage = 'profile';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pdo = get_db_connection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $action = $_POST['action'] ?? 'update_profile';

    if ($action === 'update_profile') {
        $fullName = sanitize_string($_POST['full_name'] ?? '');
        $phone = sanitize_string($_POST['phone'] ?? '');
        $specialization = sanitize_string($_POST['specialization'] ?? '');

        if (strlen($fullName) < 2) {
            set_flash('danger', 'Full name must be at least 2 characters.');
        } else {
            $stmt = $pdo->prepare('UPDATE users SET full_name = ?, phone = ?, specialization = ? WHERE id = ?');
            $stmt->execute([$fullName, $phone ?: null, $specialization ?: null, $user['id']]);
            $_SESSION['user_name'] = $fullName;
            set_flash('success', 'Profile details updated successfully.');
        }
        header('Location: ' . url('profile.php'));
        exit;
    }

    if ($action === 'change_password') {
        $currentPw = $_POST['current_password'] ?? '';
        $newPw = $_POST['new_password'] ?? '';
        $confirmPw = $_POST['confirm_password'] ?? '';

        $row = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $row->execute([$user['id']]);
        $hash = $row->fetchColumn();

        if (!$hash || !password_verify($currentPw, $hash)) {
            set_flash('danger', 'Current password is incorrect.');
        } elseif (strlen($newPw) < 8) {
            set_flash('danger', 'New password must be at least 8 characters.');
        } elseif ($newPw !== $confirmPw) {
            set_flash('danger', 'New password confirmation does not match.');
        } else {
            $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $upd->execute([password_hash($newPw, PASSWORD_BCRYPT), $user['id']]);
            set_flash('success', 'Password changed successfully.');
        }
        header('Location: ' . url('profile.php'));
        exit;
    }
}

$user = current_user();
require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="row g-4">
    <div class="col-lg-7 animate-in">
      <div class="card-medical p-4">
        <h4 class="fw-bold text-dark mb-3"><i class="bi bi-person-gear text-primary me-2"></i>Profile Settings</h4>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_profile">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Full Name</label>
              <input type="text" name="full_name" class="form-control rounded-3" required value="<?= e($user['full_name']) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Email (Read-only)</label>
              <input type="email" class="form-control rounded-3 bg-light" value="<?= e($user['email']) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Role</label>
              <input type="text" class="form-control rounded-3 bg-light text-uppercase" value="<?= e($user['role']) ?>" disabled>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Phone</label>
              <input type="text" name="phone" class="form-control rounded-3" value="<?= e($user['phone']) ?>">
            </div>
            <?php if (in_array($user['role'], ['doctor', 'admin'], true)): ?>
              <div class="col-md-6">
                <label class="form-label small fw-semibold">License Number</label>
                <input type="text" class="form-control rounded-3 bg-light" value="<?= e($user['license_number'] ?: 'Pending') ?>" disabled>
              </div>
              <div class="col-md-6">
                <label class="form-label small fw-semibold">Specialization</label>
                <input type="text" name="specialization" class="form-control rounded-3" value="<?= e($user['specialization']) ?>">
              </div>
            <?php endif; ?>
            <div class="col-12">
              <button type="submit" class="btn btn-medical">Save Profile Changes</button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <div class="col-lg-5 animate-in">
      <div class="card-medical p-4">
        <h4 class="fw-bold text-dark mb-3"><i class="bi bi-key text-primary me-2"></i>Change Password</h4>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change_password">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Current Password</label>
            <input type="password" name="current_password" class="form-control rounded-3" required>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">New Password (min 8 chars)</label>
            <input type="password" name="new_password" class="form-control rounded-3" required minlength="8">
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Confirm New Password</label>
            <input type="password" name="confirm_password" class="form-control rounded-3" required minlength="8">
          </div>
          <button type="submit" class="btn btn-outline-medical w-100">Update Password</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
$pageTitle = 'Add / Edit Patient — CareShield Smart Immunization';
$activePage = 'dashboard';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$user = require_login();
$pdo = get_db_connection();
$isStaff = in_array($user['role'], ['doctor', 'admin'], true);

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editingPatient = null;

if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM patients WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $editingPatient = $stmt->fetch();
    if (!$editingPatient || !can_access_patient($editingPatient, $user)) {
        set_flash('danger', 'Patient record not found or access denied.');
        header('Location: ' . url('dashboard.php'));
        exit;
    }
}

$owners = [];
if ($isStaff) {
    $owners = $pdo->query("SELECT id, full_name, email, role FROM users WHERE role IN ('parent','adult') AND is_active = 1 ORDER BY full_name ASC")->fetchAll();
}

$errors = [];
$form = $editingPatient ?: [
    'user_id' => $user['id'],
    'full_name' => '',
    'patient_type' => ($user['role'] === 'adult') ? 'adult' : 'child',
    'date_of_birth' => '',
    'gender' => 'Male',
    'blood_group' => 'O+',
    'country_code' => 'US',
    'contact_phone' => $user['phone'] ?? '',
    'contact_email' => $user['email'] ?? '',
    'address' => '',
    'allergies' => '',
    'medical_notes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $form['full_name'] = sanitize_string($_POST['full_name'] ?? '');
    $form['patient_type'] = $_POST['patient_type'] ?? 'child';
    $form['date_of_birth'] = trim($_POST['date_of_birth'] ?? '');
    $form['gender'] = $_POST['gender'] ?? 'Male';
    $form['blood_group'] = $_POST['blood_group'] ?? 'Unknown';
    $form['country_code'] = $_POST['country_code'] ?? 'US';
    $form['contact_phone'] = sanitize_string($_POST['contact_phone'] ?? '');
    $form['contact_email'] = strtolower(trim($_POST['contact_email'] ?? ''));
    $form['address'] = sanitize_string($_POST['address'] ?? '');
    $form['allergies'] = sanitize_string($_POST['allergies'] ?? '');
    $form['medical_notes'] = sanitize_string($_POST['medical_notes'] ?? '');
    $ownerId = $isStaff ? (int)($_POST['user_id'] ?? $user['id']) : (int)$user['id'];

    if (strlen($form['full_name']) < 2) {
        $errors[] = 'Patient full name is required.';
    }
    if (!in_array($form['patient_type'], ['child', 'adult'], true)) {
        $errors[] = 'Invalid patient type.';
    }
    if (!valid_date($form['date_of_birth']) || $form['date_of_birth'] > date('Y-m-d')) {
        $errors[] = 'Please provide a valid date of birth (not in the future).';
    }
    if (!array_key_exists($form['country_code'], SUPPORTED_COUNTRIES)) {
        $errors[] = 'Please select a valid approved country schedule.';
    }
    if (!filter_var($form['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid contact email for reminders.';
    }
    if (strlen($form['contact_phone']) < 5) {
        $errors[] = 'Contact phone number is required.';
    }

    if (empty($errors)) {
        if ($editingPatient) {
            $upd = $pdo->prepare(
                "UPDATE patients
                 SET user_id = ?, full_name = ?, patient_type = ?, date_of_birth = ?, gender = ?,
                     blood_group = ?, country_code = ?, contact_phone = ?, contact_email = ?,
                     address = ?, allergies = ?, medical_notes = ?
                 WHERE id = ?"
            );
            $upd->execute([
                $ownerId, $form['full_name'], $form['patient_type'], $form['date_of_birth'], $form['gender'],
                $form['blood_group'], $form['country_code'], $form['contact_phone'], $form['contact_email'],
                $form['address'], $form['allergies'], $form['medical_notes'], $editingPatient['id']
            ]);
            set_flash('success', 'Patient profile updated and schedule recalculated.');
            header('Location: ' . url('schedule.php?patient_id=' . $editingPatient['id']));
            exit;
        } else {
            $patientCode = generate_code('PAT');
            $ins = $pdo->prepare(
                "INSERT INTO patients
                 (user_id, patient_code, full_name, patient_type, date_of_birth, gender, blood_group, country_code, contact_phone, contact_email, address, allergies, medical_notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([
                $ownerId, $patientCode, $form['full_name'], $form['patient_type'], $form['date_of_birth'],
                $form['gender'], $form['blood_group'], $form['country_code'], $form['contact_phone'],
                $form['contact_email'], $form['address'], $form['allergies'], $form['medical_notes'], $user['id']
            ]);
            $newId = (int)$pdo->lastInsertId();
            set_flash('success', "Patient {$form['full_name']} ({$patientCode}) registered! Approved schedule generated automatically.");
            header('Location: ' . url('schedule.php?patient_id=' . $newId));
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="row justify-content-center">
    <div class="col-lg-9 animate-in">
      <div class="card-medical p-4 p-md-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
          <div>
            <h3 class="fw-bold text-dark mb-1">
              <i class="bi bi-person-plus-fill text-primary me-2"></i><?= $editingPatient ? 'Edit Patient Details' : 'Register Child or Adult Patient' ?>
            </h3>
            <p class="text-muted small mb-0">Age and approved vaccination due dates are calculated automatically from Date of Birth.</p>
          </div>
          <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-sm btn-outline-secondary rounded-3">Back to Dashboard</a>
        </div>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger rounded-3 small">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="POST">
          <?= csrf_field() ?>
          <div class="row g-3">
            <?php if ($isStaff && !empty($owners)): ?>
              <div class="col-12">
                <label class="form-label small fw-semibold">Linked Account Owner (Parent / Adult User)</label>
                <select name="user_id" class="form-select rounded-3">
                  <?php foreach ($owners as $own): ?>
                    <option value="<?= (int)$own['id'] ?>" <?= (int)$form['user_id'] === (int)$own['id'] ? 'selected' : '' ?>>
                      <?= e($own['full_name']) ?> (<?= e($own['email']) ?> — <?= e(ucfirst($own['role'])) ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
            <?php endif; ?>

            <div class="col-md-6">
              <label class="form-label small fw-semibold">Patient Full Name *</label>
              <input type="text" name="full_name" class="form-control rounded-3" required value="<?= e($form['full_name']) ?>" placeholder="e.g., Liam Miller">
            </div>

            <div class="col-md-3">
              <label class="form-label small fw-semibold">Date of Birth *</label>
              <input type="date" name="date_of_birth" id="dobInput" class="form-control rounded-3" max="<?= date('Y-m-d') ?>" required value="<?= e($form['date_of_birth']) ?>">
            </div>

            <div class="col-md-3">
              <label class="form-label small fw-semibold">Category *</label>
              <select name="patient_type" id="patientTypeSelect" class="form-select rounded-3" required>
                <option value="child" <?= $form['patient_type'] === 'child' ? 'selected' : '' ?>>Child (0–17 yrs)</option>
                <option value="adult" <?= $form['patient_type'] === 'adult' ? 'selected' : '' ?>>Adult (18+ yrs)</option>
              </select>
            </div>

            <div class="col-12">
              <div id="agePreview" class="small text-primary bg-sky-soft px-3 py-2 rounded-3">
                Select date of birth to auto-calculate age
              </div>
            </div>

            <div class="col-md-4">
              <label class="form-label small fw-semibold">Gender *</label>
              <select name="gender" class="form-select rounded-3" required>
                <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                  <option value="<?= $g ?>" <?= $form['gender'] === $g ? 'selected' : '' ?>><?= $g ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-4">
              <label class="form-label small fw-semibold">Blood Group *</label>
              <select name="blood_group" class="form-select rounded-3" required>
                <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-','Unknown'] as $bg): ?>
                  <option value="<?= $bg ?>" <?= $form['blood_group'] === $bg ? 'selected' : '' ?>><?= $bg ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-4">
              <label class="form-label small fw-semibold">Approved National Schedule *</label>
              <select name="country_code" class="form-select rounded-3" required>
                <?php foreach (SUPPORTED_COUNTRIES as $code => $label): ?>
                  <option value="<?= e($code) ?>" <?= $form['country_code'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label small fw-semibold">Contact Phone *</label>
              <input type="text" name="contact_phone" class="form-control rounded-3" required value="<?= e($form['contact_phone']) ?>">
            </div>

            <div class="col-md-6">
              <label class="form-label small fw-semibold">Reminder Email *</label>
              <input type="email" name="contact_email" class="form-control rounded-3" required value="<?= e($form['contact_email']) ?>">
            </div>

            <div class="col-12">
              <label class="form-label small fw-semibold">Residential Address</label>
              <input type="text" name="address" class="form-control rounded-3" value="<?= e($form['address']) ?>">
            </div>

            <div class="col-md-6">
              <label class="form-label small fw-semibold">Known Allergies</label>
              <input type="text" name="allergies" class="form-control rounded-3" value="<?= e($form['allergies']) ?>" placeholder="e.g., None known">
            </div>

            <div class="col-md-6">
              <label class="form-label small fw-semibold">Medical Notes</label>
              <input type="text" name="medical_notes" class="form-control rounded-3" value="<?= e($form['medical_notes']) ?>" placeholder="Optional clinical notes">
            </div>

            <div class="col-12 mt-4">
              <button type="submit" class="btn btn-medical px-4">
                <i class="bi bi-save me-2"></i><?= $editingPatient ? 'Save Changes' : 'Register Patient & Generate Schedule' ?>
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

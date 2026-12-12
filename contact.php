<?php
$pageTitle = 'Contact Us — CareShield Smart Immunization';
$activePage = 'contact';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/mail.php';

$pdo = get_db_connection();
$clinic = get_clinic_settings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $name = sanitize_string($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $subject = sanitize_string($_POST['subject'] ?? '');
    $message = sanitize_string($_POST['message'] ?? '');

    if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($subject) < 3 || strlen($message) < 10) {
        set_flash('danger', 'Please complete all fields with valid contact information and a message (min 10 characters).');
    } else {
        $stmt = $pdo->prepare('INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $email, $subject, $message]);
        set_flash('success', 'Thank you! Your message has been received by our clinic support team.');
        header('Location: ' . url('contact.php'));
        exit;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="row g-4">
    <div class="col-lg-5 animate-in">
      <div class="card-medical p-4 h-100">
        <span class="hero-badge mb-3"><i class="bi bi-headset text-primary"></i>Clinic Support</span>
        <h2 class="fw-bold text-dark mb-3">Get in Touch</h2>
        <p class="text-muted small mb-4">Have questions about child or adult vaccine schedules, clinic appointments, or QR certificate verification? Reach out to our medical support desk.</p>

        <div class="d-flex gap-3 mb-3">
          <div class="stat-icon bg-sky-soft flex-shrink-0"><i class="bi bi-geo-alt"></i></div>
          <div>
            <div class="fw-bold small">Clinic Address</div>
            <div class="text-muted small"><?= e($clinic['clinic_address']) ?></div>
          </div>
        </div>
        <div class="d-flex gap-3 mb-3">
          <div class="stat-icon bg-emerald-soft flex-shrink-0"><i class="bi bi-telephone"></i></div>
          <div>
            <div class="fw-bold small">Phone</div>
            <div class="text-muted small"><?= e($clinic['clinic_phone']) ?></div>
          </div>
        </div>
        <div class="d-flex gap-3">
          <div class="stat-icon bg-indigo-soft flex-shrink-0"><i class="bi bi-envelope"></i></div>
          <div>
            <div class="fw-bold small">Email</div>
            <div class="text-muted small"><?= e($clinic['clinic_email']) ?></div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-7 animate-in">
      <div class="card-medical p-4 p-md-5">
        <h4 class="fw-bold text-dark mb-3">Send Us a Message</h4>
        <form method="POST">
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Your Name *</label>
              <input type="text" name="name" class="form-control rounded-3" required value="<?= e($user['full_name'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Email Address *</label>
              <input type="email" name="email" class="form-control rounded-3" required value="<?= e($user['email'] ?? '') ?>">
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Subject *</label>
              <input type="text" name="subject" class="form-control rounded-3" required placeholder="e.g., Question about adult booster appointment">
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Message *</label>
              <textarea name="message" rows="5" class="form-control rounded-3" required minlength="10" placeholder="Write your inquiry here..."></textarea>
            </div>
            <div class="col-12">
              <button type="submit" class="btn btn-medical px-4">
                <i class="bi bi-send me-2"></i>Send Message
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

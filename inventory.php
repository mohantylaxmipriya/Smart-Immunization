<?php
$pageTitle = 'Vaccine Inventory — CareShield Smart Immunization';
$activePage = 'inventory';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/mail.php';

$user = require_role(['doctor', 'admin']);
$pdo = get_db_connection();
$settings = get_clinic_settings($pdo);
$expiryAlertDays = (int)($settings['expiry_alert_days'] ?? 45);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_batch') {
        $vaccineId = (int)($_POST['vaccine_id'] ?? 0);
        $manufacturer = sanitize_string($_POST['manufacturer'] ?? '');
        $batchNo = strtoupper(sanitize_string($_POST['batch_number'] ?? ''));
        $expiry = trim($_POST['expiry_date'] ?? '');
        $vials = max(0, (int)($_POST['vials_count'] ?? 0));
        $dosesPerVial = max(1, (int)($_POST['doses_per_vial'] ?? 1));
        $threshold = max(1, (int)($_POST['low_stock_threshold'] ?? 15));
        $storage = sanitize_string($_POST['storage_location'] ?? 'Cold Chain Unit A (2-8°C)');
        $availableDoses = $vials * $dosesPerVial;

        if ($vaccineId <= 0 || $manufacturer === '' || $batchNo === '' || !valid_date($expiry)) {
            set_flash('danger', 'Please complete all required batch fields.');
        } else {
            $status = compute_inventory_status($availableDoses, $threshold, $expiry);
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO vaccine_inventory
                     (vaccine_id, manufacturer, batch_number, expiry_date, vials_count, doses_per_vial, available_doses, low_stock_threshold, storage_location, status, added_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([$vaccineId, $manufacturer, $batchNo, $expiry, $vials, $dosesPerVial, $availableDoses, $threshold, $storage, $status, $user['id']]);
                set_flash('success', "Batch {$batchNo} added ({$availableDoses} available doses).");
            } catch (PDOException $e) {
                set_flash('danger', 'Batch number already exists for this vaccine or invalid input.');
            }
        }
        header('Location: ' . url('inventory.php'));
        exit;
    }

    if ($action === 'update_batch') {
        $id = (int)($_POST['inventory_id'] ?? 0);
        $vials = max(0, (int)($_POST['vials_count'] ?? 0));
        $dosesPerVial = max(1, (int)($_POST['doses_per_vial'] ?? 1));
        $available = max(0, (int)($_POST['available_doses'] ?? 0));
        $threshold = max(1, (int)($_POST['low_stock_threshold'] ?? 15));
        $expiry = trim($_POST['expiry_date'] ?? '');

        if ($id > 0 && valid_date($expiry)) {
            $status = compute_inventory_status($available, $threshold, $expiry);
            $upd = $pdo->prepare(
                "UPDATE vaccine_inventory
                 SET vials_count = ?, doses_per_vial = ?, available_doses = ?, low_stock_threshold = ?, expiry_date = ?, status = ?
                 WHERE id = ?"
            );
            $upd->execute([$vials, $dosesPerVial, $available, $threshold, $expiry, $status, $id]);
            set_flash('success', 'Vaccine inventory record updated.');
        }
        header('Location: ' . url('inventory.php'));
        exit;
    }

    if ($action === 'delete_batch') {
        $id = (int)($_POST['inventory_id'] ?? 0);
        if ($id > 0) {
            $del = $pdo->prepare('DELETE FROM vaccine_inventory WHERE id = ?');
            $del->execute([$id]);
            set_flash('info', 'Inventory batch deleted.');
        }
        header('Location: ' . url('inventory.php'));
        exit;
    }
}

sync_all_inventory_statuses($pdo);

$vaccines = $pdo->query('SELECT id, code, short_name, name FROM vaccines WHERE is_active = 1 ORDER BY short_name ASC')->fetchAll();
$batches = $pdo->query(
    "SELECT i.*, v.code, v.short_name, v.name AS vaccine_name
     FROM vaccine_inventory i
     INNER JOIN vaccines v ON v.id = i.vaccine_id
     ORDER BY i.expiry_date ASC, v.short_name ASC"
)->fetchAll();

$lowStockAlerts = [];
$expiryAlerts = [];
$totalDoses = 0;
$today = date('Y-m-d');
$soonDate = date('Y-m-d', strtotime("+{$expiryAlertDays} days"));

foreach ($batches as $b) {
    if ($b['status'] !== 'expired') {
        $totalDoses += (int)$b['available_doses'];
    }
    if (in_array($b['status'], ['low_stock', 'depleted'], true)) {
        $lowStockAlerts[] = $b;
    }
    if ($b['expiry_date'] <= $soonDate) {
        $expiryAlerts[] = $b;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 animate-in">
    <div>
      <h2 class="fw-bold text-dark mb-1">Clinic Vaccine Inventory Management</h2>
      <p class="text-muted small mb-0">Track vials, doses per vial, batch numbers, expiry dates, and automated stock alerts.</p>
    </div>
    <button class="btn btn-medical" data-bs-toggle="modal" data-bs-target="#addBatchModal">
      <i class="bi bi-plus-circle me-2"></i>Add Vaccine Stock
    </button>
  </div>

  <!-- Summary Row -->
  <div class="row g-3 mb-4">
    <div class="col-md-3">
      <div class="stat-card">
        <div class="small text-muted fw-semibold">Total Active Batches</div>
        <div class="fs-2 fw-bolder text-dark"><?= count($batches) ?></div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="small text-muted fw-semibold">Usable Available Doses</div>
        <div class="fs-2 fw-bolder text-primary"><?= $totalDoses ?></div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="small text-muted fw-semibold">Low-Stock Alerts</div>
        <div class="fs-2 fw-bolder text-warning"><?= count($lowStockAlerts) ?></div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="small text-muted fw-semibold">Expiring (&le;<?= $expiryAlertDays ?>d) / Expired</div>
        <div class="fs-2 fw-bolder text-danger"><?= count($expiryAlerts) ?></div>
      </div>
    </div>
  </div>

  <!-- Alerts Banner -->
  <?php if (!empty($lowStockAlerts) || !empty($expiryAlerts)): ?>
    <div class="row g-3 mb-4">
      <?php if (!empty($lowStockAlerts)): ?>
        <div class="col-lg-6">
          <div class="alert alert-warning rounded-4 border-warning-subtle h-100 mb-0">
            <h6 class="fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i>Low-Stock / Depleted Alerts</h6>
            <ul class="small mb-0 ps-3">
              <?php foreach ($lowStockAlerts as $al): ?>
                <li><strong><?= e($al['short_name']) ?></strong> (Batch <code><?= e($al['batch_number']) ?></code>): <strong><?= (int)$al['available_doses'] ?></strong> doses left (Threshold: <?= (int)$al['low_stock_threshold'] ?>)</li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      <?php endif; ?>
      <?php if (!empty($expiryAlerts)): ?>
        <div class="col-lg-6">
          <div class="alert alert-danger rounded-4 border-danger-subtle h-100 mb-0">
            <h6 class="fw-bold"><i class="bi bi-hourglass-split me-2"></i>Expiry &amp; Near-Expiry Alerts</h6>
            <ul class="small mb-0 ps-3">
              <?php foreach ($expiryAlerts as $al): ?>
                <li>
                  <strong><?= e($al['short_name']) ?></strong> (Batch <code><?= e($al['batch_number']) ?></code>):
                  <?= $al['expiry_date'] < $today ? '<span class="fw-bold">EXPIRED on ' . e($al['expiry_date']) . '</span>' : 'Expires on ' . e($al['expiry_date']) ?>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- Inventory Table -->
  <div class="card-medical p-4 animate-in">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h5 class="fw-bold mb-0">Vaccine Stock Ledger</h5>
      <input type="text" class="form-control form-control-sm w-auto rounded-3" placeholder="Search batch or vaccine..." data-table-filter="#invTable">
    </div>
    <div class="table-responsive">
      <table class="table table-medical align-middle mb-0" id="invTable">
        <thead>
          <tr>
            <th>Vaccine &amp; Manufacturer</th>
            <th>Batch Number</th>
            <th>Vials &times; Doses/Vial</th>
            <th>Available Doses</th>
            <th>Expiry Date</th>
            <th>Status</th>
            <th class="text-end">Manage</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($batches as $b): ?>
            <tr>
              <td>
                <div class="fw-bold text-dark"><?= e($b['short_name']) ?></div>
                <div class="small text-muted"><?= e($b['manufacturer']) ?> &bull; <?= e($b['storage_location']) ?></div>
              </td>
              <td><code><?= e($b['batch_number']) ?></code></td>
              <td><?= (int)$b['vials_count'] ?> vials &times; <?= (int)$b['doses_per_vial'] ?></td>
              <td>
                <span class="fw-bold fs-6 <?= (int)$b['available_doses'] <= (int)$b['low_stock_threshold'] ? 'text-danger' : 'text-primary' ?>">
                  <?= (int)$b['available_doses'] ?>
                </span>
                <span class="small text-muted">/ min <?= (int)$b['low_stock_threshold'] ?></span>
              </td>
              <td><?= e(format_readable_date($b['expiry_date'])) ?></td>
              <td><span class="status-pill <?= e(status_badge_class($b['status'])) ?>"><?= e(str_replace('_', ' ', $b['status'])) ?></span></td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-primary rounded-3 edit-batch-btn"
                        data-bs-toggle="modal" data-bs-target="#editBatchModal"
                        data-id="<?= (int)$b['id'] ?>"
                        data-label="<?= e($b['short_name'] . ' — ' . $b['batch_number']) ?>"
                        data-vials="<?= (int)$b['vials_count'] ?>"
                        data-dpv="<?= (int)$b['doses_per_vial'] ?>"
                        data-avail="<?= (int)$b['available_doses'] ?>"
                        data-thresh="<?= (int)$b['low_stock_threshold'] ?>"
                        data-exp="<?= e($b['expiry_date']) ?>">
                  <i class="bi bi-pencil"></i>
                </button>
                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this vaccine batch record?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_batch">
                  <input type="hidden" name="inventory_id" value="<?= (int)$b['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger rounded-3"><i class="bi bi-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Add Batch Modal -->
<div class="modal fade" id="addBatchModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content rounded-4 border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_batch">
      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold">Add Vaccine Stock Batch</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Vaccine *</label>
          <select name="vaccine_id" class="form-select rounded-3" required>
            <?php foreach ($vaccines as $v): ?>
              <option value="<?= (int)$v['id'] ?>"><?= e($v['short_name']) ?> — <?= e($v['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Manufacturer *</label>
            <input type="text" name="manufacturer" class="form-control rounded-3" required placeholder="e.g., Pfizer">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Batch Number *</label>
            <input type="text" name="batch_number" class="form-control rounded-3" required placeholder="e.g., PFZ-2026-104">
          </div>
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Vials Count *</label>
            <input type="number" name="vials_count" id="vialsCountInput" class="form-control rounded-3" min="1" value="5" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Doses / Vial *</label>
            <input type="number" name="doses_per_vial" id="dosesPerVialInput" class="form-control rounded-3" min="1" value="10" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Low-Stock Alert</label>
            <input type="number" name="low_stock_threshold" class="form-control rounded-3" min="1" value="15" required>
          </div>
        </div>
        <div class="alert alert-info small py-2 rounded-3 mb-3">
          Calculated Total Inventory: <strong id="totalDosesPreview">50 doses</strong>
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Expiry Date *</label>
            <input type="date" name="expiry_date" class="form-control rounded-3" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Storage Location</label>
            <input type="text" name="storage_location" class="form-control rounded-3" value="Cold Chain Unit A (2-8°C)">
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 px-4 pb-4">
        <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-medical">Save Batch</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Batch Modal -->
<div class="modal fade" id="editBatchModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" class="modal-content rounded-4 border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_batch">
      <input type="hidden" name="inventory_id" id="editInvId">
      <div class="modal-header bg-primary text-white rounded-top-4">
        <h5 class="modal-title fw-bold">Update Stock: <span id="editBatchLabel"></span></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Vials Count</label>
            <input type="number" name="vials_count" id="editVials" class="form-control rounded-3" min="0" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Doses per Vial</label>
            <input type="number" name="doses_per_vial" id="editDpv" class="form-control rounded-3" min="1" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Available Doses</label>
            <input type="number" name="available_doses" id="editAvail" class="form-control rounded-3" min="0" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Low-Stock Threshold</label>
            <input type="number" name="low_stock_threshold" id="editThresh" class="form-control rounded-3" min="1" required>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Expiry Date</label>
            <input type="date" name="expiry_date" id="editExp" class="form-control rounded-3" required>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 px-4 pb-4">
        <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-medical">Update Stock</button>
      </div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.edit-batch-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('editInvId').value = btn.dataset.id;
    document.getElementById('editBatchLabel').textContent = btn.dataset.label;
    document.getElementById('editVials').value = btn.dataset.vials;
    document.getElementById('editDpv').value = btn.dataset.dpv;
    document.getElementById('editAvail').value = btn.dataset.avail;
    document.getElementById('editThresh').value = btn.dataset.thresh;
    document.getElementById('editExp').value = btn.dataset.exp;
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

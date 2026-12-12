</main>

<footer class="footer-medical py-4 mt-5 no-print">
  <div class="container">
    <div class="row align-items-center gy-3">
      <div class="col-md-6">
        <div class="d-flex align-items-center gap-2 fw-bold text-dark">
          <span class="brand-mark" style="width:30px;height:30px;font-size:0.9rem;"><i class="bi bi-shield-plus"></i></span>
          <span>CareShield Smart Immunization Management System</span>
        </div>
        <p class="small mb-0 mt-1">Approved configurable child &amp; adult immunization tracking with clinician verification &amp; QR certificates.</p>
      </div>
      <div class="col-md-6 text-md-end small">
        <a href="<?= e(url('about.php')) ?>" class="text-decoration-none text-muted me-3">About Us</a>
        <a href="<?= e(url('verify_certificate.php')) ?>" class="text-decoration-none text-muted me-3">Verify QR Certificate</a>
        <a href="<?= e(url('contact.php')) ?>" class="text-decoration-none text-muted">Contact Clinic</a>
        <div class="mt-1 text-muted">&copy; <?= date('Y') ?> CareShield Healthcare Systems.</div>
      </div>
    </div>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>

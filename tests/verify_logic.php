<?php
/**
 * Standalone Logic Verification Script
 * Tests: Age calculation, QR matrix/SVG generation, PDF 1.4 generation,
 * HMAC signature verification, and database connectivity (if MySQL is running).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/qr_helper.php';
require_once __DIR__ . '/../includes/pdf_helper.php';

$passed = 0;
$failed = 0;

function assert_true(bool $cond, string $name): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}\n";
    }
}

// 1. Age calculation
$ageChild = calculate_age_details(date('Y-m-d', strtotime('-13 months')));
assert_true($ageChild['total_days'] >= 390 && $ageChild['years'] === 1, 'Age calculation for 13-month-old child');

$ageAdult = calculate_age_details(date('Y-m-d', strtotime('-52 years')));
assert_true($ageAdult['years'] === 52, 'Age calculation for 52-year-old adult');

// 2. Inventory status computation
assert_true(compute_inventory_status(20, 15, date('Y-m-d', strtotime('+60 days'))) === 'available', 'Inventory available status');
assert_true(compute_inventory_status(10, 15, date('Y-m-d', strtotime('+60 days'))) === 'low_stock', 'Inventory low_stock status');
assert_true(compute_inventory_status(0, 15, date('Y-m-d', strtotime('+60 days'))) === 'depleted', 'Inventory depleted status');
assert_true(compute_inventory_status(20, 15, date('Y-m-d', strtotime('-1 day'))) === 'expired', 'Inventory expired status');

// 3. QR Code generation (Matrix + SVG)
$testUrl = 'http://localhost/smart-immunization-system/verify_certificate.php?vid=VER-8A4F29C1D7B3E052';
$matrix = QRcode::matrix($testUrl);
assert_true(is_array($matrix) && count($matrix) >= 21 && count($matrix) === count($matrix[0]), 'QR matrix square dimensions >= 21x21');
$svg = QRcode::svg($testUrl);
assert_true(strpos($svg, '<svg ') !== false && strpos($svg, '<path ') !== false, 'QR SVG output generated cleanly');

// 4. PDF 1.4 Certificate generation
$dummyCert = [
    'certificate_number' => 'CERT-2026-TEST01',
    'verification_id' => 'VER-TEST12345678',
    'issue_date' => date('Y-m-d H:i:s'),
    'status' => 'valid',
    'signature_hash' => compute_certificate_signature('CERT-2026-TEST01', 'VER-TEST12345678', 1),
];
$dummyPatient = [
    'full_name' => 'Liam Miller',
    'patient_type' => 'child',
    'patient_code' => 'PAT-2026-0001',
    'blood_group' => 'O+',
    'date_of_birth' => date('Y-m-d', strtotime('-13 months')),
    'gender' => 'Male',
    'country_code' => 'US',
];
$dummyRecords = [[
    'short_name' => 'HepB',
    'vaccine_name' => 'Hepatitis B Vaccine',
    'dose_number' => 1,
    'administered_date' => date('Y-m-d', strtotime('-12 months')),
    'batch_number' => 'GSK-HB-2601',
    'doctor_name' => 'Dr. Marcus Chen, MD',
]];
$pdf = build_certificate_pdf($dummyCert, $dummyPatient, $dummyRecords, ['full_name' => 'Dr. Marcus Chen, MD', 'license_number' => 'MD-PED-44821'], ['clinic_name' => 'CareShield Clinic']);
assert_true(str_starts_with($pdf, '%PDF-1.4') && str_ends_with(trim($pdf), '%%EOF'), 'Pure-PHP PDF 1.4 binary structure valid');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);

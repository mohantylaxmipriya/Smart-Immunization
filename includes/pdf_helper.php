<?php
/**
 * Pure-PHP Vaccination Certificate PDF Generator (PDF 1.4 Specification)
 * Generates a real downloadable .pdf with vector QR Code, patient details,
 * verified immunization history, and healthcare professional signature.
 */

require_once __DIR__ . '/qr_helper.php';

function pdf_escape(string $text): string
{
    // Normalize non-ASCII to safe ASCII for standard Helvetica Type1 font
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

function build_certificate_pdf(array $cert, array $patient, array $records, array $issuer, array $clinic): string
{
    $verifyUrl = build_certificate_verify_url($cert['verification_id']);
    $qrMatrix = QRcode::matrix($verifyUrl);
    $qrCount = count($qrMatrix);

    // Page dimensions: A4 (595 x 842 pt)
    $w = 595;
    $h = 842;

    $cmds = [];

    // Background outer medical border
    $cmds[] = '0.97 0.99 1.00 rg 24 24 547 794 re f';
    $cmds[] = '0.01 0.52 0.78 RG 2 w 24 24 547 794 re S';
    $cmds[] = '0.73 0.90 0.99 RG 0.8 w 32 32 531 778 re S';

    // Top Header Banner (Medical Light-Blue / Sky)
    $cmds[] = '0.01 0.52 0.78 rg 32 720 531 90 re f';

    // Clinic Title & Subtitle
    $cmds[] = 'BT /F2 18 Tf 1 1 1 rg 52 778 Td (' . pdf_escape($clinic['clinic_name'] ?? 'CareShield Smart Immunization Clinic') . ') Tj ET';
    $cmds[] = 'BT /F1 10 Tf 0.88 0.96 1.00 rg 52 760 Td (OFFICIAL DIGITAL IMMUNIZATION CERTIFICATE) Tj ET';
    $cmds[] = 'BT /F1 9 Tf 0.88 0.96 1.00 rg 52 742 Td (Certificate No: ' . pdf_escape($cert['certificate_number']) . '   |   Issued: ' . pdf_escape(date('Y-m-d', strtotime($cert['issue_date']))) . ') Tj ET';

    // Status Pill on top right
    $statusLabel = strtoupper($cert['status']) === 'VALID' ? 'VERIFIED & VALID' : 'REVOKED';
    $cmds[] = ($cert['status'] === 'valid' ? '0.06 0.73 0.51 rg' : '0.86 0.15 0.15 rg') . ' 425 752 120 24 re f';
    $cmds[] = 'BT /F2 9 Tf 1 1 1 rg 442 761 Td (' . pdf_escape($statusLabel) . ') Tj ET';

    // Patient Details Box
    $cmds[] = '1 1 1 rg 48 598 360 104 re f';
    $cmds[] = '0.73 0.90 0.99 RG 1 w 48 598 360 104 re S';
    $cmds[] = 'BT /F2 11 Tf 0.01 0.41 0.63 rg 60 684 Td (PATIENT INFORMATION) Tj ET';

    $age = calculate_age_details($patient['date_of_birth']);
    $patientLines = [
        'Full Name: ' . $patient['full_name'] . ' (' . ucfirst($patient['patient_type']) . ')',
        'Patient ID: ' . $patient['patient_code'] . '   |   Blood Group: ' . $patient['blood_group'],
        'Date of Birth: ' . $patient['date_of_birth'] . ' (Age: ' . $age['label'] . ')',
        'Gender: ' . $patient['gender'] . '   |   Schedule: ' . (SUPPORTED_COUNTRIES[$patient['country_code']] ?? $patient['country_code']),
        'Verification ID: ' . $cert['verification_id'],
    ];
    $y = 666;
    foreach ($patientLines as $line) {
        $cmds[] = 'BT /F1 9.5 Tf 0.12 0.16 0.23 rg 60 ' . $y . ' Td (' . pdf_escape($line) . ') Tj ET';
        $y -= 14;
    }

    // Vector QR Code Box (top right beside Patient Details)
    $cmds[] = '1 1 1 rg 422 574 128 128 re f';
    $cmds[] = '0.73 0.90 0.99 RG 1 w 422 574 128 128 re S';

    $qrBoxSize = 104.0;
    $modSize = $qrBoxSize / $qrCount;
    $qrStartX = 434.0;
    $qrTopY = 690.0;
    $cmds[] = '0.06 0.09 0.16 rg';
    for ($r = 0; $r < $qrCount; $r++) {
        for ($c = 0; $c < $qrCount; $c++) {
            if ($qrMatrix[$r][$c] === 1) {
                $rx = $qrStartX + ($c * $modSize);
                $ry = $qrTopY - (($r + 1) * $modSize);
                $cmds[] = sprintf('%.2f %.2f %.2f %.2f re f', $rx, $ry, $modSize, $modSize);
            }
        }
    }
    $cmds[] = 'BT /F1 7.5 Tf 0.28 0.33 0.41 rg 436 564 Td (Scan QR to Verify Authenticity) Tj ET';

    // Vaccination History Table Header
    $cmds[] = 'BT /F2 11 Tf 0.01 0.41 0.63 rg 48 552 Td (VERIFIED IMMUNIZATION HISTORY) Tj ET';
    $cmds[] = '0.88 0.95 1.00 rg 48 528 500 18 re f';
    $cmds[] = 'BT /F2 8.5 Tf 0.05 0.29 0.43 rg 54 534 Td (Vaccine) Tj ET';
    $cmds[] = 'BT /F2 8.5 Tf 0.05 0.29 0.43 rg 188 534 Td (Dose) Tj ET';
    $cmds[] = 'BT /F2 8.5 Tf 0.05 0.29 0.43 rg 236 534 Td (Date) Tj ET';
    $cmds[] = 'BT /F2 8.5 Tf 0.05 0.29 0.43 rg 314 534 Td (Batch No.) Tj ET';
    $cmds[] = 'BT /F2 8.5 Tf 0.05 0.29 0.43 rg 404 534 Td (Verified Clinician) Tj ET';

    $rowY = 512;
    $maxRows = min(count($records), 16);
    for ($i = 0; $i < $maxRows; $i++) {
        $rec = $records[$i];
        if ($i % 2 === 1) {
            $cmds[] = '0.96 0.98 1.00 rg 48 ' . ($rowY - 4) . ' 500 18 re f';
        }
        $vName = substr($rec['short_name'] . ' - ' . $rec['vaccine_name'], 0, 26);
        $doseStr = 'Dose ' . $rec['dose_number'];
        $dateStr = $rec['administered_date'];
        $batchStr = substr($rec['batch_number'], 0, 15);
        $docStr = substr($rec['doctor_name'], 0, 25);

        $cmds[] = 'BT /F1 8.5 Tf 0.12 0.16 0.23 rg 54 ' . $rowY . ' Td (' . pdf_escape($vName) . ') Tj ET';
        $cmds[] = 'BT /F1 8.5 Tf 0.12 0.16 0.23 rg 188 ' . $rowY . ' Td (' . pdf_escape($doseStr) . ') Tj ET';
        $cmds[] = 'BT /F1 8.5 Tf 0.12 0.16 0.23 rg 236 ' . $rowY . ' Td (' . pdf_escape($dateStr) . ') Tj ET';
        $cmds[] = 'BT /F1 8.5 Tf 0.12 0.16 0.23 rg 314 ' . $rowY . ' Td (' . pdf_escape($batchStr) . ') Tj ET';
        $cmds[] = 'BT /F1 8.5 Tf 0.12 0.16 0.23 rg 404 ' . $rowY . ' Td (' . pdf_escape($docStr) . ') Tj ET';

        $cmds[] = '0.89 0.91 0.94 RG 0.4 w 48 ' . ($rowY - 4) . ' m 548 ' . ($rowY - 4) . ' l S';
        $rowY -= 20;
    }

    if (empty($records)) {
        $cmds[] = 'BT /F1 9 Tf 0.40 0.45 0.53 rg 54 510 Td (No verified vaccination records found.) Tj ET';
    }

    // Healthcare Professional Verification Footer Box
    $cmds[] = '1 1 1 rg 48 64 500 72 re f';
    $cmds[] = '0.73 0.90 0.99 RG 1 w 48 64 500 72 re S';
    $cmds[] = 'BT /F2 9.5 Tf 0.01 0.41 0.63 rg 60 118 Td (HEALTHCARE PROFESSIONAL VERIFICATION) Tj ET';
    $cmds[] = 'BT /F1 9 Tf 0.12 0.16 0.23 rg 60 102 Td (Issued & Digitally Signed By: ' . pdf_escape($issuer['full_name'] ?? 'Verified Clinician') . '   |   License No: ' . pdf_escape($issuer['license_number'] ?? 'N/A') . ') Tj ET';
    $cmds[] = 'BT /F1 8.5 Tf 0.28 0.33 0.41 rg 60 86 Td (Verify Online: ' . pdf_escape($verifyUrl) . ') Tj ET';
    $cmds[] = 'BT /F1 7.5 Tf 0.40 0.45 0.53 rg 60 72 Td (Signature Hash: ' . pdf_escape(substr($cert['signature_hash'], 0, 48)) . '...) Tj ET';

    $stream = implode("\n", $cmds);

    // Assemble PDF 1.4 objects
    $objects = [];
    $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
    $objects[] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
    $objects[] = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$w} {$h}] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>\nendobj\n";
    $objects[] = "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";
    $objects[] = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>\nendobj\n";
    $objects[] = "6 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream\nendobj\n";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= $obj;
    }

    $xrefOffset = strlen($pdf);
    $count = count($objects) + 1;
    $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
    for ($i = 1; $i < $count; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

    return $pdf;
}

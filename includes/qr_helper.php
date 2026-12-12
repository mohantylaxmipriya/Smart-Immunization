<?php
/**
 * QR Code & Certificate Verification Helper
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../libs/phpqrcode/qrlib.php';

function compute_certificate_signature(string $certNumber, string $verificationId, int $patientId): string
{
    return hash_hmac('sha256', "{$certNumber}|{$verificationId}|{$patientId}|CARESHIELD", CERT_SECRET_KEY);
}

function build_certificate_verify_url(string $verificationId): string
{
    return url('verify_certificate.php?vid=' . urlencode($verificationId));
}

/**
 * Generate & store QR code asset (SVG + PNG if GD is enabled) and return relative path & inline SVG.
 */
function generate_certificate_qr(string $verificationId): array
{
    $verifyUrl = build_certificate_verify_url($verificationId);
    if (!is_dir(QR_UPLOAD_DIR)) {
        @mkdir(QR_UPLOAD_DIR, 0775, true);
    }

    $safeName = preg_replace('/[^A-Za-z0-9_-]/', '', $verificationId);
    $svgFile = QR_UPLOAD_DIR . DIRECTORY_SEPARATOR . $safeName . '.svg';
    $pngFile = QR_UPLOAD_DIR . DIRECTORY_SEPARATOR . $safeName . '.png';

    $svgContent = QRcode::svg($verifyUrl, $svgFile, 4, 2);
    $relPath = 'uploads/qrcodes/' . $safeName . '.svg';

    if (function_exists('imagecreate')) {
        QRcode::png($verifyUrl, $pngFile, QR_ECLEVEL_M, 5, 2);
        $relPath = 'uploads/qrcodes/' . $safeName . '.png';
    }

    return [
        'verify_url' => $verifyUrl,
        'relative_path' => $relPath,
        'svg' => $svgContent,
        'matrix' => QRcode::matrix($verifyUrl),
    ];
}

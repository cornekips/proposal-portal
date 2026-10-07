<?php
// ============================================================
// api/logo.php — Serve company logo (public, logo is branding)
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/helpers.php';

$logoFile = getSetting('company_logo', '');
if (!$logoFile) {
    http_response_code(404);
    exit;
}

$logoPath = STORAGE_PATH . '/logos/' . basename($logoFile);
if (!is_file($logoPath)) {
    http_response_code(404);
    exit;
}

$mimeMap = [
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'svg'  => 'image/svg+xml',
];
$ext  = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
$mime = $mimeMap[$ext] ?? 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($logoPath));
header('Cache-Control: public, max-age=86400');
readfile($logoPath);
exit;

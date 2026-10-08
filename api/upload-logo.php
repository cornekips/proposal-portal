<?php
// ============================================================
// api/upload-logo.php — Secure company logo upload
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

Auth::startSecureSession();
Auth::requireLogin();
header('Content-Type: application/json');

// Changing the company logo setting is restricted to admins
if (!Auth::isAdmin()) {
    Security::jsonResponse(false, 'Forbidden.', null, 403);
}

// CSRF
$token = $_POST['csrf_token'] ?? '';
if (!Security::verifyCsrfToken($token)) {
    Security::jsonResponse(false, 'Invalid CSRF token.', null, 403);
}

if (empty($_FILES['logo']) || $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
    $err = $_FILES['logo']['error'] ?? 99;
    $msgs = [
        UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit.',
        UPLOAD_ERR_FORM_SIZE  => 'File exceeds form size limit.',
        UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
        UPLOAD_ERR_NO_TMP_DIR => 'Temp directory missing.',
        UPLOAD_ERR_CANT_WRITE => 'Cannot write to disk.',
    ];
    Security::jsonResponse(false, $msgs[$err] ?? 'Upload error code ' . $err, null, 400);
}

$file    = $_FILES['logo'];
$maxSize = 3 * 1024 * 1024; // 3 MB
if ($file['size'] > $maxSize) {
    Security::jsonResponse(false, 'Logo must be under 3 MB.', null, 400);
}

// Validate MIME type from file contents (not extension)
$finfo    = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $finfo->file($file['tmp_name']);
$allowed  = [
    'image/png'  => 'png',
    'image/jpeg' => 'jpg',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
    'image/svg+xml' => 'svg',
];
if (!isset($allowed[$mimeType])) {
    Security::jsonResponse(false, 'Invalid file type. Allowed: PNG, JPG, GIF, WebP, SVG.', null, 400);
}

$ext     = $allowed[$mimeType];
$logoDir = STORAGE_PATH . '/logos';
if (!is_dir($logoDir)) {
    mkdir($logoDir, 0750, true);
}

// Remove any old logo files
foreach (glob($logoDir . '/company_logo.*') as $old) {
    @unlink($old);
}

$dest = $logoDir . '/company_logo.' . $ext;
if (!move_uploaded_file($file['tmp_name'], $dest)) {
    Security::jsonResponse(false, 'Failed to save logo file.', null, 500);
}

// Save filename to settings
setSetting('company_logo', 'company_logo.' . $ext);

Security::auditLog('LOGO_UPLOADED', 'settings', 0, 'company_logo.' . $ext);
Security::jsonResponse(true, 'Logo uploaded successfully.', [
    'filename'  => 'company_logo.' . $ext,
    'logo_url'  => APP_URL . '/api/logo.php?v=' . time(),
]);

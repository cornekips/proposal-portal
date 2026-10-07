<?php
// api/settings.php — Public settings endpoint (hourly rate etc.)
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

// hourly_rate is intentionally excluded — it is calculated server-side only
$key = Security::sanitizeString($_GET['key'] ?? '');
$allowed = ['gst_enabled', 'show_hours_on_pdf'];
if (!in_array($key, $allowed)) {
    Security::jsonResponse(false, 'Key not accessible.', null, 403);
}
$value = getSetting($key, '');
Security::jsonResponse(true, '', ['key' => $key, 'value' => $value]);

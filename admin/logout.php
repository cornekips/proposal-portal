<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';

Auth::startSecureSession();

if (isset($_GET['csrf']) && Security::verifyCsrfToken($_GET['csrf'])) {
    Auth::logout();
}
header('Location: /admin/login.php');
exit;

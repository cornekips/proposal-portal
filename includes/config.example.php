<?php
// ============================================================
// config.php — Application configuration
// Copy this file and set real values; never commit credentials
// ============================================================

// Refuse direct web requests to this file (it is only ever require'd).
// Keep this guard when you copy this file to config.php.
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

define('APP_NAME', 'Chervis Group Proposal Portal');
define('APP_URL',  'https://proposals.chervisgroup.com'); // update for your domain
define('APP_VERSION', '1.0.0');

// ─── Database ───────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'proposal_portal');
define('DB_USER', 'proposal_user');       // change in production
define('DB_PASS', 'CHANGE_ME_STRONG_PASSWORD'); // change in production
define('DB_CHARSET', 'utf8mb4');

// ─── Session / Security ─────────────────────────────────────
define('SESSION_LIFETIME', 3600);        // 1 hour
define('SESSION_NAME', 'CGPP_SESSION');
define('CSRF_TOKEN_LENGTH', 32);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_MINUTES', 15);

// ─── Storage paths ──────────────────────────────────────────
define('STORAGE_PATH',   __DIR__ . '/../storage');
define('PDF_STORAGE',    STORAGE_PATH . '/proposals');
define('LOG_PATH',       STORAGE_PATH . '/logs');

// ─── Email ──────────────────────────────────────────────────
define('MAIL_FROM',     'proposals@chervisgroup.com');
define('MAIL_FROM_NAME','Chervis Group');
define('MAIL_REPLY_TO', 'info@chervisgroup.com');

// ─── Company Branding ───────────────────────────────────────
define('COMPANY_NAME',    'Chervis Group Pty Ltd');
define('COMPANY_PHONE',   '(02) 9000 1104');
define('COMPANY_EMAIL',   'info@chervisgroup.com');
define('COMPANY_WEBSITE', 'www.chervisgroup.com');
define('COMPANY_ABN',     'XX XXX XXX XXX');   // update with real ABN
define('COMPANY_ADDRESS', 'Sydney, NSW, Australia');

// ─── Colours ────────────────────────────────────────────────
define('COLOR_PRIMARY', '#f85353');
define('COLOR_DARK',    '#1A173A');
define('COLOR_ACCENT',  '#ffa996');

// ─── Environment ────────────────────────────────────────────
define('APP_ENV', 'production'); // 'development' | 'production'
define('DEBUG_MODE', false);     // set false in production

// Suppress errors in production
if (!DEBUG_MODE) {
    error_reporting(0);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', LOG_PATH . '/php_errors.log');
}

<?php
// ============================================================
// helpers.php — Shared utility functions
// ============================================================

// Refuse direct web requests to this file (it is only ever require'd).
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

function e(mixed $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function formatCurrency(float $amount): string {
    return '$' . number_format($amount, 2);
}

function formatHours(float $hours): string {
    if ($hours < 1) return round($hours * 60) . ' min';
    if ($hours == intval($hours)) return intval($hours) . 'h';
    return number_format($hours, 1) . 'h';
}

function generateProposalNumber(): string {
    $prefix = 'CG-WEB-';
    $year   = date('Y');
    $last   = DB::fetchOne("SELECT proposal_number FROM proposals ORDER BY id DESC LIMIT 1");
    if ($last) {
        preg_match('/(\d+)$/', $last['proposal_number'], $m);
        $num = intval($m[1] ?? 0) + 1;
    } else {
        $num = 1001;
    }
    return $prefix . $year . '-' . str_pad($num, 4, '0', STR_PAD_LEFT);
}

function getSetting(string $key, string $default = ''): string {
    static $cache = [];
    if (!isset($cache[$key])) {
        $row = DB::fetchOne("SELECT setting_value FROM settings WHERE setting_key = ?", [$key]);
        $cache[$key] = $row ? $row['setting_value'] : $default;
    }
    return $cache[$key];
}

function setSetting(string $key, string $value): void {
    DB::query(
        "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()",
        [$key, $value]
    );
}

function getHourlyRate(): float {
    return (float) getSetting('hourly_rate', '150');
}

function renderAdminHeader(string $pageTitle, string $activePage = ''): void {
    require __DIR__ . '/../admin/partials/header.php';
}

function renderAdminFooter(): void {
    require __DIR__ . '/../admin/partials/footer.php';
}

function requireAdminCsrf(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!Security::verifyCsrfToken($token)) {
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'Invalid CSRF token.']));
    }
}

function isPost(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function isGet(): bool  { return $_SERVER['REQUEST_METHOD'] === 'GET'; }

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function flashMessage(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlashMessage(): ?array {
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

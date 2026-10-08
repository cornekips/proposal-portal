<?php
// ============================================================
// security.php — CSRF, input sanitization, rate limiting
// ============================================================

// Refuse direct web requests to this file (it is only ever require'd).
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

class Security {

    // ── CSRF ────────────────────────────────────────────────

    public static function generateCsrfToken(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(CSRF_TOKEN_LENGTH));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrfToken(string $token): bool {
        if (empty($_SESSION['csrf_token'])) return false;
        return hash_equals($_SESSION['csrf_token'], $token);
    }

    public static function csrfField(): string {
        return '<input type="hidden" name="csrf_token" value="'
             . htmlspecialchars(self::generateCsrfToken(), ENT_QUOTES, 'UTF-8') . '">';
    }

    // ── Input Sanitization ──────────────────────────────────

    public static function sanitizeString(mixed $input): string {
        return htmlspecialchars(trim((string)$input), ENT_QUOTES, 'UTF-8');
    }

    public static function sanitizeInt(mixed $input): int {
        return (int) filter_var($input, FILTER_SANITIZE_NUMBER_INT);
    }

    public static function sanitizeFloat(mixed $input): float {
        return (float) filter_var($input, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
    }

    public static function sanitizeEmail(mixed $input): string|false {
        return filter_var(trim((string)$input), FILTER_SANITIZE_EMAIL);
    }

    public static function validateEmail(string $email): bool {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function sanitizeAbn(mixed $input): string {
        return preg_replace('/[^0-9\s]/', '', (string)$input);
    }

    // ── Rate Limiting (DB-backed) ───────────────────────────

    public static function checkRateLimit(string $identifier, int $maxAttempts, int $windowMinutes): bool {
        $windowStart = date('Y-m-d H:i:s', strtotime("-{$windowMinutes} minutes"));
        $count = DB::fetchOne(
            "SELECT COUNT(*) as cnt FROM rate_limit_log WHERE identifier = ? AND created_at >= ?",
            [$identifier, $windowStart]
        );
        return ($count['cnt'] ?? 0) < $maxAttempts;
    }

    public static function recordAttempt(string $identifier): void {
        DB::query(
            "INSERT INTO rate_limit_log (identifier, ip_address, created_at) VALUES (?, ?, NOW())",
            [$identifier, self::getClientIp()]
        );
        // Cleanup old entries
        DB::query("DELETE FROM rate_limit_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    }

    // ── Utilities ───────────────────────────────────────────

    public static function getClientIp(): string {
        $keys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
        foreach ($keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = trim(explode(',', $_SERVER[$key])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
            }
        }
        return '0.0.0.0';
    }

    public static function hashPassword(string $password): string {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verifyPassword(string $password, string $hash): bool {
        return password_verify($password, $hash);
    }

    public static function generateToken(int $bytes = 32): string {
        return bin2hex(random_bytes($bytes));
    }

    // ── Audit Logging ───────────────────────────────────────

    public static function auditLog(string $action, string $entityType = '', int $entityId = 0, string $details = ''): void {
        $userId = $_SESSION['admin_id'] ?? null;
        DB::query(
            "INSERT INTO audit_log (user_id, action, entity_type, entity_id, details, ip_address, user_agent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $userId,
                $action,
                $entityType,
                $entityId ?: null,
                $details,
                self::getClientIp(),
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)
            ]
        );
    }

    // ── JSON Response Helper ─────────────────────────────────

    public static function jsonResponse(bool $success, string $message = '', mixed $data = null, int $code = 200): never {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode(array_filter([
            'success' => $success,
            'message' => $message,
            'data'    => $data,
        ], fn($v) => $v !== null));
        exit;
    }
}

<?php
// ============================================================
// auth.php — Session management & access control
// ============================================================

// Refuse direct web requests to this file (it is only ever require'd).
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

class Auth {

    // Well-formed bcrypt hash at cost 12 (same cost as Security::hashPassword)
    // that matches no real password; used only to equalise login timing.
    private const DUMMY_PASSWORD_HASH = '$2y$12$Xk9fQe2LmT7vBn4RzC1sUeHd0yZ3PwJ8aNq5GtVx1oIu6Ke7Mb9Sc';

    public static function startSecureSession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_name(SESSION_NAME);
            session_set_cookie_params([
                'lifetime' => SESSION_LIFETIME,
                'path'     => '/',
                'domain'   => '',
                'secure'   => true,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_start();
        }
    }

    public static function isLoggedIn(): bool {
        self::startSecureSession();
        if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_token'])) return false;

        // Session timeout check
        if (!empty($_SESSION['last_activity'])) {
            if ((time() - $_SESSION['last_activity']) > SESSION_LIFETIME) {
                self::logout();
                return false;
            }
        }
        $_SESSION['last_activity'] = time();

        // Verify session token still valid in DB
        $user = DB::fetchOne(
            "SELECT id FROM admin_users WHERE id = ? AND session_token = ? AND active = 1",
            [$_SESSION['admin_id'], $_SESSION['admin_token']]
        );
        return $user !== false;
    }

    public static function requireLogin(): void {
        if (!self::isLoggedIn()) {
            header('Location: /admin/login.php');
            exit;
        }
    }

    public static function login(string $username, string $password, string $ipAddress): array {
        $identifier = 'login_' . $ipAddress;

        if (!Security::checkRateLimit($identifier, MAX_LOGIN_ATTEMPTS, LOGIN_LOCKOUT_MINUTES)) {
            return ['success' => false, 'message' => 'Too many login attempts. Please wait ' . LOGIN_LOCKOUT_MINUTES . ' minutes.'];
        }

        Security::recordAttempt($identifier);

        $user = DB::fetchOne(
            "SELECT id, username, password_hash, full_name, role, active FROM admin_users WHERE username = ? OR email = ?",
            [$username, $username]
        );

        // Always run a bcrypt verify (against a dummy hash when the account is
        // missing) and only then check the active flag, so response time does not
        // reveal whether a username/email exists or is active.
        $passwordOk = Security::verifyPassword(
            $password,
            $user ? $user['password_hash'] : self::DUMMY_PASSWORD_HASH
        );

        if (!$user || !$passwordOk || !$user['active']) {
            Security::auditLog('LOGIN_FAILED', 'admin_users', 0, "Username: $username");
            return ['success' => false, 'message' => 'Invalid credentials.'];
        }

        // Regenerate session to prevent fixation
        session_regenerate_id(true);

        $token = Security::generateToken();
        // Only issue the session if the password hash we verified is still current;
        // a concurrent password change must not be overwritten by a login using the old password.
        $stmt = DB::query(
            "UPDATE admin_users SET session_token = ?, last_login = NOW() WHERE id = ? AND password_hash = ?",
            [$token, $user['id'], $user['password_hash']]
        );
        if ($stmt->rowCount() !== 1) {
            Security::auditLog('LOGIN_FAILED', 'admin_users', 0, "Username: $username");
            return ['success' => false, 'message' => 'Invalid credentials.'];
        }

        $_SESSION['admin_id']    = $user['id'];
        $_SESSION['admin_name']  = $user['full_name'];
        $_SESSION['admin_role']  = $user['role'];
        $_SESSION['admin_token'] = $token;
        $_SESSION['last_activity'] = time();

        Security::generateCsrfToken(); // fresh CSRF on login

        Security::auditLog('LOGIN_SUCCESS', 'admin_users', $user['id']);
        return ['success' => true, 'user' => $user];
    }

    public static function logout(): void {
        if (!empty($_SESSION['admin_id'])) {
            DB::query("UPDATE admin_users SET session_token = NULL WHERE id = ?", [$_SESSION['admin_id']]);
            Security::auditLog('LOGOUT', 'admin_users', $_SESSION['admin_id']);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function currentUser(): array {
        return [
            'id'   => $_SESSION['admin_id'] ?? 0,
            'name' => $_SESSION['admin_name'] ?? '',
            'role' => $_SESSION['admin_role'] ?? '',
        ];
    }

    public static function isAdmin(): bool {
        return ($_SESSION['admin_role'] ?? '') === 'admin';
    }
}

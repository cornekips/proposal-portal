<?php
// ============================================================
// auth.php — Session management & access control
// ============================================================

class Auth {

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

        if (!$user || !$user['active'] || !Security::verifyPassword($password, $user['password_hash'])) {
            Security::auditLog('LOGIN_FAILED', 'admin_users', 0, "Username: $username");
            return ['success' => false, 'message' => 'Invalid credentials.'];
        }

        // Regenerate session to prevent fixation
        session_regenerate_id(true);

        $token = Security::generateToken();
        DB::query(
            "UPDATE admin_users SET session_token = ?, last_login = NOW() WHERE id = ?",
            [$token, $user['id']]
        );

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

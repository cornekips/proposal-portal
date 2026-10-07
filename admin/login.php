<?php
// ============================================================
// admin/login.php
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

Auth::startSecureSession();

// Already logged in
if (Auth::isLoggedIn()) redirect('/admin/dashboard.php');

$error = '';
if (isPost()) {
    $username = Security::sanitizeString($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $token    = $_POST['csrf_token'] ?? '';

    if (!Security::verifyCsrfToken($token)) {
        $error = 'Invalid request. Please try again.';
    } elseif (empty($username) || empty($password)) {
        $error = 'Please enter your username and password.';
    } else {
        $result = Auth::login($username, $password, Security::getClientIp());
        if ($result['success']) {
            redirect('/admin/dashboard.php');
        } else {
            $error = $result['message'];
        }
    }
}
$csrf = Security::generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Login — Chervis Group Proposal Portal</title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root { --primary:#f85353; --dark:#1A173A; --accent:#ffa996; }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family:'Inter',system-ui,sans-serif; background:var(--dark); min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
    .login-wrap { width:100%; max-width:420px; }
    .login-brand { text-align:center; margin-bottom:28px; }
    .logo { width:52px;height:52px;background:var(--primary);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:800;color:white;margin:0 auto 12px; }
    .brand-name { color:white;font-size:1.3rem;font-weight:700; }
    .brand-name span { color:var(--accent); }
    .brand-sub { color:rgba(255,255,255,.4);font-size:.8rem;margin-top:4px; }
    .login-card { background:white;border-radius:16px;padding:36px;box-shadow:0 24px 80px rgba(0,0,0,.4); }
    .login-card h2 { font-size:1.2rem;color:var(--dark);margin-bottom:6px; }
    .login-card p { color:#6b7280;font-size:.85rem;margin-bottom:24px; }
    label { display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:5px; }
    input { width:100%;border:1.5px solid #e5e7eb;border-radius:8px;padding:10px 14px;font-size:.9rem;font-family:inherit;transition:border-color .2s;margin-bottom:16px; }
    input:focus { outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(248,83,83,.1); }
    .btn-login { width:100%;background:var(--primary);color:white;border:none;border-radius:8px;padding:12px;font-size:.95rem;font-weight:700;cursor:pointer;font-family:inherit;transition:background .2s; }
    .btn-login:hover { background:#e03e3e; }
    .error { background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px;color:#dc2626;font-size:.85rem;margin-bottom:16px;display:flex;gap:8px;align-items:flex-start; }
    .form-footer { text-align:center;margin-top:20px;font-size:.8rem;color:#9ca3af; }
    .form-footer a { color:var(--primary); }
    .divider { border:none;border-top:1px solid #f3f4f6;margin:20px 0; }
  </style>
</head>
<body>
<div class="login-wrap">
  <div class="login-brand">
    <div class="logo">C</div>
    <div class="brand-name"><span>Chervis</span> Group</div>
    <div class="brand-sub">Proposal Portal</div>
  </div>

  <div class="login-card">
    <h2>Welcome back</h2>
    <p>Sign in to access your proposal dashboard.</p>

    <?php if ($error): ?>
    <div class="error" role="alert">
      <span>⚠️</span>
      <span><?= e($error) ?></span>
    </div>
    <?php endif; ?>

    <form method="POST" action="/admin/login.php" autocomplete="on" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

      <label for="username">Username or Email</label>
      <input type="text" id="username" name="username"
        value="<?= e($_POST['username'] ?? '') ?>"
        autocomplete="username" required autofocus
        placeholder="admin">

      <label for="password">Password</label>
      <input type="password" id="password" name="password"
        autocomplete="current-password" required
        placeholder="••••••••••">

      <button type="submit" class="btn-login">Sign In →</button>
    </form>

    <hr class="divider">
    <div class="form-footer">
      <a href="/">← Back to Calculator</a>
    </div>
  </div>
</div>
</body>
</html>

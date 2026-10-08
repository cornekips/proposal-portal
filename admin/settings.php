<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

Auth::startSecureSession();
Auth::requireLogin();
$user  = Auth::currentUser();
$csrf  = Security::generateCsrfToken();
$pageTitle = 'Settings';

$flash = null;
if (isPost()) {
    requireAdminCsrf();
    $action = $_POST['action'] ?? '';

    // Settings writes (incl. SMTP host/credentials) are restricted to admins.
    if (in_array($action, ['save_general', 'save_policies', 'save_smtp'], true) && !Auth::isAdmin()) {
        http_response_code(403);
        $flash  = ['type' => 'error', 'message' => 'Only administrators can change settings.'];
        $action = '';
    }

    if ($action === 'save_general') {
        setSetting('hourly_rate',          Security::sanitizeFloat($_POST['hourly_rate'] ?? 150));
        setSetting('company_name',         Security::sanitizeString($_POST['company_name'] ?? ''));
        setSetting('proposal_validity_days', Security::sanitizeInt($_POST['proposal_validity_days'] ?? 30));
        setSetting('gst_enabled',          isset($_POST['gst_enabled']) ? '1' : '0');
        setSetting('show_hours_on_pdf',    isset($_POST['show_hours_on_pdf']) ? '1' : '0');
        Security::auditLog('SETTINGS_UPDATED', 'settings', 0, 'General settings');
        $flash = ['type' => 'success', 'message' => '✓ Settings saved successfully.'];
    }

    if ($action === 'save_policies') {
        setSetting('policy_terms',       $_POST['policy_terms'] ?? '');
        setSetting('policy_privacy_url', Security::sanitizeString($_POST['policy_privacy_url'] ?? ''));
        setSetting('policy_refund_url',  Security::sanitizeString($_POST['policy_refund_url'] ?? ''));
        setSetting('policy_tnc_url',     Security::sanitizeString($_POST['policy_tnc_url'] ?? ''));
        Security::auditLog('SETTINGS_UPDATED', 'settings', 0, 'Policy settings');
        $flash = ['type' => 'success', 'message' => '✓ Policy settings saved.'];
    }

    if ($action === 'change_password' && Auth::isAdmin()) {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $u = DB::fetchOne("SELECT password_hash FROM admin_users WHERE id=?", [$user['id']]);
        if (!$u || !Security::verifyPassword($current, $u['password_hash'])) {
            $flash = ['type' => 'error', 'message' => 'Current password is incorrect.'];
        } elseif (strlen($new) < 10) {
            $flash = ['type' => 'error', 'message' => 'New password must be at least 10 characters.'];
        } elseif ($new !== $confirm) {
            $flash = ['type' => 'error', 'message' => 'Passwords do not match.'];
        } else {
            // Rotate session_token with the password so every other session for this user is invalidated
            $newToken = Security::generateToken();
            DB::query("UPDATE admin_users SET password_hash=?, session_token=? WHERE id=?",
                [Security::hashPassword($new), $newToken, $user['id']]);
            session_regenerate_id(true);
            $_SESSION['admin_token'] = $newToken;
            Security::auditLog('PASSWORD_CHANGED', 'admin_users', $user['id']);
            $flash = ['type' => 'success', 'message' => '✓ Password changed successfully.'];
        }
    }

    if ($action === 'save_smtp') {
        setSetting('smtp_host',   Security::sanitizeString($_POST['smtp_host']   ?? ''));
        setSetting('smtp_port',   Security::sanitizeInt($_POST['smtp_port']       ?? 587));
        setSetting('smtp_user',   Security::sanitizeString($_POST['smtp_user']   ?? ''));
        setSetting('smtp_secure', Security::sanitizeString($_POST['smtp_secure'] ?? 'tls'));
        setSetting('smtp_auth',   isset($_POST['smtp_auth']) ? '1' : '0');
        if (!empty($_POST['smtp_pass'])) {
            setSetting('smtp_pass', $_POST['smtp_pass']);
        }
        Security::auditLog('SETTINGS_UPDATED', 'settings', 0, 'SMTP settings');
        $flash = ['type' => 'success', 'message' => '✓ Email (SMTP) settings saved.'];
    }
}

// Logo path for preview
$logoFile    = getSetting('company_logo', '');
$hasLogo     = $logoFile && file_exists(STORAGE_PATH . '/logos/' . $logoFile);
$logoPreview = $hasLogo ? (APP_URL . '/api/logo.php?v=' . time()) : '';

// Load current settings
$settings = [
    'hourly_rate'          => getSetting('hourly_rate', '150'),
    'company_name'         => getSetting('company_name', COMPANY_NAME),
    'proposal_validity'    => getSetting('proposal_validity_days', '30'),
    'gst_enabled'          => getSetting('gst_enabled', '1'),
    'show_hours'           => getSetting('show_hours_on_pdf', '1'),
    'policy_terms'         => getSetting('policy_terms', ''),
    'policy_privacy_url'   => getSetting('policy_privacy_url', 'https://www.chervisgroup.com/legal/privacy-policy/'),
    'policy_refund_url'    => getSetting('policy_refund_url', 'https://www.chervisgroup.com/legal/refund-policy/'),
    'policy_tnc_url'       => getSetting('policy_tnc_url', 'https://www.chervisgroup.com/legal/terms-and-conditions/'),
    'smtp_host'    => getSetting('smtp_host', ''),
    'smtp_port'    => getSetting('smtp_port', '587'),
    'smtp_user'    => getSetting('smtp_user', ''),
    'smtp_secure'  => getSetting('smtp_secure', 'tls'),
    'smtp_auth'    => getSetting('smtp_auth', '0'),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Settings — Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body>
<div class="admin-layout">
  <?php include __DIR__ . '/partials/sidebar.php'; ?>
  <div class="main-content">
    <?php include __DIR__ . '/partials/topbar.php'; ?>
    <div class="page-content">

      <?php if ($flash): ?>
      <div class="toast <?= e($flash['type']) ?>" style="position:static;margin-bottom:20px;max-width:100%"><?= e($flash['message']) ?></div>
      <?php endif; ?>

      <div class="page-header">
        <div><h1>Settings</h1><p>Configure your proposal portal</p></div>
      </div>

      <!-- Logo Upload -->
      <div class="card" style="margin-bottom:20px">
        <div class="card-header"><h3>🖼️ Company Logo</h3></div>
        <div class="card-body">
          <div style="display:flex;align-items:flex-start;gap:28px;flex-wrap:wrap">
            <div id="logo-preview-wrap" style="flex-shrink:0;width:180px;height:80px;border:2px dashed #e5e7eb;border-radius:8px;display:flex;align-items:center;justify-content:center;background:#f9f9fc;overflow:hidden">
              <?php if ($hasLogo): ?>
              <img id="logo-preview" src="<?= e($logoPreview) ?>" alt="Company logo" style="max-width:160px;max-height:70px;object-fit:contain">
              <?php else: ?>
              <span id="logo-placeholder" style="color:#9ca3af;font-size:.8rem;text-align:center;padding:8px">No logo uploaded</span>
              <?php endif; ?>
            </div>
            <div style="flex:1;min-width:220px">
              <p style="font-size:.83rem;color:#6b7280;margin-bottom:12px">
                Upload your company logo to appear in the PDF header (white background) and HTML emails.<br>
                <strong>PNG with transparent background recommended.</strong> Max 3 MB.
              </p>
              <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                <label class="btn btn-outline" style="cursor:pointer;margin:0">
                  📁 Choose Logo
                  <input type="file" id="logo-file" accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml" style="display:none">
                </label>
                <button class="btn btn-primary" id="logo-upload-btn" disabled onclick="uploadLogo()">⬆️ Upload</button>
                <?php if ($hasLogo): ?>
                <button class="btn btn-ghost btn-sm btn-delete" onclick="removeLogo()">🗑 Remove</button>
                <?php endif; ?>
              </div>
              <div id="logo-upload-status" style="margin-top:8px;font-size:.82rem"></div>
            </div>
          </div>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start">

        <!-- General Settings -->
        <div>
          <div class="card">
            <div class="card-header"><h3>⚙️ General Settings</h3></div>
            <div class="card-body">
              <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="save_general">
                <div class="form-section">
                  <div class="form-section-title">Pricing</div>
                  <div class="form-group" style="margin-bottom:16px">
                    <label>Hourly Rate (AUD, ex. GST) *</label>
                    <div style="position:relative">
                      <span style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#6b7280;font-weight:600">$</span>
                      <input type="number" name="hourly_rate" class="form-control" style="padding-left:28px"
                        value="<?= e($settings['hourly_rate']) ?>" step="5" min="1" required>
                    </div>
                    <div class="form-hint">This single rate applies to ALL services on the calculator.</div>
                  </div>
                  <div class="form-group" style="margin-bottom:16px">
                    <label>
                      <input type="checkbox" name="gst_enabled" value="1" style="accent-color:#f85353;margin-right:6px"
                        <?= $settings['gst_enabled'] ? 'checked' : '' ?>>
                      Add GST (10%) to proposal totals
                    </label>
                  </div>
                  <div class="form-group" style="margin-bottom:16px">
                    <label>
                      <input type="checkbox" name="show_hours_on_pdf" value="1" style="accent-color:#f85353;margin-right:6px"
                        <?= $settings['show_hours'] ? 'checked' : '' ?>>
                      Show estimated hours on PDF proposal
                    </label>
                  </div>
                </div>
                <div class="form-section">
                  <div class="form-section-title">Proposal Settings</div>
                  <div class="form-group" style="margin-bottom:16px">
                    <label>Company Name</label>
                    <input type="text" name="company_name" class="form-control" value="<?= e($settings['company_name']) ?>">
                  </div>
                  <div class="form-group" style="margin-bottom:16px">
                    <label>Proposal Valid For (days)</label>
                    <input type="number" name="proposal_validity_days" class="form-control" value="<?= e($settings['proposal_validity']) ?>" min="1" max="365">
                  </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">💾 Save General Settings</button>
              </form>
            </div>
          </div>

          <!-- SMTP Settings -->
          <div class="card" style="margin-top:20px">
            <div class="card-header"><h3>📤 Email (SMTP) Settings</h3></div>
            <div class="card-body">
              <p style="font-size:.82rem;color:#6b7280;margin-bottom:14px">
                Leave Host blank to use Plesk's built-in mail server (recommended). Fill in if you use an external SMTP provider (SendGrid, Google Workspace, etc.).
              </p>
              <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="save_smtp">
                <div class="form-group" style="margin-bottom:12px">
                  <label>SMTP Host</label>
                  <input type="text" name="smtp_host" class="form-control" value="<?= e($settings['smtp_host']) ?>" placeholder="smtp.sendgrid.net (blank = Plesk local)">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px">
                  <div class="form-group">
                    <label>Port</label>
                    <input type="number" name="smtp_port" class="form-control" value="<?= e($settings['smtp_port']) ?>">
                  </div>
                  <div class="form-group">
                    <label>Encryption</label>
                    <select name="smtp_secure" class="form-control">
                      <option value="tls" <?= $settings['smtp_secure']==='tls'?'selected':'' ?>>TLS (port 587)</option>
                      <option value="ssl" <?= $settings['smtp_secure']==='ssl'?'selected':'' ?>>SSL (port 465)</option>
                      <option value=""   <?= $settings['smtp_secure']===''  ?'selected':'' ?>>None (port 25)</option>
                    </select>
                  </div>
                </div>
                <div class="form-group" style="margin-bottom:12px">
                  <label>
                    <input type="checkbox" name="smtp_auth" value="1" style="accent-color:#f85353;margin-right:6px" <?= $settings['smtp_auth']==='1'?'checked':'' ?>>
                    SMTP Authentication required
                  </label>
                </div>
                <div class="form-group" style="margin-bottom:12px">
                  <label>SMTP Username</label>
                  <input type="text" name="smtp_user" class="form-control" value="<?= e($settings['smtp_user']) ?>" autocomplete="off">
                </div>
                <div class="form-group" style="margin-bottom:14px">
                  <label>SMTP Password <span style="font-size:.78rem;color:#9ca3af">(leave blank to keep existing)</span></label>
                  <input type="password" name="smtp_pass" class="form-control" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-block">💾 Save Email Settings</button>
              </form>
            </div>
          </div>

          <!-- Change Password -->
          <div class="card" style="margin-top:20px">
            <div class="card-header"><h3>🔒 Change Password</h3></div>
            <div class="card-body">
              <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="change_password">
                <div class="form-group" style="margin-bottom:16px">
                  <label>Current Password</label>
                  <input type="password" name="current_password" class="form-control" required autocomplete="current-password">
                </div>
                <div class="form-group" style="margin-bottom:16px">
                  <label>New Password (min. 10 chars)</label>
                  <input type="password" name="new_password" class="form-control" required minlength="10" autocomplete="new-password">
                </div>
                <div class="form-group" style="margin-bottom:16px">
                  <label>Confirm New Password</label>
                  <input type="password" name="confirm_password" class="form-control" required minlength="10" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-dark">🔑 Change Password</button>
              </form>
            </div>
          </div>
        </div>

        <!-- Policy Settings -->
        <div>
          <div class="card">
            <div class="card-header"><h3>📜 Policy Settings</h3></div>
            <div class="card-body">
              <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="save_policies">
                <p style="font-size:.82rem;color:#6b7280;margin-bottom:16px">
                  These policies will appear at the bottom of every generated PDF proposal. The full T&C text from your MSP Agreement is pre-loaded below.
                </p>
                <div class="form-group" style="margin-bottom:16px">
                  <label>Privacy Policy URL</label>
                  <input type="url" name="policy_privacy_url" class="form-control" value="<?= e($settings['policy_privacy_url']) ?>">
                </div>
                <div class="form-group" style="margin-bottom:16px">
                  <label>Terms & Conditions URL</label>
                  <input type="url" name="policy_tnc_url" class="form-control" value="<?= e($settings['policy_tnc_url']) ?>">
                </div>
                <div class="form-group" style="margin-bottom:16px">
                  <label>Refund Policy URL</label>
                  <input type="url" name="policy_refund_url" class="form-control" value="<?= e($settings['policy_refund_url']) ?>">
                </div>
                <div class="form-group" style="margin-bottom:16px">
                  <label>Terms & Conditions Text (printed in PDF) *</label>
                  <div class="form-hint" style="margin-bottom:6px">This text will be reproduced verbatim at the end of every proposal PDF.</div>
                  <textarea name="policy_terms" class="form-control" rows="20" style="font-size:.78rem;font-family:'Courier New',monospace"><?= e($settings['policy_terms']) ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-block">💾 Save Policy Settings</button>
              </form>
            </div>
          </div>
        </div>

      </div>

    </div>
  </div>
</div>
<div id="toast-container" class="toast-container"></div>
<script src="/assets/js/admin.js"></script>
<script>
const CSRF = '<?= e($csrf) ?>';

// Logo preview on file select
document.getElementById('logo-file').addEventListener('change', function() {
  const file = this.files[0];
  if (!file) return;
  const btn = document.getElementById('logo-upload-btn');
  btn.disabled = false;
  const wrap = document.getElementById('logo-preview-wrap');
  const reader = new FileReader();
  reader.onload = e => {
    wrap.innerHTML = '<img id="logo-preview" src="' + e.target.result + '" style="max-width:160px;max-height:70px;object-fit:contain">';
  };
  reader.readAsDataURL(file);
  document.getElementById('logo-upload-status').textContent = file.name + ' selected (' + (file.size/1024).toFixed(0) + ' KB)';
});

async function uploadLogo() {
  const file = document.getElementById('logo-file').files[0];
  if (!file) return;
  const btn = document.getElementById('logo-upload-btn');
  btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Uploading…';
  const fd = new FormData();
  fd.append('logo', file);
  fd.append('csrf_token', CSRF);
  try {
    const res  = await fetch('/api/upload-logo.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const data = await res.json();
    if (data.success) {
      showToast('Logo uploaded!', 'success');
      document.getElementById('logo-upload-status').innerHTML = '<span style="color:#16a34a">✓ Saved — regenerate any PDFs to see the new logo.</span>';
      // Refresh preview with cache-bust
      const img = document.getElementById('logo-preview');
      if (img) img.src = '/api/logo.php?v=' + Date.now();
    } else {
      showToast(data.message || 'Upload failed.', 'error');
    }
  } catch(e) {
    showToast('Network error: ' + e.message, 'error');
  } finally {
    btn.disabled = false;
  }
}

async function removeLogo() {
  if (!confirm('Remove company logo?')) return;
  const r = await adminApi('POST', '/api/upload-logo.php', { csrf_token: CSRF, action: 'remove' });
  location.reload();
}
</script>
</body>
</html>

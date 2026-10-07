<?php
$currentFile = basename($_SERVER['PHP_SELF']);
$csrf = Security::generateCsrfToken();
function navActive(string $file): string {
    global $currentFile;
    return $currentFile === $file ? 'active' : '';
}
?>
<nav class="sidebar" id="sidebar" role="navigation" aria-label="Admin navigation">
  <div class="sidebar-brand">
    <div class="sidebar-logo">
      <div class="sidebar-logo-icon">C</div>
      <div class="sidebar-logo-text"><span>Chervis</span> Group</div>
    </div>
    <div class="sidebar-subtitle">Proposal Portal</div>
  </div>

  <div class="sidebar-nav">
    <div class="nav-section">
      <div class="nav-section-title">Overview</div>
      <a href="/admin/dashboard.php" class="nav-item <?= navActive('dashboard.php') ?>">
        <span class="icon">🏠</span> Dashboard
      </a>
    </div>

    <div class="nav-section">
      <div class="nav-section-title">Proposals</div>
      <a href="/admin/proposals.php" class="nav-item <?= navActive('proposals.php') ?>">
        <span class="icon">📋</span> All Proposals
        <?php
        $draftCount = DB::fetchOne("SELECT COUNT(*) c FROM proposals WHERE status='draft'")['c'] ?? 0;
        if ($draftCount > 0): ?><span class="nav-badge"><?= e($draftCount) ?></span><?php endif; ?>
      </a>
      <a href="/admin/customers.php" class="nav-item <?= navActive('customers.php') ?>">
        <span class="icon">👥</span> Customers
      </a>
    </div>

    <div class="nav-section">
      <div class="nav-section-title">Services</div>
      <a href="/admin/services.php" class="nav-item <?= navActive('services.php') ?>">
        <span class="icon">🔧</span> Services & Pricing
      </a>
      <a href="/admin/categories.php" class="nav-item <?= navActive('categories.php') ?>">
        <span class="icon">📂</span> Categories
      </a>
    </div>

    <div class="nav-section">
      <div class="nav-section-title">Configuration</div>
      <a href="/admin/settings.php" class="nav-item <?= navActive('settings.php') ?>">
        <span class="icon">⚙️</span> Settings
      </a>
      <a href="/" target="_blank" class="nav-item">
        <span class="icon">🔗</span> Open Calculator
      </a>
    </div>
  </div>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-avatar"><?= strtoupper(substr($user['name'], 0, 1)) ?></div>
      <div class="sidebar-user-info">
        <div class="name"><?= e($user['name']) ?></div>
        <div class="role"><?= e(ucfirst($user['role'])) ?></div>
      </div>
    </div>
    <form method="GET" action="/admin/logout.php">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <button type="submit" class="logout-btn">
        <span>🚪</span> Sign Out
      </button>
    </form>
  </div>
</nav>

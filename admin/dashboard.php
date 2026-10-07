<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

Auth::startSecureSession();
Auth::requireLogin();

$user        = Auth::currentUser();
$csrf        = Security::generateCsrfToken();
$hourlyRate  = getHourlyRate();
$flash       = getFlashMessage();

// Stats
$stats = [
    'total'      => DB::fetchOne("SELECT COUNT(*) c FROM proposals")['c'] ?? 0,
    'draft'      => DB::fetchOne("SELECT COUNT(*) c FROM proposals WHERE status='draft'")['c'] ?? 0,
    'finalised'  => DB::fetchOne("SELECT COUNT(*) c FROM proposals WHERE status='finalised'")['c'] ?? 0,
    'sent'       => DB::fetchOne("SELECT COUNT(*) c FROM proposals WHERE status='sent'")['c'] ?? 0,
    'accepted'   => DB::fetchOne("SELECT COUNT(*) c FROM proposals WHERE status='accepted'")['c'] ?? 0,
    'revenue'    => DB::fetchOne("SELECT COALESCE(SUM(total_cost),0) s FROM proposals WHERE status IN('finalised','sent','accepted')")['s'] ?? 0,
];

// Recent proposals
$recentProposals = DB::fetchAll(
    "SELECT p.*, c.name AS client_name, c.business_name, c.email
     FROM proposals p
     JOIN customers c ON c.id = p.customer_id
     ORDER BY p.created_at DESC LIMIT 10"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Dashboard — Chervis Group Proposal Portal</title>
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
      <div class="toast <?= e($flash['type']) ?>" style="position:static;margin-bottom:20px;max-width:100%">
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <div class="page-header">
        <div>
          <h1>Dashboard</h1>
          <p>Welcome back, <?= e($user['name']) ?>. Here's your proposal overview.</p>
        </div>
        <a href="/" target="_blank" class="btn btn-outline">🔗 Open Calculator</a>
      </div>

      <!-- Stats Grid -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-icon blue">📋</div>
          <div>
            <div class="stat-val"><?= e($stats['total']) ?></div>
            <div class="stat-label">Total Proposals</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon amber">✏️</div>
          <div>
            <div class="stat-val"><?= e($stats['draft']) ?></div>
            <div class="stat-label">Drafts</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon purple">✅</div>
          <div>
            <div class="stat-val"><?= e($stats['finalised']) ?></div>
            <div class="stat-label">Finalised</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon blue">📤</div>
          <div>
            <div class="stat-val"><?= e($stats['sent']) ?></div>
            <div class="stat-label">Sent</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green">🎯</div>
          <div>
            <div class="stat-val"><?= e($stats['accepted']) ?></div>
            <div class="stat-label">Accepted</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon red">💰</div>
          <div>
            <div class="stat-val"><?= formatCurrency($stats['revenue']) ?></div>
            <div class="stat-label">Pipeline Value</div>
          </div>
        </div>
      </div>

      <!-- Recent Proposals -->
      <div class="card">
        <div class="card-header">
          <h3>Recent Proposals</h3>
          <a href="/admin/proposals.php" class="btn btn-ghost btn-sm">View All →</a>
        </div>
        <div class="table-wrapper">
          <?php if (empty($recentProposals)): ?>
          <div class="empty-state">
            <div class="es-icon">📋</div>
            <p>No proposals yet. <a href="/" target="_blank">Open the calculator</a> to create your first one.</p>
          </div>
          <?php else: ?>
          <table class="data-table">
            <thead>
              <tr>
                <th>Proposal #</th>
                <th>Client</th>
                <th>Business</th>
                <th>Total (inc. GST)</th>
                <th>Status</th>
                <th>Created</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentProposals as $p): ?>
              <tr>
                <td class="td-mono td-bold"><?= e($p['proposal_number']) ?></td>
                <td><?= e($p['client_name']) ?></td>
                <td class="td-muted"><?= e($p['business_name']) ?></td>
                <td class="td-bold"><?= formatCurrency($p['total_cost']) ?></td>
                <td><span class="status status-<?= e($p['status']) ?>"><?= e($p['status']) ?></span></td>
                <td class="td-muted"><?= date('d M Y', strtotime($p['created_at'])) ?></td>
                <td>
                  <a href="/admin/proposal-view.php?id=<?= e($p['id']) ?>" class="btn btn-ghost btn-sm btn-icon" title="View">👁</a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </div>
</div>

<div id="toast-container" class="toast-container"></div>
<script src="/assets/js/admin.js"></script>
</body>
</html>

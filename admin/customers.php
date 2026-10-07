<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

Auth::startSecureSession();
Auth::requireLogin();
$user      = Auth::currentUser();
$csrf      = Security::generateCsrfToken();
$pageTitle = 'Customers';

$search = Security::sanitizeString($_GET['search'] ?? '');
$page   = max(1, Security::sanitizeInt($_GET['page'] ?? 1));
$perPage = 20;
$offset  = ($page - 1) * $perPage;

$where  = ['1=1'];
$params = [];
if ($search) {
    $where[]  = '(name LIKE ? OR business_name LIKE ? OR email LIKE ?)';
    $like     = "%$search%";
    $params   = [$like, $like, $like];
}
$whereStr = implode(' AND ', $where);

$total     = DB::fetchOne("SELECT COUNT(*) c FROM customers WHERE $whereStr", $params)['c'];
$customers = DB::fetchAll(
    "SELECT c.*, (SELECT COUNT(*) FROM proposals WHERE customer_id=c.id) AS proposal_count
     FROM customers c WHERE $whereStr ORDER BY c.created_at DESC LIMIT ? OFFSET ?",
    array_merge($params, [$perPage, $offset])
);
$totalPages = ceil($total / $perPage);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Customers — Admin</title>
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

      <div class="page-header">
        <div>
          <h1>Customers</h1>
          <p><?= number_format($total) ?> total customers</p>
        </div>
      </div>

      <form class="filter-bar" method="GET" style="margin-bottom:20px">
        <div class="search-input">
          <span class="search-icon">🔍</span>
          <input type="text" name="search" value="<?= e($search) ?>" class="form-control" placeholder="Search by name, business or email…">
        </div>
        <button type="submit" class="btn btn-primary">Search</button>
        <?php if ($search): ?><a href="/admin/customers.php" class="btn btn-ghost">Clear</a><?php endif; ?>
      </form>

      <div class="card">
        <div class="table-wrapper">
          <?php if (empty($customers)): ?>
          <div class="empty-state">
            <div class="es-icon">👥</div>
            <p>No customers yet. They'll appear here when proposals are submitted via the calculator.</p>
          </div>
          <?php else: ?>
          <table class="data-table">
            <thead>
              <tr>
                <th>Name</th>
                <th>Business</th>
                <th>ABN</th>
                <th>Email</th>
                <th>Phone</th>
                <th>State</th>
                <th>Proposals</th>
                <th>Since</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($customers as $c): ?>
              <tr>
                <td class="td-bold"><?= e($c['name']) ?></td>
                <td><?= e($c['business_name']) ?></td>
                <td class="td-muted td-mono"><?= e($c['abn'] ?: '—') ?></td>
                <td><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></td>
                <td class="td-muted"><?= e($c['phone'] ?: '—') ?></td>
                <td><?= e($c['state'] ?: '—') ?></td>
                <td>
                  <a href="/admin/proposals.php?search=<?= urlencode($c['name']) ?>" class="btn btn-ghost btn-sm">
                    <?= e($c['proposal_count']) ?> proposal<?= $c['proposal_count'] != 1 ? 's' : '' ?>
                  </a>
                </td>
                <td class="td-muted"><?= date('d M Y', strtotime($c['created_at'])) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="card-footer" style="display:flex;align-items:center;gap:12px">
          <?php for ($i = 1; $i <= $totalPages; $i++): ?>
          <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>"
             class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?>"><?= $i ?></a>
          <?php endfor; ?>
        </div>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>
<div id="toast-container" class="toast-container"></div>
<script src="/assets/js/admin.js"></script>
</body>
</html>

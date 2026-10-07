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
$flash = getFlashMessage();
$pageTitle = 'Proposals';

// Filters
$status  = Security::sanitizeString($_GET['status'] ?? '');
$search  = Security::sanitizeString($_GET['search'] ?? '');
$page    = max(1, Security::sanitizeInt($_GET['page'] ?? 1));
$perPage = 20;
$offset  = ($page - 1) * $perPage;

$where  = ['1=1'];
$params = [];
if ($status) { $where[] = 'p.status = ?'; $params[] = $status; }
if ($search) {
    $where[] = '(p.proposal_number LIKE ? OR c.name LIKE ? OR c.business_name LIKE ?)';
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like]);
}
$whereStr = implode(' AND ', $where);

$total  = DB::fetchOne("SELECT COUNT(*) c FROM proposals p JOIN customers c ON c.id=p.customer_id WHERE $whereStr", $params)['c'];
$proposals = DB::fetchAll(
    "SELECT p.*, c.name AS client_name, c.business_name, c.email
     FROM proposals p JOIN customers c ON c.id=p.customer_id
     WHERE $whereStr ORDER BY p.created_at DESC LIMIT ? OFFSET ?",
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
  <title>Proposals — Admin</title>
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
        <div>
          <h1>Proposals</h1>
          <p><?= number_format($total) ?> total proposals</p>
        </div>
      </div>

      <!-- Filter Bar -->
      <form class="filter-bar" method="GET">
        <div class="search-input">
          <span class="search-icon">🔍</span>
          <input type="text" name="search" value="<?= e($search) ?>" class="form-control" placeholder="Search by proposal #, client name…">
        </div>
        <select name="status" class="form-control" style="width:160px">
          <option value="">All Statuses</option>
          <?php foreach (['draft','finalised','sent','accepted','rejected'] as $s): ?>
          <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($search || $status): ?>
        <a href="/admin/proposals.php" class="btn btn-ghost">Clear</a>
        <?php endif; ?>
      </form>

      <div class="card">
        <div class="table-wrapper">
          <?php if (empty($proposals)): ?>
          <div class="empty-state">
            <div class="es-icon">📋</div>
            <p>No proposals found.</p>
          </div>
          <?php else: ?>
          <table class="data-table">
            <thead>
              <tr>
                <th>Proposal #</th>
                <th>Client</th>
                <th>Business</th>
                <th>Hours</th>
                <th>Total (inc. GST)</th>
                <th>Status</th>
                <th>Created</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($proposals as $p): ?>
              <tr>
                <td class="td-mono td-bold"><?= e($p['proposal_number']) ?></td>
                <td><?= e($p['client_name']) ?></td>
                <td class="td-muted"><?= e($p['business_name']) ?></td>
                <td><?= number_format($p['total_hours'], 1) ?>h</td>
                <td class="td-bold"><?= formatCurrency($p['total_cost']) ?></td>
                <td><span class="status status-<?= e($p['status']) ?>"><?= e($p['status']) ?></span></td>
                <td class="td-muted"><?= date('d M Y', strtotime($p['created_at'])) ?></td>
                <td class="td-actions">
                  <a href="/admin/proposal-view.php?id=<?= e($p['id']) ?>" class="btn btn-ghost btn-sm btn-icon" title="View">👁</a>
                  <?php if ($p['status'] === 'draft'): ?>
                  <button onclick="finaliseProposal(<?= e($p['id']) ?>)" class="btn btn-outline btn-sm" title="Finalise">✅ Finalise</button>
                  <?php endif; ?>
                  <?php if (in_array($p['status'], ['finalised','draft'])): ?>
                  <button onclick="generatePDF(<?= e($p['id']) ?>, this)" class="btn btn-dark btn-sm" title="Generate PDF">📄 PDF</button>
                  <?php endif; ?>
                  <button onclick="deleteProposal(<?= e($p['id']) ?>, '<?= e($p['proposal_number']) ?>')" class="btn btn-ghost btn-sm btn-delete" title="Delete">🗑</button>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="card-footer" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
          <span style="color:#6b7280;font-size:.82rem">Page <?= $page ?> of <?= $totalPages ?></span>
          <?php for ($i = 1; $i <= $totalPages; $i++): ?>
          <a href="?page=<?= $i ?>&status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>"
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
<script>
const CSRF = '<?= e($csrf) ?>';

async function finaliseProposal(id) {
  if (!confirm('Finalise this proposal? Status will change to "Finalised" and it will be ready to send.')) return;
  const res = await adminApi('POST', '/api/proposals.php', { action: 'finalise', id, csrf_token: CSRF });
  if (res.success) { showToast('Proposal finalised!', 'success'); setTimeout(() => location.reload(), 1200); }
  else showToast(res.message || 'Failed', 'error');
}

async function generatePDF(id, btn) {
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner"></span>';
  try {
    const res = await adminApi('POST', '/api/generate-pdf.php', { id, csrf_token: CSRF });
    if (res.success) {
      window.open(res.data.pdf_url, '_blank');
      showToast('PDF generated!', 'success');
    } else showToast(res.message || 'Failed', 'error');
  } finally { btn.disabled = false; btn.innerHTML = '📄 PDF'; }
}

async function deleteProposal(id, num) {
  if (!confirm(`Delete proposal ${num}? This cannot be undone.`)) return;
  const res = await adminApi('POST', '/api/proposals.php', { action: 'delete', id, csrf_token: CSRF });
  if (res.success) { showToast('Deleted.', 'success'); setTimeout(() => location.reload(), 1000); }
  else showToast(res.message || 'Failed', 'error');
}
</script>
</body>
</html>

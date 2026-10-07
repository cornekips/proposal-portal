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
$pageTitle = 'Service Categories';

$allPlatforms = ['WordPress', 'WooCommerce', 'Custom Development', 'Shopify', 'Squarespace / Wix', 'Other'];

function saveCategoryPlatforms(int $catId, array $submitted, array $valid): void {
    $platforms = array_values(array_filter($submitted, fn($p) => in_array($p, $valid)));
    try {
        DB::query("DELETE FROM platform_categories WHERE category_id=?", [$catId]);
        foreach ($platforms as $plat) {
            DB::query("INSERT INTO platform_categories (platform, category_id) VALUES (?,?)", [$plat, $catId]);
        }
    } catch (Exception $e) {
        // Table not yet created — platform assignments won't save until migration is run
    }
}

// Handle POST
if (isPost()) {
    requireAdminCsrf();
    $action = $_POST['action'] ?? '';
    $name   = Security::sanitizeString($_POST['name'] ?? '');
    $desc   = Security::sanitizeString($_POST['description'] ?? '');
    $sort   = Security::sanitizeInt($_POST['sort_order'] ?? 0);
    $id     = Security::sanitizeInt($_POST['id'] ?? 0);

    if ($action === 'create' && $name) {
        DB::query("INSERT INTO service_categories (name,description,sort_order,active) VALUES (?,?,?,1)", [$name,$desc,$sort]);
        $newId = (int)DB::lastId();
        saveCategoryPlatforms($newId, $_POST['platforms'] ?? [], $allPlatforms);
        Security::auditLog('CATEGORY_CREATED', 'service_categories', $newId, $name);
        flashMessage('success', "Category '$name' created.");
        redirect('/admin/categories.php');
    } elseif ($action === 'update' && $id && $name) {
        DB::query("UPDATE service_categories SET name=?,description=?,sort_order=? WHERE id=?", [$name,$desc,$sort,$id]);
        saveCategoryPlatforms($id, $_POST['platforms'] ?? [], $allPlatforms);
        Security::auditLog('CATEGORY_UPDATED', 'service_categories', $id, $name);
        flashMessage('success', 'Category updated.');
        redirect('/admin/categories.php');
    } elseif ($action === 'delete' && $id) {
        $svcCount = DB::fetchOne("SELECT COUNT(*) c FROM services WHERE category_id=?", [$id])['c'];
        if ($svcCount > 0) {
            flashMessage('error', "Cannot delete: category has $svcCount services. Reassign them first.");
        } else {
            DB::query("DELETE FROM platform_categories WHERE category_id=?", [$id]);
            DB::query("DELETE FROM service_categories WHERE id=?", [$id]);
            flashMessage('success', 'Category deleted.');
        }
        redirect('/admin/categories.php');
    }
}

$categories = DB::fetchAll(
    "SELECT sc.*, COUNT(s.id) AS service_count FROM service_categories sc
     LEFT JOIN services s ON s.category_id=sc.id
     GROUP BY sc.id ORDER BY sc.sort_order, sc.name"
);

// Load platform assignments per category (table may not exist on older installs)
$catPlatMap = [];
try {
    $platRows = DB::fetchAll("SELECT category_id, platform FROM platform_categories ORDER BY category_id, platform");
    foreach ($platRows as $row) {
        $catPlatMap[(int)$row['category_id']][] = $row['platform'];
    }
} catch (Exception $e) {
    // Table not yet created — all categories default to "all platforms"
}

// Attach platforms to each category for the modal JS
foreach ($categories as &$cat) {
    $cat['platforms'] = $catPlatMap[(int)$cat['id']] ?? [];
}
unset($cat);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Categories — Admin</title>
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
        <div><h1>Service Categories</h1><p>Organise your services into logical groups</p></div>
        <button onclick="openAddModal()" class="btn btn-primary">+ Add Category</button>
      </div>

      <div class="card">
        <div class="table-wrapper">
          <?php if (empty($categories)): ?>
          <div class="empty-state"><div class="es-icon">📂</div><p>No categories yet.</p></div>
          <?php else: ?>
          <table class="data-table">
            <thead><tr><th>Order</th><th>Category Name</th><th>Description</th><th>Platforms</th><th>Services</th><th>Actions</th></tr></thead>
            <tbody>
              <?php foreach ($categories as $cat):
                $plats = $cat['platforms'] ?? [];
              ?>
              <tr>
                <td class="td-muted"><?= e($cat['sort_order']) ?></td>
                <td class="td-bold"><?= e($cat['name']) ?></td>
                <td class="td-muted"><?= e($cat['description']) ?></td>
                <td>
                  <?php if (empty($plats)): ?>
                    <span style="color:#6b7280;font-size:.82rem">All platforms</span>
                  <?php else: ?>
                    <div style="display:flex;flex-wrap:wrap;gap:4px">
                      <?php foreach ($plats as $p): ?>
                        <span style="background:#ede9fe;color:#5b21b6;font-size:.75rem;padding:2px 8px;border-radius:4px;white-space:nowrap"><?= e($p) ?></span>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </td>
                <td><a href="/admin/services.php" class="btn btn-ghost btn-sm"><?= e($cat['service_count']) ?> services</a></td>
                <td class="td-actions">
                  <button onclick="editCat(<?= htmlspecialchars(json_encode($cat), ENT_QUOTES) ?>)" class="btn btn-ghost btn-sm btn-icon" title="Edit">✏️</button>
                  <?php if (!$cat['service_count']): ?>
                  <form method="POST" style="display:inline" onsubmit="return confirm('Delete this category?')">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= e($cat['id']) ?>">
                    <button type="submit" class="btn btn-ghost btn-sm btn-delete btn-icon">🗑</button>
                  </form>
                  <?php endif; ?>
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

<!-- Add/Edit Modal -->
<div class="modal-overlay" id="cat-modal">
  <div class="modal" style="max-width:520px">
    <div class="modal-header">
      <h3 id="cat-modal-title">Add Category</h3>
      <button class="modal-close" onclick="closeModal('cat-modal')">✕</button>
    </div>
    <div class="modal-body">
      <form id="cat-form" method="POST">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" id="cat-action" name="action" value="create">
        <input type="hidden" id="cat-id" name="id" value="">
        <div class="form-group" style="margin-bottom:16px">
          <label>Category Name *</label>
          <input type="text" id="cat-name" name="name" class="form-control" required>
        </div>
        <div class="form-group" style="margin-bottom:16px">
          <label>Description</label>
          <input type="text" id="cat-desc" name="description" class="form-control">
        </div>
        <div class="form-group" style="margin-bottom:16px">
          <label>Sort Order (lower = first)</label>
          <input type="number" id="cat-sort" name="sort_order" class="form-control" value="0" min="0">
        </div>
        <div class="form-group" style="margin-bottom:4px">
          <label>Show on Platforms</label>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px 16px;margin-top:8px" id="platform-checks">
            <?php foreach ($allPlatforms as $plat): ?>
            <label style="display:flex;align-items:center;gap:8px;font-weight:400;cursor:pointer">
              <input type="checkbox" name="platforms[]" value="<?= e($plat) ?>" class="plat-chk">
              <?= e($plat) ?>
            </label>
            <?php endforeach; ?>
          </div>
          <p style="font-size:.78rem;color:#6b7280;margin-top:8px">Leave all unchecked to show this category on every platform.</p>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('cat-modal')">Cancel</button>
      <button class="btn btn-primary" onclick="document.getElementById('cat-form').submit()">💾 Save</button>
    </div>
  </div>
</div>

<div id="toast-container" class="toast-container"></div>
<script src="/assets/js/admin.js"></script>
<script>
function setPlatformChecks(selectedPlatforms) {
  document.querySelectorAll('.plat-chk').forEach(chk => {
    chk.checked = selectedPlatforms.includes(chk.value);
  });
}

function openAddModal() {
  document.getElementById('cat-modal-title').textContent = 'Add Category';
  document.getElementById('cat-action').value = 'create';
  document.getElementById('cat-id').value   = '';
  document.getElementById('cat-name').value = '';
  document.getElementById('cat-desc').value = '';
  document.getElementById('cat-sort').value = '0';
  setPlatformChecks([]);
  document.getElementById('cat-modal').classList.add('open');
}

function editCat(c) {
  document.getElementById('cat-modal-title').textContent = 'Edit Category';
  document.getElementById('cat-action').value = 'update';
  document.getElementById('cat-id').value   = c.id;
  document.getElementById('cat-name').value = c.name;
  document.getElementById('cat-desc').value = c.description || '';
  document.getElementById('cat-sort').value = c.sort_order;
  setPlatformChecks(c.platforms || []);
  document.getElementById('cat-modal').classList.add('open');
}

document.querySelectorAll('.modal-overlay').forEach(m=>{
  m.addEventListener('click',e=>{ if(e.target===m) m.classList.remove('open'); });
});
</script>
</body>
</html>

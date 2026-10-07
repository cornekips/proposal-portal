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
$pageTitle = 'Services & Pricing';

$categories = DB::fetchAll("SELECT * FROM service_categories WHERE active=1 ORDER BY sort_order, name");
$hourlyRate = getHourlyRate();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Services — Admin</title>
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
          <h1>Services & Pricing</h1>
          <p>Current hourly rate: <strong>$<?= number_format($hourlyRate, 2) ?>/hr</strong> · Manage services shown on the calculator</p>
        </div>
        <button onclick="openAddModal()" class="btn btn-primary">+ Add Service</button>
      </div>

      <!-- Filter & Search -->
      <div class="filter-bar" style="margin-bottom:20px">
        <select id="cat-filter" class="form-control" style="width:200px" onchange="filterByCat(this.value)">
          <option value="">All Categories</option>
          <?php foreach ($categories as $c): ?>
          <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="text" id="svc-search" class="form-control" placeholder="Search services…" style="max-width:300px" oninput="filterServices(this.value)">
      </div>

      <!-- Services by Category -->
      <?php foreach ($categories as $cat): ?>
      <?php $services = DB::fetchAll("SELECT * FROM services WHERE category_id=? ORDER BY sort_order, name", [$cat['id']]); ?>
      <div class="card cat-section" data-cat="<?= e($cat['id']) ?>" style="margin-bottom:16px">
        <div class="card-header">
          <h3><?= e($cat['name']) ?> <span style="color:#6b7280;font-weight:400;font-size:.85rem">(<?= count($services) ?> services)</span></h3>
          <button onclick="openAddModal(<?= e($cat['id']) ?>)" class="btn btn-outline btn-sm">+ Add to Category</button>
        </div>
        <div class="table-wrapper">
          <?php if (empty($services)): ?>
          <div class="empty-state" style="padding:24px"><p>No services yet. <a href="#" onclick="openAddModal(<?= e($cat['id']) ?>)">Add one.</a></p></div>
          <?php else: ?>
          <table class="data-table svc-table">
            <thead>
              <tr>
                <th>Service Name</th>
                <th>Est. Hours (min–max)</th>
                <th>Unit</th>
                <th>Price per Unit</th>
                <th>Annual Renewal</th>
                <th>Active</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($services as $svc): ?>
              <tr class="svc-row" data-name="<?= strtolower(e($svc['name'])) ?>">
                <td>
                  <div class="td-bold"><?= e($svc['name']) ?></div>
                  <div style="font-size:.75rem;color:#6b7280"><?= e(substr($svc['description'], 0, 80)) ?><?= strlen($svc['description']) > 80 ? '…' : '' ?></div>
                </td>
                <td><?= formatHours($svc['hours_min']) ?> – <?= formatHours($svc['hours_max']) ?><br><span style="font-size:.75rem;color:#6b7280">avg <?= formatHours($svc['estimated_hours']) ?></span></td>
                <td><span style="font-size:.78rem;background:#f3f4f6;padding:2px 8px;border-radius:10px"><?= e($svc['unit']) ?></span></td>
                <td class="td-bold"><?= formatCurrency($svc['estimated_hours'] * $hourlyRate) ?></td>
                <td><?= $svc['annual_renewal'] ? '<span style="color:#c2410c">🔄 Yes</span>' : '—' ?></td>
                <td>
                  <label class="toggle">
                    <input type="checkbox" <?= $svc['active'] ? 'checked' : '' ?>
                      onchange="toggleActive(<?= e($svc['id']) ?>, this.checked)">
                    <span class="toggle-track"></span>
                  </label>
                </td>
                <td class="td-actions">
                  <button onclick="openEditModal(<?= htmlspecialchars(json_encode($svc), ENT_QUOTES) ?>)" class="btn btn-ghost btn-sm btn-icon" title="Edit">✏️</button>
                  <button onclick="openSubModal(<?= e($svc['id']) ?>, '<?= e(addslashes($svc['name'])) ?>')" class="btn btn-ghost btn-sm" title="Sub-services">⊞ Sub</button>
                  <button onclick="deleteService(<?= e($svc['id']) ?>)" class="btn btn-ghost btn-sm btn-delete btn-icon" title="Delete">🗑</button>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>

    </div>
  </div>
</div>

<!-- Add/Edit Service Modal -->
<div class="modal-overlay" id="svc-modal">
  <div class="modal">
    <div class="modal-header">
      <h3 id="svc-modal-title">Add Service</h3>
      <button class="modal-close" onclick="closeModal('svc-modal')">✕</button>
    </div>
    <div class="modal-body">
      <form id="svc-form">
        <input type="hidden" id="svc-id" name="id" value="">
        <input type="hidden" id="svc-csrf" name="csrf_token" value="<?= e($csrf) ?>">
        <div class="form-grid">
          <div class="form-group full">
            <label>Service Name <span style="color:#f85353">*</span></label>
            <input type="text" id="svc-name" name="name" class="form-control" required>
          </div>
          <div class="form-group full">
            <label>Description</label>
            <textarea id="svc-desc" name="description" class="form-control" rows="2"></textarea>
          </div>
          <div class="form-group">
            <label>Category <span style="color:#f85353">*</span></label>
            <select id="svc-cat" name="category_id" class="form-control" required>
              <?php foreach ($categories as $c): ?>
              <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>Unit Type</label>
            <select id="svc-unit" name="unit" class="form-control">
              <option value="fixed">Fixed (one-time)</option>
              <option value="per_page">Per Page</option>
              <option value="per_item">Per Item</option>
              <option value="per_hour">Per Hour</option>
              <option value="per_account">Per Account</option>
            </select>
          </div>
          <div class="form-group">
            <label>Min Hours</label>
            <input type="number" id="svc-hmin" name="hours_min" class="form-control" step="0.25" min="0.25" value="1">
          </div>
          <div class="form-group">
            <label>Max Hours</label>
            <input type="number" id="svc-hmax" name="hours_max" class="form-control" step="0.25" min="0.25" value="2">
          </div>
          <div class="form-group">
            <label>Avg / Estimated Hours <span style="color:#f85353">*</span></label>
            <input type="number" id="svc-hours" name="estimated_hours" class="form-control" step="0.25" min="0.25" required value="1.5">
          </div>
          <div class="form-group">
            <label>Sort Order</label>
            <input type="number" id="svc-sort" name="sort_order" class="form-control" value="0" min="0">
          </div>
          <div class="form-group full">
            <label>Notes (internal)</label>
            <input type="text" id="svc-notes" name="notes" class="form-control" placeholder="Source / reference for time estimate">
          </div>
          <div class="form-group full" style="background:#fff7ed;border-radius:8px;padding:14px;border:1px solid #fed7aa">
            <label>
              <input type="checkbox" id="svc-renewal" name="annual_renewal" value="1" style="margin-right:6px;accent-color:#f85353">
              This service requires annual renewal
            </label>
            <div class="form-group" style="margin-top:10px" id="renewal-note-wrap">
              <label>Renewal Note (shown on PDF)</label>
              <input type="text" id="svc-renewal-note" name="renewal_note" class="form-control" placeholder="e.g. Domain renews annually — cost passed through at market rate">
            </div>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('svc-modal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveService()">💾 Save Service</button>
    </div>
  </div>
</div>

<!-- Sub-Services Modal -->
<div class="modal-overlay" id="sub-modal">
  <div class="modal" style="max-width:560px">
    <div class="modal-header">
      <h3 id="sub-modal-title">Sub-Services</h3>
      <button class="modal-close" onclick="closeModal('sub-modal')">✕</button>
    </div>
    <div class="modal-body">
      <p style="color:#6b7280;font-size:.85rem;margin-bottom:16px">Add optional add-ons that can be selected alongside this service.</p>
      <div id="sub-list"></div>
      <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;margin-top:12px;align-items:end" id="add-sub-form">
        <div class="form-group">
          <label>Add-on Name</label>
          <input type="text" id="sub-name" class="form-control" placeholder="e.g. Extra revision round">
        </div>
        <div class="form-group">
          <label>Additional Hours</label>
          <input type="number" id="sub-hours" class="form-control" step="0.25" min="0" value="0.5" placeholder="0.5">
        </div>
        <button class="btn btn-primary" onclick="addSubService()" style="margin-bottom:0">+ Add</button>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-primary" onclick="closeModal('sub-modal')">Done</button>
    </div>
  </div>
</div>

<div id="toast-container" class="toast-container"></div>
<script src="/assets/js/admin.js"></script>
<script>
const CSRF = '<?= e($csrf) ?>';
let currentSubSvcId = null;

function filterByCat(catId) {
  document.querySelectorAll('.cat-section').forEach(s => {
    s.style.display = (!catId || s.dataset.cat === catId) ? '' : 'none';
  });
}

function filterServices(q) {
  q = q.toLowerCase();
  document.querySelectorAll('.svc-row').forEach(r => {
    r.style.display = r.dataset.name.includes(q) ? '' : 'none';
  });
}

function openAddModal(catId = null) {
  document.getElementById('svc-modal-title').textContent = 'Add Service';
  document.getElementById('svc-form').reset();
  document.getElementById('svc-id').value = '';
  if (catId) document.getElementById('svc-cat').value = catId;
  document.getElementById('svc-modal').classList.add('open');
}

function openEditModal(svc) {
  document.getElementById('svc-modal-title').textContent = 'Edit Service';
  document.getElementById('svc-id').value        = svc.id;
  document.getElementById('svc-name').value      = svc.name;
  document.getElementById('svc-desc').value      = svc.description || '';
  document.getElementById('svc-cat').value       = svc.category_id;
  document.getElementById('svc-unit').value      = svc.unit;
  document.getElementById('svc-hmin').value      = svc.hours_min;
  document.getElementById('svc-hmax').value      = svc.hours_max;
  document.getElementById('svc-hours').value     = svc.estimated_hours;
  document.getElementById('svc-sort').value      = svc.sort_order;
  document.getElementById('svc-notes').value     = svc.notes || '';
  document.getElementById('svc-renewal').checked = svc.annual_renewal == 1;
  document.getElementById('svc-renewal-note').value = svc.renewal_note || '';
  document.getElementById('svc-modal').classList.add('open');
}

async function saveService() {
  const form = document.getElementById('svc-form');
  if (!form.checkValidity()) { form.reportValidity(); return; }
  const data = Object.fromEntries(new FormData(form));
  data.action = data.id ? 'update' : 'create';
  data.annual_renewal = document.getElementById('svc-renewal').checked ? 1 : 0;
  data.csrf_token = CSRF;
  const r = await adminApi('POST', '/api/services.php', data);
  if (r.success) { closeModal('svc-modal'); showToast('Service saved!','success'); setTimeout(()=>location.reload(),1000); }
  else showToast(r.message||'Failed','error');
}

async function toggleActive(id, active) {
  await adminApi('POST','/api/services.php',{action:'toggle_active',id,active:active?1:0,csrf_token:CSRF});
}

async function deleteService(id) {
  if (!confirm('Delete this service?')) return;
  const r = await adminApi('POST','/api/services.php',{action:'delete',id,csrf_token:CSRF});
  if (r.success) { showToast('Deleted','success'); setTimeout(()=>location.reload(),800); }
  else showToast(r.message||'Failed','error');
}

async function openSubModal(serviceId, name) {
  currentSubSvcId = serviceId;
  document.getElementById('sub-modal-title').textContent = 'Sub-Services: ' + name;
  await loadSubServices(serviceId);
  document.getElementById('sub-modal').classList.add('open');
}

async function loadSubServices(id) {
  const r = await adminApi('GET', `/api/services.php?action=sub_list&service_id=${id}&csrf_token=${CSRF}`);
  const list = document.getElementById('sub-list');
  if (!r.success || !r.data.length) { list.innerHTML = '<p style="color:#6b7280;font-size:.85rem">No sub-services yet.</p>'; return; }
  list.innerHTML = r.data.map(s => `
    <div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid #e5e7eb">
      <div style="flex:1"><strong style="font-size:.85rem">${esc(s.name)}</strong> <span style="color:#6b7280;font-size:.78rem">+${s.additional_hours}h</span></div>
      <button onclick="deleteSubService(${s.id})" class="btn btn-ghost btn-sm btn-delete btn-icon">🗑</button>
    </div>`).join('');
}

async function addSubService() {
  const name  = document.getElementById('sub-name').value.trim();
  const hours = parseFloat(document.getElementById('sub-hours').value) || 0;
  if (!name) { showToast('Enter a name.','warning'); return; }
  const r = await adminApi('POST','/api/services.php',{action:'add_sub',service_id:currentSubSvcId,name,additional_hours:hours,csrf_token:CSRF});
  if (r.success) { document.getElementById('sub-name').value=''; await loadSubServices(currentSubSvcId); }
  else showToast(r.message||'Failed','error');
}

async function deleteSubService(id) {
  const r = await adminApi('POST','/api/services.php',{action:'delete_sub',id,csrf_token:CSRF});
  if (r.success) await loadSubServices(currentSubSvcId);
}

function esc(s) { const d=document.createElement('div'); d.textContent=s||''; return d.innerHTML; }

document.querySelectorAll('.modal-overlay').forEach(m=>{
  m.addEventListener('click',e=>{ if(e.target===m) m.classList.remove('open'); });
});
</script>
</body>
</html>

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

$id = Security::sanitizeInt($_GET['id'] ?? 0);
if (!$id) redirect('/admin/proposals.php');

$proposal = DB::fetchOne(
    "SELECT p.*, c.name AS client_name, c.business_name, c.abn, c.email, c.phone,
            c.address, c.city, c.state, c.postcode, c.website, c.notes AS client_notes
     FROM proposals p JOIN customers c ON c.id = p.customer_id
     WHERE p.id = ?",
    [$id]
);
if (!$proposal) { flashMessage('error', 'Proposal not found.'); redirect('/admin/proposals.php'); }

$items = DB::fetchAll("SELECT * FROM proposal_items WHERE proposal_id = ? ORDER BY sort_order, id", [$id]);
$renewalItems = array_filter($items, fn($i) => $i['annual_renewal']);

$pageTitle = 'Proposal ' . $proposal['proposal_number'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($proposal['proposal_number']) ?> — Admin</title>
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

      <!-- Header -->
      <div class="proposal-header">
        <div class="proposal-meta">
          <div class="proposal-number"><?= e($proposal['proposal_number']) ?></div>
          <div class="proposal-client">
            <?= e($proposal['client_name']) ?> — <?= e($proposal['business_name']) ?>
            <?php if ($proposal['abn']): ?>(ABN: <?= e($proposal['abn']) ?>)<?php endif; ?>
          </div>
          <div style="margin-top:8px">
            <span class="status status-<?= e($proposal['status']) ?>"><?= e($proposal['status']) ?></span>
            <span style="color:#6b7280;font-size:.82rem;margin-left:12px">
              Created <?= date('d M Y, g:ia', strtotime($proposal['created_at'])) ?>
              <?php if ($proposal['platform_type']): ?> · Platform: <?= e($proposal['platform_type']) ?><?php endif; ?>
            </span>
          </div>
        </div>
        <div class="proposal-actions">
          <?php if ($proposal['status'] === 'draft'): ?>
          <button onclick="finalise(<?= $id ?>)" class="btn btn-success">✅ Finalise Proposal</button>
          <?php endif; ?>
          <?php if (in_array($proposal['status'], ['draft','finalised','sent'])): ?>
          <button onclick="generatePDF(<?= $id ?>, this)" class="btn btn-dark">📄 Generate PDF</button>
          <?php endif; ?>
          <?php if ($proposal['status'] === 'finalised'): ?>
          <button onclick="openSendModal()" class="btn btn-primary">📧 Send to Client</button>
          <?php endif; ?>
          <a href="/admin/proposals.php" class="btn btn-ghost">← Back</a>
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr 320px;gap:20px" class="proposal-grid">
        <!-- Main panel -->
        <div>
          <!-- Client Info -->
          <div class="card" style="margin-bottom:20px">
            <div class="card-header"><h3>📇 Client Information</h3></div>
            <div class="card-body">
              <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;font-size:.85rem">
                <div><strong>Name</strong><br><?= e($proposal['client_name']) ?></div>
                <div><strong>Business</strong><br><?= e($proposal['business_name']) ?></div>
                <div><strong>ABN</strong><br><?= e($proposal['abn'] ?: '—') ?></div>
                <div><strong>Email</strong><br><a href="mailto:<?= e($proposal['email']) ?>"><?= e($proposal['email']) ?></a></div>
                <div><strong>Phone</strong><br><?= e($proposal['phone'] ?: '—') ?></div>
                <div><strong>Website</strong><br><?= e($proposal['website'] ?: '—') ?></div>
                <div style="grid-column:1/-1"><strong>Address</strong><br>
                  <?= e($proposal['address'] ?: '—') ?><?php if ($proposal['city']): ?>, <?= e($proposal['city']) ?><?php endif; ?>
                  <?php if ($proposal['state']): ?> <?= e($proposal['state']) ?><?php endif; ?>
                  <?php if ($proposal['postcode']): ?> <?= e($proposal['postcode']) ?><?php endif; ?>
                </div>
              </div>
            </div>
          </div>

          <!-- Services Table -->
          <div class="items-table-wrap" style="margin-bottom:20px">
            <table class="data-table items-table">
              <thead>
                <tr>
                  <th style="width:32px">#</th>
                  <th>Service / Item</th>
                  <th>Qty</th>
                  <th>Est. Hours</th>
                  <th>Total Hours</th>
                  <th>Unit Rate</th>
                  <th>Total</th>
                  <th>Renewal</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $i => $item): ?>
                <tr>
                  <td class="td-muted"><?= $i + 1 ?></td>
                  <td>
                    <strong><?= e($item['name']) ?></strong>
                    <?php if ($item['description']): ?>
                    <div style="font-size:.75rem;color:#6b7280;margin-top:2px"><?= e($item['description']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= e($item['quantity']) ?></td>
                  <td><?= formatHours($item['estimated_hours']) ?></td>
                  <td><?= formatHours($item['total_hours']) ?></td>
                  <td><?= formatCurrency($item['unit_cost']) ?></td>
                  <td class="td-bold"><?= formatCurrency($item['total_cost']) ?></td>
                  <td>
                    <?php if ($item['annual_renewal']): ?>
                    <span class="badge" style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;font-size:.68rem;padding:2px 8px;border-radius:10px">🔄 Annual</span>
                    <?php else: ?>—<?php endif; ?>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <!-- Notes -->
          <div class="card" style="margin-bottom:20px">
            <div class="card-header">
              <h3>📝 Notes</h3>
              <button onclick="openNotesModal()" class="btn btn-ghost btn-sm">Edit Notes</button>
            </div>
            <div class="card-body">
              <div style="margin-bottom:12px">
                <strong style="font-size:.82rem;color:#6b7280">CLIENT NOTES</strong>
                <p style="margin-top:4px;font-size:.88rem"><?= e($proposal['notes'] ?: 'No notes.') ?></p>
              </div>
              <div>
                <strong style="font-size:.82rem;color:#6b7280">INTERNAL NOTES (not shown on PDF)</strong>
                <p style="margin-top:4px;font-size:.88rem;color:#6b7280"><?= e($proposal['internal_notes'] ?: 'No internal notes.') ?></p>
              </div>
            </div>
          </div>

          <!-- Renewals -->
          <?php if (!empty($renewalItems)): ?>
          <div class="card" style="background:#fff7ed;border-color:#fed7aa">
            <div class="card-header" style="border-color:#fed7aa"><h3>🔄 Annual Renewal Items</h3></div>
            <div class="card-body" style="font-size:.85rem">
              <p style="margin-bottom:12px;color:#92400e">The following items require annual renewal. These costs are in addition to the one-time setup fees above.</p>
              <?php foreach ($renewalItems as $item): ?>
              <div style="padding:8px 0;border-bottom:1px solid #fed7aa;display:flex;justify-content:space-between">
                <div>
                  <strong><?= e($item['name']) ?></strong>
                  <?php if ($item['renewal_note']): ?><div style="font-size:.75rem;color:#92400e"><?= e($item['renewal_note']) ?></div><?php endif; ?>
                </div>
                <strong><?= formatCurrency($item['total_cost']) ?>/yr</strong>
              </div>
              <?php endforeach; ?>
              <div style="display:flex;justify-content:flex-end;padding-top:12px;font-weight:700;color:#c2410c">
                Est. Annual Renewal: <?= formatCurrency($proposal['annual_renewal_total']) ?>
              </div>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <!-- Totals Sidebar -->
        <div>
          <div class="card">
            <div class="card-header"><h3>💰 Pricing Summary</h3></div>
            <div class="card-body">
              <div class="totals-panel" style="background:transparent;padding:0">
                <div class="totals-row">
                  <span>Hourly Rate</span>
                  <strong><?= formatCurrency($proposal['hourly_rate']) ?>/hr</strong>
                </div>
                <div class="totals-row">
                  <span>Total Hours</span>
                  <strong><?= number_format($proposal['total_hours'], 1) ?>h</strong>
                </div>
                <div class="totals-row">
                  <span>Subtotal (ex. GST)</span>
                  <strong><?= formatCurrency($proposal['subtotal']) ?></strong>
                </div>
                <?php if ($proposal['discount_percent'] > 0): ?>
                <div class="totals-row" style="color:#16a34a">
                  <span>Discount (<?= e($proposal['discount_percent']) ?>%)</span>
                  <strong>–<?= formatCurrency($proposal['discount_amount']) ?></strong>
                </div>
                <?php endif; ?>
                <div class="totals-row">
                  <span>GST (10%)</span>
                  <strong><?= formatCurrency($proposal['gst_amount']) ?></strong>
                </div>
                <div class="totals-row grand">
                  <span>TOTAL (inc. GST)</span>
                  <strong><?= formatCurrency($proposal['total_cost']) ?></strong>
                </div>
              </div>

              <?php if ($proposal['valid_until']): ?>
              <p style="font-size:.78rem;color:#6b7280;margin-top:12px;text-align:center">
                Valid until: <?= date('d M Y', strtotime($proposal['valid_until'])) ?>
              </p>
              <?php endif; ?>
            </div>
          </div>

          <!-- Quick Actions -->
          <div class="card" style="margin-top:16px">
            <div class="card-header"><h3>⚡ Quick Actions</h3></div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:10px">
              <?php if ($proposal['status'] === 'draft'): ?>
              <button onclick="finalise(<?= $id ?>)" class="btn btn-success btn-block">✅ Finalise</button>
              <?php endif; ?>
              <button onclick="generatePDF(<?= $id ?>, this)" class="btn btn-dark btn-block">📄 Generate PDF</button>
              <?php if (in_array($proposal['status'], ['finalised','sent'])): ?>
              <button onclick="openSendModal()" class="btn btn-primary btn-block">📧 Email to Client</button>
              <?php endif; ?>
              <select id="status-select" class="form-control" onchange="updateStatus(<?= $id ?>, this.value)">
                <?php foreach (['draft','finalised','sent','accepted','rejected'] as $s): ?>
                <option value="<?= $s ?>" <?= $proposal['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                <?php endforeach; ?>
              </select>
              <button onclick="deleteProposal(<?= $id ?>, '<?= e($proposal['proposal_number']) ?>')" class="btn btn-ghost btn-sm btn-delete btn-block">🗑 Delete Proposal</button>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- Send Email Modal -->
<div class="modal-overlay" id="send-modal">
  <div class="modal">
    <div class="modal-header">
      <h3>📧 Send Proposal to Client</h3>
      <button class="modal-close" onclick="closeModal('send-modal')">✕</button>
    </div>
    <div class="modal-body">
      <div id="send-error" style="display:none;background:#fef2f2;border:1px solid #fca5a5;color:#b91c1c;padding:10px 14px;border-radius:6px;margin-bottom:14px;font-size:.85rem"></div>
      <div class="form-group" style="margin-bottom:16px">
        <label>To</label>
        <input type="email" id="send-email" class="form-control" value="<?= e($proposal['email']) ?>">
      </div>
      <div class="form-group" style="margin-bottom:16px">
        <label>Subject</label>
        <input type="text" id="send-subject" class="form-control" value="Your Website Proposal from <?= e(COMPANY_NAME) ?> — <?= e($proposal['proposal_number']) ?>">
      </div>
      <div class="form-group">
        <label>Message</label>
        <textarea id="send-message" class="form-control" rows="6">Dear <?= e($proposal['client_name']) ?>,

Thank you for your interest in <?= e(COMPANY_NAME) ?>. Please find attached your personalised website proposal (<?= e($proposal['proposal_number']) ?>) for <?= e($proposal['business_name']) ?>.

This proposal is valid for <?= getSetting('proposal_validity_days', '30') ?> days. If you have any questions, please don't hesitate to contact us.

Kind regards,
<?= e($user['name']) . "\n" . e(COMPANY_NAME) . "\n" . e(COMPANY_PHONE) ?>
</textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('send-modal')">Cancel</button>
      <button class="btn btn-primary" id="send-btn" onclick="sendEmail(<?= $id ?>)">📧 Send Email</button>
    </div>
  </div>
</div>

<!-- Notes Modal -->
<div class="modal-overlay" id="notes-modal">
  <div class="modal">
    <div class="modal-header">
      <h3>📝 Edit Notes</h3>
      <button class="modal-close" onclick="closeModal('notes-modal')">✕</button>
    </div>
    <div class="modal-body">
      <div class="form-group" style="margin-bottom:16px">
        <label>Client Notes (shown on PDF)</label>
        <textarea id="client-notes" class="form-control" rows="4"><?= e($proposal['notes']) ?></textarea>
      </div>
      <div class="form-group">
        <label>Internal Notes (not shown on PDF)</label>
        <textarea id="internal-notes" class="form-control" rows="4"><?= e($proposal['internal_notes']) ?></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('notes-modal')">Cancel</button>
      <button class="btn btn-primary" onclick="saveNotes(<?= $id ?>)">💾 Save Notes</button>
    </div>
  </div>
</div>

<div id="toast-container" class="toast-container"></div>
<script src="/assets/js/admin.js"></script>
<script>
const CSRF = '<?= e($csrf) ?>';

async function finalise(id) {
  if (!confirm('Finalise this proposal? It will be marked as ready to send.')) return;
  const r = await adminApi('POST', '/api/proposals.php', { action:'finalise', id, csrf_token:CSRF });
  if (r.success) { showToast('Finalised!','success'); setTimeout(()=>location.reload(),1200); }
  else showToast(r.message||'Failed','error');
}

async function generatePDF(id, btn) {
  const origText = btn.innerHTML;
  btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Generating…';
  try {
    const r = await adminApi('POST','/api/generate-pdf.php',{id,csrf_token:CSRF});
    if (r.success) { window.open(r.data.pdf_url,'_blank'); showToast('PDF generated!','success'); }
    else showToast(r.message||'Failed','error');
  } finally { btn.disabled=false; btn.innerHTML=origText; }
}

function openSendModal() { document.getElementById('send-modal').classList.add('open'); }
function openNotesModal() { document.getElementById('notes-modal').classList.add('open'); }

function showSendError(msg) {
  const el = document.getElementById('send-error');
  if (!el) return;
  el.textContent = msg;
  el.style.display = 'block';
}
function clearSendError() {
  const el = document.getElementById('send-error');
  if (el) { el.textContent = ''; el.style.display = 'none'; }
}

async function sendEmail(id) {
  const email   = document.getElementById('send-email').value.trim();
  const subject = document.getElementById('send-subject').value.trim();
  const message = document.getElementById('send-message').value.trim();
  clearSendError();

  if (!email || !subject) {
    showSendError('Please fill in the email address and subject.');
    return;
  }

  const btn  = document.getElementById('send-btn');
  const orig = btn ? btn.innerHTML : '';
  if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Sending…'; }

  try {
    const r = await adminApi('POST', '/api/send-email.php', {id, email, subject, message, csrf_token: CSRF});
    if (r.success) {
      closeModal('send-modal');
      clearSendError();
      showToast('Email sent successfully!', 'success');
      setTimeout(() => location.reload(), 1500);
    } else {
      showSendError(r.message || 'Failed to send email. Please try again.');
    }
  } catch (e) {
    showSendError('Unexpected error: ' + e.message);
  } finally {
    if (btn) { btn.disabled = false; btn.innerHTML = orig; }
  }
}

async function saveNotes(id) {
  const notes  = document.getElementById('client-notes').value;
  const intern = document.getElementById('internal-notes').value;
  const r = await adminApi('POST','/api/proposals.php',{action:'update_notes',id,notes,internal_notes:intern,csrf_token:CSRF});
  if (r.success) { closeModal('notes-modal'); showToast('Notes saved!','success'); setTimeout(()=>location.reload(),1000); }
  else showToast(r.message||'Failed','error');
}

async function updateStatus(id, status) {
  const r = await adminApi('POST','/api/proposals.php',{action:'update_status',id,status,csrf_token:CSRF});
  if (r.success) showToast('Status updated to '+status,'success');
  else showToast(r.message||'Failed','error');
}

async function deleteProposal(id, num) {
  if (!confirm('Delete proposal '+num+'? This cannot be undone.')) return;
  const r = await adminApi('POST','/api/proposals.php',{action:'delete',id,csrf_token:CSRF});
  if (r.success) { showToast('Deleted.','success'); setTimeout(()=>window.location='/admin/proposals.php',1000); }
  else showToast(r.message||'Failed','error');
}

document.querySelectorAll('.modal-overlay').forEach(m => {
  m.addEventListener('click', e => { if (e.target===m) m.classList.remove('open'); });
});
</script>
</body>
</html>

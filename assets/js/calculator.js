/* ============================================================
   Proposal Calculator — Main JS
   ============================================================ */

// Private state — hourly rate is never stored client-side
const _state = {
  services:   [],
  categories: [],
  selected:   {},
  discount:   0,
  platform:   'WordPress',
};

// ── Initialise ─────────────────────────────────────────────────
async function appInit() {
  try {
    const svcRes      = await apiGet('/api/services.php?public=1');
    _state.services   = svcRes.data.services   || [];
    _state.categories = svcRes.data.categories || [];
    renderCategories();
    bindEvents();
  } catch (e) {
    showToast('Failed to load services. Please refresh.', 'error');
    console.error('Init error:', e);
  }
}

// ── Render service categories + items ──────────────────────────
// Categories with no platforms assigned show on every platform.
// Categories with platforms assigned only show on those platforms.
function renderCategories() {
  const container = document.getElementById('service-list');
  if (!container) return;
  container.innerHTML = '';

  _state.categories.forEach(cat => {
    const catPlatforms = cat.platforms || [];
    if (catPlatforms.length > 0 && !catPlatforms.includes(_state.platform)) return;

    const catServices = _state.services.filter(s => s.category_id == cat.id);
    if (!catServices.length) return;

    const catEl = document.createElement('div');
    catEl.className = 'service-category';
    catEl.dataset.catId = cat.id;

    catEl.innerHTML = `
      <div class="cat-header" onclick="toggleCategory(this)">
        <span class="cat-title">${esc(cat.name)}</span>
        <span class="cat-count">${catServices.length} services</span>
        <span class="cat-arrow">▼</span>
      </div>
      <div class="cat-body">
        ${catServices.map(svc => renderServiceItem(svc)).join('')}
      </div>`;

    container.appendChild(catEl);
  });
}

function renderServiceItem(svc) {
  const unitLabel = {
    fixed:       '',
    per_page:    '× pages',
    per_item:    '× items',
    per_hour:    '× hours',
    per_account: '× accounts',
  }[svc.unit] || '';

  const renewalBadge = svc.annual_renewal
    ? `<span class="badge-renewal">🔄 Annual renewal</span>` : '';
  const hoursBadge = `<span class="badge-hours">⏱ ${formatHours(svc.hours_min)} – ${formatHours(svc.hours_max)}</span>`;
  const isUnit = svc.unit !== 'fixed';

  return `
    <div class="service-item" id="svc-${svc.id}" data-id="${svc.id}">
      <div class="service-check">
        <input type="checkbox" id="chk-${svc.id}"
          onchange="toggleService(${svc.id})"
          aria-label="Select ${esc(svc.name)}">
      </div>
      <div class="service-info">
        <div class="service-name">${esc(svc.name)}</div>
        <div class="service-desc">${esc(svc.description)}</div>
        <div class="service-badges">${hoursBadge}${renewalBadge}</div>
      </div>
      <div class="service-qty">
        ${isUnit ? `
        <div class="qty-wrap">
          <label for="qty-${svc.id}" class="qty-label">${unitLabel}</label>
          <input type="number" id="qty-${svc.id}" class="qty-input"
            value="1" min="1" max="999"
            oninput="updateQty(${svc.id}, this.value)"
            aria-label="Quantity for ${esc(svc.name)}">
        </div>` : ''}
        <div class="service-cost" id="cost-${svc.id}">–</div>
      </div>
    </div>`;
}

// ── Toggle a service on/off ─────────────────────────────────────
function toggleService(id) {
  const chk = document.getElementById('chk-' + id);
  const svc = _state.services.find(s => s.id == id);
  const el  = document.getElementById('svc-' + id);

  if (chk.checked) {
    const qty   = getQty(id);
    const hours = parseFloat(svc.estimated_hours) * qty;
    const cost  = parseFloat(svc.unit_price) * qty;  // server-calculated price
    _state.selected[id] = { svc, qty, hours, cost };
    el.classList.add('selected');
  } else {
    delete _state.selected[id];
    el.classList.remove('selected');
  }

  const costEl = document.getElementById('cost-' + id);
  if (costEl) costEl.textContent = _state.selected[id] ? fmtCur(_state.selected[id].cost) : '–';

  recalc();
}

// ── Update quantity ─────────────────────────────────────────────
function updateQty(id, val) {
  if (!_state.selected[id]) return;
  const svc   = _state.services.find(s => s.id == id);
  const qty   = Math.max(1, parseInt(val) || 1);
  const hours = parseFloat(svc.estimated_hours) * qty;
  const cost  = parseFloat(svc.unit_price) * qty;  // server-calculated price
  _state.selected[id] = { ..._state.selected[id], qty, hours, cost };

  const costEl = document.getElementById('cost-' + id);
  if (costEl) costEl.textContent = fmtCur(cost);

  recalc();
}

// ── Set platform from platform tabs ────────────────────────────
function setPlatform(name) {
  _state.platform = name;
}

// ── Recalculate totals ──────────────────────────────────────────
function recalc() {
  const items        = Object.values(_state.selected);
  const totalHours   = items.reduce((s, i) => s + i.hours, 0);
  const subtotal     = items.reduce((s, i) => s + i.cost, 0);
  const renewalItems = items.filter(i => i.svc.annual_renewal);
  const renewalTotal = renewalItems.reduce((s, i) => s + i.cost, 0);
  const discountAmt  = subtotal * (_state.discount / 100);
  const afterDisc    = subtotal - discountAmt;
  const gst          = afterDisc * 0.1;
  const totalInc     = afterDisc + gst;

  renderSummary({ items, totalHours, subtotal, discountAmt, afterDisc, gst, totalInc, renewalItems, renewalTotal });
}

// ── Render summary panel ────────────────────────────────────────
function renderSummary({ items, totalHours, subtotal, discountAmt, afterDisc, gst, totalInc, renewalItems, renewalTotal }) {
  const emptyEl   = document.getElementById('summary-empty');
  const listEl    = document.getElementById('summary-items');
  const totalsEl  = document.getElementById('summary-totals');
  const renewalEl = document.getElementById('renewal-block');
  const saveBtn   = document.getElementById('save-proposal-btn');

  if (!items.length) {
    if (emptyEl)  emptyEl.style.display  = '';
    if (listEl)   listEl.innerHTML       = '';
    if (totalsEl) totalsEl.innerHTML     = '';
    if (renewalEl) renewalEl.style.display = 'none';
    if (saveBtn)  saveBtn.disabled       = true;
    updateStepIndicator(0);
    return;
  }

  if (emptyEl) emptyEl.style.display = 'none';
  if (saveBtn) saveBtn.disabled = false;

  // Items list
  if (listEl) {
    listEl.innerHTML = items.map(i => `
      <div class="summary-item">
        <div>
          <div class="si-name">${esc(i.svc.name)}</div>
          <div class="si-qty">
            ${i.svc.unit !== 'fixed' ? `×${i.qty} ` : ''}${formatHours(i.hours)}
            ${i.svc.annual_renewal ? '<div class="si-renewal">🔄 Annual renewal</div>' : ''}
          </div>
        </div>
        <div class="si-cost">${fmtCur(i.cost)}</div>
      </div>`).join('');
  }

  // Renewal block
  if (renewalEl) {
    if (renewalItems.length) {
      renewalEl.style.display = '';
      renewalEl.innerHTML = `
        <div class="renewal-note">
          <strong>🔄 Annual Renewals Required</strong>
          ${renewalItems.map(i => `<div>• ${esc(i.svc.name)}${i.svc.renewal_note ? ': ' + esc(i.svc.renewal_note) : ''}</div>`).join('')}
          <div style="margin-top:6px;font-weight:600;">Est. annual renewal cost: ${fmtCur(renewalTotal)} + GST</div>
        </div>`;
    } else {
      renewalEl.style.display = 'none';
    }
  }

  // Totals
  if (totalsEl) {
    totalsEl.innerHTML = `
      <div class="summary-row hours">
        <span class="label">Total Estimated Hours</span>
        <span class="val">${totalHours.toFixed(1)}h</span>
      </div>
      <div class="summary-row">
        <span class="label">Subtotal (ex. GST)</span>
        <span class="val">${fmtCur(subtotal)}</span>
      </div>
      ${_state.discount > 0 ? `
      <div class="summary-row" style="color:#16a34a">
        <span class="label">Discount (${_state.discount}%)</span>
        <span class="val">–${fmtCur(discountAmt)}</span>
      </div>` : ''}
      <div class="summary-row gst">
        <span class="label">GST (10%)</span>
        <span class="val">${fmtCur(gst)}</span>
      </div>
      <div class="summary-row total">
        <span class="label">TOTAL (inc. GST)</span>
        <span class="val">${fmtCur(totalInc)}</span>
      </div>`;
  }

  updateStepIndicator(items.length);
}

// ── Step indicator ──────────────────────────────────────────────
function updateStepIndicator(itemCount) {
  const s1 = document.getElementById('step1');
  const s2 = document.getElementById('step2');
  if (!s1 || !s2) return;
  s1.classList.add('active');
  if (itemCount > 0) {
    s1.classList.add('done');
    s2.classList.add('active', 'done');
  }
}

// ── Bind events ─────────────────────────────────────────────────
function bindEvents() {
  const discInput = document.getElementById('discount-input');
  if (discInput) {
    discInput.addEventListener('input', e => {
      _state.discount = Math.min(100, Math.max(0, parseFloat(e.target.value) || 0));
      recalc();
    });
  }

  const saveBtn = document.getElementById('save-proposal-btn');
  if (saveBtn) {
    saveBtn.addEventListener('click', openCustomerModal);
  }
}

// ── Customer modal ──────────────────────────────────────────────
function openCustomerModal() {
  if (!Object.keys(_state.selected).length) {
    showToast('Please select at least one service first.', 'warning');
    return;
  }
  const modal = document.getElementById('customer-modal');
  if (modal) modal.classList.add('open');
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
}

function toggleCategory(header) {
  header.classList.toggle('open');
  const body = header.nextElementSibling;
  if (body) body.classList.toggle('open');
}

function selectPlatform(el, name) {
  document.querySelectorAll('.platform-tab').forEach(t => {
    t.classList.remove('selected');
    t.setAttribute('aria-checked', 'false');
  });
  el.classList.add('selected');
  el.setAttribute('aria-checked', 'true');
  setPlatform(name);

  // Deselect any services that belong to categories hidden on this platform
  const visibleCatIds = new Set(
    _state.categories
      .filter(cat => {
        const plats = cat.platforms || [];
        return plats.length === 0 || plats.includes(_state.platform);
      })
      .map(cat => parseInt(cat.id))
  );
  let changed = false;
  for (const id of Object.keys(_state.selected)) {
    const svc = _state.services.find(s => s.id == id);
    if (svc && !visibleCatIds.has(parseInt(svc.category_id))) {
      delete _state.selected[id];
      changed = true;
    }
  }

  renderCategories();
  if (changed) recalc();
}

// ── Submit proposal ─────────────────────────────────────────────
async function submitProposal() {
  const form = document.getElementById('customer-form');
  if (!form || !form.checkValidity()) {
    if (form) form.reportValidity();
    return;
  }

  const formData = new FormData(form);
  const customer = {};
  for (const [k, v] of formData) customer[k] = v;

  // Only send service IDs + quantities — server recalculates all prices
  const items = Object.values(_state.selected).map(i => ({
    service_id: i.svc.id,
    quantity:   i.qty,
  }));

  const csrfMeta = document.querySelector('meta[name="csrf-token"]');

  const payload = {
    customer,
    items,
    platform_type:    _state.platform,
    discount_percent: _state.discount,
    csrf_token:       csrfMeta ? csrfMeta.content : '',
  };

  const btn = document.getElementById('submit-proposal-btn');
  if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Saving…'; }

  try {
    const res = await apiPost('/api/proposals.php', payload);
    if (res.success) {
      closeModal('customer-modal');
      showSuccessScreen(res.data.proposal_number);
      showToast('Proposal saved as draft!', 'success');
    } else {
      showToast(res.message || 'Failed to save.', 'error');
    }
  } catch (e) {
    showToast('Network error. Please try again.', 'error');
    console.error('Submit error:', e);
  } finally {
    if (btn) { btn.disabled = false; btn.textContent = 'Save Draft Proposal'; }
  }
}

function showSuccessScreen(proposalNum) {
  const main = document.getElementById('main-calc');
  if (main) {
    main.innerHTML = `
      <div class="success-screen card" style="margin:40px auto;max-width:500px;text-align:center;padding:48px 32px">
        <div class="success-icon" style="font-size:3.5rem;margin-bottom:16px">✅</div>
        <h2 style="color:#1A173A;margin-bottom:12px">Proposal Saved!</h2>
        <p>Draft proposal <strong>${esc(proposalNum)}</strong> has been created and is ready for review in your admin portal.</p>
        <br>
        <p style="font-size:.9rem;color:#6b7280">Your admin team will review, finalise and send the proposal to the client.</p>
        <br>
        <button class="btn btn-primary" onclick="location.reload()">Create Another Proposal</button>
      </div>`;
  }
}

// ── Utilities ───────────────────────────────────────────────────
function getQty(id) {
  const el = document.getElementById('qty-' + id);
  return el ? Math.max(1, parseInt(el.value) || 1) : 1;
}

function fmtCur(v) {
  return '$' + parseFloat(v || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

function formatHours(h) {
  h = parseFloat(h);
  if (!h) return '0h';
  if (h < 1) return Math.round(h * 60) + 'min';
  if (h === Math.floor(h)) return h + 'h';
  return h.toFixed(1) + 'h';
}

function esc(str) {
  const d = document.createElement('div');
  d.textContent = str || '';
  return d.innerHTML;
}

async function apiGet(url) {
  const res = await fetch(url, {
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  });
  const data = await res.json();
  if (!res.ok) throw new Error(data.message || `HTTP ${res.status}`);
  return data;
}

async function apiPost(url, body) {
  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(body),
  });
  const data = await res.json();
  if (!res.ok) throw new Error(data.message || `HTTP ${res.status}`);
  return data;
}

function showToast(msg, type = 'info') {
  const tc = document.getElementById('toast-container');
  if (!tc) return;
  const t = document.createElement('div');
  t.className = `toast ${type}`;
  t.innerHTML = `<span>${msg}</span><span onclick="this.parentElement.remove()" style="cursor:pointer;margin-left:auto;opacity:.6">✕</span>`;
  tc.appendChild(t);
  setTimeout(() => t.remove(), 5000);
}

// ── Boot ────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', appInit);

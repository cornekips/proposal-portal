/* ============================================================
   Admin Panel — Shared JS
   ============================================================ */

// ── API Helper ──────────────────────────────────────────────
async function adminApi(method, url, body = null) {
  try {
    const opts = {
      method,
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    };
    if (body) opts.body = JSON.stringify(body);
    const res  = await fetch(url, opts);
    const text = await res.text();
    try {
      return JSON.parse(text);
    } catch {
      console.error('Non-JSON server response from', url, ':', text);
      return { success: false, message: 'Server error — check console for details.' };
    }
  } catch (e) {
    console.error('Network error calling', url, ':', e);
    return { success: false, message: 'Network error: ' + e.message };
  }
}

// ── Modal ─────────────────────────────────────────────────
function closeModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
}

// ── Toast ─────────────────────────────────────────────────
function showToast(msg, type = 'info', duration = 4000) {
  const tc = document.getElementById('toast-container');
  if (!tc) return;
  const t = document.createElement('div');
  t.className = `toast ${type}`;
  t.innerHTML = `
    <span>${msg}</span>
    <span class="toast-close" onclick="this.parentElement.remove()" title="Dismiss">✕</span>`;
  tc.appendChild(t);
  setTimeout(() => t.remove(), duration);
}

// ── Keyboard: Escape closes modals ─────────────────────────
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-overlay.open').forEach(m => m.classList.remove('open'));
  }
});

// ── Auto-close flash messages ───────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const flash = document.querySelector('.toast:not(.toast-container *)');
  if (flash) setTimeout(() => flash.remove(), 5000);
});

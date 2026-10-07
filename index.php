<?php
// ============================================================
// index.php — Public Calculator / Home Page
// ============================================================
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

Auth::startSecureSession();
$csrfToken   = Security::generateCsrfToken();
$companyName = getSetting('company_name', COMPANY_NAME);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e($csrfToken) ?>">
  <title>Website Proposal Calculator — <?= e($companyName) ?></title>
  <meta name="description" content="Get an instant website development quote from <?= e($companyName) ?>. Select your services and receive a professional proposal.">
  <meta name="robots" content="noindex, nofollow">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/main.css">
</head>
<body>

<!-- ── Navigation ─────────────────────────────── -->
<nav class="site-nav" role="navigation" aria-label="Main navigation">
  <a class="nav-brand" href="/">
    <div class="nav-brand-logo">C</div>
    <div class="nav-brand-name"><span>Chervis</span> Group</div>
  </a>
  <div class="nav-links">
    <a href="https://www.chervisgroup.com" target="_blank" rel="noopener">Our Website</a>
    <a href="mailto:<?= e(COMPANY_EMAIL) ?>">Contact Us</a>
    <a href="/admin/login.php" class="btn-nav">Admin Portal</a>
  </div>
</nav>

<!-- ── Hero ──────────────────────────────────── -->
<section class="hero" aria-labelledby="hero-heading">
  <div class="hero-content">
    <h1 id="hero-heading">Website <span>Cost Estimator</span></h1>
    <p>Select the services you need and we'll build you a detailed, itemised proposal — complete with time estimates and transparent pricing.</p>
    <div class="hero-badges">
      <span class="badge">⏱ Transparent Time Estimates</span>
      <span class="badge">💰 Hourly Rate Pricing</span>
      <span class="badge">📄 PDF Proposal</span>
      <span class="badge">🔒 No Obligation</span>
    </div>
  </div>
</section>

<!-- ── Progress Steps ─────────────────────────── -->
<div class="steps-bar" role="navigation" aria-label="Progress steps">
  <div class="steps-inner">
    <div class="step-item active" id="step1">
      <div class="step-num">1</div>
      <span>Select Services</span>
    </div>
    <span class="step-arrow">›</span>
    <div class="step-item" id="step2">
      <div class="step-num">2</div>
      <span>Your Details</span>
    </div>
    <span class="step-arrow">›</span>
    <div class="step-item" id="step3">
      <div class="step-num">3</div>
      <span>Receive Proposal</span>
    </div>
  </div>
</div>

<!-- ── Main Layout ────────────────────────────── -->
<main id="main-calc" role="main">
  <div class="calc-layout">

    <!-- Left: Service Selector -->
    <div class="calc-left">

      <!-- Platform Selector -->
      <div class="card" style="margin-bottom:20px">
        <div class="card-header">
          <div class="card-icon">🖥️</div>
          <div>
            <h3>Choose Your Platform</h3>
            <p>Helps us estimate build time accurately</p>
          </div>
        </div>
        <div class="platform-tabs" id="platform-tabs" role="radiogroup" aria-label="Platform selection">
          <div class="platform-tab selected" role="radio" aria-checked="true" tabindex="0"
               onclick="selectPlatform(this, 'WordPress')" onkeydown="if(event.key==='Enter')selectPlatform(this,'WordPress')">
            <div class="pt-icon">⚙️</div>
            <div class="pt-name">WordPress</div>
            <div class="pt-note">CMS / Blog</div>
          </div>
          <div class="platform-tab" role="radio" aria-checked="false" tabindex="0"
               onclick="selectPlatform(this, 'WooCommerce')" onkeydown="if(event.key==='Enter')selectPlatform(this,'WooCommerce')">
            <div class="pt-icon">🛒</div>
            <div class="pt-name">WooCommerce</div>
            <div class="pt-note">E-Commerce</div>
          </div>
          <div class="platform-tab" role="radio" aria-checked="false" tabindex="0"
               onclick="selectPlatform(this, 'Custom Development')" onkeydown="if(event.key==='Enter')selectPlatform(this,'Custom Development')">
            <div class="pt-icon">💻</div>
            <div class="pt-name">Custom Dev</div>
            <div class="pt-note">Bespoke build</div>
          </div>
          <div class="platform-tab" role="radio" aria-checked="false" tabindex="0"
               onclick="selectPlatform(this, 'Shopify')" onkeydown="if(event.key==='Enter')selectPlatform(this,'Shopify')">
            <div class="pt-icon">🏪</div>
            <div class="pt-name">Shopify</div>
            <div class="pt-note">SaaS Store</div>
          </div>
          <div class="platform-tab" role="radio" aria-checked="false" tabindex="0"
               onclick="selectPlatform(this, 'Squarespace / Wix')" onkeydown="if(event.key==='Enter')selectPlatform(this,'Squarespace / Wix')">
            <div class="pt-icon">🧱</div>
            <div class="pt-name">Page Builder</div>
            <div class="pt-note">Squarespace / Wix</div>
          </div>
          <div class="platform-tab" role="radio" aria-checked="false" tabindex="0"
               onclick="selectPlatform(this, 'Other')" onkeydown="if(event.key==='Enter')selectPlatform(this,'Other')">
            <div class="pt-icon">❓</div>
            <div class="pt-name">Other / TBD</div>
            <div class="pt-note">Not sure yet</div>
          </div>
        </div>
      </div>

      <!-- Services -->
      <div class="card">
        <div class="card-header">
          <div class="card-icon">🔧</div>
          <div>
            <h3>Select Services</h3>
            <p>Expand categories and choose what you need. Quantities can be adjusted.</p>
          </div>
        </div>
        <div id="service-list" role="list" aria-label="Available services">
          <div style="text-align:center;padding:40px;color:#6b7280">
            <div style="font-size:2rem;margin-bottom:12px">⏳</div>
            Loading services…
          </div>
        </div>
      </div>

    </div>

    <!-- Right: Summary Panel -->
    <div class="calc-right">
      <div class="summary-panel">
        <div class="card">
          <div class="summary-title">
            📋 Your Proposal Summary
          </div>

          <div id="summary-empty" class="summary-empty">
            <div style="font-size:2rem;margin-bottom:8px">☝️</div>
            Select services to see your estimate
          </div>

          <div id="summary-items" class="summary-items"></div>

          <div id="renewal-block"></div>

          <div class="discount-row">
            <label for="discount-input">Discount %</label>
            <input type="number" id="discount-input" class="discount-input"
              value="0" min="0" max="100" step="1"
              aria-label="Discount percentage">
          </div>

          <div class="summary-divider"></div>

          <div id="summary-totals"></div>

          <div class="summary-divider"></div>

          <div style="font-size:.75rem;color:#6b7280;margin-bottom:16px">
            All prices ex. GST · Time estimates based on industry averages
          </div>

          <button id="save-proposal-btn" class="btn btn-primary btn-block" disabled onclick="openCustomerModal()">
            📄 Generate Draft Proposal
          </button>
          <p style="font-size:.72rem;color:#9ca3af;text-align:center;margin-top:8px">
            No payment required — creates a draft for admin review
          </p>
        </div>
      </div>
    </div>

  </div>
</main>

<!-- ── Customer Details Modal ─────────────────── -->
<div class="modal-overlay" id="customer-modal" role="dialog" aria-modal="true" aria-labelledby="modal-title">
  <div class="modal">
    <div class="modal-header">
      <h3 id="modal-title">👤 Your Details</h3>
      <button class="modal-close" onclick="closeModal('customer-modal')" aria-label="Close">✕</button>
    </div>
    <div class="modal-body">
      <p style="color:#6b7280;margin-bottom:20px;font-size:.88rem">
        Please fill in your details so we can address the proposal correctly.
        All fields marked <span style="color:#f85353">*</span> are required.
      </p>
      <form id="customer-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <div class="form-grid">
          <div class="form-group">
            <label for="c-name">Full Name <span class="req">*</span></label>
            <input type="text" id="c-name" name="name" class="form-control" required
              placeholder="Jane Smith" autocomplete="name">
          </div>
          <div class="form-group">
            <label for="c-business">Business Name <span class="req">*</span></label>
            <input type="text" id="c-business" name="business_name" class="form-control" required
              placeholder="Acme Pty Ltd" autocomplete="organization">
          </div>
          <div class="form-group">
            <label for="c-abn">ABN</label>
            <input type="text" id="c-abn" name="abn" class="form-control"
              placeholder="XX XXX XXX XXX" maxlength="14">
          </div>
          <div class="form-group">
            <label for="c-phone">Phone Number</label>
            <input type="tel" id="c-phone" name="phone" class="form-control"
              placeholder="0400 000 000" autocomplete="tel">
          </div>
          <div class="form-group full">
            <label for="c-email">Email Address <span class="req">*</span></label>
            <input type="email" id="c-email" name="email" class="form-control" required
              placeholder="jane@example.com.au" autocomplete="email">
          </div>
          <div class="form-group full">
            <label for="c-address">Business Address</label>
            <input type="text" id="c-address" name="address" class="form-control"
              placeholder="123 Main Street" autocomplete="street-address">
          </div>
          <div class="form-group">
            <label for="c-city">City / Suburb</label>
            <input type="text" id="c-city" name="city" class="form-control"
              placeholder="Sydney" autocomplete="address-level2">
          </div>
          <div class="form-group">
            <label for="c-state">State</label>
            <select id="c-state" name="state" class="form-control" autocomplete="address-level1">
              <option value="">— Select —</option>
              <option value="NSW">NSW</option>
              <option value="VIC">VIC</option>
              <option value="QLD">QLD</option>
              <option value="WA">WA</option>
              <option value="SA">SA</option>
              <option value="TAS">TAS</option>
              <option value="ACT">ACT</option>
              <option value="NT">NT</option>
            </select>
          </div>
          <div class="form-group">
            <label for="c-postcode">Postcode</label>
            <input type="text" id="c-postcode" name="postcode" class="form-control"
              placeholder="2000" maxlength="4">
          </div>
          <div class="form-group">
            <label for="c-website">Existing Website URL</label>
            <input type="url" id="c-website" name="website" class="form-control"
              placeholder="https://example.com.au">
          </div>
          <div class="form-group full">
            <label for="c-notes">Additional Notes / Requirements</label>
            <textarea id="c-notes" name="notes" class="form-control" rows="3"
              placeholder="Anything else you'd like us to know about your project…"></textarea>
          </div>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('customer-modal')">Cancel</button>
      <button id="submit-proposal-btn" class="btn btn-primary" onclick="submitProposal()">
        💾 Save Draft Proposal
      </button>
    </div>
  </div>
</div>

<!-- ── Toast Container ───────────────────────── -->
<div id="toast-container" class="toast-container" aria-live="polite" aria-atomic="true"></div>

<!-- ── Footer ────────────────────────────────── -->
<footer class="site-footer" role="contentinfo">
  <p>© <?= date('Y') ?> <?= e($companyName) ?> · ABN <?= e(COMPANY_ABN) ?> ·
    <a href="https://www.chervisgroup.com/legal/privacy-policy/" target="_blank" rel="noopener">Privacy Policy</a> ·
    <a href="https://www.chervisgroup.com/legal/terms-and-conditions/" target="_blank" rel="noopener">Terms & Conditions</a> ·
    <a href="https://www.chervisgroup.com/legal/refund-policy/" target="_blank" rel="noopener">Refund Policy</a>
  </p>
  <p style="margin-top:6px"><?= e(COMPANY_PHONE) ?> · <?= e(COMPANY_EMAIL) ?></p>
</footer>

<script src="/assets/js/calculator.js"></script>
<script>
document.getElementById('customer-modal').addEventListener('click', function(e) {
  if (e.target === this) closeModal('customer-modal');
});
</script>
</body>
</html>

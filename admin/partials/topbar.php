<?php $rate = getHourlyRate(); ?>
<header class="topbar" role="banner">
  <button class="btn btn-ghost btn-icon" id="sidebar-toggle" aria-label="Toggle sidebar" style="display:none" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
  <div class="topbar-title" id="page-title"><?= e($pageTitle ?? 'Admin') ?></div>
  <div class="topbar-actions">
    <div class="topbar-rate" title="Current hourly rate">⏱ $<?= number_format($rate, 2) ?>/hr</div>
    <a href="/admin/settings.php" class="btn btn-ghost btn-sm" title="Settings">⚙️</a>
  </div>
</header>
<script>
// Show hamburger on mobile
if (window.innerWidth <= 768) {
  document.getElementById('sidebar-toggle').style.display = 'flex';
}
window.addEventListener('resize', () => {
  const btn = document.getElementById('sidebar-toggle');
  if (btn) btn.style.display = window.innerWidth <= 768 ? 'flex' : 'none';
});
</script>

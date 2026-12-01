<?php
/**
 * PawNest & CozyPaws - Shared Admin Header Navigation
 */
$adminTitle    = $adminTitle ?? 'PawNest Admin';
$adminSubtitle = $adminSubtitle ?? ('Xin chào, ' . ($_SESSION['username'] ?? 'Admin') . ' (' . ($_SESSION['role'] ?? '') . ')');
$adminActive   = $adminActive ?? '';
$role          = $_SESSION['role'] ?? 'receptionist';

// Tính badge cảnh báo tồn kho thấp & số thông báo quản trị chưa đọc nếu chưa truyền vào
if (!isset($criticalLowCount)) {
    try {
        $pdoTmp = Database::getConnection();
        $criticalLowCount = (int)$pdoTmp->query("SELECT COUNT(*) FROM products WHERE status = 'active' AND is_critical = 1 AND stock_quantity <= min_stock")->fetchColumn();
    } catch (Throwable $e) {
        $criticalLowCount = 0;
    }
}
if (!isset($adminUnreadNotifCount)) {
    try {
        require_once __DIR__ . '/../repository/NotificationRepository.php';
        $adminUnreadNotifCount = (new NotificationRepository())->countUnreadForAdmin();
    } catch (Throwable $e) {
        $adminUnreadNotifCount = 0;
    }
}

$navLinkClass = fn(string $key, string $extra = '') =>
    $adminActive === $key
        ? 'text-[#1a3d1a] font-bold border-b-2 border-[#1a3d1a] pb-0.5 ' . $extra
        : 'text-gray-600 hover:text-[#1a3d1a] transition-colors ' . $extra;
?>
<header class="bg-white border-b border-gray-200 px-6 py-4 flex flex-wrap items-center justify-between gap-4 sticky top-0 z-30 shadow-2xs">
  <div class="flex items-center gap-3">
    <span class="text-2xl"><?= $adminIcon ?? '🐾' ?></span>
    <div>
      <h1 class="text-lg font-bold text-[#1a3d1a] leading-tight"><?= htmlspecialchars($adminTitle) ?></h1>
      <p class="text-xs text-gray-500"><?= htmlspecialchars($adminSubtitle) ?> • Vai trò: <strong class="uppercase text-[#1a3d1a]"><?= htmlspecialchars($role) ?></strong></p>
    </div>
  </div>
  <nav class="flex flex-wrap items-center gap-4 text-xs font-semibold">
    <a href="/admin/dashboard.php" class="<?= $navLinkClass('dashboard') ?>">📊 Dashboard</a>
    <a href="/admin/appointments.php" class="<?= $navLinkClass('appointments') ?>">📅 Lịch hẹn</a>
    <a href="/admin/notifications.php" class="<?= $navLinkClass('notifications') ?> relative inline-flex items-center gap-1">
      <span>🔔 Thông báo</span>
      <?php if ($adminUnreadNotifCount > 0): ?>
        <span id="admin-hdr-notif-badge" class="px-1.5 py-0.2 rounded-full bg-red-600 text-white text-[10px] font-extrabold leading-tight">
          <?= $adminUnreadNotifCount > 99 ? '99+' : $adminUnreadNotifCount ?>
        </span>
      <?php endif; ?>
    </a>
    <a href="/admin/inventory.php" class="<?= $navLinkClass('inventory', 'text-amber-700 font-bold') ?>">
      📦 Kho & Thuốc<?= $criticalLowCount > 0 ? " ({$criticalLowCount} 🚨)" : '' ?>
    </a>
    <?php if ($role === 'admin'): ?>
      <a href="/admin/services.php" class="<?= $navLinkClass('services') ?>">🛁 Dịch vụ & Ảnh</a>
      <a href="/admin/users.php" class="<?= $navLinkClass('users') ?>">👥 Quản lý User</a>
      <a href="/admin/discounts.php" class="<?= $navLinkClass('discounts') ?>">🎟️ Mã giảm giá</a>
    <?php endif; ?>
    <a href="/admin/gallery.php" class="<?= $navLinkClass('gallery') ?>">📸 Thư viện</a>
    <a href="/admin/reviews.php" class="<?= $navLinkClass('reviews') ?>">⭐ Đánh giá</a>
    <div class="relative inline-block" id="admin-bell-wrap">
      <button type="button" onclick="toggleAdminBell(event)" class="relative px-2.5 py-1.5 rounded-full bg-gray-100 hover:bg-emerald-50 text-[#1a3d1a] font-bold text-xs cursor-pointer flex items-center gap-1" title="Thông báo nhanh Quản trị">
        <span>🔔</span>
        <span id="admin-bell-badge" class="<?= $adminUnreadNotifCount > 0 ? 'inline-flex' : 'hidden' ?> min-w-[16px] h-4 px-1 rounded-full bg-red-600 text-white text-[9px] font-extrabold items-center justify-center">
          <?= $adminUnreadNotifCount > 9 ? '9+' : $adminUnreadNotifCount ?>
        </span>
      </button>
      <div id="admin-bell-dropdown" class="hidden fixed sm:absolute right-4 sm:right-0 top-16 sm:top-10 w-[calc(100vw-32px)] sm:w-96 bg-white rounded-2xl shadow-2xl border border-gray-200 z-50 overflow-hidden text-left">
        <div class="px-4 py-3 bg-[#EFFDF0] border-b border-emerald-100 flex items-center justify-between">
          <span class="font-bold text-xs text-[#1a3d1a]">🔔 Hoạt động mới Quản trị</span>
          <button type="button" onclick="markAllAdminBellRead(event)" class="text-[11px] font-bold text-[#E86A10] hover:underline cursor-pointer">Đọc tất cả</button>
        </div>
        <div id="admin-bell-list" class="max-h-80 overflow-y-auto divide-y divide-gray-100 text-xs">
          <div class="p-4 text-center text-gray-400">Đang tải...</div>
        </div>
        <div class="px-4 py-2.5 bg-gray-50 border-t border-gray-100 text-center">
          <a href="/admin/notifications.php" class="text-[11px] font-bold text-[#1a3d1a] hover:text-[#E86A10]">Mở Quản lý Thông báo đầy đủ →</a>
        </div>
      </div>
    </div>
    <span class="text-gray-300">|</span>
    <a href="/index.php" target="_blank" class="text-emerald-700 hover:underline">🌐 Website</a>
    <a href="/admin/login.php?action=logout" class="text-red-600 hover:underline">Đăng xuất</a>
  </nav>
</header>
<script>
  function escAdminHtml(s) {
    return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  async function loadAdminBellFeed() {
    const list = document.getElementById('admin-bell-list');
    const badge = document.getElementById('admin-bell-badge');
    const hdrBadge = document.getElementById('admin-hdr-notif-badge');
    try {
      const r = await fetch('/api/notifications.php?scope=admin&limit=10', { cache: 'no-store' });
      if (!r.ok) return;
      const d = await r.json();
      if (!d.success) return;
      const cnt = Number(d.unread_count || 0);
      [badge, hdrBadge].forEach(el => {
        if (!el) return;
        if (cnt > 0) {
          el.textContent = cnt > 99 ? '99+' : String(cnt);
          el.classList.remove('hidden');
          if (el === badge) el.classList.add('inline-flex');
        } else {
          el.classList.add('hidden');
        }
      });
      if (!list) return;
      const items = d.notifications || [];
      if (!items.length) {
        list.innerHTML = '<div class="p-5 text-center text-gray-400">Chưa có thông báo quản trị nào.</div>';
        return;
      }
      list.innerHTML = items.map(n => `
        <button type="button" onclick="openAdminBellItem(${n.id}, '${escAdminHtml(n.target_url || '/admin/notifications.php')}')"
          class="w-full text-left px-4 py-3 flex items-start gap-2.5 cursor-pointer ${Number(n.is_read) === 0 ? 'bg-emerald-50/70 hover:bg-emerald-100/60' : 'hover:bg-gray-50'}">
          <span class="text-base shrink-0">${escAdminHtml(n.icon || '🔔')}</span>
          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-2">
              <span class="font-bold text-[#1a3d1a] truncate">${escAdminHtml(n.title)}</span>
              ${Number(n.is_read) === 0 ? '<span class="w-2 h-2 rounded-full bg-[#E86A10] shrink-0"></span>' : ''}
            </div>
            <p class="text-[11px] text-gray-600 line-clamp-2 mt-0.5">${escAdminHtml(n.message || '')}</p>
            <span class="text-[10px] text-gray-400">${escAdminHtml(n.relative_time || '')}</span>
          </div>
        </button>
      `).join('');
    } catch (e) {}
  }
  async function openAdminBellItem(id, url) {
    try {
      await fetch('/api/notifications.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'admin_mark_read', id })
      });
    } catch (e) {}
    window.location.href = url || '/admin/notifications.php';
  }
  async function markAllAdminBellRead(e) {
    if (e) e.stopPropagation();
    try {
      await fetch('/api/notifications.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'admin_mark_all_read' })
      });
      loadAdminBellFeed();
    } catch (e) {}
  }
  function toggleAdminBell(e) {
    if (e) e.stopPropagation();
    const dd = document.getElementById('admin-bell-dropdown');
    if (!dd) return;
    const willOpen = dd.classList.contains('hidden');
    dd.classList.toggle('hidden');
    if (willOpen) loadAdminBellFeed();
  }
  document.addEventListener('click', (e) => {
    const wrap = document.getElementById('admin-bell-wrap');
    const dd = document.getElementById('admin-bell-dropdown');
    if (dd && !dd.classList.contains('hidden') && wrap && !wrap.contains(e.target)) {
      dd.classList.add('hidden');
    }
  });
</script>

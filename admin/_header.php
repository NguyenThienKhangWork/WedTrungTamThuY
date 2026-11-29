<?php
/**
 * PawNest & CozyPaws - Shared Admin Header Navigation
 */
$adminTitle    = $adminTitle ?? 'PawNest Admin';
$adminSubtitle = $adminSubtitle ?? ('Xin chào, ' . ($_SESSION['username'] ?? 'Admin') . ' (' . ($_SESSION['role'] ?? '') . ')');
$adminActive   = $adminActive ?? '';
$role          = $_SESSION['role'] ?? 'receptionist';

// Tính badge cảnh báo tồn kho thấp nếu chưa truyền vào
if (!isset($criticalLowCount)) {
    try {
        $pdoTmp = Database::getConnection();
        $criticalLowCount = (int)$pdoTmp->query("SELECT COUNT(*) FROM products WHERE status = 'active' AND is_critical = 1 AND stock_quantity <= min_stock")->fetchColumn();
    } catch (Throwable $e) {
        $criticalLowCount = 0;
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
    <span class="text-gray-300">|</span>
    <a href="/index.php" target="_blank" class="text-emerald-700 hover:underline">🌐 Website</a>
    <a href="/admin/login.php?action=logout" class="text-red-600 hover:underline">Đăng xuất</a>
  </nav>
</header>

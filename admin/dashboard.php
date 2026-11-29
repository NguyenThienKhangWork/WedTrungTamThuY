<?php
/**
 * PawNest & CozyPaws - Bảng điều khiển Quản trị (Admin Dashboard)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../repository/AppointmentRepository.php';
require_once __DIR__ . '/../repository/ProductRepository.php';

Auth::requireRole(['admin', 'receptionist']);

$pdo = Database::getConnection();
$prodRepo = new ProductRepository($pdo);
$criticalLowStock = $prodRepo->findCriticalLowStock();
$inventoryStats = $prodRepo->getStats();
$criticalLowCount = (int)$inventoryStats['critical_low_count'];

// Thống kê số lượng theo trạng thái
$stmtStats = $pdo->query('SELECT status, COUNT(*) as count FROM appointments GROUP BY status');
$stats = $stmtStats->fetchAll(PDO::FETCH_KEY_PAIR);

$totalAppointments = array_sum($stats);
$pendingCount      = $stats['pending'] ?? 0;
$confirmedCount    = $stats['confirmed'] ?? 0;
$doneCount         = $stats['done'] ?? 0;

$totalCustomers = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
$activePromos   = (int)$pdo->query('SELECT COUNT(*) FROM discount_codes WHERE is_active = 1')->fetchColumn();

// Thống kê dịch vụ phổ biến nhất dựa trên bảng chi tiết nhiều dịch vụ appointment_services
$topServices = $pdo->query('
    SELECT s.name, COUNT(aps.id) as total_booked
    FROM services s
    LEFT JOIN appointment_services aps ON s.id = aps.service_id
    GROUP BY s.id, s.name
    ORDER BY total_booked DESC, s.id ASC
    LIMIT 5
')->fetchAll();

// 5 Lịch hẹn mới nhất
$appRepo = new AppointmentRepository($pdo);
$recentAppointments = array_slice($appRepo->findAll(), 0, 5);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Bảng điều khiển Quản trị – PawNest & CozyPaws</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Nunito', sans-serif; background-color: #F8FAF7; }
    h1, h2, h3, .font-serif-display { font-family: 'Baloo 2', cursive, sans-serif; }
  </style>
</head>
<body class="min-h-screen text-gray-800 pb-16">
  <?php
    $adminTitle  = 'PawNest Admin Dashboard';
    $adminIcon   = '🐾';
    $adminActive = 'dashboard';
    require __DIR__ . '/_header.php';
  ?>

  <main class="max-w-7xl mx-auto p-6 space-y-6">
    <?php if (!empty($criticalLowStock)): ?>
      <div class="bg-red-50 border-2 border-red-300 rounded-3xl p-5 shadow-xs">
        <div class="flex items-start justify-between gap-4">
          <div class="flex items-start gap-3">
            <span class="text-2xl animate-bounce">🚨</span>
            <div>
              <h2 class="text-sm sm:text-base font-bold text-red-900">
                Cảnh báo kho y tế: Có <?= count($criticalLowStock) ?> loại Thuốc / Vắc xin quan trọng sắp hết hàng!
              </h2>
              <p class="text-xs text-red-700 mt-0.5">
                Các loại vắc xin và thuốc điều trị bên dưới đang ở mức tồn kho nguy hiểm:
              </p>
              <div class="flex flex-wrap gap-2 mt-2.5">
                <?php foreach ($criticalLowStock as $crit): ?>
                  <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-white border border-red-200 text-xs font-bold text-red-900 shadow-2xs">
                    <span>💊 <?= htmlspecialchars($crit['name']) ?></span>
                    <span class="text-red-600 bg-red-100 px-1.5 py-0.2 rounded font-mono">Còn: <?= $crit['stock_quantity'] ?> <?= htmlspecialchars($crit['unit']) ?></span>
                  </span>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <a href="/admin/inventory.php" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold text-xs shrink-0 shadow-sm transition-all">
            Vào Quản lý Kho →
          </a>
        </div>
      </div>
    <?php endif; ?>

    <!-- Stat Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-gray-500 uppercase">Tổng lịch hẹn</span>
        <div class="text-3xl font-extrabold text-[#1a3d1a] mt-2"><?= $totalAppointments ?></div>
        <p class="text-[11px] text-gray-400 mt-1">Chờ duyệt: <?= $pendingCount ?> • Đã duyệt: <?= $confirmedCount ?></p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-amber-600 uppercase">Hoàn thành khám & Spa</span>
        <div class="text-3xl font-extrabold text-amber-600 mt-2"><?= $doneCount ?></div>
        <p class="text-[11px] text-amber-700 mt-1">Tổng lượt đã phục vụ</p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-green-600 uppercase">Khách hàng hệ thống</span>
        <div class="text-3xl font-extrabold text-green-700 mt-2"><?= $totalCustomers ?></div>
        <p class="text-[11px] text-green-600 mt-1">
          <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
            <a href="/admin/users.php" class="hover:underline">Quản lý người dùng →</a>
          <?php else: ?>
            Chủ nuôi đã đăng ký
          <?php endif; ?>
        </p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-[#E86A10] uppercase">Mã giảm giá hoạt động</span>
        <div class="text-3xl font-extrabold text-[#E86A10] mt-2"><?= $activePromos ?></div>
        <p class="text-[11px] text-gray-400 mt-1">
          <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
            <a href="/admin/discounts.php" class="hover:underline text-[#E86A10]">Quản lý voucher →</a>
          <?php else: ?>
            Đang áp dụng cho khách
          <?php endif; ?>
        </p>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Recent Appointments -->
      <div class="lg:col-span-2 bg-white p-6 rounded-3xl border border-gray-100 shadow-xs">
        <div class="flex items-center justify-between mb-4">
          <h2 class="text-base font-bold text-[#1a3d1a]">Lịch hẹn mới nhất</h2>
          <a href="/admin/appointments.php" class="text-xs text-[#E86A10] font-semibold hover:underline">Xem tất cả →</a>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs">
            <thead class="text-gray-400 uppercase border-b border-gray-100 pb-2">
              <tr>
                <th class="py-2">Khách / Bé</th>
                <th>Dịch vụ</th>
                <th>Tổng tiền</th>
                <th>Giờ hẹn</th>
                <th>Trạng thái</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
              <?php foreach ($recentAppointments as $app): ?>
                <tr class="hover:bg-gray-50/50">
                  <td class="py-3">
                    <div class="font-semibold text-gray-900"><?= htmlspecialchars($app['customer_name']) ?></div>
                    <div class="text-gray-400"><?= htmlspecialchars($app['pet_name']) ?> (<?= htmlspecialchars($app['pet_species']) ?>) • <?= htmlspecialchars($app['customer_phone']) ?></div>
                  </td>
                  <td class="max-w-[200px]">
                    <div class="font-medium text-gray-800"><?= htmlspecialchars($app['service_name']) ?></div>
                    <?php if (!empty($app['discount_code'])): ?>
                      <span class="text-[10px] font-mono text-[#E86A10] font-bold">🎟️ <?= htmlspecialchars($app['discount_code']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="font-bold text-[#1a3d1a]"><?= number_format((float)$app['total_price'], 0, ',', '.') ?> ₫</td>
                  <td><?= date('H:i d/m/Y', strtotime($app['start_at'])) ?></td>
                  <td>
                    <?php if ($app['status'] === 'pending'): ?>
                      <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-semibold text-[10px]">Chờ duyệt</span>
                    <?php elseif ($app['status'] === 'confirmed'): ?>
                      <span class="px-2 py-0.5 rounded-full bg-green-50 text-green-700 font-semibold text-[10px]">Đã duyệt</span>
                    <?php else: ?>
                      <span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 font-semibold text-[10px]"><?= htmlspecialchars($app['status']) ?></span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Top Services -->
      <div class="bg-white p-6 rounded-3xl border border-gray-100 shadow-xs">
        <h2 class="text-base font-bold text-[#1a3d1a] mb-4">Dịch vụ được chọn nhiều nhất</h2>
        <div class="space-y-3 text-xs">
          <?php foreach ($topServices as $idx => $svc): ?>
            <div class="flex items-center justify-between p-3 rounded-xl bg-gray-50">
              <span class="font-medium text-gray-800"><?= ($idx + 1) ?>. <?= htmlspecialchars($svc['name']) ?></span>
              <span class="font-bold text-[#1a3d1a]"><?= (int)$svc['total_booked'] ?> lượt</span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </main>
</body>
</html>

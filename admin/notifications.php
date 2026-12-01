<?php
/**
 * PawNest & CozyPaws - Quản lý & Phát sóng Thông báo (Admin Notifications)
 * Hỗ trợ xem nhật ký đa kênh, gửi thông báo 1-1 hoặc Broadcast toàn hệ thống,
 * quét tạo nhắc lịch 24h/2h tự động, đánh dấu đã đọc, gửi lại & xóa
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../repository/NotificationRepository.php';

Auth::requireRole(['admin', 'receptionist']);

$pdo  = Database::getConnection();
$repo = new NotificationRepository($pdo);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrf   = $_POST['csrf_token'] ?? '';

    try {
        if (!Auth::verifyCsrf($csrf)) {
            throw new InvalidArgumentException('Phiên làm việc hết hạn, vui lòng thử lại.');
        }

        if ($action === 'send_notification') {
            $targetMode = $_POST['target_mode'] ?? 'all_customers';
            $channel    = $_POST['channel'] ?? 'in_app';
            $type       = $_POST['type'] ?? 'promo';
            $title      = trim((string)($_POST['title'] ?? ''));
            $body       = trim((string)($_POST['message'] ?? ''));
            $targetUrl  = trim((string)($_POST['target_url'] ?? ''));

            if ($title === '' || $body === '') {
                throw new InvalidArgumentException('Vui lòng nhập đầy đủ tiêu đề và nội dung thông báo.');
            }

            if ($targetMode === 'admin') {
                $repo->create([
                    'audience'   => 'admin',
                    'channel'    => 'in_app',
                    'type'       => $type ?: 'system',
                    'title'      => $title,
                    'recipient'  => 'Admin / Lễ tân',
                    'message'    => $body,
                    'target_url' => $targetUrl ?: '/admin/notifications.php',
                    'status'     => 'sent',
                ]);
                $message = 'Đã gửi thông báo nội bộ cho đội ngũ Quản trị!';
            } elseif ($targetMode === 'single') {
                $cid = (int)($_POST['customer_id'] ?? 0);
                if ($cid <= 0) {
                    throw new InvalidArgumentException('Vui lòng chọn khách hàng cần gửi thông báo.');
                }
                $sent = $repo->broadcastToCustomers([$cid], [
                    'channel'    => $channel,
                    'type'       => $type,
                    'title'      => $title,
                    'message'    => $body,
                    'target_url' => $targetUrl ?: '/ho-so.php?tab=notifications',
                ]);
                $message = "Đã gửi thông báo đến {$sent} khách hàng đã chọn!";
            } else {
                $sent = $repo->broadcastToCustomers(null, [
                    'channel'    => $channel,
                    'type'       => $type,
                    'title'      => $title,
                    'message'    => $body,
                    'target_url' => $targetUrl ?: '/ho-so.php?tab=notifications',
                ]);
                $message = "Đã phát sóng thông báo thành công tới {$sent} khách hàng đang hoạt động!";
            }
        } elseif ($action === 'generate_reminders') {
            $res = $repo->generateUpcomingReminders();
            $message = "Quét nhắc lịch hoàn tất: tạo mới {$res['total']} nhắc lịch ({$res['created_24h']} nhắc trước 24h, {$res['created_2h']} nhắc trước 2h).";
        } elseif ($action === 'mark_all_admin_read') {
            $cnt = $repo->markAllAdminRead();
            $message = "Đã đánh dấu đã đọc {$cnt} thông báo Quản trị!";
        } elseif ($action === 'mark_read') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0 && $repo->markAdminRead($id)) {
                $message = "Đã đánh dấu thông báo #{$id} là đã đọc.";
            }
        } elseif ($action === 'resend') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0 && $repo->resend($id)) {
                $message = "Đã gửi lại thông báo #{$id} thành công!";
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0 && $repo->deleteById($id)) {
                $message = "Đã xóa thông báo #{$id}.";
            }
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'error';
    }
}

$filters = [
    'audience'   => $_GET['audience'] ?? '',
    'type'       => $_GET['type'] ?? '',
    'channel'    => $_GET['channel'] ?? '',
    'read_state' => $_GET['read_state'] ?? '',
    'q'          => trim((string)($_GET['q'] ?? '')),
];

$stats         = $repo->getStats();
$notifications = $repo->findAllAdmin($filters, 180);
$customersList = $pdo->query('SELECT id, full_name, phone FROM customers WHERE is_active = 1 ORDER BY full_name ASC')->fetchAll();
$csrfToken     = Auth::csrfToken();
$adminUnreadNotifCount = $stats['unread_admin'];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Quản lý Thông báo – PawNest Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Nunito', sans-serif; background-color: #F8FAF7; }
    h1, h2, h3, .font-serif-display { font-family: 'Baloo 2', cursive, sans-serif; }
  </style>
</head>
<body class="min-h-screen text-gray-800 pb-16">
  <?php
    $adminTitle  = 'Trung tâm Thông báo & Nhắc lịch';
    $adminIcon   = '🔔';
    $adminActive = 'notifications';
    require __DIR__ . '/_header.php';
  ?>

  <main class="max-w-7xl mx-auto p-6 space-y-5">
    <?php if ($message): ?>
      <div class="p-3.5 rounded-2xl text-xs font-semibold border <?= $messageType === 'success' ? 'bg-green-50 text-green-800 border-green-200' : 'bg-red-50 text-red-700 border-red-200' ?>">
        <?= $messageType === 'success' ? '✅' : '⚠️' ?> <?= htmlspecialchars($message) ?>
      </div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-[11px] font-bold text-gray-400 uppercase">Tổng thông báo</span>
        <div class="text-3xl font-extrabold text-[#1a3d1a] mt-1"><?= $stats['total'] ?></div>
        <p class="text-[11px] text-gray-500 mt-1">Toàn bộ nhật ký In-App / Zalo / Email</p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-[11px] font-bold text-red-500 uppercase">Quản trị chưa đọc</span>
        <div class="text-3xl font-extrabold text-red-600 mt-1"><?= $stats['unread_admin'] ?></div>
        <p class="text-[11px] text-gray-500 mt-1">Đặt lịch, đơn hàng, đánh giá, kho</p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-[11px] font-bold text-emerald-600 uppercase">Đã gửi hôm nay</span>
        <div class="text-3xl font-extrabold text-emerald-700 mt-1"><?= $stats['sent_today'] ?></div>
        <p class="text-[11px] text-gray-500 mt-1">Khách chưa đọc: <?= $stats['unread_customer'] ?></p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-[11px] font-bold text-[#E86A10] uppercase">Nhắc lịch 24h / 2h</span>
        <div class="text-3xl font-extrabold text-[#E86A10] mt-1"><?= $stats['reminders_count'] ?></div>
        <p class="text-[11px] text-gray-500 mt-1">Thất bại: <?= $stats['failed_count'] ?></p>
      </div>
    </div>

    <!-- Toolbar Actions & Filters -->
    <div class="bg-white p-4 sm:p-5 rounded-3xl border border-gray-100 shadow-xs space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" onclick="openSendNotifModal()" class="px-4 py-2.5 rounded-xl bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-xs shadow-sm cursor-pointer">
            📢 Gửi / Phát sóng thông báo mới
          </button>

          <form method="POST" class="inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="generate_reminders">
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white font-bold text-xs shadow-sm cursor-pointer">
              ⏰ Quét & Tạo nhắc lịch 24h / 2h
            </button>
          </form>

          <?php if ($stats['unread_admin'] > 0): ?>
            <form method="POST" class="inline">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
              <input type="hidden" name="action" value="mark_all_admin_read">
              <button type="submit" class="px-4 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-[#1a3d1a] border border-emerald-200 font-bold text-xs cursor-pointer">
                ✓ Đọc tất cả thông báo Admin
              </button>
            </form>
          <?php endif; ?>
        </div>

        <span class="text-xs text-gray-500">Hiển thị <strong><?= count($notifications) ?></strong> thông báo</span>
      </div>

      <!-- Filter Form -->
      <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 text-xs pt-2 border-t border-gray-100">
        <input type="text" name="q" value="<?= htmlspecialchars($filters['q']) ?>" placeholder="Tìm tiêu đề, nội dung, SĐT..." class="lg:col-span-2 px-3 py-2 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#1a3d1a]">

        <select name="audience" class="px-3 py-2 rounded-xl border border-gray-200">
          <option value="">Tất cả đối tượng</option>
          <option value="customer" <?= $filters['audience'] === 'customer' ? 'selected' : '' ?>>👤 Khách hàng</option>
          <option value="admin" <?= $filters['audience'] === 'admin' ? 'selected' : '' ?>>🛡️ Quản trị (Admin)</option>
        </select>

        <select name="type" class="px-3 py-2 rounded-xl border border-gray-200">
          <option value="">Tất cả phân loại</option>
          <?php foreach (NotificationRepository::ALLOWED_TYPES as $tKey): ?>
            <option value="<?= $tKey ?>" <?= $filters['type'] === $tKey ? 'selected' : '' ?>><?= htmlspecialchars(NotificationRepository::typeLabel($tKey)) ?></option>
          <?php endforeach; ?>
        </select>

        <select name="read_state" class="px-3 py-2 rounded-xl border border-gray-200">
          <option value="">Mọi trạng thái đọc</option>
          <option value="unread" <?= $filters['read_state'] === 'unread' ? 'selected' : '' ?>>Chưa đọc</option>
          <option value="read" <?= $filters['read_state'] === 'read' ? 'selected' : '' ?>>Đã đọc</option>
        </select>

        <div class="flex gap-2">
          <button type="submit" class="flex-1 py-2 rounded-xl bg-gray-900 text-white font-bold cursor-pointer">Lọc</button>
          <a href="/admin/notifications.php" class="px-3 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 font-semibold text-center">Xóa lọc</a>
        </div>
      </form>
    </div>

    <!-- Notifications Table -->
    <div class="bg-white rounded-3xl border border-gray-100 overflow-hidden shadow-xs">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-gray-50 text-gray-500 uppercase text-[11px] border-b border-gray-100">
            <tr>
              <th class="p-4">Mã / Thời gian</th>
              <th>Đối tượng & Người nhận</th>
              <th>Loại & Kênh</th>
              <th>Nội dung thông báo</th>
              <th>Trạng thái</th>
              <th class="p-4 text-right">Thao tác</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php if (empty($notifications)): ?>
              <tr>
                <td colspan="6" class="p-10 text-center text-gray-400">Không tìm thấy thông báo nào phù hợp bộ lọc.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($notifications as $n):
                $unread = ((int)$n['is_read'] === 0);
              ?>
                <tr class="<?= $unread ? 'bg-[#EFFDF0]/45' : 'hover:bg-gray-50/70' ?>">
                  <td class="p-4 whitespace-nowrap">
                    <div class="font-bold text-gray-800">#<?= (int)$n['id'] ?></div>
                    <div class="text-[11px] text-gray-500"><?= date('H:i d/m/Y', strtotime((string)$n['sent_at'])) ?></div>
                    <div class="text-[10px] text-gray-400"><?= htmlspecialchars($n['relative_time']) ?></div>
                  </td>
                  <td class="py-3 pr-3">
                    <?php if ($n['audience'] === 'admin'): ?>
                      <span class="px-2 py-0.5 rounded-full bg-purple-50 text-purple-700 font-bold text-[10px]">🛡️ Quản trị</span>
                    <?php else: ?>
                      <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold text-[10px]">👤 Khách hàng</span>
                    <?php endif; ?>
                    <div class="font-semibold text-gray-900 mt-1">
                      <?= htmlspecialchars($n['customer_name'] ?: ($n['recipient'] ?: 'Hệ thống')) ?>
                    </div>
                    <?php if (!empty($n['recipient'])): ?>
                      <div class="text-[11px] text-gray-500 font-mono"><?= htmlspecialchars($n['recipient']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="py-3 pr-3 whitespace-nowrap">
                    <div class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-gray-100 text-gray-800 font-semibold text-[10px]">
                      <span><?= htmlspecialchars($n['icon']) ?></span>
                      <span><?= htmlspecialchars($n['type_label']) ?></span>
                    </div>
                    <div class="mt-1">
                      <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-bold text-[10px] uppercase"><?= htmlspecialchars($n['channel']) ?></span>
                    </div>
                  </td>
                  <td class="py-3 pr-4 max-w-md">
                    <div class="font-bold text-[#1a3d1a] flex items-center gap-1.5">
                      <span><?= htmlspecialchars($n['title']) ?></span>
                      <?php if ($unread): ?>
                        <span class="px-1.5 py-0.2 rounded bg-[#E86A10] text-white text-[9px] font-extrabold">Chưa đọc</span>
                      <?php endif; ?>
                    </div>
                    <p class="text-[11px] text-gray-600 mt-0.5 leading-relaxed"><?= htmlspecialchars($n['message'] ?? '') ?></p>
                    <div class="flex flex-wrap gap-2 mt-1 text-[10px]">
                      <?php if (!empty($n['appointment_id'])): ?>
                        <a href="/admin/appointments.php" class="text-emerald-700 font-semibold hover:underline">📅 Lịch #<?= (int)$n['appointment_id'] ?></a>
                      <?php endif; ?>
                      <?php if (!empty($n['order_code'])): ?>
                        <span class="text-blue-700 font-semibold">📦 <?= htmlspecialchars($n['order_code']) ?></span>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="py-3 pr-3 whitespace-nowrap">
                    <?php if ($n['status'] === 'sent'): ?>
                      <span class="px-2 py-0.5 rounded-full bg-green-100 text-green-700 font-bold text-[10px]">✓ Đã gửi</span>
                    <?php elseif ($n['status'] === 'pending'): ?>
                      <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 font-bold text-[10px]">⏳ Đang chờ</span>
                    <?php else: ?>
                      <span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700 font-bold text-[10px]">⚠️ Lỗi</span>
                    <?php endif; ?>
                    <div class="text-[10px] text-gray-400 mt-1">
                      <?= $unread ? 'Chưa xem' : ('Đã đọc' . (!empty($n['read_at']) ? ' ' . date('H:i d/m', strtotime($n['read_at'])) : '')) ?>
                    </div>
                  </td>
                  <td class="p-4 text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
                      <?php if ($unread): ?>
                        <form method="POST" class="inline">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                          <input type="hidden" name="action" value="mark_read">
                          <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                          <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-100 hover:bg-emerald-200 text-[#1a3d1a] font-bold text-[10px] cursor-pointer">✓ Đọc</button>
                        </form>
                      <?php endif; ?>
                      <form method="POST" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="action" value="resend">
                        <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold text-[10px] cursor-pointer">↻ Gửi lại</button>
                      </form>
                      <form method="POST" class="inline" onsubmit="return confirm('Xóa thông báo #<?= (int)$n['id'] ?>?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-red-50 text-red-600 font-semibold text-[10px] cursor-pointer">Xóa</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>

  <!-- MODAL: GỬI / PHÁT SÓNG THÔNG BÁO MỚI -->
  <div id="modal-send-notif" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl w-full max-w-lg p-6 shadow-2xl relative max-h-[90vh] overflow-y-auto">
      <button type="button" onclick="closeSendNotifModal()" class="absolute top-4 right-4 w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-600 font-bold cursor-pointer">✕</button>
      <h3 class="text-lg font-bold text-[#1a3d1a] mb-1">📢 Gửi / Phát Sóng Thông Báo</h3>
      <p class="text-xs text-gray-500 mb-4">Gửi ưu đãi, nhắc tiêm phòng định kỳ hoặc thông báo nội bộ ngay lập tức.</p>

      <!-- Quick Templates -->
      <div class="mb-4">
        <span class="block text-[11px] font-bold text-gray-500 mb-1.5">Mẫu thông báo nhanh:</span>
        <div class="flex flex-wrap gap-1.5 text-[11px]">
          <button type="button" onclick="applyNotifTpl('promo')" class="px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-[#E86A10] font-semibold cursor-pointer">🎟️ Khuyến mãi Spa 20%</button>
          <button type="button" onclick="applyNotifTpl('vaccine')" class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-[#1a3d1a] font-semibold cursor-pointer">💉 Nhắc tiêm vắc xin</button>
          <button type="button" onclick="applyNotifTpl('shop')" class="px-2.5 py-1 rounded-lg bg-blue-50 border border-blue-200 text-blue-700 font-semibold cursor-pointer">🛍️ Hàng mới Cửa hàng</button>
        </div>
      </div>

      <form method="POST" class="space-y-3.5 text-xs">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="action" value="send_notification">

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Người nhận *</label>
            <select id="notif-target-mode" name="target_mode" onchange="toggleCustomerSelect()" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="all_customers">📢 Tất cả khách hàng (<?= count($customersList) ?>)</option>
              <option value="single">👤 Một khách hàng cụ thể</option>
              <option value="admin">🛡️ Nội bộ Quản trị (Admin/Lễ tân)</option>
            </select>
          </div>
          <div id="single-cust-wrap" class="hidden">
            <label class="block font-semibold text-gray-700 mb-1">Chọn khách hàng *</label>
            <select name="customer_id" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="">-- Chọn khách hàng --</option>
              <?php foreach ($customersList as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['full_name']) ?> (<?= htmlspecialchars($c['phone']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Phân loại</label>
            <select id="notif-type" name="type" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="promo">🎟️ Khuyến mãi & Voucher</option>
              <option value="reminder_24h">⏰ Nhắc lịch / Tái khám</option>
              <option value="confirm">✅ Xác nhận lịch hẹn</option>
              <option value="order">🛍️ Đơn hàng Cửa hàng</option>
              <option value="system">📢 Thông báo hệ thống</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Kênh gửi</label>
            <select name="channel" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="in_app">🔔 Chuông Web (In-App)</option>
              <option value="zalo">💬 Zalo ZNS + Web</option>
              <option value="email">✉️ Email + Web</option>
              <option value="sms">📱 SMS + Web</option>
            </select>
          </div>
        </div>

        <div>
          <label class="block font-semibold text-gray-700 mb-1">Tiêu đề thông báo *</label>
          <input type="text" id="notif-title" name="title" required placeholder="VD: Ưu đãi Spa cuối tuần giảm 20%" class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>

        <div>
          <label class="block font-semibold text-gray-700 mb-1">Nội dung chi tiết *</label>
          <textarea id="notif-message" name="message" rows="3" required placeholder="Nhập nội dung gửi tới khách hàng..." class="w-full px-3 py-2 rounded-xl border border-gray-200"></textarea>
        </div>

        <div>
          <label class="block font-semibold text-gray-700 mb-1">Đường dẫn đích khi bấm vào (tùy chọn)</label>
          <input type="text" id="notif-url" name="target_url" value="/ho-so.php?tab=notifications" placeholder="/dat-lich.php hoặc /cua-hang.php" class="w-full px-3 py-2 rounded-xl border border-gray-200 font-mono">
        </div>

        <div class="flex gap-2 pt-2">
          <button type="button" onclick="closeSendNotifModal()" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 font-semibold cursor-pointer">Hủy</button>
          <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold cursor-pointer">Gửi thông báo ngay</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openSendNotifModal() {
      document.getElementById('modal-send-notif').classList.remove('hidden');
    }
    function closeSendNotifModal() {
      document.getElementById('modal-send-notif').classList.add('hidden');
    }
    function toggleCustomerSelect() {
      const mode = document.getElementById('notif-target-mode').value;
      const wrap = document.getElementById('single-cust-wrap');
      if (mode === 'single') wrap.classList.remove('hidden');
      else wrap.classList.add('hidden');
    }
    function applyNotifTpl(key) {
      const t = document.getElementById('notif-type');
      const title = document.getElementById('notif-title');
      const msg = document.getElementById('notif-message');
      const url = document.getElementById('notif-url');
      if (key === 'promo') {
        t.value = 'promo';
        title.value = 'Ưu đãi Thành viên PawNest: Giảm 20% Gói Tắm Spa!';
        msg.value = 'Ba mẹ ơi, nhập mã SPAVIP20 khi đặt lịch khám hoặc spa cho bé cưng để được giảm ngay 20% (tối đa 120.000đ).';
        url.value = '/dat-lich.php';
      } else if (key === 'vaccine') {
        t.value = 'reminder_24h';
        title.value = 'Nhắc lịch tiêm phòng & tẩy giun định kỳ cho bé';
        msg.value = 'Đã đến kỳ kiểm tra sức khỏe và nhắc lại vắc xin bảo vệ bé yêu. Đặt lịch trước trên PawNest để chọn khung giờ không phải chờ nhé!';
        url.value = '/dat-lich.php';
      } else if (key === 'shop') {
        t.value = 'order';
        title.value = 'Cửa hàng PawNest về thêm Pate tươi & Thuốc phòng ve rận';
        msg.value = 'Sản phẩm mới chính hãng đã lên kệ Cửa hàng Online. Nhập mã SHOP15 để giảm thêm 15% cho đơn từ 200.000đ!';
        url.value = '/cua-hang.php';
      }
    }
  </script>
</body>
</html>

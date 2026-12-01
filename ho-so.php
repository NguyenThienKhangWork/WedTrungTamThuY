<?php
/**
 * PawNest & CozyPaws - Trang Hồ sơ Khách hàng Đầy đủ Chức năng
 * Quản lý thông tin cá nhân, Đổi mật khẩu, Quản lý Hồ sơ Bé cưng (CRUD),
 * Theo dõi & Hủy/Đánh giá Lịch hẹn, Lịch sử Đơn hàng Shop & Kho Voucher ưu đãi
 */

declare(strict_types=1);

$page_title = 'Hồ Sơ Khách Hàng & Bé Cưng | PawNest';
$page_desc = 'Quản lý tài khoản thành viên PawNest: hồ sơ thú cưng, lịch sử đặt lịch khám/spa, đơn hàng cửa hàng, đánh giá và mã ưu đãi.';
$active_menu = 'profile';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/repository/CustomerRepository.php';
require_once __DIR__ . '/repository/NotificationRepository.php';

$custRepo = new CustomerRepository();
$notifRepo = new NotificationRepository();
$customerId = (int)($_SESSION['customer_id'] ?? 0);
$customer = $customerId > 0 ? $custRepo->findById($customerId) : null;

// Nếu tài khoản không tồn tại hoặc bị khóa thì hủy phiên khách
if ($customer && isset($customer['is_active']) && (int)$customer['is_active'] === 0) {
    unset($_SESSION['customer_id'], $_SESSION['customer_name'], $_SESSION['customer_phone'], $_SESSION['customer_email']);
    $customer = null;
    $customerId = 0;
    $accountLockedNotice = 'Tài khoản của bạn hiện đang bị tạm khóa. Vui lòng liên hệ hotline 0900 123 456 để được hỗ trợ.';
}

$activeTab = $_GET['tab'] ?? 'overview';
if (!in_array($activeTab, ['overview', 'notifications', 'pets', 'appointments', 'orders', 'settings'], true)) {
    $activeTab = 'overview';
}

$message = '';
$messageType = 'success';

// Xử lý các thao tác POST khi khách đã đăng nhập
if ($customer && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrf   = $_POST['csrf_token'] ?? '';

    try {
        if (!verify_csrf($csrf)) {
            throw new InvalidArgumentException('Phiên làm việc đã hết hạn, vui lòng tải lại trang và thử lại.');
        }

        if ($action === 'update_profile') {
            $activeTab = 'settings';
            $custRepo->updateProfile($customerId, $_POST);
            $customer = $custRepo->findById($customerId);
            $_SESSION['customer_name']  = $customer['full_name'];
            $_SESSION['customer_email'] = $customer['email'] ?? '';
            $message = 'Đã cập nhật thông tin cá nhân thành công!';
        } elseif ($action === 'change_password') {
            $activeTab = 'settings';
            $currPass = (string)($_POST['current_password'] ?? '');
            $newPass  = (string)($_POST['new_password'] ?? '');
            $confPass = (string)($_POST['confirm_password'] ?? '');
            if ($newPass !== $confPass) {
                throw new InvalidArgumentException('Mật khẩu mới và xác nhận mật khẩu không khớp.');
            }
            $custRepo->changePassword($customerId, $currPass, $newPass);
            $message = 'Đã đổi mật khẩu đăng nhập thành công!';
        } elseif ($action === 'add_pet') {
            $activeTab = 'pets';
            $custRepo->createPet($customerId, $_POST);
            $message = 'Đã thêm hồ sơ bé cưng mới thành công!';
        } elseif ($action === 'update_pet') {
            $activeTab = 'pets';
            $petId = (int)($_POST['pet_id'] ?? 0);
            $custRepo->updatePet($customerId, $petId, $_POST);
            $message = 'Đã cập nhật thông tin bé cưng!';
        } elseif ($action === 'delete_pet') {
            $activeTab = 'pets';
            $petId = (int)($_POST['pet_id'] ?? 0);
            $custRepo->deletePet($customerId, $petId);
            $message = 'Đã xóa hồ sơ bé cưng!';
        } elseif ($action === 'cancel_appointment') {
            $activeTab = 'appointments';
            $appId = (int)($_POST['appointment_id'] ?? 0);
            $custRepo->cancelAppointment($customerId, $appId);
            $message = "Đã hủy lịch hẹn #{$appId} thành công!";
        } elseif ($action === 'submit_review') {
            $activeTab = 'appointments';
            $appId   = (int)($_POST['appointment_id'] ?? 0);
            $rating  = (int)($_POST['rating'] ?? 5);
            $content = (string)($_POST['content'] ?? '');
            $custRepo->submitReview($customerId, $appId, $rating, $content);
            $message = "Cảm ơn bạn đã gửi đánh giá cho lịch hẹn #{$appId}!";
        } elseif ($action === 'mark_notif_read') {
            $activeTab = 'notifications';
            $nid = (int)($_POST['notification_id'] ?? 0);
            if ($nid > 0 && $notifRepo->markAsReadForCustomer($nid, $customerId)) {
                $message = 'Đã đánh dấu thông báo là đã đọc.';
            }
        } elseif ($action === 'mark_all_notifs_read') {
            $activeTab = 'notifications';
            $cnt = $notifRepo->markAllReadForCustomer($customerId);
            $message = "Đã đánh dấu đã đọc {$cnt} thông báo.";
        } elseif ($action === 'delete_notif') {
            $activeTab = 'notifications';
            $nid = (int)($_POST['notification_id'] ?? 0);
            if ($nid > 0 && $notifRepo->deleteForCustomer($nid, $customerId)) {
                $message = 'Đã xóa thông báo khỏi hộp thư của bạn.';
            }
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'error';
    }
}

$csrfToken = csrf_token();
?>

<main class="py-10 px-4 sm:px-6 max-w-6xl mx-auto min-h-[70vh]">
  <?php if (!$customer): ?>
    <!-- CHƯA ĐĂNG NHẬP: GIAO DIỆN ĐĂNG NHẬP / ĐĂNG KÝ TẠI CHỖ -->
    <div class="max-w-md mx-auto my-6">
      <?php if (!empty($accountLockedNotice)): ?>
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-xs font-semibold mb-4">
          ⚠️ <?= e($accountLockedNotice) ?>
        </div>
      <?php endif; ?>

      <div class="clay-card p-6 sm:p-8 bg-white border border-[#1a3d1a]/10">
        <div class="text-center mb-6">
          <div class="w-16 h-16 rounded-full bg-[#EFFDF0] border-2 border-[#1a3d1a]/20 flex items-center justify-center text-3xl mx-auto mb-3 shadow-xs">
            🐾
          </div>
          <h1 class="font-serif-display text-2xl sm:text-3xl text-[#1a3d1a]">Hồ Sơ Thành Viên PawNest</h1>
          <p class="text-xs text-gray-500 mt-1">Đăng nhập hoặc tạo tài khoản để quản lý bé cưng, lịch hẹn, đơn hàng & voucher ưu đãi</p>
        </div>

        <div class="flex border-b border-gray-100 pb-2 mb-5 gap-3">
          <button id="pg-tab-login" type="button" onclick="switchPageAuth('login')" class="flex-1 pb-2 font-bold text-sm border-b-2 border-[#1a3d1a] text-[#1a3d1a] cursor-pointer">
            Đăng nhập
          </button>
          <button id="pg-tab-reg" type="button" onclick="switchPageAuth('register')" class="flex-1 pb-2 font-semibold text-sm border-b-2 border-transparent text-gray-400 hover:text-gray-700 cursor-pointer">
            Đăng ký mới
          </button>
        </div>

        <div id="pg-auth-alert" class="hidden p-3 rounded-xl mb-4 text-xs font-semibold"></div>

        <!-- Form Đăng nhập -->
        <form id="pg-form-login" class="space-y-4">
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Số điện thoại hoặc Email *</label>
            <input id="pg-login-id" type="text" required placeholder="0912345678" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input" />
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Mật khẩu *</label>
            <input id="pg-login-pass" type="password" required placeholder="••••••••" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input" />
          </div>
          <button type="submit" class="w-full py-3 rounded-2xl bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-xs sm:text-sm shadow-md cursor-pointer clay-btn-orange">
            Đăng nhập vào Hồ sơ →
          </button>
          <p class="text-[11px] text-center text-gray-400 pt-1">
            Tài khoản khách mẫu: <strong>0912345678</strong> (Mật khẩu bất kỳ nếu chưa đặt)
          </p>
        </form>

        <!-- Form Đăng ký -->
        <form id="pg-form-reg" class="space-y-3.5 hidden">
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Họ và tên chủ nuôi *</label>
            <input id="pg-reg-name" type="text" required placeholder="Nguyễn Văn A" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input" />
          </div>
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Số điện thoại *</label>
              <input id="pg-reg-phone" type="tel" required placeholder="0912345678" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Email</label>
              <input id="pg-reg-email" type="email" placeholder="email@gmail.com" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Mật khẩu * (tối thiểu 6 ký tự)</label>
            <input id="pg-reg-pass" type="password" required placeholder="••••••••" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input" />
          </div>
          <button type="submit" class="w-full py-3 rounded-2xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white font-bold text-xs sm:text-sm shadow-md cursor-pointer clay-btn-green">
            Tạo tài khoản & Mở Hồ sơ
          </button>
        </form>
      </div>
    </div>

    <script>
      try {
        const saved = JSON.parse(localStorage.getItem('pawnest_customer') || 'null');
        if (saved && (saved.phone || saved.email)) {
          const idEl = document.getElementById('pg-login-id');
          if (idEl && !idEl.value) idEl.value = saved.phone || saved.email;
        }
      } catch (e) {}

      function switchPageAuth(tab) {
        const lTab = document.getElementById('pg-tab-login');
        const rTab = document.getElementById('pg-tab-reg');
        const lForm = document.getElementById('pg-form-login');
        const rForm = document.getElementById('pg-form-reg');
        document.getElementById('pg-auth-alert').classList.add('hidden');

        if (tab === 'login') {
          lTab.className = 'flex-1 pb-2 font-bold text-sm border-b-2 border-[#1a3d1a] text-[#1a3d1a] cursor-pointer';
          rTab.className = 'flex-1 pb-2 font-semibold text-sm border-b-2 border-transparent text-gray-400 cursor-pointer';
          lForm.classList.remove('hidden');
          rForm.classList.add('hidden');
        } else {
          rTab.className = 'flex-1 pb-2 font-bold text-sm border-b-2 border-[#1a3d1a] text-[#1a3d1a] cursor-pointer';
          lTab.className = 'flex-1 pb-2 font-semibold text-sm border-b-2 border-transparent text-gray-400 cursor-pointer';
          rForm.classList.remove('hidden');
          lForm.classList.add('hidden');
        }
      }

      document.getElementById('pg-form-login').onsubmit = async (e) => {
        e.preventDefault();
        const alertEl = document.getElementById('pg-auth-alert');
        const identifier = document.getElementById('pg-login-id').value.trim();
        const password   = document.getElementById('pg-login-pass').value.trim();
        try {
          const res = await fetch('/api/customer_auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'login', identifier, password })
          });
          const data = await res.json();
          if (data.success) {
            try {
              if (data.customer && typeof data.customer === 'object') {
                localStorage.setItem('pawnest_customer', JSON.stringify(data.customer));
              }
            } catch (e) {}
            window.location.href = '/ho-so.php';
          } else {
            alertEl.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
            alertEl.textContent = data.message || 'Đăng nhập thất bại.';
            alertEl.classList.remove('hidden');
          }
        } catch (err) {
          alertEl.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
          alertEl.textContent = 'Lỗi kết nối máy chủ.';
          alertEl.classList.remove('hidden');
        }
      };

      document.getElementById('pg-form-reg').onsubmit = async (e) => {
        e.preventDefault();
        const alertEl = document.getElementById('pg-auth-alert');
        const payload = {
          action: 'register',
          full_name: document.getElementById('pg-reg-name').value.trim(),
          phone: document.getElementById('pg-reg-phone').value.trim(),
          email: document.getElementById('pg-reg-email').value.trim(),
          password: document.getElementById('pg-reg-pass').value.trim()
        };
        try {
          const res = await fetch('/api/customer_auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
          const data = await res.json();
          if (data.success) {
            try {
              if (data.customer && typeof data.customer === 'object') {
                localStorage.setItem('pawnest_customer', JSON.stringify(data.customer));
              }
            } catch (e) {}
            window.location.href = '/ho-so.php';
          } else {
            alertEl.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
            alertEl.textContent = data.message || 'Đăng ký thất bại.';
            alertEl.classList.remove('hidden');
          }
        } catch (err) {
          alertEl.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
          alertEl.textContent = 'Lỗi kết nối máy chủ.';
          alertEl.classList.remove('hidden');
        }
      };
    </script>

  <?php else:
    // ĐÃ ĐĂNG NHẬP: NẠP TOÀN BỘ DỮ LIỆU HỒ SƠ KHÁCH HÀNG
    $pets            = $custRepo->getPets($customerId);
    $appointments    = $custRepo->getAppointments($customerId);
    $orders          = $custRepo->getShopOrders((string)$customer['phone'], $customerId);
    $activePromos    = $custRepo->getActivePromos();
    $unreadNotifs    = $notifRepo->countUnreadForCustomer($customerId);
    $notifFilter     = $_GET['nfilter'] ?? 'all';
    $allCustNotifs   = $notifRepo->findForCustomer(
        $customerId,
        80,
        $notifFilter === 'unread',
        in_array($notifFilter, ['appointments', 'orders', 'promo'], true) ? $notifFilter : null
    );

    $upcomingApps = count(array_filter($appointments, fn($a) => in_array($a['status'], ['pending', 'confirmed'], true)));
    $totalSpentApps = array_sum(array_map(
        fn($a) => ($a['status'] === 'done' || $a['payment_status'] === 'paid') ? (float)$a['total_price'] : 0,
        $appointments
    ));
    $totalSpentOrders = array_sum(array_map(fn($o) => (float)$o['total_amount'], $orders));
    $totalSpent = $totalSpentApps + $totalSpentOrders;

    $appFilter = $_GET['app_status'] ?? 'all';
    $filteredAppointments = $appFilter === 'all'
        ? $appointments
        : array_values(array_filter($appointments, fn($a) => $a['status'] === $appFilter));
  ?>
    <!-- Đồng bộ tên & thông tin mới nhất vào localStorage cho Header -->
    <script>
      try {
        localStorage.setItem('pawnest_customer', JSON.stringify(<?= json_encode([
            'id'    => (int)$customer['id'],
            'name'  => $customer['full_name'],
            'phone' => $customer['phone'],
            'email' => $customer['email'] ?? ''
        ], JSON_UNESCAPED_UNICODE) ?>));
      } catch (e) {}
    </script>

    <!-- Header Profile Banner -->
    <div class="clay-card p-6 sm:p-8 bg-gradient-to-r from-[#1a3d1a] via-[#245224] to-[#2e632e] text-white mb-6 relative overflow-hidden">
      <div class="relative z-10 flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
        <div class="flex items-center gap-4">
          <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-3xl bg-white/15 backdrop-blur-md border-2 border-white/30 flex items-center justify-center text-3xl font-extrabold text-amber-300 shrink-0 shadow-lg">
            <?= e(mb_strtoupper(mb_substr($customer['full_name'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
          </div>
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="font-serif-display text-2xl sm:text-3xl text-white leading-tight"><?= e($customer['full_name']) ?></h1>
              <span class="px-2.5 py-0.5 rounded-full bg-emerald-400/20 border border-emerald-300/40 text-emerald-200 text-[10px] font-bold">
                ✓ Thành viên PawNest
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-emerald-100 mt-1.5">
              <span>📱 <?= e($customer['phone']) ?></span>
              <?php if (!empty($customer['email'])): ?>
                <span>✉️ <?= e($customer['email']) ?></span>
              <?php endif; ?>
              <?php if (!empty($customer['created_at'])): ?>
                <span>🗓️ Tham gia: <?= date('d/m/Y', strtotime($customer['created_at'])) ?></span>
              <?php endif; ?>
            </div>
            <?php if (!empty($customer['address'])): ?>
              <p class="text-[11px] text-emerald-200/90 mt-1">📍 <?= e($customer['address']) ?></p>
            <?php endif; ?>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
          <a href="/dat-lich.php" class="px-4 py-2.5 rounded-full bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-xs shadow-md transition-all">
            + Đặt lịch mới
          </a>
          <button type="button" onclick="openPetModal()" class="px-4 py-2.5 rounded-full bg-white text-[#1a3d1a] hover:bg-emerald-50 font-bold text-xs shadow-sm cursor-pointer transition-all">
            🐾 + Thêm bé cưng
          </button>
          <button type="button" onclick="logoutCustomerFromProfile()" class="px-4 py-2.5 rounded-full bg-white/15 hover:bg-red-500/80 text-white font-semibold text-xs border border-white/25 cursor-pointer transition-all">
            Đăng xuất
          </button>
        </div>
      </div>
    </div>

    <!-- Thông báo thao tác -->
    <?php if ($message): ?>
      <div class="p-4 rounded-2xl mb-6 text-xs sm:text-sm font-semibold flex items-center gap-2 <?= $messageType === 'success' ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200' ?>">
        <span><?= $messageType === 'success' ? '✅' : '⚠️' ?></span>
        <span><?= e($message) ?></span>
      </div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
      <a href="?tab=pets" class="clay-card p-4 sm:p-5 bg-white hover:-translate-y-0.5 transition-all">
        <span class="text-[11px] font-bold text-gray-500 uppercase">Hồ sơ Bé cưng</span>
        <div class="text-2xl sm:text-3xl font-extrabold text-[#1a3d1a] mt-1"><?= count($pets) ?> <span class="text-xs font-normal text-gray-400">bé</span></div>
        <p class="text-[11px] text-emerald-700 mt-1 font-semibold">Quản lý hồ sơ sức khỏe →</p>
      </a>
      <a href="?tab=appointments" class="clay-card p-4 sm:p-5 bg-white hover:-translate-y-0.5 transition-all">
        <span class="text-[11px] font-bold text-gray-500 uppercase">Lịch hẹn khám & Spa</span>
        <div class="text-2xl sm:text-3xl font-extrabold text-[#E86A10] mt-1"><?= count($appointments) ?> <span class="text-xs font-normal text-gray-400">lịch</span></div>
        <p class="text-[11px] text-amber-700 mt-1 font-semibold"><?= $upcomingApps ?> lịch sắp tới / chờ duyệt</p>
      </a>
      <a href="?tab=orders" class="clay-card p-4 sm:p-5 bg-white hover:-translate-y-0.5 transition-all">
        <span class="text-[11px] font-bold text-gray-500 uppercase">Đơn hàng Cửa hàng</span>
        <div class="text-2xl sm:text-3xl font-extrabold text-blue-700 mt-1"><?= count($orders) ?> <span class="text-xs font-normal text-gray-400">đơn</span></div>
        <p class="text-[11px] text-blue-600 mt-1 font-semibold">Xem lịch sử mua hàng →</p>
      </a>
      <div class="clay-card p-4 sm:p-5 bg-white">
        <span class="text-[11px] font-bold text-gray-500 uppercase">Chi tiêu tích lũy</span>
        <div class="text-xl sm:text-2xl font-extrabold text-[#1a3d1a] mt-1"><?= format_currency($totalSpent) ?></div>
        <p class="text-[11px] text-gray-400 mt-1">Bao gồm dịch vụ & mua sắm</p>
      </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex flex-wrap items-center gap-2 mb-6 bg-white/80 p-2 rounded-2xl border border-[#1a3d1a]/10 shadow-2xs">
      <?php
        $tabs = [
            'overview'      => '🏠 Tổng quan & Voucher',
            'notifications' => '🔔 Thông báo' . ($unreadNotifs > 0 ? " ({$unreadNotifs})" : ''),
            'pets'          => '🐾 Bé cưng (' . count($pets) . ')',
            'appointments'  => '📅 Lịch hẹn (' . count($appointments) . ')',
            'orders'        => '🛍️ Đơn hàng (' . count($orders) . ')',
            'settings'      => '⚙️ Thông tin & Mật khẩu',
        ];
        foreach ($tabs as $tKey => $tLabel):
          $isCurr = $activeTab === $tKey;
      ?>
        <a href="?tab=<?= $tKey ?>" class="px-4 py-2 rounded-xl text-xs font-bold transition-all <?= $isCurr ? 'bg-[#1a3d1a] text-white shadow-sm' : 'text-gray-600 hover:bg-emerald-50 hover:text-[#1a3d1a]' ?>">
          <?= e($tLabel) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <!-- ==================== TAB 1: TỔNG QUAN & VOUCHER ==================== -->
    <?php if ($activeTab === 'overview'): ?>
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
          <!-- Thông báo mới nhất -->
          <div class="clay-card p-6 bg-white">
            <div class="flex items-center justify-between mb-4">
              <h2 class="text-base font-bold text-[#1a3d1a]">
                🔔 Thông báo gần đây
                <?php if ($unreadNotifs > 0): ?>
                  <span class="ml-1.5 px-2 py-0.5 rounded-full bg-red-600 text-white text-[10px] font-bold"><?= $unreadNotifs ?> mới</span>
                <?php endif; ?>
              </h2>
              <a href="?tab=notifications" class="text-xs font-bold text-[#E86A10] hover:underline">Mở hộp thư →</a>
            </div>
            <?php $overviewNotifs = $notifFilter === 'all' ? array_slice($allCustNotifs, 0, 3) : array_slice($notifRepo->findForCustomer($customerId, 3), 0, 3); ?>
            <?php if (empty($overviewNotifs)): ?>
              <p class="text-xs text-gray-400 italic">Bạn chưa có thông báo nào.</p>
            <?php else: ?>
              <div class="space-y-2.5">
                <?php foreach ($overviewNotifs as $nf): ?>
                  <a href="<?= e($nf['target_url'] ?: '?tab=notifications') ?>" class="block p-3 rounded-2xl border transition-all <?= !$nf['is_read'] ? 'bg-[#EFFDF0] border-emerald-200' : 'bg-gray-50/70 border-gray-100 hover:bg-gray-50' ?>">
                    <div class="flex items-start justify-between gap-2">
                      <div class="flex items-center gap-2">
                        <span><?= e($nf['icon']) ?></span>
                        <span class="font-bold text-xs text-[#1a3d1a]"><?= e($nf['title']) ?></span>
                        <?php if (!$nf['is_read']): ?>
                          <span class="w-2 h-2 rounded-full bg-[#E86A10]"></span>
                        <?php endif; ?>
                      </div>
                      <span class="text-[10px] text-gray-400 shrink-0"><?= e($nf['relative_time']) ?></span>
                    </div>
                    <p class="text-[11px] text-gray-600 mt-1 line-clamp-2"><?= e($nf['message'] ?? '') ?></p>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <!-- Lịch hẹn gần nhất -->
          <div class="clay-card p-6 bg-white">
            <div class="flex items-center justify-between mb-4">
              <h2 class="text-base font-bold text-[#1a3d1a]">📅 Lịch hẹn gần đây</h2>
              <a href="?tab=appointments" class="text-xs font-bold text-[#E86A10] hover:underline">Xem tất cả →</a>
            </div>
            <?php if (empty($appointments)): ?>
              <div class="text-center py-8 text-gray-400 text-xs">
                <p class="mb-3">Bạn chưa có lịch hẹn nào tại PawNest.</p>
                <a href="/dat-lich.php" class="inline-block px-4 py-2 rounded-full bg-[#E86A10] text-white font-bold">Đặt lịch ngay →</a>
              </div>
            <?php else: ?>
              <div class="space-y-3">
                <?php foreach (array_slice($appointments, 0, 3) as $app): ?>
                  <div class="p-4 rounded-2xl bg-[#EFFDF0]/70 border border-emerald-100 flex flex-wrap items-center justify-between gap-3">
                    <div>
                      <div class="flex items-center gap-2">
                        <span class="font-bold text-xs text-[#1a3d1a]">#<?= $app['id'] ?> • <?= e($app['pet_name']) ?></span>
                        <span class="text-[11px] text-gray-500"><?= date('H:i d/m/Y', strtotime($app['start_at'])) ?></span>
                      </div>
                      <p class="text-xs text-gray-700 font-semibold mt-1"><?= e($app['service_name']) ?></p>
                    </div>
                    <div class="text-right">
                      <div class="font-extrabold text-sm text-[#E86A10]"><?= format_currency($app['total_price']) ?></div>
                      <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-white border border-gray-200 text-gray-700"><?= e($app['status']) ?></span>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <!-- Bé cưng của bạn -->
          <div class="clay-card p-6 bg-white">
            <div class="flex items-center justify-between mb-4">
              <h2 class="text-base font-bold text-[#1a3d1a]">🐾 Gia đình bé cưng</h2>
              <a href="?tab=pets" class="text-xs font-bold text-[#E86A10] hover:underline">Quản lý chi tiết →</a>
            </div>
            <?php if (empty($pets)): ?>
              <div class="text-center py-6 text-gray-400 text-xs">
                <p class="mb-3">Chưa có hồ sơ bé cưng nào.</p>
                <button type="button" onclick="openPetModal()" class="px-4 py-2 rounded-full bg-[#1a3d1a] text-white font-bold cursor-pointer">+ Thêm bé cưng ngay</button>
              </div>
            <?php else: ?>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <?php foreach ($pets as $pet):
                  $petEmoji = match ($pet['species']) {
                      'Mèo' => '🐱',
                      'Thỏ' => '🐰',
                      default => '🐶',
                  };
                ?>
                  <div class="p-4 rounded-2xl bg-amber-50/60 border border-amber-100 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                      <div class="w-10 h-10 rounded-xl bg-white flex items-center justify-center text-xl shadow-2xs"><?= $petEmoji ?></div>
                      <div>
                        <div class="font-bold text-sm text-[#1a3d1a]"><?= e($pet['name']) ?></div>
                        <div class="text-[11px] text-gray-500">
                          <?= e($pet['species']) ?><?= !empty($pet['breed']) ? ' • ' . e($pet['breed']) : '' ?>
                          <?= !empty($pet['weight_kg']) ? ' • ' . $pet['weight_kg'] . ' kg' : '' ?>
                        </div>
                      </div>
                    </div>
                    <a href="/dat-lich.php?pet=<?= urlencode($pet['name']) ?>" class="px-3 py-1.5 rounded-full bg-[#1a3d1a] text-white text-[10px] font-bold">Đặt lịch</a>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Cột phải: Kho Voucher đang hoạt động -->
        <div class="clay-card p-6 bg-white space-y-4">
          <h2 class="text-base font-bold text-[#1a3d1a]">🎟️ Kho Mã Giảm Giá Hiện Có</h2>
          <p class="text-[11px] text-gray-500">Sao chép và nhập vào bước đặt lịch hẹn hoặc thanh toán cửa hàng.</p>
          <div class="space-y-2.5">
            <?php if (empty($activePromos)): ?>
              <p class="text-xs text-gray-400 italic">Hiện chưa có mã ưu đãi nào.</p>
            <?php else: ?>
              <?php foreach ($activePromos as $pr):
                $scopeLabel = match ($pr['applies_to']) {
                    'service' => 'Dịch vụ',
                    'product' => 'Cửa hàng',
                    default   => 'Tất cả',
                };
              ?>
                <div class="p-3.5 rounded-2xl bg-[#FFF7ED] border border-amber-200 space-y-1.5">
                  <div class="flex items-center justify-between gap-2">
                    <span class="px-2.5 py-0.5 rounded-lg bg-white border border-amber-300 font-mono font-extrabold text-[#E86A10] text-xs"><?= e($pr['code']) ?></span>
                    <button type="button" onclick="copyVoucherCode('<?= e($pr['code']) ?>', this)" class="px-2.5 py-1 rounded-lg bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white text-[10px] font-bold cursor-pointer">
                      Sao chép
                    </button>
                  </div>
                  <p class="text-[11px] text-gray-700 leading-snug"><?= e($pr['description'] ?: 'Ưu đãi thành viên PawNest') ?></p>
                  <div class="flex items-center justify-between text-[10px] text-gray-500">
                    <span>Áp dụng: <strong><?= $scopeLabel ?></strong></span>
                    <span>Đơn từ <?= number_format((float)$pr['min_order_amount'], 0, ',', '.') ?>đ</span>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

    <!-- ==================== TAB 2: TRUNG TÂM THÔNG BÁO ==================== -->
    <?php elseif ($activeTab === 'notifications'): ?>
      <div class="clay-card p-6 bg-white space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-lg font-bold text-[#1a3d1a]">
              🔔 Trung Tâm Thông Báo
              <?php if ($unreadNotifs > 0): ?>
                <span class="ml-1.5 px-2.5 py-0.5 rounded-full bg-red-600 text-white text-xs font-extrabold"><?= $unreadNotifs ?> chưa đọc</span>
              <?php endif; ?>
            </h2>
            <p class="text-xs text-gray-500">Theo dõi lịch hẹn khám & spa, xác nhận thanh toán VietQR, đơn hàng cửa hàng và ưu đãi thành viên.</p>
          </div>
          <?php if ($unreadNotifs > 0): ?>
            <form method="POST" action="?tab=notifications">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <input type="hidden" name="action" value="mark_all_notifs_read">
              <button type="submit" class="px-4 py-2 rounded-xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white text-xs font-bold cursor-pointer shadow-xs">
                ✓ Đánh dấu tất cả đã đọc
              </button>
            </form>
          <?php endif; ?>
        </div>

        <!-- Bộ lọc thông báo -->
        <div class="flex flex-wrap items-center gap-2 text-xs">
          <?php
            $nFilters = [
                'all'          => 'Tất cả',
                'unread'       => 'Chưa đọc (' . $unreadNotifs . ')',
                'appointments' => '📅 Lịch hẹn & Nhắc lịch',
                'orders'       => '🛍️ Đơn hàng & Thanh toán',
                'promo'        => '🎟️ Ưu đãi & Hệ thống',
            ];
            foreach ($nFilters as $nfKey => $nfLabel):
              $nfActive = ($notifFilter === $nfKey);
          ?>
            <a href="?tab=notifications&nfilter=<?= $nfKey ?>" class="px-3.5 py-1.5 rounded-full font-semibold transition-all <?= $nfActive ? 'bg-[#E86A10] text-white shadow-xs' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?>">
              <?= e($nfLabel) ?>
            </a>
          <?php endforeach; ?>
        </div>

        <?php if (empty($allCustNotifs)): ?>
          <div class="text-center py-12 text-gray-400">
            <div class="text-4xl mb-2">📭</div>
            <p class="text-sm font-semibold">Không có thông báo nào trong mục này.</p>
          </div>
        <?php else: ?>
          <div class="space-y-3">
            <?php foreach ($allCustNotifs as $nf):
              $isUnread = ((int)$nf['is_read'] === 0);
            ?>
              <div class="p-4 sm:p-5 rounded-3xl border transition-all flex flex-col sm:flex-row sm:items-center justify-between gap-4 <?= $isUnread ? 'bg-[#EFFDF0]/85 border-emerald-300 shadow-xs' : 'bg-white border-gray-200' ?>">
                <div class="flex items-start gap-3.5 flex-1">
                  <div class="w-11 h-11 rounded-2xl flex items-center justify-center text-xl shrink-0 <?= $isUnread ? 'bg-white border-2 border-emerald-200 shadow-2xs' : 'bg-gray-100' ?>">
                    <?= e($nf['icon']) ?>
                  </div>
                  <div class="space-y-1 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                      <h3 class="font-bold text-sm text-[#1a3d1a]"><?= e($nf['title']) ?></h3>
                      <?php if ($isUnread): ?>
                        <span class="px-2 py-0.5 rounded-full bg-[#E86A10] text-white text-[10px] font-bold">Mới</span>
                      <?php endif; ?>
                      <span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-[10px] font-semibold"><?= e($nf['type_label']) ?></span>
                      <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[10px] font-bold uppercase"><?= e($nf['channel']) ?></span>
                    </div>
                    <p class="text-xs text-gray-700 leading-relaxed"><?= e($nf['message'] ?? '') ?></p>
                    <div class="flex flex-wrap items-center gap-3 text-[11px] text-gray-400 pt-0.5">
                      <span>🕒 <?= e($nf['relative_time']) ?> (<?= date('H:i d/m/Y', strtotime((string)$nf['sent_at'])) ?>)</span>
                      <?php if (!empty($nf['pet_name'])): ?>
                        <span>• 🐾 Bé <?= e($nf['pet_name']) ?></span>
                      <?php endif; ?>
                      <?php if (!empty($nf['order_code'])): ?>
                        <span>• 📦 Mã đơn <?= e($nf['order_code']) ?></span>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>

                <div class="flex flex-wrap sm:flex-col items-end gap-2 shrink-0">
                  <?php if (!empty($nf['target_url']) && $nf['target_url'] !== '/ho-so.php?tab=notifications'): ?>
                    <a href="<?= e($nf['target_url']) ?>" class="px-3 py-1.5 rounded-xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white text-[11px] font-bold">
                      Xem chi tiết →
                    </a>
                  <?php endif; ?>
                  <div class="flex items-center gap-1.5">
                    <?php if ($isUnread): ?>
                      <form method="POST" action="?tab=notifications&nfilter=<?= e($notifFilter) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="mark_notif_read">
                        <input type="hidden" name="notification_id" value="<?= (int)$nf['id'] ?>">
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-100 hover:bg-emerald-200 text-[#1a3d1a] text-[11px] font-bold cursor-pointer">
                          ✓ Đã đọc
                        </button>
                      </form>
                    <?php endif; ?>
                    <form method="POST" action="?tab=notifications&nfilter=<?= e($notifFilter) ?>" onsubmit="return confirm('Xóa thông báo này?');">
                      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                      <input type="hidden" name="action" value="delete_notif">
                      <input type="hidden" name="notification_id" value="<?= (int)$nf['id'] ?>">
                      <button type="submit" class="px-2.5 py-1 rounded-lg bg-gray-100 hover:bg-red-50 text-red-600 text-[11px] font-semibold cursor-pointer">
                        Xóa
                      </button>
                    </form>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    <!-- ==================== TAB 3: QUẢN LÝ BÉ CƯNG ==================== -->
    <?php elseif ($activeTab === 'pets'): ?>
      <div class="clay-card p-6 bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
          <div>
            <h2 class="text-lg font-bold text-[#1a3d1a]">🐾 Hồ Sơ Bé Cưng Của Bạn</h2>
            <p class="text-xs text-gray-500">Lưu giữ cân nặng, giống loài và lưu ý sức khỏe để bác sĩ chăm sóc chuẩn xác hơn.</p>
          </div>
          <button type="button" onclick="openPetModal()" class="px-4 py-2.5 rounded-full bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-xs shadow-sm cursor-pointer">
            + Thêm bé cưng mới
          </button>
        </div>

        <?php if (empty($pets)): ?>
          <div class="text-center py-12 text-gray-400">
            <div class="text-4xl mb-2">🐶🐱</div>
            <p class="text-sm font-semibold">Bạn chưa lưu hồ sơ bé cưng nào.</p>
          </div>
        <?php else: ?>
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            <?php foreach ($pets as $pet):
              $petEmoji = match ($pet['species']) {
                  'Mèo' => '🐱',
                  'Thỏ' => '🐰',
                  default => '🐶',
              };
            ?>
              <div class="p-5 rounded-3xl bg-[#EFFDF0]/70 border border-emerald-200 flex flex-col justify-between space-y-4">
                <div>
                  <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                      <div class="w-12 h-12 rounded-2xl bg-white border border-emerald-100 flex items-center justify-center text-2xl shadow-2xs">
                        <?= $petEmoji ?>
                      </div>
                      <div>
                        <h3 class="font-bold text-base text-[#1a3d1a]"><?= e($pet['name']) ?></h3>
                        <span class="text-xs text-gray-600"><?= e($pet['species']) ?><?= !empty($pet['breed']) ? ' • ' . e($pet['breed']) : '' ?></span>
                      </div>
                    </div>
                    <span class="px-2 py-0.5 rounded-full bg-white text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                      <?= (int)$pet['visit_count'] ?> lượt khám
                    </span>
                  </div>

                  <div class="mt-4 grid grid-cols-2 gap-2 text-xs bg-white/80 p-3 rounded-2xl border border-emerald-100">
                    <div>
                      <span class="text-[10px] text-gray-400 block">Cân nặng</span>
                      <strong class="text-[#1a3d1a]"><?= !empty($pet['weight_kg']) ? $pet['weight_kg'] . ' kg' : 'Chưa rõ' ?></strong>
                    </div>
                    <div>
                      <span class="text-[10px] text-gray-400 block">Ngày sinh</span>
                      <strong class="text-[#1a3d1a]"><?= !empty($pet['birth_date']) ? date('d/m/Y', strtotime($pet['birth_date'])) : 'Chưa rõ' ?></strong>
                    </div>
                  </div>

                  <?php if (!empty($pet['note'])): ?>
                    <p class="mt-3 text-[11px] text-gray-600 italic bg-white/60 p-2.5 rounded-xl">📝 <?= e($pet['note']) ?></p>
                  <?php endif; ?>
                </div>

                <div class="flex items-center gap-2 pt-2 border-t border-emerald-200/60">
                  <a href="/dat-lich.php?pet=<?= urlencode($pet['name']) ?>" class="flex-1 py-2 rounded-xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white text-center font-bold text-[11px]">
                    📅 Đặt lịch
                  </a>
                  <button type="button" onclick='openPetModal(<?= json_encode($pet, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)' class="px-3 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 font-bold text-[11px] cursor-pointer">
                    ✏️ Sửa
                  </button>
                  <form method="POST" action="?tab=pets" class="inline" onsubmit="return confirm('Xóa hồ sơ bé <?= e(addslashes($pet['name'])) ?>?');">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="delete_pet">
                    <input type="hidden" name="pet_id" value="<?= (int)$pet['id'] ?>">
                    <button type="submit" class="px-3 py-2 rounded-xl bg-white hover:bg-red-50 text-red-600 border border-gray-200 font-bold text-[11px] cursor-pointer">
                      🗑️
                    </button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    <!-- ==================== TAB 3: LỊCH SỬ LỊCH HẸN ==================== -->
    <?php elseif ($activeTab === 'appointments'): ?>
      <div class="clay-card p-6 bg-white space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <h2 class="text-lg font-bold text-[#1a3d1a]">📅 Lịch Sử Đặt Lịch Hẹn</h2>
          <div class="flex flex-wrap items-center gap-1.5 text-xs">
            <?php
              $filters = ['all' => 'Tất cả', 'pending' => 'Chờ duyệt', 'confirmed' => 'Đã duyệt', 'done' => 'Hoàn thành', 'cancelled' => 'Đã hủy'];
              foreach ($filters as $fk => $fl):
            ?>
              <a href="?tab=appointments&app_status=<?= $fk ?>" class="px-3 py-1.5 rounded-full font-semibold <?= $appFilter === $fk ? 'bg-[#1a3d1a] text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?>">
                <?= $fl ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <?php if (empty($filteredAppointments)): ?>
          <div class="text-center py-12 text-gray-400 text-xs">
            <p class="mb-3">Không có lịch hẹn nào trong mục này.</p>
            <a href="/dat-lich.php" class="inline-block px-5 py-2.5 rounded-full bg-[#E86A10] text-white font-bold">+ Đặt lịch mới</a>
          </div>
        <?php else: ?>
          <div class="space-y-4">
            <?php foreach ($filteredAppointments as $app):
              $statusMeta = match ($app['status']) {
                  'pending'   => ['bg-amber-50 text-amber-800 border-amber-200', '⏳ Chờ xác nhận'],
                  'confirmed' => ['bg-emerald-50 text-emerald-800 border-emerald-200', '✓ Đã xác nhận'],
                  'done'      => ['bg-blue-50 text-blue-800 border-blue-200', '🎉 Đã hoàn thành'],
                  'cancelled' => ['bg-red-50 text-red-700 border-red-200', '✕ Đã hủy'],
                  default     => ['bg-gray-100 text-gray-700 border-gray-200', $app['status']],
              };
            ?>
              <div class="p-5 rounded-3xl border border-gray-200 bg-gray-50/40 space-y-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <div class="flex flex-wrap items-center gap-2">
                      <span class="font-mono font-extrabold text-sm text-[#1a3d1a]">#<?= (int)$app['id'] ?></span>
                      <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border <?= $statusMeta[0] ?>"><?= $statusMeta[1] ?></span>
                      <span class="text-xs font-semibold text-gray-600">🐾 Bé <?= e($app['pet_name']) ?> (<?= e($app['pet_species']) ?>)</span>
                    </div>
                    <div class="text-xs text-gray-500 mt-1">
                      🕒 <strong><?= date('H:i', strtotime($app['start_at'])) ?></strong> ngày <strong><?= date('d/m/Y', strtotime($app['start_at'])) ?></strong>
                      • Tổng thời lượng: <strong><?= (int)$app['total_duration'] ?> phút</strong>
                      • Phụ trách: <strong><?= e($app['staff_name']) ?></strong>
                    </div>
                  </div>

                  <div class="text-right">
                    <div class="text-base font-extrabold text-[#E86A10]"><?= format_currency($app['total_price']) ?></div>
                    <?php if (!empty($app['discount_code']) && (float)$app['discount_amount'] > 0): ?>
                      <div class="text-[11px] text-emerald-700 font-semibold">
                        <span class="line-through text-gray-400"><?= format_currency($app['subtotal_price']) ?></span>
                        • Mã <strong><?= e($app['discount_code']) ?></strong> (-<?= format_currency($app['discount_amount']) ?>)
                      </div>
                    <?php endif; ?>
                  </div>
                </div>

                <!-- Danh sách các dịch vụ trong lịch -->
                <div class="flex flex-wrap gap-1.5">
                  <?php foreach ($app['services'] as $svc): ?>
                    <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-white border border-emerald-200 text-xs font-semibold text-[#1a3d1a]">
                      ✓ <?= e($svc['service_name']) ?> (<?= number_format((float)$svc['price'], 0, ',', '.') ?>đ)
                    </span>
                  <?php endforeach; ?>
                </div>

                <?php if (!empty($app['note'])): ?>
                  <p class="text-[11px] text-gray-500 italic">📝 Ghi chú: <?= e($app['note']) ?></p>
                <?php endif; ?>

                <?php if (!empty($app['review_id'])): ?>
                  <div class="p-3 rounded-2xl bg-amber-50/70 border border-amber-200 text-xs">
                    <span class="font-bold text-[#E86A10]"><?= str_repeat('★', (int)$app['review_rating']) ?></span>
                    <span class="text-gray-700 italic ml-1">"<?= e($app['review_content']) ?>"</span>
                  </div>
                <?php endif; ?>

                <!-- Action Bar -->
                <div class="pt-2 border-t border-gray-200/70 flex flex-wrap items-center justify-between gap-2 text-xs">
                  <div>
                    <?php if (($app['payment_method'] ?? '') === 'bank_transfer'): ?>
                      <span class="font-semibold <?= ($app['payment_status'] ?? '') === 'paid' ? 'text-emerald-700' : 'text-blue-700' ?>">
                        📱 QR Ngân hàng • <?= ($app['payment_status'] ?? '') === 'paid' ? 'Đã thanh toán' : 'Chờ thanh toán' ?>
                      </span>
                    <?php else: ?>
                      <span class="text-gray-500 font-semibold">🏪 Thanh toán tại quán</span>
                    <?php endif; ?>
                  </div>

                  <div class="flex flex-wrap items-center gap-2">
                    <?php if (($app['payment_method'] ?? '') === 'bank_transfer' && ($app['payment_status'] ?? '') !== 'paid' && $app['status'] !== 'cancelled'): ?>
                      <button type="button" onclick="openQrModal('<?= e(addslashes($app['pet_name'])) ?>', '<?= e(addslashes($app['service_name'])) ?>', <?= (int)$app['id'] ?>, <?= (float)$app['total_price'] ?>)" class="px-3 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-[11px] cursor-pointer">
                        📱 Quét QR thanh toán
                      </button>
                    <?php endif; ?>

                    <?php if ($app['status'] === 'done' && empty($app['review_id'])): ?>
                      <button type="button" onclick="openReviewModal(<?= (int)$app['id'] ?>, '<?= e(addslashes($app['pet_name'])) ?>', '<?= e(addslashes($app['service_name'])) ?>')" class="px-3 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold text-[11px] cursor-pointer">
                        ⭐ Đánh giá dịch vụ
                      </button>
                    <?php endif; ?>

                    <?php if (!empty($app['service_ids_csv'])): ?>
                      <a href="/dat-lich.php?service_ids=<?= e($app['service_ids_csv']) ?>&pet=<?= urlencode($app['pet_name']) ?>" class="px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-[#1a3d1a] font-bold text-[11px]">
                        🔁 Đặt lại
                      </a>
                    <?php endif; ?>

                    <?php if ($app['status'] === 'pending'): ?>
                      <form method="POST" action="?tab=appointments" class="inline" onsubmit="return confirm('Bạn chắc chắn muốn hủy lịch hẹn #<?= (int)$app['id'] ?>?');">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="cancel_appointment">
                        <input type="hidden" name="appointment_id" value="<?= (int)$app['id'] ?>">
                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-red-50 hover:bg-red-100 text-red-600 font-bold text-[11px] cursor-pointer">
                          ✕ Hủy lịch
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    <!-- ==================== TAB 4: ĐƠN HÀNG CỬA HÀNG ==================== -->
    <?php elseif ($activeTab === 'orders'): ?>
      <div class="clay-card p-6 bg-white space-y-5">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-lg font-bold text-[#1a3d1a]">🛍️ Lịch Sử Mua Sắm Tại Cửa Hàng</h2>
            <p class="text-xs text-gray-500">Các đơn hàng thuốc, thức ăn & phụ kiện liên kết với số điện thoại <?= e($customer['phone']) ?></p>
          </div>
          <a href="/cua-hang.php" class="px-4 py-2 rounded-full bg-[#E86A10] text-white font-bold text-xs">Mua sắm ngay →</a>
        </div>

        <?php if (empty($orders)): ?>
          <div class="text-center py-12 text-gray-400 text-xs">
            <p>Bạn chưa có đơn hàng nào từ cửa hàng PawNest.</p>
          </div>
        <?php else: ?>
          <div class="space-y-3">
            <?php foreach ($orders as $ord): ?>
              <div class="p-4 rounded-2xl border border-gray-200 bg-gray-50/40 flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-3.5">
                  <div class="w-14 h-14 rounded-xl overflow-hidden bg-white border border-gray-200 shrink-0">
                    <img src="<?= e($ord['product_image'] ?: '/assets/img/services/default-pet.jpg') ?>" onerror="this.src='/assets/img/services/default-pet.jpg'" class="w-full h-full object-cover" />
                  </div>
                  <div>
                    <div class="flex items-center gap-2">
                      <span class="font-mono font-extrabold text-xs text-[#1a3d1a]"><?= e($ord['order_code']) ?></span>
                      <span class="text-[11px] text-gray-400"><?= date('H:i d/m/Y', strtotime($ord['created_at'])) ?></span>
                    </div>
                    <h4 class="font-bold text-sm text-gray-900 mt-0.5"><?= e($ord['product_name']) ?></h4>
                    <div class="text-xs text-gray-500">
                      Số lượng: <strong><?= (int)$ord['quantity'] ?> <?= e($ord['product_unit'] ?: '') ?></strong>
                      • Giao tại: <?= e($ord['customer_address'] ?: 'Nhận tại quầy') ?>
                    </div>
                  </div>
                </div>

                <div class="text-right space-y-1">
                  <div class="font-extrabold text-base text-[#E86A10]"><?= format_currency($ord['total_amount']) ?></div>
                  <?php if (!empty($ord['discount_code']) && (float)$ord['discount_amount'] > 0): ?>
                    <div class="text-[11px] text-emerald-700 font-semibold">
                      Mã <?= e($ord['discount_code']) ?> (-<?= format_currency($ord['discount_amount']) ?>)
                    </div>
                  <?php endif; ?>
                  <?php if (($ord['payment_method'] ?? '') === 'bank_transfer' && ($ord['payment_status'] ?? '') !== 'paid'): ?>
                    <button type="button" onclick="openQrModal('Don<?= e(addslashes($ord['order_code'])) ?>', '<?= e(addslashes($ord['product_name'])) ?>', '<?= e(addslashes($ord['order_code'])) ?>', <?= (float)$ord['total_amount'] ?>, 'PawNest DH <?= e(addslashes($ord['order_code'])) ?>')" class="px-3 py-1 rounded-lg bg-blue-600 text-white font-bold text-[11px] cursor-pointer">
                      📱 Quét QR thanh toán
                    </button>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    <!-- ==================== TAB 5: CÀI ĐẶT & ĐỔI MẬT KHẨU ==================== -->
    <?php elseif ($activeTab === 'settings'): ?>
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Form thông tin cá nhân -->
        <div class="clay-card p-6 bg-white">
          <h2 class="text-base font-bold text-[#1a3d1a] mb-1">👤 Thông tin cá nhân</h2>
          <p class="text-xs text-gray-500 mb-4">Cập nhật họ tên, email và địa chỉ nhận hàng mặc định</p>

          <form method="POST" action="?tab=settings" class="space-y-4 text-xs">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="action" value="update_profile">

            <div>
              <label class="block font-semibold text-gray-700 mb-1">Họ và tên *</label>
              <input type="text" name="full_name" required value="<?= e($customer['full_name']) ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block font-semibold text-gray-700 mb-1">Số điện thoại (tài khoản chính)</label>
                <input type="text" value="<?= e($customer['phone']) ?>" disabled class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 bg-gray-100 text-gray-500 cursor-not-allowed">
              </div>
              <div>
                <label class="block font-semibold text-gray-700 mb-1">Email</label>
                <input type="email" name="email" value="<?= e($customer['email'] ?? '') ?>" placeholder="email@gmail.com" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none">
              </div>
            </div>

            <div>
              <label class="block font-semibold text-gray-700 mb-1">Địa chỉ liên hệ / giao hàng</label>
              <input type="text" name="address" value="<?= e($customer['address'] ?? '') ?>" placeholder="Số nhà, đường, quận/huyện, TP.HCM" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none">
            </div>

            <button type="submit" class="w-full py-3 rounded-2xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white font-bold text-xs shadow-sm cursor-pointer">
              Lưu thay đổi hồ sơ
            </button>
          </form>
        </div>

        <!-- Form đổi mật khẩu -->
        <div class="clay-card p-6 bg-white">
          <h2 class="text-base font-bold text-[#1a3d1a] mb-1">🔒 Đổi mật khẩu bảo mật</h2>
          <p class="text-xs text-gray-500 mb-4">Mật khẩu mới cần tối thiểu 6 ký tự</p>

          <form method="POST" action="?tab=settings" class="space-y-4 text-xs">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="action" value="change_password">

            <div>
              <label class="block font-semibold text-gray-700 mb-1">Mật khẩu hiện tại *</label>
              <input type="password" name="current_password" required placeholder="••••••••" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none">
            </div>

            <div>
              <label class="block font-semibold text-gray-700 mb-1">Mật khẩu mới *</label>
              <input type="password" name="new_password" required minlength="6" placeholder="Tối thiểu 6 ký tự" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none">
            </div>

            <div>
              <label class="block font-semibold text-gray-700 mb-1">Xác nhận mật khẩu mới *</label>
              <input type="password" name="confirm_password" required minlength="6" placeholder="Nhập lại mật khẩu mới" class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none">
            </div>

            <button type="submit" class="w-full py-3 rounded-2xl bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-xs shadow-sm cursor-pointer">
              Cập nhật mật khẩu mới
            </button>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <!-- MODAL: THÊM / SỬA HỒ SƠ BÉ CƯNG -->
    <div id="modal-pet" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
      <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl relative">
        <button onclick="document.getElementById('modal-pet').classList.add('hidden')" type="button" class="absolute top-4 right-4 w-8 h-8 rounded-full bg-gray-100 text-gray-600 font-bold cursor-pointer">✕</button>
        <h3 id="modal-pet-title" class="text-base font-bold text-[#1a3d1a] mb-4">🐾 Thêm Hồ Sơ Bé Cưng</h3>
        <form method="POST" action="?tab=pets" class="space-y-3 text-xs">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
          <input type="hidden" id="pet-form-action" name="action" value="add_pet">
          <input type="hidden" id="pet-form-id" name="pet_id" value="">

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block font-semibold text-gray-700 mb-1">Tên bé cưng *</label>
              <input type="text" id="pet-name" name="name" required placeholder="Bơ, Mochi..." class="w-full px-3 py-2 rounded-xl border border-gray-200">
            </div>
            <div>
              <label class="block font-semibold text-gray-700 mb-1">Loài *</label>
              <select id="pet-species" name="species" class="w-full px-3 py-2 rounded-xl border border-gray-200">
                <option value="Chó">Chó 🐶</option>
                <option value="Mèo">Mèo 🐱</option>
                <option value="Thỏ">Thỏ 🐰</option>
                <option value="Khác">Khác 🐾</option>
              </select>
            </div>
          </div>

          <div class="grid grid-cols-3 gap-3">
            <div>
              <label class="block font-semibold text-gray-700 mb-1">Giống</label>
              <input type="text" id="pet-breed" name="breed" placeholder="Poodle, Corgi..." class="w-full px-3 py-2 rounded-xl border border-gray-200">
            </div>
            <div>
              <label class="block font-semibold text-gray-700 mb-1">Cân nặng (kg)</label>
              <input type="number" id="pet-weight" name="weight_kg" step="0.1" min="0.1" max="150" placeholder="4.5" class="w-full px-3 py-2 rounded-xl border border-gray-200">
            </div>
            <div>
              <label class="block font-semibold text-gray-700 mb-1">Ngày sinh</label>
              <input type="date" id="pet-birth" name="birth_date" class="w-full px-3 py-2 rounded-xl border border-gray-200">
            </div>
          </div>

          <div>
            <label class="block font-semibold text-gray-700 mb-1">Lưu ý tính cách / Tiền sử bệnh lý</label>
            <textarea id="pet-note" name="note" rows="2" placeholder="VD: Dị ứng sữa tắm hương liệu, sợ tiếng máy sấy mạnh..." class="w-full px-3 py-2 rounded-xl border border-gray-200"></textarea>
          </div>

          <div class="flex gap-2 pt-2">
            <button type="button" onclick="document.getElementById('modal-pet').classList.add('hidden')" class="flex-1 py-2.5 rounded-xl border border-gray-200 font-semibold cursor-pointer">Hủy</button>
            <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#E86A10] text-white font-bold cursor-pointer">Lưu hồ sơ bé</button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODAL: GỬI ĐÁNH GIÁ DỊCH VỤ -->
    <div id="modal-review" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
      <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl relative">
        <button onclick="document.getElementById('modal-review').classList.add('hidden')" type="button" class="absolute top-4 right-4 w-8 h-8 rounded-full bg-gray-100 text-gray-600 font-bold cursor-pointer">✕</button>
        <h3 class="text-base font-bold text-[#1a3d1a] mb-1">⭐ Đánh Giá Trải Nghiệm</h3>
        <p id="rev-subtitle" class="text-xs text-gray-500 mb-4">—</p>

        <form method="POST" action="?tab=appointments" class="space-y-3 text-xs">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
          <input type="hidden" name="action" value="submit_review">
          <input type="hidden" id="rev-app-id" name="appointment_id" value="">

          <div>
            <label class="block font-semibold text-gray-700 mb-1">Mức độ hài lòng *</label>
            <select name="rating" class="w-full px-3 py-2.5 rounded-xl border border-gray-200 font-bold text-[#E86A10]">
              <option value="5">★★★★★ — Tuyệt vời (5 sao)</option>
              <option value="4">★★★★☆ — Rất tốt (4 sao)</option>
              <option value="3">★★★☆☆ — Bình thường (3 sao)</option>
              <option value="2">★★☆☆☆ — Cần cải thiện (2 sao)</option>
              <option value="1">★☆☆☆☆ — Không hài lòng (1 sao)</option>
            </select>
          </div>

          <div>
            <label class="block font-semibold text-gray-700 mb-1">Nhận xét của bạn *</label>
            <textarea name="content" rows="3" required placeholder="Chia sẻ cảm nhận về bác sĩ, nhân viên spa và trải nghiệm của bé..." class="w-full px-3 py-2 rounded-xl border border-gray-200"></textarea>
          </div>

          <div class="flex gap-2 pt-2">
            <button type="button" onclick="document.getElementById('modal-review').classList.add('hidden')" class="flex-1 py-2.5 rounded-xl border border-gray-200 font-semibold cursor-pointer">Hủy</button>
            <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#1a3d1a] text-white font-bold cursor-pointer">Gửi đánh giá</button>
          </div>
        </form>
      </div>
    </div>

    <script>
      function openPetModal(pet = null) {
        if (pet) {
          document.getElementById('modal-pet-title').textContent = '✏️ Cập Nhật Hồ Sơ Bé ' + (pet.name || '');
          document.getElementById('pet-form-action').value = 'update_pet';
          document.getElementById('pet-form-id').value = pet.id;
          document.getElementById('pet-name').value = pet.name || '';
          document.getElementById('pet-species').value = pet.species || 'Chó';
          document.getElementById('pet-breed').value = pet.breed || '';
          document.getElementById('pet-weight').value = pet.weight_kg || '';
          document.getElementById('pet-birth').value = pet.birth_date || '';
          document.getElementById('pet-note').value = pet.note || '';
        } else {
          document.getElementById('modal-pet-title').textContent = '🐾 Thêm Hồ Sơ Bé Cưng Mới';
          document.getElementById('pet-form-action').value = 'add_pet';
          document.getElementById('pet-form-id').value = '';
          document.getElementById('pet-name').value = '';
          document.getElementById('pet-species').value = 'Chó';
          document.getElementById('pet-breed').value = '';
          document.getElementById('pet-weight').value = '';
          document.getElementById('pet-birth').value = '';
          document.getElementById('pet-note').value = '';
        }
        document.getElementById('modal-pet').classList.remove('hidden');
      }

      function openReviewModal(appId, petName, svcNames) {
        document.getElementById('rev-app-id').value = appId;
        document.getElementById('rev-subtitle').textContent = `Lịch #${appId} • Bé ${petName} • ${svcNames}`;
        document.getElementById('modal-review').classList.remove('hidden');
      }

      function copyVoucherCode(code, btn) {
        navigator.clipboard?.writeText(code).catch(() => {});
        const orig = btn.textContent;
        btn.textContent = '✓ Đã chép';
        setTimeout(() => { btn.textContent = orig; }, 1400);
      }

      async function logoutCustomerFromProfile() {
        localStorage.removeItem('pawnest_customer');
        try {
          await fetch('/api/customer_auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'logout' })
          });
        } catch (e) {}
        window.location.href = '/index.php';
      }
    </script>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

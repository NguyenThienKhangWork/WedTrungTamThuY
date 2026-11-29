<?php
/**
 * PawNest & CozyPaws - Quản lý Người dùng (Khách hàng & Tài khoản Nhân viên/Admin)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validator.php';
Auth::requireRole(['admin']);

$pdo = Database::getConnection();
$activeTab = ($_GET['tab'] ?? 'customers') === 'staff' ? 'staff' : 'customers';
$search = trim($_GET['q'] ?? '');
$statusFilter = $_GET['status'] ?? 'all';
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $currentAdminId = (int)($_SESSION['user_id'] ?? 0);

    try {
        // ========== THAO TÁC KHÁCH HÀNG (customers) ==========
        if ($action === 'create_customer') {
            $activeTab = 'customers';
            $fullName = trim($_POST['full_name'] ?? '');
            $phone    = preg_replace('/\s+/', '', trim($_POST['phone'] ?? ''));
            $email    = trim($_POST['email'] ?? '');
            $address  = trim($_POST['address'] ?? '');
            $password = trim($_POST['password'] ?? '');

            if ($fullName === '' || !Validator::phone($phone)) {
                throw new InvalidArgumentException('Vui lòng nhập họ tên và số điện thoại hợp lệ (10 số, bắt đầu bằng 0).');
            }

            $chk = $pdo->prepare('SELECT id FROM customers WHERE phone = ? LIMIT 1');
            $chk->execute([$phone]);
            if ($chk->fetch()) {
                throw new InvalidArgumentException('Số điện thoại này đã tồn tại trên hệ thống.');
            }

            $hash = $password !== '' ? password_hash($password, PASSWORD_BCRYPT) : null;
            $stmt = $pdo->prepare('INSERT INTO customers (full_name, phone, email, address, password_hash, consent_at, is_active) VALUES (?, ?, ?, ?, ?, NOW(), 1)');
            $stmt->execute([$fullName, $phone, $email ?: null, $address ?: null, $hash]);
            $message = "Đã thêm khách hàng {$fullName} ({$phone}) thành công!";
        } elseif ($action === 'update_customer') {
            $activeTab = 'customers';
            $id       = (int)($_POST['id'] ?? 0);
            $fullName = trim($_POST['full_name'] ?? '');
            $phone    = preg_replace('/\s+/', '', trim($_POST['phone'] ?? ''));
            $email    = trim($_POST['email'] ?? '');
            $address  = trim($_POST['address'] ?? '');
            $password = trim($_POST['password'] ?? '');

            if ($id <= 0 || $fullName === '' || !Validator::phone($phone)) {
                throw new InvalidArgumentException('Thông tin cập nhật khách hàng không hợp lệ.');
            }

            $chk = $pdo->prepare('SELECT id FROM customers WHERE phone = ? AND id != ? LIMIT 1');
            $chk->execute([$phone, $id]);
            if ($chk->fetch()) {
                throw new InvalidArgumentException('Số điện thoại đã được sử dụng bởi khách hàng khác.');
            }

            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare('UPDATE customers SET full_name = ?, phone = ?, email = ?, address = ?, password_hash = ? WHERE id = ?');
                $stmt->execute([$fullName, $phone, $email ?: null, $address ?: null, $hash, $id]);
            } else {
                $stmt = $pdo->prepare('UPDATE customers SET full_name = ?, phone = ?, email = ?, address = ? WHERE id = ?');
                $stmt->execute([$fullName, $phone, $email ?: null, $address ?: null, $id]);
            }
            $message = "Đã cập nhật hồ sơ khách hàng {$fullName}!";
        } elseif ($action === 'toggle_customer') {
            $activeTab = 'customers';
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE customers SET is_active = NOT is_active WHERE id = ?')->execute([$id]);
            $message = 'Đã thay đổi trạng thái tài khoản khách hàng!';
        } elseif ($action === 'delete_customer') {
            $activeTab = 'customers';
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$id]);
                $message = 'Đã xóa tài khoản khách hàng khỏi hệ thống!';
            }
        }
        // ========== THAO TÁC NHÂN SỰ / ADMIN (users) ==========
        elseif ($action === 'create_staff_user') {
            $activeTab = 'staff';
            $username = trim($_POST['username'] ?? '');
            $fullName = trim($_POST['full_name'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $role     = in_array($_POST['role'] ?? '', ['admin', 'receptionist', 'staff'], true) ? $_POST['role'] : 'receptionist';
            $staffId  = !empty($_POST['staff_id']) ? (int)$_POST['staff_id'] : null;
            $password = trim($_POST['password'] ?? '');

            if ($username === '' || strlen($password) < 6) {
                throw new InvalidArgumentException('Tên đăng nhập không được trống và mật khẩu cần tối thiểu 6 ký tự.');
            }

            $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $chk->execute([$username]);
            if ($chk->fetch()) {
                throw new InvalidArgumentException("Tên đăng nhập '{$username}' đã tồn tại.");
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare('INSERT INTO users (staff_id, username, full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');
            $stmt->execute([$staffId, $username, $fullName ?: $username, $email ?: null, $hash, $role]);
            $message = "Đã tạo tài khoản nội bộ '{$username}' ({$role}) thành công!";
        } elseif ($action === 'update_staff_user') {
            $activeTab = 'staff';
            $id       = (int)($_POST['id'] ?? 0);
            $fullName = trim($_POST['full_name'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $role     = in_array($_POST['role'] ?? '', ['admin', 'receptionist', 'staff'], true) ? $_POST['role'] : 'receptionist';
            $staffId  = !empty($_POST['staff_id']) ? (int)$_POST['staff_id'] : null;
            $password = trim($_POST['password'] ?? '');

            if ($id <= 0) {
                throw new InvalidArgumentException('Tài khoản không hợp lệ.');
            }
            if ($id === $currentAdminId && $role !== 'admin') {
                throw new InvalidArgumentException('Không thể tự hạ quyền tài khoản Admin đang đăng nhập.');
            }

            if ($password !== '') {
                if (strlen($password) < 6) {
                    throw new InvalidArgumentException('Mật khẩu mới cần tối thiểu 6 ký tự.');
                }
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare('UPDATE users SET staff_id = ?, full_name = ?, email = ?, role = ?, password_hash = ? WHERE id = ?');
                $stmt->execute([$staffId, $fullName, $email ?: null, $role, $hash, $id]);
            } else {
                $stmt = $pdo->prepare('UPDATE users SET staff_id = ?, full_name = ?, email = ?, role = ? WHERE id = ?');
                $stmt->execute([$staffId, $fullName, $email ?: null, $role, $id]);
            }
            $message = 'Đã cập nhật thông tin tài khoản nội bộ!';
        } elseif ($action === 'toggle_staff_user') {
            $activeTab = 'staff';
            $id = (int)($_POST['id'] ?? 0);
            if ($id === $currentAdminId) {
                throw new InvalidArgumentException('Không thể tự khóa tài khoản đang đăng nhập.');
            }
            $pdo->prepare('UPDATE users SET is_active = NOT is_active WHERE id = ?')->execute([$id]);
            $message = 'Đã thay đổi trạng thái hoạt động tài khoản nội bộ!';
        } elseif ($action === 'delete_staff_user') {
            $activeTab = 'staff';
            $id = (int)($_POST['id'] ?? 0);
            if ($id === $currentAdminId) {
                throw new InvalidArgumentException('Không thể tự xóa tài khoản đang đăng nhập.');
            }
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            $message = 'Đã xóa tài khoản nội bộ!';
        }
    } catch (Throwable $e) {
        $message = 'Lỗi: ' . $e->getMessage();
        $messageType = 'error';
    }
}

// Thống kê tổng quan User
$totalCustomers  = (int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
$activeCustomers = (int)$pdo->query('SELECT COUNT(*) FROM customers WHERE is_active = 1')->fetchColumn();
$totalStaffUsers = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$totalPets       = (int)$pdo->query('SELECT COUNT(*) FROM pets')->fetchColumn();

// Truy vấn Khách hàng kèm số bé cưng & số lịch hẹn
$custSql = '
    SELECT c.*,
           (SELECT COUNT(*) FROM pets p WHERE p.customer_id = c.id) AS pet_count,
           (SELECT COUNT(*) FROM appointments a WHERE a.customer_id = c.id) AS app_count
    FROM customers c
    WHERE 1=1
';
$custParams = [];
if ($search !== '' && $activeTab === 'customers') {
    $custSql .= ' AND (c.full_name LIKE :q1 OR c.phone LIKE :q2 OR c.email LIKE :q3)';
    $q = '%' . $search . '%';
    $custParams['q1'] = $q;
    $custParams['q2'] = $q;
    $custParams['q3'] = $q;
}
if ($statusFilter === 'active') {
    $custSql .= ' AND c.is_active = 1';
} elseif ($statusFilter === 'locked') {
    $custSql .= ' AND c.is_active = 0';
}
$custSql .= ' ORDER BY c.id DESC';
$stmtCust = $pdo->prepare($custSql);
$stmtCust->execute($custParams);
$customers = $stmtCust->fetchAll();

// Lấy danh sách pets và lịch hẹn gần đây cho modal chi tiết khách hàng
$petsByCustomer = [];
foreach ($pdo->query('SELECT customer_id, name, species, breed FROM pets ORDER BY id DESC')->fetchAll() as $p) {
    $petsByCustomer[(int)$p['customer_id']][] = $p;
}
$appsByCustomer = [];
$appRows = $pdo->query('
    SELECT a.customer_id, a.id, a.start_at, a.status, a.total_price,
           COALESCE(GROUP_CONCAT(aps.service_name ORDER BY aps.id SEPARATOR ", "), "Dịch vụ chăm sóc") AS service_name
    FROM appointments a
    LEFT JOIN appointment_services aps ON aps.appointment_id = a.id
    GROUP BY a.id, a.customer_id, a.start_at, a.status, a.total_price
    ORDER BY a.start_at DESC
')->fetchAll();
foreach ($appRows as $a) {
    $cid = (int)$a['customer_id'];
    if (count($appsByCustomer[$cid] ?? []) < 5) {
        $appsByCustomer[$cid][] = $a;
    }
}

// Danh sách nhân viên & tài khoản admin
$staffUsers = $pdo->query('
    SELECT u.*, s.full_name AS linked_staff_name, s.specialty
    FROM users u
    LEFT JOIN staff s ON u.staff_id = s.id
    ORDER BY u.id ASC
')->fetchAll();
$staffList = $pdo->query('SELECT id, full_name, role FROM staff WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Quản lý Người dùng – PawNest Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Nunito', sans-serif; }
    h1, h2, h3 { font-family: 'Baloo 2', cursive, sans-serif; }
  </style>
</head>
<body class="bg-[#F8FAF7] text-gray-800 min-h-screen pb-16">
  <?php
    $adminTitle  = 'PawNest Admin – Quản lý Người dùng';
    $adminIcon   = '👥';
    $adminActive = 'users';
    require __DIR__ . '/_header.php';
  ?>

  <main class="max-w-7xl mx-auto p-6 space-y-6">
    <?php if ($message): ?>
      <div class="p-4 rounded-2xl text-xs font-semibold flex items-center gap-2 <?= $messageType === 'success' ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200' ?>">
        <span><?= $messageType === 'success' ? '✅' : '⚠️' ?></span>
        <span><?= htmlspecialchars($message) ?></span>
      </div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-gray-500 uppercase">Tổng Khách hàng</span>
        <div class="text-3xl font-extrabold text-[#1a3d1a] mt-1"><?= $totalCustomers ?></div>
        <p class="text-[11px] text-gray-400 mt-1">Đăng ký & đặt lịch trên hệ thống</p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-emerald-600 uppercase">Đang hoạt động</span>
        <div class="text-3xl font-extrabold text-emerald-700 mt-1"><?= $activeCustomers ?></div>
        <p class="text-[11px] text-gray-400 mt-1"><?= ($totalCustomers - $activeCustomers) ?> tài khoản đang bị khóa</p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-[#E86A10] uppercase">Hồ sơ Thú cưng</span>
        <div class="text-3xl font-extrabold text-[#E86A10] mt-1"><?= $totalPets ?></div>
        <p class="text-[11px] text-gray-400 mt-1">Bé cưng thuộc quản lý khách hàng</p>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-blue-600 uppercase">Tài khoản Nội bộ</span>
        <div class="text-3xl font-extrabold text-blue-700 mt-1"><?= $totalStaffUsers ?></div>
        <p class="text-[11px] text-gray-400 mt-1">Admin, Lễ tân & Bác sĩ</p>
      </div>
    </div>

    <!-- Container chính -->
    <div class="bg-white rounded-3xl p-5 border border-gray-100 shadow-xs space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-100 pb-4">
        <div class="flex items-center gap-2">
          <a href="?tab=customers" class="px-4 py-2 rounded-xl text-xs font-bold transition-all <?= $activeTab === 'customers' ? 'bg-[#1a3d1a] text-white shadow-xs' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?>">
            👤 Khách hàng (<?= $totalCustomers ?>)
          </a>
          <a href="?tab=staff" class="px-4 py-2 rounded-xl text-xs font-bold transition-all <?= $activeTab === 'staff' ? 'bg-[#1a3d1a] text-white shadow-xs' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' ?>">
            🛡️ Admin & Nhân viên (<?= $totalStaffUsers ?>)
          </a>
        </div>

        <?php if ($activeTab === 'customers'): ?>
          <button onclick="openModal('modal-create-customer')" class="px-4 py-2 rounded-xl bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-xs shadow-sm cursor-pointer">
            + Thêm khách hàng mới
          </button>
        <?php else: ?>
          <button onclick="openModal('modal-create-staff')" class="px-4 py-2 rounded-xl bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-xs shadow-sm cursor-pointer">
            + Thêm tài khoản nội bộ
          </button>
        <?php endif; ?>
      </div>

      <?php if ($activeTab === 'customers'): ?>
        <!-- Thanh tìm kiếm & lọc Khách hàng -->
        <form method="GET" class="flex flex-wrap items-center gap-3">
          <input type="hidden" name="tab" value="customers">
          <div class="flex-1 min-w-[220px]">
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Tìm theo tên, số điện thoại hoặc email..." class="w-full px-3.5 py-2 rounded-xl border border-gray-200 text-xs focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none">
          </div>
          <div class="flex items-center gap-2 text-xs">
            <a href="?tab=customers&status=all" class="px-3 py-1.5 rounded-lg font-semibold <?= $statusFilter === 'all' ? 'bg-gray-800 text-white' : 'bg-gray-100 text-gray-600' ?>">Tất cả</a>
            <a href="?tab=customers&status=active" class="px-3 py-1.5 rounded-lg font-semibold <?= $statusFilter === 'active' ? 'bg-emerald-700 text-white' : 'bg-emerald-50 text-emerald-700' ?>">Hoạt động</a>
            <a href="?tab=customers&status=locked" class="px-3 py-1.5 rounded-lg font-semibold <?= $statusFilter === 'locked' ? 'bg-red-700 text-white' : 'bg-red-50 text-red-700' ?>">Đã khóa</a>
            <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-[#1a3d1a] text-white font-bold cursor-pointer">Tìm</button>
          </div>
        </form>

        <!-- Bảng Khách hàng -->
        <div class="overflow-x-auto">
          <table class="w-full text-xs text-left">
            <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] border-b border-gray-100">
              <tr>
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">Khách hàng</th>
                <th class="px-4 py-3">Liên hệ</th>
                <th class="px-4 py-3 text-center">Bé cưng</th>
                <th class="px-4 py-3 text-center">Lịch hẹn</th>
                <th class="px-4 py-3">Trạng thái</th>
                <th class="px-4 py-3">Ngày tạo</th>
                <th class="px-4 py-3 text-right">Thao tác</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <?php if (empty($customers)): ?>
                <tr><td colspan="8" class="p-8 text-center text-gray-400">Không tìm thấy khách hàng nào.</td></tr>
              <?php endif; ?>
              <?php foreach ($customers as $c):
                $cid = (int)$c['id'];
                $isActive = !isset($c['is_active']) || (int)$c['is_active'] === 1;
                $detailPayload = [
                    'customer' => $c,
                    'pets'     => $petsByCustomer[$cid] ?? [],
                    'apps'     => $appsByCustomer[$cid] ?? [],
                ];
              ?>
                <tr class="hover:bg-gray-50/70">
                  <td class="px-4 py-3 font-mono text-gray-400">#<?= $cid ?></td>
                  <td class="px-4 py-3">
                    <div class="font-bold text-[#1a3d1a]"><?= htmlspecialchars($c['full_name']) ?></div>
                    <div class="text-[11px] text-gray-400 max-w-xs truncate"><?= htmlspecialchars($c['address'] ?: 'Chưa cập nhật địa chỉ') ?></div>
                  </td>
                  <td class="px-4 py-3">
                    <div class="font-semibold text-gray-800"><?= htmlspecialchars($c['phone']) ?></div>
                    <div class="text-[11px] text-gray-400"><?= htmlspecialchars($c['email'] ?: '—') ?></div>
                  </td>
                  <td class="px-4 py-3 text-center font-bold text-[#E86A10]"><?= (int)$c['pet_count'] ?></td>
                  <td class="px-4 py-3 text-center font-bold text-blue-700"><?= (int)$c['app_count'] ?></td>
                  <td class="px-4 py-3">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold <?= $isActive ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                      <?= $isActive ? 'Hoạt động' : 'Đã khóa' ?>
                    </span>
                  </td>
                  <td class="px-4 py-3 text-gray-500 text-[11px]">
                    <?= !empty($c['created_at']) ? date('d/m/Y', strtotime($c['created_at'])) : '—' ?>
                  </td>
                  <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                    <button type="button" onclick='openCustomerDetailModal(<?= json_encode($detailPayload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)' class="px-2 py-1 rounded bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold text-[11px] cursor-pointer">
                      👁️ Hồ sơ
                    </button>
                    <button type="button" onclick='openEditCustomerModal(<?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)' class="px-2 py-1 rounded bg-amber-50 hover:bg-amber-100 text-amber-800 font-semibold text-[11px] cursor-pointer">
                      ✏️ Sửa
                    </button>
                    <form method="POST" class="inline">
                      <input type="hidden" name="action" value="toggle_customer">
                      <input type="hidden" name="id" value="<?= $cid ?>">
                      <button type="submit" class="px-2 py-1 rounded text-[11px] font-semibold cursor-pointer <?= $isActive ? 'bg-gray-100 hover:bg-red-50 text-red-600' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700' ?>">
                        <?= $isActive ? '🔒 Khóa' : '🔓 Mở' ?>
                      </button>
                    </form>
                    <form method="POST" class="inline" onsubmit="return confirm('Xóa khách hàng <?= htmlspecialchars(addslashes($c['full_name'])) ?> sẽ xóa cả bé cưng & lịch hẹn liên quan. Tiếp tục?');">
                      <input type="hidden" name="action" value="delete_customer">
                      <input type="hidden" name="id" value="<?= $cid ?>">
                      <button type="submit" class="px-2 py-1 rounded bg-gray-100 hover:bg-red-100 text-gray-500 hover:text-red-700 text-[11px] cursor-pointer">🗑️</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

      <?php else: ?>
        <!-- Bảng Tài khoản Quản trị & Nhân viên -->
        <div class="overflow-x-auto">
          <table class="w-full text-xs text-left">
            <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] border-b border-gray-100">
              <tr>
                <th class="px-4 py-3">ID</th>
                <th class="px-4 py-3">Tên đăng nhập</th>
                <th class="px-4 py-3">Họ tên / Nhân sự</th>
                <th class="px-4 py-3">Vai trò</th>
                <th class="px-4 py-3">Đăng nhập cuối</th>
                <th class="px-4 py-3">Trạng thái</th>
                <th class="px-4 py-3 text-right">Thao tác</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <?php foreach ($staffUsers as $u):
                $uid = (int)$u['id'];
                $isActive = !isset($u['is_active']) || (int)$u['is_active'] === 1;
                $isSelf = ($uid === (int)($_SESSION['user_id'] ?? 0));
              ?>
                <tr class="hover:bg-gray-50/70">
                  <td class="px-4 py-3 font-mono text-gray-400">#<?= $uid ?></td>
                  <td class="px-4 py-3 font-bold text-[#1a3d1a]">
                    <?= htmlspecialchars($u['username']) ?>
                    <?php if ($isSelf): ?>
                      <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-extrabold">BẠN</span>
                    <?php endif; ?>
                  </td>
                  <td class="px-4 py-3">
                    <div class="font-semibold text-gray-800"><?= htmlspecialchars($u['full_name'] ?: $u['linked_staff_name'] ?: $u['username']) ?></div>
                    <div class="text-[11px] text-gray-400"><?= htmlspecialchars($u['email'] ?: ($u['specialty'] ?? '—')) ?></div>
                  </td>
                  <td class="px-4 py-3">
                    <?php
                      $roleBadge = match ($u['role']) {
                          'admin' => 'bg-purple-100 text-purple-800',
                          'receptionist' => 'bg-blue-100 text-blue-800',
                          default => 'bg-gray-100 text-gray-700',
                      };
                      $roleName = match ($u['role']) {
                          'admin' => 'Quản trị viên (Admin)',
                          'receptionist' => 'Lễ tân (Receptionist)',
                          default => 'Nhân viên (Staff)',
                      };
                    ?>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold <?= $roleBadge ?>"><?= $roleName ?></span>
                  </td>
                  <td class="px-4 py-3 text-gray-500 text-[11px]">
                    <?= !empty($u['last_login_at']) ? date('H:i d/m/Y', strtotime($u['last_login_at'])) : 'Chưa đăng nhập' ?>
                  </td>
                  <td class="px-4 py-3">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold <?= $isActive ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                      <?= $isActive ? 'Hoạt động' : 'Đã khóa' ?>
                    </span>
                  </td>
                  <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                    <button type="button" onclick='openEditStaffModal(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)' class="px-2.5 py-1 rounded bg-amber-50 hover:bg-amber-100 text-amber-800 font-semibold text-[11px] cursor-pointer">
                      ✏️ Sửa quyền / MK
                    </button>
                    <?php if (!$isSelf): ?>
                      <form method="POST" class="inline">
                        <input type="hidden" name="action" value="toggle_staff_user">
                        <input type="hidden" name="id" value="<?= $uid ?>">
                        <button type="submit" class="px-2.5 py-1 rounded text-[11px] font-semibold cursor-pointer <?= $isActive ? 'bg-gray-100 hover:bg-red-50 text-red-600' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700' ?>">
                          <?= $isActive ? '🔒 Khóa' : '🔓 Mở' ?>
                        </button>
                      </form>
                      <form method="POST" class="inline" onsubmit="return confirm('Bạn có chắc muốn xóa tài khoản <?= htmlspecialchars(addslashes($u['username'])) ?>?');">
                        <input type="hidden" name="action" value="delete_staff_user">
                        <input type="hidden" name="id" value="<?= $uid ?>">
                        <button type="submit" class="px-2 py-1 rounded bg-gray-100 hover:bg-red-100 text-gray-500 hover:text-red-700 text-[11px] cursor-pointer">🗑️</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <!-- MODAL: THÊM KHÁCH HÀNG -->
  <div id="modal-create-customer" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl relative">
      <button onclick="closeModal('modal-create-customer')" type="button" class="absolute top-4 right-4 text-gray-400 hover:text-gray-700 font-bold">✕</button>
      <h3 class="text-base font-bold text-[#1a3d1a] mb-4">➕ Thêm Khách Hàng Mới</h3>
      <form method="POST" class="space-y-3 text-xs">
        <input type="hidden" name="action" value="create_customer">
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Họ và tên *</label>
          <input type="text" name="full_name" required class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Số điện thoại *</label>
            <input type="tel" name="phone" required placeholder="09xxxxxxxx" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Email</label>
            <input type="email" name="email" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Địa chỉ</label>
          <input type="text" name="address" class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Mật khẩu đăng nhập (tùy chọn)</label>
          <input type="password" name="password" placeholder="Tối thiểu 6 ký tự" class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="flex gap-2 pt-2">
          <button type="button" onclick="closeModal('modal-create-customer')" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 font-semibold">Hủy</button>
          <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#E86A10] text-white font-bold">Lưu khách hàng</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: SỬA KHÁCH HÀNG -->
  <div id="modal-edit-customer" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl relative">
      <button onclick="closeModal('modal-edit-customer')" type="button" class="absolute top-4 right-4 text-gray-400 hover:text-gray-700 font-bold">✕</button>
      <h3 class="text-base font-bold text-[#1a3d1a] mb-4">✏️ Cập Nhật Khách Hàng</h3>
      <form method="POST" class="space-y-3 text-xs">
        <input type="hidden" name="action" value="update_customer">
        <input type="hidden" id="edit-c-id" name="id">
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Họ và tên *</label>
          <input type="text" id="edit-c-name" name="full_name" required class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Số điện thoại *</label>
            <input type="tel" id="edit-c-phone" name="phone" required class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Email</label>
            <input type="email" id="edit-c-email" name="email" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Địa chỉ</label>
          <input type="text" id="edit-c-address" name="address" class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Đặt lại mật khẩu mới (để trống nếu giữ nguyên)</label>
          <input type="password" name="password" placeholder="Nhập mật khẩu mới..." class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="flex gap-2 pt-2">
          <button type="button" onclick="closeModal('modal-edit-customer')" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 font-semibold">Hủy</button>
          <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#1a3d1a] text-white font-bold">Cập nhật</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: XEM HỒ SƠ CHI TIẾT KHÁCH HÀNG -->
  <div id="modal-detail-customer" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl w-full max-w-lg p-6 shadow-2xl relative max-h-[88vh] overflow-y-auto">
      <button onclick="closeModal('modal-detail-customer')" type="button" class="absolute top-4 right-4 text-gray-400 hover:text-gray-700 font-bold">✕</button>
      <h3 class="text-base font-bold text-[#1a3d1a]" id="detail-c-title">Hồ sơ khách hàng</h3>
      <p class="text-xs text-gray-500 mb-4" id="detail-c-sub"></p>

      <div class="space-y-4 text-xs">
        <div>
          <h4 class="font-bold text-[#E86A10] uppercase text-[11px] mb-2">🐾 Danh sách bé cưng</h4>
          <div id="detail-c-pets" class="space-y-1.5"></div>
        </div>
        <div>
          <h4 class="font-bold text-[#1a3d1a] uppercase text-[11px] mb-2">📅 Lịch hẹn gần đây</h4>
          <div id="detail-c-apps" class="space-y-1.5"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- MODAL: THÊM TÀI KHOẢN NỘI BỘ -->
  <div id="modal-create-staff" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl relative">
      <button onclick="closeModal('modal-create-staff')" type="button" class="absolute top-4 right-4 text-gray-400 hover:text-gray-700 font-bold">✕</button>
      <h3 class="text-base font-bold text-[#1a3d1a] mb-4">🛡️ Thêm Tài Khoản Nội Bộ</h3>
      <form method="POST" class="space-y-3 text-xs">
        <input type="hidden" name="action" value="create_staff_user">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Username *</label>
            <input type="text" name="username" required placeholder="bacsimai" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Vai trò *</label>
            <select name="role" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="receptionist">Lễ tân</option>
              <option value="staff">Nhân viên / Bác sĩ</option>
              <option value="admin">Quản trị viên (Admin)</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Họ và tên</label>
          <input type="text" name="full_name" class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Email</label>
            <input type="email" name="email" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Liên kết nhân sự</label>
            <select name="staff_id" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="">-- Không liên kết --</option>
              <?php foreach ($staffList as $st): ?>
                <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Mật khẩu * (tối thiểu 6 ký tự)</label>
          <input type="password" name="password" required class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="flex gap-2 pt-2">
          <button type="button" onclick="closeModal('modal-create-staff')" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 font-semibold">Hủy</button>
          <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#E86A10] text-white font-bold">Tạo tài khoản</button>
        </div>
      </form>
    </div>
  </div>

  <!-- MODAL: SỬA TÀI KHOẢN NỘI BỘ -->
  <div id="modal-edit-staff" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl w-full max-w-md p-6 shadow-2xl relative">
      <button onclick="closeModal('modal-edit-staff')" type="button" class="absolute top-4 right-4 text-gray-400 hover:text-gray-700 font-bold">✕</button>
      <h3 class="text-base font-bold text-[#1a3d1a] mb-4">✏️ Sửa Tài Khoản Nội Bộ</h3>
      <form method="POST" class="space-y-3 text-xs">
        <input type="hidden" name="action" value="update_staff_user">
        <input type="hidden" id="edit-u-id" name="id">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Username</label>
            <input type="text" id="edit-u-username" disabled class="w-full px-3 py-2 rounded-xl border border-gray-200 bg-gray-100 text-gray-500">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Vai trò</label>
            <select id="edit-u-role" name="role" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="receptionist">Lễ tân</option>
              <option value="staff">Nhân viên / Bác sĩ</option>
              <option value="admin">Quản trị viên (Admin)</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Họ và tên</label>
          <input type="text" id="edit-u-name" name="full_name" class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Email</label>
            <input type="email" id="edit-u-email" name="email" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Liên kết nhân sự</label>
            <select id="edit-u-staff" name="staff_id" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="">-- Không liên kết --</option>
              <?php foreach ($staffList as $st): ?>
                <option value="<?= $st['id'] ?>"><?= htmlspecialchars($st['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Đổi mật khẩu mới (để trống nếu giữ nguyên)</label>
          <input type="password" name="password" placeholder="Nhập mật khẩu mới..." class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="flex gap-2 pt-2">
          <button type="button" onclick="closeModal('modal-edit-staff')" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 font-semibold">Hủy</button>
          <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#1a3d1a] text-white font-bold">Cập nhật</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openModal(id) { document.getElementById(id)?.classList.remove('hidden'); }
    function closeModal(id) { document.getElementById(id)?.classList.add('hidden'); }

    function openEditCustomerModal(c) {
      document.getElementById('edit-c-id').value = c.id;
      document.getElementById('edit-c-name').value = c.full_name || '';
      document.getElementById('edit-c-phone').value = c.phone || '';
      document.getElementById('edit-c-email').value = c.email || '';
      document.getElementById('edit-c-address').value = c.address || '';
      openModal('modal-edit-customer');
    }

    function openCustomerDetailModal(data) {
      const c = data.customer;
      document.getElementById('detail-c-title').textContent = `Hồ sơ: ${c.full_name}`;
      document.getElementById('detail-c-sub').textContent = `SĐT: ${c.phone} • Email: ${c.email || 'Chưa có'}`;

      const petsBox = document.getElementById('detail-c-pets');
      if (data.pets && data.pets.length > 0) {
        petsBox.innerHTML = data.pets.map(p =>
          `<div class="p-2.5 rounded-xl bg-amber-50 border border-amber-100 flex justify-between">
             <span class="font-bold text-[#1a3d1a]">🐶 ${p.name}</span>
             <span class="text-gray-600">${p.species}${p.breed ? ' • ' + p.breed : ''}</span>
           </div>`
        ).join('');
      } else {
        petsBox.innerHTML = '<p class="text-gray-400 italic">Chưa có thú cưng nào.</p>';
      }

      const appsBox = document.getElementById('detail-c-apps');
      if (data.apps && data.apps.length > 0) {
        appsBox.innerHTML = data.apps.map(a =>
          `<div class="p-2.5 rounded-xl bg-gray-50 border border-gray-100 flex justify-between items-center">
             <div>
               <span class="font-bold text-[#1a3d1a]">#${a.id}</span> • ${a.service_name || 'Dịch vụ'}
               <div class="text-[10px] text-gray-500">${a.start_at}</div>
             </div>
             <span class="px-2 py-0.5 rounded-full bg-white border text-[10px] font-bold">${a.status}</span>
           </div>`
        ).join('');
      } else {
        appsBox.innerHTML = '<p class="text-gray-400 italic">Chưa có lịch hẹn nào.</p>';
      }

      openModal('modal-detail-customer');
    }

    function openEditStaffModal(u) {
      document.getElementById('edit-u-id').value = u.id;
      document.getElementById('edit-u-username').value = u.username || '';
      document.getElementById('edit-u-name').value = u.full_name || '';
      document.getElementById('edit-u-email').value = u.email || '';
      document.getElementById('edit-u-role').value = u.role || 'receptionist';
      document.getElementById('edit-u-staff').value = u.staff_id || '';
      openModal('modal-edit-staff');
    }
  </script>
</body>
</html>

<?php
/**
 * PawNest & CozyPaws - Quản lý Mã Giảm Giá / Voucher (Admin Discounts)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../repository/DiscountRepository.php';
Auth::requireRole(['admin']);

$repo = new DiscountRepository();
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create_code') {
            $repo->create([
                'code'             => $_POST['code'] ?? '',
                'description'      => $_POST['description'] ?? '',
                'discount_type'    => $_POST['discount_type'] ?? 'percent',
                'discount_value'   => (float)($_POST['discount_value'] ?? 0),
                'max_discount'     => !empty($_POST['max_discount']) ? (float)$_POST['max_discount'] : null,
                'min_order_amount' => (float)($_POST['min_order_amount'] ?? 0),
                'applies_to'       => $_POST['applies_to'] ?? 'all',
                'usage_limit'      => !empty($_POST['usage_limit']) ? (int)$_POST['usage_limit'] : null,
                'starts_at'        => !empty($_POST['starts_at']) ? str_replace('T', ' ', $_POST['starts_at']) . ':00' : null,
                'expires_at'       => !empty($_POST['expires_at']) ? str_replace('T', ' ', $_POST['expires_at']) . ':00' : null,
                'is_active'        => 1,
            ]);
            $message = 'Đã tạo mã giảm giá mới thành công!';
        } elseif ($action === 'update_code') {
            $id = (int)($_POST['id'] ?? 0);
            $repo->update($id, [
                'code'             => $_POST['code'] ?? '',
                'description'      => $_POST['description'] ?? '',
                'discount_type'    => $_POST['discount_type'] ?? 'percent',
                'discount_value'   => (float)($_POST['discount_value'] ?? 0),
                'max_discount'     => !empty($_POST['max_discount']) ? (float)$_POST['max_discount'] : null,
                'min_order_amount' => (float)($_POST['min_order_amount'] ?? 0),
                'applies_to'       => $_POST['applies_to'] ?? 'all',
                'usage_limit'      => !empty($_POST['usage_limit']) ? (int)$_POST['usage_limit'] : null,
                'starts_at'        => !empty($_POST['starts_at']) ? str_replace('T', ' ', $_POST['starts_at']) . ':00' : null,
                'expires_at'       => !empty($_POST['expires_at']) ? str_replace('T', ' ', $_POST['expires_at']) . ':00' : null,
                'is_active'        => isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1,
            ]);
            $message = 'Đã cập nhật mã giảm giá!';
        } elseif ($action === 'toggle_active') {
            $repo->toggleActive((int)($_POST['id'] ?? 0));
            $message = 'Đã thay đổi trạng thái mã giảm giá!';
        } elseif ($action === 'delete_code') {
            $repo->delete((int)($_POST['id'] ?? 0));
            $message = 'Đã xóa mã giảm giá!';
        }
    } catch (Throwable $e) {
        $message = 'Lỗi: ' . $e->getMessage();
        $messageType = 'error';
    }
}

$search = $_GET['q'] ?? null;
$scope  = $_GET['applies_to'] ?? null;
$codes  = $repo->findAll($search, $scope);
$activeCount = count(array_filter($codes, fn($c) => !empty($c['is_active'])));
$totalUsed   = array_sum(array_map(fn($c) => (int)$c['used_count'], $codes));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Quản lý Mã giảm giá – PawNest Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Nunito', sans-serif; }
    h1, h2, h3 { font-family: 'Baloo 2', cursive, sans-serif; }
  </style>
</head>
<body class="bg-[#F8FAF7] text-gray-800 min-h-screen pb-16">
  <?php
    $adminTitle  = 'PawNest Admin – Mã Giảm Giá & Khuyến Mãi';
    $adminIcon   = '🎟️';
    $adminActive = 'discounts';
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
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-gray-500 uppercase">Tổng mã giảm giá</span>
        <div class="text-3xl font-extrabold text-[#1a3d1a] mt-1"><?= count($codes) ?></div>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-emerald-600 uppercase">Đang hoạt động</span>
        <div class="text-3xl font-extrabold text-emerald-700 mt-1"><?= $activeCount ?></div>
      </div>
      <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-xs">
        <span class="text-xs font-semibold text-[#E86A10] uppercase">Tổng lượt đã áp dụng</span>
        <div class="text-3xl font-extrabold text-[#E86A10] mt-1"><?= $totalUsed ?></div>
      </div>
    </div>

    <!-- Form tạo mã nhanh -->
    <div class="bg-white p-6 rounded-3xl border border-gray-100 shadow-xs">
      <h3 class="font-bold text-base text-[#1a3d1a] mb-4">➕ Tạo Mã Giảm Giá Mới</h3>
      <form method="POST" class="space-y-3 text-xs">
        <input type="hidden" name="action" value="create_code">
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
          <div>
            <label class="block font-semibold text-gray-600 mb-1">Mã Code * (tự in hoa)</label>
            <input type="text" name="code" required placeholder="VD: HE2026" class="w-full px-3 py-2 rounded-xl border border-gray-200 uppercase font-mono font-bold">
          </div>
          <div>
            <label class="block font-semibold text-gray-600 mb-1">Loại giảm *</label>
            <select name="discount_type" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="percent">Theo phần trăm (%)</option>
              <option value="fixed">Số tiền cố định (VNĐ)</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-gray-600 mb-1">Giá trị giảm * (% hoặc VNĐ)</label>
            <input type="number" name="discount_value" required min="1" step="1" placeholder="15 hoặc 50000" class="w-full px-3 py-2 rounded-xl border border-gray-200 font-bold text-[#E86A10]">
          </div>
          <div>
            <label class="block font-semibold text-gray-600 mb-1">Giảm tối đa (VNĐ - nếu là %)</label>
            <input type="number" name="max_discount" min="0" step="1000" placeholder="100000 (trống = KGH)" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
          <div>
            <label class="block font-semibold text-gray-600 mb-1">Đơn tối thiểu (VNĐ)</label>
            <input type="number" name="min_order_amount" value="0" min="0" step="1000" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-600 mb-1">Phạm vi áp dụng</label>
            <select name="applies_to" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="all">Tất cả (Dịch vụ & Shop)</option>
              <option value="service">Chỉ Đặt lịch Dịch vụ</option>
              <option value="product">Chỉ Cửa hàng Sản phẩm</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-gray-600 mb-1">Giới hạn lượt (trống = KGH)</label>
            <input type="number" name="usage_limit" min="1" placeholder="100" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-600 mb-1">Ngày hết hạn (tùy chọn)</label>
            <input type="datetime-local" name="expires_at" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white font-bold cursor-pointer">
              + Lưu mã giảm giá
            </button>
          </div>
        </div>

        <div>
          <input type="text" name="description" placeholder="Mô tả chương trình ưu đãi..." class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
      </form>
    </div>

    <!-- Danh sách mã -->
    <div class="bg-white rounded-3xl border border-gray-100 shadow-xs overflow-hidden">
      <div class="px-6 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
        <h3 class="font-bold text-sm text-[#1a3d1a]">Danh sách Mã giảm giá (<?= count($codes) ?>)</h3>
        <form method="GET" class="flex items-center gap-2 text-xs">
          <input type="text" name="q" value="<?= htmlspecialchars($search ?? '') ?>" placeholder="Tìm mã..." class="px-3 py-1.5 rounded-xl border border-gray-200">
          <select name="applies_to" class="px-3 py-1.5 rounded-xl border border-gray-200">
            <option value="">Tất cả phạm vi</option>
            <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>Chung</option>
            <option value="service" <?= $scope === 'service' ? 'selected' : '' ?>>Dịch vụ</option>
            <option value="product" <?= $scope === 'product' ? 'selected' : '' ?>>Cửa hàng</option>
          </select>
          <button type="submit" class="px-3 py-1.5 rounded-xl bg-gray-800 text-white font-bold cursor-pointer">Lọc</button>
        </form>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="bg-gray-50 text-gray-500 uppercase text-[10px] border-b border-gray-100">
            <tr>
              <th class="px-5 py-3">Mã Code</th>
              <th class="px-4 py-3">Mức giảm</th>
              <th class="px-4 py-3">Điều kiện & Phạm vi</th>
              <th class="px-4 py-3 text-center">Đã dùng</th>
              <th class="px-4 py-3">Hết hạn</th>
              <th class="px-4 py-3">Trạng thái</th>
              <th class="px-5 py-3 text-right">Thao tác</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php if (empty($codes)): ?>
              <tr><td colspan="7" class="p-8 text-center text-gray-400">Chưa có mã giảm giá nào.</td></tr>
            <?php endif; ?>
            <?php foreach ($codes as $c):
              $scopeBadge = match ($c['applies_to']) {
                  'service' => ['bg-blue-50 text-blue-700', 'Đặt lịch dịch vụ'],
                  'product' => ['bg-purple-50 text-purple-700', 'Cửa hàng'],
                  default   => ['bg-emerald-50 text-emerald-700', 'Tất cả'],
              };
            ?>
              <tr class="hover:bg-gray-50/70">
                <td class="px-5 py-3">
                  <span class="px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 font-mono font-extrabold text-[#E86A10] text-xs"><?= htmlspecialchars($c['code']) ?></span>
                  <div class="text-[11px] text-gray-400 mt-1 max-w-xs"><?= htmlspecialchars($c['description'] ?: '—') ?></div>
                </td>
                <td class="px-4 py-3 font-bold text-[#1a3d1a]">
                  <?php if ($c['discount_type'] === 'percent'): ?>
                    <?= rtrim(rtrim(number_format((float)$c['discount_value'], 2, '.', ''), '0'), '.') ?>%
                    <?php if (!empty($c['max_discount'])): ?>
                      <span class="block text-[10px] text-gray-400 font-normal">Tối đa <?= number_format((float)$c['max_discount'], 0, ',', '.') ?> ₫</span>
                    <?php endif; ?>
                  <?php else: ?>
                    <?= number_format((float)$c['discount_value'], 0, ',', '.') ?> ₫
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3">
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $scopeBadge[0] ?>"><?= $scopeBadge[1] ?></span>
                  <div class="text-[11px] text-gray-500 mt-1">Đơn từ: <strong><?= number_format((float)$c['min_order_amount'], 0, ',', '.') ?> ₫</strong></div>
                </td>
                <td class="px-4 py-3 text-center font-bold">
                  <?= (int)$c['used_count'] ?><?= $c['usage_limit'] !== null ? ' / ' . (int)$c['usage_limit'] : ' / ∞' ?>
                </td>
                <td class="px-4 py-3 text-gray-500 text-[11px]">
                  <?= !empty($c['expires_at']) ? date('H:i d/m/Y', strtotime($c['expires_at'])) : 'Không giới hạn' ?>
                </td>
                <td class="px-4 py-3">
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $c['is_active'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                    <?= $c['is_active'] ? 'Đang bật' : 'Tạm ngưng' ?>
                  </span>
                </td>
                <td class="px-5 py-3 text-right space-x-1 whitespace-nowrap">
                  <button type="button" onclick='openEditPromoModal(<?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)' class="px-2.5 py-1 rounded bg-amber-50 hover:bg-amber-100 text-amber-800 font-semibold text-[11px] cursor-pointer">
                    ✏️ Sửa
                  </button>
                  <form method="POST" class="inline">
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                    <button type="submit" class="px-2.5 py-1 rounded text-[11px] font-semibold cursor-pointer <?= $c['is_active'] ? 'bg-gray-100 text-red-600 hover:bg-red-50' : 'bg-green-50 text-green-700 hover:bg-green-100' ?>">
                      <?= $c['is_active'] ? 'Tắt' : 'Bật' ?>
                    </button>
                  </form>
                  <form method="POST" class="inline" onsubmit="return confirm('Xóa mã <?= htmlspecialchars(addslashes($c['code'])) ?>?');">
                    <input type="hidden" name="action" value="delete_code">
                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                    <button type="submit" class="px-2 py-1 rounded bg-gray-100 hover:bg-red-100 text-gray-500 hover:text-red-700 text-[11px] cursor-pointer">🗑️</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>

  <!-- MODAL: SỬA MÃ GIẢM GIÁ -->
  <div id="modal-edit-promo" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl w-full max-w-lg p-6 shadow-2xl relative">
      <button onclick="document.getElementById('modal-edit-promo').classList.add('hidden')" type="button" class="absolute top-4 right-4 text-gray-400 hover:text-gray-700 font-bold">✕</button>
      <h3 class="text-base font-bold text-[#1a3d1a] mb-4">✏️ Chỉnh sửa Mã giảm giá</h3>
      <form method="POST" class="space-y-3 text-xs">
        <input type="hidden" name="action" value="update_code">
        <input type="hidden" id="edit-p-id" name="id">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Mã Code *</label>
            <input type="text" id="edit-p-code" name="code" required class="w-full px-3 py-2 rounded-xl border border-gray-200 uppercase font-mono font-bold">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Phạm vi</label>
            <select id="edit-p-applies" name="applies_to" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="all">Tất cả</option>
              <option value="service">Đặt lịch dịch vụ</option>
              <option value="product">Cửa hàng</option>
            </select>
          </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Loại giảm</label>
            <select id="edit-p-type" name="discount_type" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="percent">Phần trăm (%)</option>
              <option value="fixed">Số tiền (VNĐ)</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Giá trị *</label>
            <input type="number" id="edit-p-value" name="discount_value" required class="w-full px-3 py-2 rounded-xl border border-gray-200 font-bold">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Tối đa (VNĐ)</label>
            <input type="number" id="edit-p-max" name="max_discount" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Đơn tối thiểu</label>
            <input type="number" id="edit-p-min" name="min_order_amount" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Giới hạn lượt</label>
            <input type="number" id="edit-p-limit" name="usage_limit" class="w-full px-3 py-2 rounded-xl border border-gray-200">
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Trạng thái</label>
            <select id="edit-p-active" name="is_active" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="1">Đang bật</option>
              <option value="0">Tạm ngưng</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Ngày hết hạn</label>
          <input type="datetime-local" id="edit-p-expires" name="expires_at" class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div>
          <label class="block font-semibold text-gray-700 mb-1">Mô tả</label>
          <input type="text" id="edit-p-desc" name="description" class="w-full px-3 py-2 rounded-xl border border-gray-200">
        </div>
        <div class="flex gap-2 pt-2">
          <button type="button" onclick="document.getElementById('modal-edit-promo').classList.add('hidden')" class="flex-1 py-2.5 rounded-xl border border-gray-200 font-semibold">Hủy</button>
          <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#1a3d1a] text-white font-bold">Cập nhật</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openEditPromoModal(p) {
      document.getElementById('edit-p-id').value = p.id;
      document.getElementById('edit-p-code').value = p.code || '';
      document.getElementById('edit-p-applies').value = p.applies_to || 'all';
      document.getElementById('edit-p-type').value = p.discount_type || 'percent';
      document.getElementById('edit-p-value').value = parseFloat(p.discount_value || 0);
      document.getElementById('edit-p-max').value = p.max_discount ? parseFloat(p.max_discount) : '';
      document.getElementById('edit-p-min').value = parseFloat(p.min_order_amount || 0);
      document.getElementById('edit-p-limit').value = p.usage_limit || '';
      document.getElementById('edit-p-active').value = p.is_active ? '1' : '0';
      document.getElementById('edit-p-desc').value = p.description || '';
      document.getElementById('edit-p-expires').value = p.expires_at ? p.expires_at.slice(0, 16).replace(' ', 'T') : '';
      document.getElementById('modal-edit-promo').classList.remove('hidden');
    }
  </script>
</body>
</html>

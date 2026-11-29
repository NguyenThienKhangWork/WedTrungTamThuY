<?php
/**
 * PawNest - Quản lý Dịch vụ, Bảng giá & Hình ảnh (Mục 2.10, FR-12, FR-92)
 * Thêm, chỉnh sửa đầy đủ (tên, mô tả, giá, thời lượng, ảnh URL / tải file), ẩn/hiện, xóa
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../repository/ServiceRepository.php';
Auth::requireRole(['admin']);

$pdo = Database::getConnection();
$serviceRepo = new ServiceRepository($pdo);
$message = '';
$messageType = 'success';

/**
 * Xử lý upload file ảnh dịch vụ hoặc lấy từ URL, rơi về ảnh mặc định theo ngữ cảnh nếu trống
 */
function resolveServiceImageInput(?array $file, string $urlInput, string $name, int $isPackage, string $existingImage = ''): string {
    if ($file && isset($file['error']) && $file['error'] === UPLOAD_ERR_OK && !empty($file['tmp_name'])) {
        $maxSize = 5 * 1024 * 1024;
        if (($file['size'] ?? 0) > $maxSize) {
            throw new InvalidArgumentException('Dung lượng ảnh vượt quá giới hạn 5MB.');
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($ext, $allowedExt, true)) {
            throw new InvalidArgumentException('Chỉ hỗ trợ file ảnh JPG, PNG, WEBP hoặc GIF.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mime, $allowedMime, true)) {
            throw new InvalidArgumentException('File tải lên không phải hình ảnh hợp lệ.');
        }

        $uploadDir = __DIR__ . '/../assets/img/uploads/services';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $fileName = 'svc_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $targetPath = $uploadDir . '/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            throw new RuntimeException('Không thể lưu file ảnh tải lên. Kiểm tra quyền ghi thư mục uploads.');
        }
        return '/assets/img/uploads/services/' . $fileName;
    }

    $cleanUrl = trim($urlInput);
    if ($cleanUrl !== '') {
        return $cleanUrl;
    }

    if (trim($existingImage) !== '') {
        return trim($existingImage);
    }

    return ServiceRepository::defaultImageFor($name, $isPackage);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'toggle_active') {
            $id = (int)($_POST['id'] ?? 0);
            $current = (int)($_POST['current'] ?? 1);
            $newStatus = $current === 1 ? 0 : 1;
            $pdo->prepare('UPDATE services SET is_active = ? WHERE id = ?')->execute([$newStatus, $id]);
            $message = 'Đã cập nhật trạng thái hiển thị dịch vụ!';
        } elseif ($action === 'update_price') {
            $id = (int)($_POST['id'] ?? 0);
            $price = (float)($_POST['price'] ?? 0);
            if ($price >= 0) {
                $pdo->prepare('UPDATE services SET price = ? WHERE id = ?')->execute([$price, $id]);
                $message = 'Đã cập nhật giá dịch vụ thành công!';
            }
        } elseif ($action === 'add_service') {
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $duration = max(5, (int)($_POST['duration_min'] ?? 60));
            $price = (float)($_POST['price'] ?? 0);
            $is_package = isset($_POST['is_package']) && $_POST['is_package'] === '1' ? 1 : 0;

            if ($name === '' || $price <= 0) {
                throw new InvalidArgumentException('Vui lòng nhập tên dịch vụ và giá lớn hơn 0.');
            }

            $image = resolveServiceImageInput($_FILES['image_file'] ?? null, $_POST['image'] ?? '', $name, $is_package);
            $stmt = $pdo->prepare('INSERT INTO services (name, description, image, duration_min, price, is_package, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');
            $stmt->execute([$name, $description, $image, $duration, $price, $is_package]);
            $message = 'Đã thêm dịch vụ mới cùng hình ảnh thành công!';
        } elseif ($action === 'update_service') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $duration = max(5, (int)($_POST['duration_min'] ?? 60));
            $price = (float)($_POST['price'] ?? 0);
            $is_package = isset($_POST['is_package']) && $_POST['is_package'] === '1' ? 1 : 0;
            $is_active = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

            if ($id <= 0 || $name === '' || $price <= 0) {
                throw new InvalidArgumentException('Thông tin dịch vụ cập nhật không hợp lệ.');
            }

            $existing = $serviceRepo->findById($id, false);
            $existingImg = $existing['image'] ?? '';
            $image = resolveServiceImageInput($_FILES['image_file'] ?? null, $_POST['image'] ?? '', $name, $is_package, $existingImg);

            $stmt = $pdo->prepare('
                UPDATE services
                SET name = ?, description = ?, image = ?, duration_min = ?, price = ?, is_package = ?, is_active = ?
                WHERE id = ?
            ');
            $stmt->execute([$name, $description, $image, $duration, $price, $is_package, $is_active, $id]);
            $message = "Đã cập nhật đầy đủ thông tin dịch vụ \"{$name}\"!";
        } elseif ($action === 'delete_service') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                try {
                    $pdo->prepare('DELETE FROM services WHERE id = ?')->execute([$id]);
                    $message = 'Đã xóa dịch vụ thành công!';
                } catch (Throwable $e) {
                    $pdo->prepare('UPDATE services SET is_active = 0 WHERE id = ?')->execute([$id]);
                    $message = 'Dịch vụ đã có lịch hẹn liên kết, đã chuyển sang trạng thái Ẩn!';
                }
            }
        }
    } catch (Throwable $e) {
        $message = 'Lỗi: ' . $e->getMessage();
        $messageType = 'error';
    }
}

$services = $serviceRepo->findAll();

// Kho ảnh mẫu Pexels/Unsplash thật để Admin chọn nhanh 1 click
$samplePhotos = [
    ['label' => '🛁 Tắm chó', 'url' => 'https://images.unsplash.com/photo-1516734212186-a967f81ad0d7?auto=format&fit=crop&w=800&q=80'],
    ['label' => '✂️ Cắt tỉa Poodle', 'url' => 'https://images.pexels.com/photos/19145899/pexels-photo-19145899.jpeg?auto=compress&cs=tinysrgb&w=800'],
    ['label' => '🐱 Chải lông & Spa mèo', 'url' => 'https://images.pexels.com/photos/6816838/pexels-photo-6816838.jpeg?auto=compress&cs=tinysrgb&w=800'],
    ['label' => '🩺 Khám thú y', 'url' => 'https://images.pexels.com/photos/6235650/pexels-photo-6235650.jpeg?auto=compress&cs=tinysrgb&w=800'],
    ['label' => '💉 Tiêm phòng', 'url' => 'https://images.pexels.com/photos/7469213/pexels-photo-7469213.jpeg?auto=compress&cs=tinysrgb&w=800'],
    ['label' => '🏥 Kiểm tra sức khỏe mèo', 'url' => 'https://images.pexels.com/photos/6816859/pexels-photo-6816859.jpeg?auto=compress&cs=tinysrgb&w=800'],
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Quản lý Dịch vụ, Hình ảnh & Bảng giá – PawNest Admin</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@500;600;700;800&family=Nunito:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Nunito', sans-serif; }
    h1, h2, h3 { font-family: 'Baloo 2', cursive, sans-serif; }
  </style>
</head>
<body class="bg-[#F8FAF7] text-gray-800 min-h-screen pb-16">
  <?php
    $adminTitle = 'PawNest Admin – Dịch vụ, Ảnh & Bảng giá';
    $adminIcon  = '🛁';
    $adminActive = 'services';
    require __DIR__ . '/_header.php';
  ?>

  <main class="max-w-6xl mx-auto p-6 space-y-6">
    <?php if ($message): ?>
      <div class="p-4 rounded-xl text-xs font-semibold flex items-center gap-2 <?= $messageType === 'success' ? 'bg-green-50 border border-green-200 text-green-700' : 'bg-red-50 border border-red-200 text-red-700' ?>">
        <span><?= $messageType === 'success' ? '✅' : '⚠️' ?></span>
        <span><?= htmlspecialchars($message) ?></span>
      </div>
    <?php endif; ?>

    <!-- Form thêm dịch vụ mới có hình ảnh (URL hoặc Tải file) -->
    <div class="bg-white p-6 rounded-2xl border border-gray-100 shadow-xs">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <h3 class="font-bold text-base text-[#1a3d1a]">➕ Thêm Dịch Vụ Mới (Có Ảnh Thật)</h3>
        <span class="text-[11px] text-gray-400">Hỗ trợ dán link ảnh trên web hoặc tải ảnh trực tiếp từ máy tính</span>
      </div>

      <form method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
        <input type="hidden" name="action" value="add_service" />

        <div class="grid grid-cols-1 lg:grid-cols-4 gap-4">
          <div class="lg:col-span-3 space-y-3">
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
              <div class="sm:col-span-2">
                <label class="block font-semibold text-gray-600 mb-1">Tên dịch vụ *</label>
                <input type="text" name="name" placeholder="Ví dụ: Cắt tỉa tạo kiểu Teddy, Siêu âm tổng quát..." required class="w-full px-3 py-2 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#1a3d1a]" />
              </div>
              <div>
                <label class="block font-semibold text-gray-600 mb-1">Loại dịch vụ</label>
                <select name="is_package" class="w-full px-3 py-2 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#1a3d1a]">
                  <option value="0">Dịch vụ lẻ</option>
                  <option value="1">Gói trọn gói</option>
                </select>
              </div>
              <div>
                <label class="block font-semibold text-gray-600 mb-1">Giá niêm yết (VNĐ) *</label>
                <input type="number" name="price" placeholder="150000" min="1000" step="1000" required class="w-full px-3 py-2 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#1a3d1a]" />
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
              <div class="sm:col-span-3">
                <label class="block font-semibold text-gray-600 mb-1">Mô tả chi tiết</label>
                <input type="text" name="description" placeholder="Mô tả quy trình, lợi ích và đối tượng thú cưng phù hợp..." class="w-full px-3 py-2 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#1a3d1a]" />
              </div>
              <div>
                <label class="block font-semibold text-gray-600 mb-1">Thời lượng (phút)</label>
                <input type="number" name="duration_min" value="60" min="5" step="5" class="w-full px-3 py-2 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#1a3d1a]" />
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
              <div>
                <label class="block font-semibold text-gray-600 mb-1">🔗 Link hình ảnh trên web (URL)</label>
                <input type="text" id="add-img-url" name="image" placeholder="https://images.pexels.com/..." oninput="previewUrl('add-img-url', 'add-img-preview')" class="w-full px-3 py-2 rounded-xl border border-gray-200 focus:outline-none focus:ring-2 focus:ring-[#1a3d1a]" />
              </div>
              <div>
                <label class="block font-semibold text-gray-600 mb-1">📤 Hoặc tải ảnh từ máy tính (ưu tiên nếu chọn)</label>
                <input type="file" id="add-img-file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif" onchange="previewFile(this, 'add-img-preview')" class="w-full px-2.5 py-1.5 rounded-xl border border-gray-200 bg-gray-50 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:bg-[#1a3d1a] file:text-white file:text-[11px] file:font-semibold" />
              </div>
            </div>

            <!-- Chọn nhanh ảnh mẫu thật -->
            <div class="flex flex-wrap items-center gap-1.5 pt-1">
              <span class="text-[11px] font-semibold text-gray-500">Chọn nhanh ảnh thật:</span>
              <?php foreach ($samplePhotos as $sp): ?>
                <button type="button" onclick="pickSamplePhoto('add-img-url', 'add-img-preview', '<?= htmlspecialchars($sp['url']) ?>')" class="px-2.5 py-1 rounded-full bg-emerald-50 hover:bg-emerald-100 text-[#1a3d1a] border border-emerald-200 text-[11px] font-semibold cursor-pointer">
                  <?= htmlspecialchars($sp['label']) ?>
                </button>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Preview + Submit -->
          <div class="flex flex-col justify-between gap-3 bg-gray-50 p-3 rounded-2xl border border-gray-200">
            <div>
              <span class="block text-[11px] font-bold text-gray-500 mb-1.5 text-center">Xem trước ảnh thẻ</span>
              <div class="aspect-[16/10] w-full rounded-xl overflow-hidden bg-white border border-gray-200">
                <img id="add-img-preview" src="https://images.pexels.com/photos/6816838/pexels-photo-6816838.jpeg?auto=compress&cs=tinysrgb&w=800" alt="Preview" class="w-full h-full object-cover" />
              </div>
            </div>
            <button type="submit" class="w-full py-2.5 bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold rounded-xl shadow-sm cursor-pointer transition-all">
              + Lưu dịch vụ mới
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- Danh sách dịch vụ hiện có -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-xs overflow-hidden">
      <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
        <h3 class="font-bold text-sm text-[#1a3d1a]">Danh Sách Dịch Vụ Đang Quản Lý (<?= count($services) ?>)</h3>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="bg-gray-50 text-gray-500 font-semibold uppercase text-[10px] border-b border-gray-100">
            <tr>
              <th class="px-5 py-3">ID</th>
              <th class="px-5 py-3">Hình ảnh & Dịch vụ</th>
              <th class="px-4 py-3">Loại</th>
              <th class="px-4 py-3">Thời lượng</th>
              <th class="px-4 py-3">Giá Hiện Tại</th>
              <th class="px-4 py-3">Trạng thái</th>
              <th class="px-5 py-3 text-right">Thao tác</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php foreach ($services as $s): ?>
              <tr class="hover:bg-gray-50/50">
                <td class="px-5 py-3 font-mono text-gray-400">#<?= $s['id'] ?></td>
                <td class="px-5 py-3">
                  <div class="flex items-center gap-3">
                    <div class="w-16 h-11 rounded-xl overflow-hidden bg-gray-100 border border-gray-200 shrink-0">
                      <img src="<?= htmlspecialchars($s['image']) ?>" onerror="this.src='/assets/img/services/default-pet.jpg'" alt="<?= htmlspecialchars($s['name']) ?>" class="w-full h-full object-cover" />
                    </div>
                    <div class="max-w-xs">
                      <div class="font-bold text-[#1a3d1a]"><?= htmlspecialchars($s['name']) ?></div>
                      <div class="text-[11px] text-gray-400 line-clamp-1"><?= htmlspecialchars($s['description'] ?? '') ?></div>
                    </div>
                  </div>
                </td>
                <td class="px-4 py-3">
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $s['is_package'] ? 'bg-amber-100 text-amber-800' : 'bg-blue-50 text-blue-700' ?>">
                    <?= $s['is_package'] ? 'Gói trọn gói' : 'Dịch vụ lẻ' ?>
                  </span>
                </td>
                <td class="px-4 py-3 text-gray-500 font-semibold"><?= (int)$s['duration_min'] ?> phút</td>
                <td class="px-4 py-3">
                  <form method="POST" class="flex items-center gap-1.5">
                    <input type="hidden" name="action" value="update_price" />
                    <input type="hidden" name="id" value="<?= $s['id'] ?>" />
                    <input type="number" name="price" value="<?= (int)$s['price'] ?>" step="1000" class="w-24 px-2 py-1 rounded border border-gray-200 text-xs font-bold text-emerald-800" />
                    <button type="submit" class="px-2 py-1 bg-gray-100 hover:bg-gray-200 text-[10px] font-semibold rounded cursor-pointer">Lưu giá</button>
                  </form>
                </td>
                <td class="px-4 py-3">
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $s['is_active'] ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600' ?>">
                    <?= $s['is_active'] ? 'Đang hiển thị' : 'Đã ẩn' ?>
                  </span>
                </td>
                <td class="px-5 py-3 text-right space-x-1 whitespace-nowrap">
                  <button
                    type="button"
                    onclick='openEditServiceModal(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)'
                    class="px-2.5 py-1 rounded text-[11px] font-semibold bg-amber-50 text-amber-800 hover:bg-amber-100 cursor-pointer">
                    ✏️ Sửa & Ảnh
                  </button>
                  <form method="POST" class="inline">
                    <input type="hidden" name="action" value="toggle_active" />
                    <input type="hidden" name="id" value="<?= $s['id'] ?>" />
                    <input type="hidden" name="current" value="<?= $s['is_active'] ?>" />
                    <button type="submit" class="px-2.5 py-1 rounded text-[11px] font-semibold cursor-pointer <?= $s['is_active'] ? 'bg-red-50 text-red-600 hover:bg-red-100' : 'bg-green-50 text-green-700 hover:bg-green-100' ?>">
                      <?= $s['is_active'] ? 'Ẩn' : 'Hiện' ?>
                    </button>
                  </form>
                  <form method="POST" class="inline" onsubmit="return confirm('Bạn có chắc muốn xóa dịch vụ này không?');">
                    <input type="hidden" name="action" value="delete_service" />
                    <input type="hidden" name="id" value="<?= $s['id'] ?>" />
                    <button type="submit" class="px-2.5 py-1 rounded text-[11px] font-semibold bg-gray-100 hover:bg-red-100 text-gray-500 hover:text-red-700 cursor-pointer">
                      Xóa
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>

  <!-- MODAL: CHỈNH SỬA DỊCH VỤ & HÌNH ẢNH -->
  <div id="modal-edit-service" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs hidden">
    <div class="bg-white rounded-3xl w-full max-w-xl p-6 shadow-2xl relative border border-gray-100 max-h-[92vh] overflow-y-auto">
      <button onclick="closeEditServiceModal()" type="button" class="absolute top-4 right-4 w-8 h-8 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-600 font-bold cursor-pointer">✕</button>
      <h3 class="text-base font-bold text-[#1a3d1a] mb-1">✏️ Chỉnh sửa thông tin & ảnh dịch vụ</h3>
      <p class="text-xs text-gray-500 mb-4">Cập nhật tên, giá, thời lượng hoặc thay đổi hình ảnh hiển thị trên website</p>

      <form method="POST" enctype="multipart/form-data" class="space-y-3.5 text-xs">
        <input type="hidden" name="action" value="update_service" />
        <input type="hidden" id="edit-svc-id" name="id" value="" />

        <div class="aspect-[16/9] max-h-44 w-full rounded-2xl overflow-hidden bg-gray-100 border border-gray-200">
          <img id="edit-img-preview" src="" alt="Preview" class="w-full h-full object-cover" />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Tên dịch vụ *</label>
            <input type="text" id="edit-svc-name" name="name" required class="w-full px-3 py-2 rounded-xl border border-gray-200 focus:ring-2 focus:ring-[#1a3d1a]" />
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Loại dịch vụ</label>
            <select id="edit-svc-package" name="is_package" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="0">Dịch vụ lẻ</option>
              <option value="1">Gói trọn gói</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Giá (VNĐ) *</label>
            <input type="number" id="edit-svc-price" name="price" step="1000" min="1000" required class="w-full px-3 py-2 rounded-xl border border-gray-200 font-bold text-emerald-800" />
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Thời lượng (phút)</label>
            <input type="number" id="edit-svc-duration" name="duration_min" min="5" step="5" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Hiển thị web</label>
            <select id="edit-svc-active" name="is_active" class="w-full px-3 py-2 rounded-xl border border-gray-200">
              <option value="1">Đang hiển thị</option>
              <option value="0">Ẩn</option>
            </select>
          </div>
        </div>

        <div>
          <label class="block font-semibold text-gray-700 mb-1">Mô tả chi tiết</label>
          <textarea id="edit-svc-desc" name="description" rows="2" class="w-full px-3 py-2 rounded-xl border border-gray-200"></textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">🔗 Link ảnh mới (URL)</label>
            <input type="text" id="edit-img-url" name="image" oninput="previewUrl('edit-img-url', 'edit-img-preview')" class="w-full px-3 py-2 rounded-xl border border-gray-200" />
          </div>
          <div>
            <label class="block font-semibold text-gray-700 mb-1">📤 Hoặc tải file ảnh mới</label>
            <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif" onchange="previewFile(this, 'edit-img-preview')" class="w-full px-2.5 py-1.5 rounded-xl border border-gray-200 bg-gray-50 file:mr-2 file:py-1 file:px-2 file:rounded file:border-0 file:bg-[#1a3d1a] file:text-white file:text-[10px]" />
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
          <span class="text-[11px] font-semibold text-gray-500">Ảnh mẫu:</span>
          <?php foreach ($samplePhotos as $sp): ?>
            <button type="button" onclick="pickSamplePhoto('edit-img-url', 'edit-img-preview', '<?= htmlspecialchars($sp['url']) ?>')" class="px-2 py-0.5 rounded-full bg-emerald-50 hover:bg-emerald-100 text-[#1a3d1a] border border-emerald-200 text-[10px] font-semibold cursor-pointer">
              <?= htmlspecialchars($sp['label']) ?>
            </button>
          <?php endforeach; ?>
        </div>

        <div class="flex gap-2 pt-2">
          <button type="button" onclick="closeEditServiceModal()" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-gray-600 font-semibold cursor-pointer">Hủy</button>
          <button type="submit" class="flex-1 py-2.5 rounded-xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white font-bold shadow-md cursor-pointer">Lưu thay đổi</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function previewUrl(inputId, previewId) {
      const val = document.getElementById(inputId)?.value.trim();
      const img = document.getElementById(previewId);
      if (val && img) img.src = val;
    }

    function previewFile(inputEl, previewId) {
      const file = inputEl.files && inputEl.files[0];
      const img = document.getElementById(previewId);
      if (file && img) {
        img.src = URL.createObjectURL(file);
      }
    }

    function pickSamplePhoto(inputId, previewId, url) {
      const input = document.getElementById(inputId);
      const img = document.getElementById(previewId);
      if (input) input.value = url;
      if (img) img.src = url;
    }

    function openEditServiceModal(svc) {
      document.getElementById('edit-svc-id').value = svc.id;
      document.getElementById('edit-svc-name').value = svc.name || '';
      document.getElementById('edit-svc-package').value = svc.is_package ? '1' : '0';
      document.getElementById('edit-svc-price').value = parseInt(svc.price || 0);
      document.getElementById('edit-svc-duration').value = parseInt(svc.duration_min || 60);
      document.getElementById('edit-svc-active').value = svc.is_active ? '1' : '0';
      document.getElementById('edit-svc-desc').value = svc.description || '';
      document.getElementById('edit-img-url').value = svc.image || '';
      document.getElementById('edit-img-preview').src = svc.image || '/assets/img/services/default-pet.jpg';
      document.getElementById('modal-edit-service').classList.remove('hidden');
    }

    function closeEditServiceModal() {
      document.getElementById('modal-edit-service').classList.add('hidden');
    }
  </script>
</body>
</html>

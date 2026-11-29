<?php
/**
 * PawNest - Trang Dịch vụ & Gói chăm sóc (Mục 2.2, FR-10, FR-11)
 * Hiển thị ảnh thật từng dịch vụ và hỗ trợ chọn nhiều dịch vụ để đặt 1 lịch hẹn
 */

declare(strict_types=1);

$page_title = 'Dịch Vụ & Gói Chăm Sóc Thú Cưng | PawNest';
$page_desc = 'Danh sách dịch vụ khám chữa bệnh, tiêm chủng vaccine, spa và cắt tỉa lông chó mèo chuyên nghiệp tại PawNest.';
$active_menu = 'services';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/repository/ServiceRepository.php';

$serviceRepo = new ServiceRepository();
$servicesList = $serviceRepo->findActive();

function getServiceMeta(string $name, int|string $is_package): array {
    $n = mb_strtolower($name, 'UTF-8');
    if (str_contains($n, 'khám') || str_contains($n, 'chẩn đoán') || str_contains($n, 'điều trị')) {
        return ['icon' => '🩺', 'badge' => 'Khám & Điều trị'];
    }
    if (str_contains($n, 'tiêm') || str_contains($n, 'vắc') || str_contains($n, 'vac') || str_contains($n, 'giun')) {
        return ['icon' => '💉', 'badge' => 'Tiêm chủng & Phòng ngừa'];
    }
    if (str_contains($n, 'tắm') || str_contains($n, 'spa') || str_contains($n, 'thơm')) {
        return ['icon' => '🛁', 'badge' => 'Spa & Thư giãn'];
    }
    if (str_contains($n, 'cắt') || str_contains($n, 'tỉa') || str_contains($n, 'kiểu') || str_contains($n, 'groom')) {
        return ['icon' => '✂️', 'badge' => 'Grooming Thẩm mỹ'];
    }
    if (str_contains($n, 'khách sạn') || str_contains($n, 'lưu trú') || str_contains($n, 'hotel')) {
        return ['icon' => '🏨', 'badge' => 'Lưu trú Khách sạn'];
    }
    if (!empty($is_package)) {
        return ['icon' => '⭐', 'badge' => 'Gói trọn gói'];
    }
    return ['icon' => '🐾', 'badge' => 'Dịch vụ thú y'];
}
?>

<main class="py-12 px-4 sm:px-6 max-w-6xl mx-auto pb-28">
  <!-- Tiêu đề trang -->
  <div class="text-center max-w-2xl mx-auto mb-10">
    <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold mb-3">
      <span>🐾 Dịch vụ Y Tế & Spa Chuẩn Quốc Tế</span>
    </div>
    <h1 class="font-serif-display text-3xl sm:text-4xl text-[#1a3d1a] tracking-tight">
      Chăm Sóc Toàn Diện Cho Bé Cưng
    </h1>
    <p class="text-xs sm:text-sm text-gray-600 mt-2">
      Bạn có thể chọn <strong>nhiều dịch vụ cùng lúc</strong> (VD: Khám + Tiêm phòng + Tắm thơm) để gộp vào 1 lịch hẹn thuận tiện và áp dụng mã giảm giá!
    </p>
  </div>

  <!-- Lưới dịch vụ ảnh thật lấy động từ Cơ sở Dữ liệu -->
  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-16">
    <?php if (!empty($servicesList)): ?>
      <?php foreach ($servicesList as $svc):
        $meta = getServiceMeta($svc['name'], $svc['is_package'] ?? 0);
        $svcId = (int)$svc['id'];
        $svcPrice = (float)$svc['price'];
        $svcDur = (int)$svc['duration_min'];
      ?>
        <div class="clay-card rounded-3xl overflow-hidden flex flex-col justify-between hover:-translate-y-1 hover:shadow-xl transition-all duration-300 group bg-white border border-[#1a3d1a]/10 service-pick-card" data-id="<?= $svcId ?>">
          <div>
            <!-- Ảnh thật dịch vụ -->
            <div class="aspect-[16/10] relative overflow-hidden bg-emerald-50">
              <img
                src="<?= e($svc['image']) ?>"
                onerror="this.src='/assets/img/services/default-pet.jpg'"
                alt="<?= e($svc['name']) ?>"
                class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
              />
              <div class="absolute inset-0 bg-gradient-to-t from-black/35 via-transparent to-transparent"></div>

              <span class="absolute top-3 left-3 px-2.5 py-1 rounded-full bg-white/90 backdrop-blur-xs text-[#1a3d1a] text-[10px] font-bold shadow-xs">
                ⏱ <?= $svcDur ?> phút
              </span>

              <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full text-[10px] font-bold shadow-xs <?= !empty($svc['is_package']) ? 'bg-[#E86A10] text-white' : 'bg-white/90 text-[#1a3d1a]' ?>">
                <?= $meta['icon'] ?> <?= $meta['badge'] ?>
              </span>
            </div>

            <div class="p-6 pb-3">
              <h3 class="font-bold text-lg text-[#1a3d1a] leading-snug group-hover:text-[#E86A10] transition-colors">
                <?= e($svc['name']) ?>
              </h3>
              <p class="text-xs text-gray-600 mt-2 leading-relaxed min-h-[38px]">
                <?= e($svc['description'] ?: 'Quy trình kiểm tra và chăm sóc chuyên nghiệp theo chuẩn quốc tế tại PawNest.') ?>
              </p>

              <div class="mt-4 flex items-center justify-between text-xs text-gray-500 border-t border-gray-100 pt-3">
                <span>Thời lượng: <strong><?= $svcDur ?> phút</strong></span>
                <span class="text-emerald-700 font-extrabold text-base"><?= number_format($svcPrice, 0, ',', '.') ?> ₫</span>
              </div>
            </div>
          </div>

          <div class="px-6 pb-6 pt-2 flex items-center gap-2">
            <button
              type="button"
              onclick="toggleMultiService(<?= $svcId ?>, '<?= htmlspecialchars(addslashes($svc['name']), ENT_QUOTES) ?>', <?= $svcPrice ?>, <?= $svcDur ?>)"
              id="btn-pick-<?= $svcId ?>"
              class="flex-1 py-2.5 px-3 rounded-full border-2 border-[#1a3d1a]/20 bg-[#EFFDF0] hover:bg-emerald-100 text-[#1a3d1a] font-bold text-xs transition-all cursor-pointer">
              + Thêm vào lịch
            </button>
            <a
              href="/dat-lich.php?service_ids=<?= $svcId ?>"
              class="flex-1 clay-btn-orange py-2.5 px-3 text-xs inline-flex items-center justify-center gap-1 font-bold shadow-xs">
              <span>Đặt ngay</span>
              <span>→</span>
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <!-- Card Cấp cứu 24/7 cố định với ảnh thật -->
    <div class="clay-card rounded-3xl overflow-hidden flex flex-col justify-between border-2 border-red-200 bg-red-50/30">
      <div>
        <div class="aspect-[16/10] relative overflow-hidden bg-red-100">
          <img
            src="https://images.pexels.com/photos/6816859/pexels-photo-6816859.jpeg?auto=compress&cs=tinysrgb&w=800"
            onerror="this.src='/assets/img/services/default-pet.jpg'"
            alt="Cấp cứu thú y 24/7"
            class="w-full h-full object-cover"
          />
          <span class="absolute top-3 left-3 px-2.5 py-1 rounded-full bg-red-600 text-white text-[10px] font-bold shadow-xs">
            🚨 Trực 24/7
          </span>
          <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full bg-white/90 text-red-700 text-[10px] font-bold shadow-xs">
            Khẩn cấp
          </span>
        </div>

        <div class="p-6 pb-3">
          <h3 class="font-bold text-lg text-red-800">Cấp Cứu Thú Y 24/7</h3>
          <p class="text-xs text-gray-600 mt-2 leading-relaxed">
            Trực cấp cứu xuyên đêm, trang bị lồng ấp oxy, máy thở, máy xét nghiệm sinh lý nhanh và phòng mổ vô trùng.
          </p>
          <div class="mt-4 flex items-center justify-between text-xs text-gray-500 border-t border-red-100 pt-3">
            <span>Ưu tiên: <strong>Tiếp nhận ngay</strong></span>
            <span class="text-red-600 font-extrabold text-sm">Hotline: 0900 123 456</span>
          </div>
        </div>
      </div>
      <div class="px-6 pb-6 pt-2">
        <a href="tel:0900123456" class="w-full py-2.5 rounded-full bg-red-600 hover:bg-red-700 text-white font-bold text-xs inline-flex items-center justify-center gap-2 shadow-sm transition-all active:scale-98">
          <span>📞 Gọi cấp cứu ngay</span>
        </a>
      </div>
    </div>
  </div>

  <!-- Quy định phụ thu cân nặng -->
  <div class="clay-card p-8 bg-[#FFF1E0] border border-amber-200">
    <h3 class="font-bold text-[#1a3d1a] text-lg mb-2">⚖️ Bảng Quy Định Phụ Thu Theo Cân Nặng</h3>
    <p class="text-xs text-gray-700 mb-4">
      Giá niêm yết áp dụng cho các bé có trọng lượng dưới 5kg. Với các bé lớn hơn, phụ thu tính như sau:
    </p>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-center">
      <div class="bg-white/80 p-3 rounded-2xl border border-amber-200">
        <span class="block text-xs font-bold text-gray-600">Dưới 5 kg</span>
        <span class="text-emerald-700 font-extrabold text-sm">Giá gốc</span>
      </div>
      <div class="bg-white/80 p-3 rounded-2xl border border-amber-200">
        <span class="block text-xs font-bold text-gray-600">Từ 5 - 10 kg</span>
        <span class="text-[#E86A10] font-extrabold text-sm">+30.000 ₫</span>
      </div>
      <div class="bg-white/80 p-3 rounded-2xl border border-amber-200">
        <span class="block text-xs font-bold text-gray-600">Từ 10 - 20 kg</span>
        <span class="text-[#E86A10] font-extrabold text-sm">+60.000 ₫</span>
      </div>
      <div class="bg-white/80 p-3 rounded-2xl border border-amber-200">
        <span class="block text-xs font-bold text-gray-600">Trên 20 kg</span>
        <span class="text-[#E86A10] font-extrabold text-sm">+100.000 ₫</span>
      </div>
    </div>
  </div>
</main>

<!-- Thanh nổi hiển thị các dịch vụ đã chọn để gộp lịch hẹn -->
<div id="multi-service-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-40 w-[94%] max-w-3xl bg-[#1a3d1a] text-white rounded-3xl px-5 py-3.5 shadow-2xl border-2 border-[#E86A10] flex flex-wrap items-center justify-between gap-3">
  <div>
    <div class="text-xs font-bold text-amber-300" id="msb-summary">Đã chọn 0 dịch vụ • 0 phút</div>
    <div class="text-[11px] text-emerald-100 line-clamp-1 max-w-md" id="msb-names"></div>
  </div>
  <div class="flex items-center gap-3 ml-auto">
    <div class="text-right">
      <span class="text-[10px] text-emerald-200 block">Tạm tính</span>
      <strong class="text-sm text-white" id="msb-total">0 ₫</strong>
    </div>
    <a id="msb-go-btn" href="/dat-lich.php" class="px-4 py-2.5 rounded-full bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-xs shadow-md transition-all">
      Đặt lịch chung →
    </a>
  </div>
</div>

<script>
  const selectedMultiServices = new Map();

  function formatVNDShort(n) {
    return new Intl.NumberFormat('vi-VN').format(n) + ' ₫';
  }

  function toggleMultiService(id, name, price, duration) {
    const btn = document.getElementById('btn-pick-' + id);
    const card = document.querySelector(`.service-pick-card[data-id="${id}"]`);

    if (selectedMultiServices.has(id)) {
      selectedMultiServices.delete(id);
      if (btn) {
        btn.textContent = '+ Thêm vào lịch';
        btn.className = 'flex-1 py-2.5 px-3 rounded-full border-2 border-[#1a3d1a]/20 bg-[#EFFDF0] hover:bg-emerald-100 text-[#1a3d1a] font-bold text-xs transition-all cursor-pointer';
      }
      card?.classList.remove('ring-2', 'ring-[#E86A10]');
    } else {
      selectedMultiServices.set(id, { id, name, price, duration });
      if (btn) {
        btn.textContent = '✓ Đã chọn';
        btn.className = 'flex-1 py-2.5 px-3 rounded-full border-2 border-[#1a3d1a] bg-[#1a3d1a] text-white font-bold text-xs transition-all cursor-pointer';
      }
      card?.classList.add('ring-2', 'ring-[#E86A10]');
    }

    renderMultiServiceBar();
  }

  function renderMultiServiceBar() {
    const bar = document.getElementById('multi-service-bar');
    if (!bar) return;

    if (selectedMultiServices.size === 0) {
      bar.classList.add('hidden');
      return;
    }

    bar.classList.remove('hidden');
    let total = 0;
    let totalDur = 0;
    const names = [];
    const ids = [];

    selectedMultiServices.forEach(item => {
      total += item.price;
      totalDur += item.duration;
      names.push(item.name);
      ids.push(item.id);
    });

    document.getElementById('msb-summary').textContent = `Đã chọn ${selectedMultiServices.size} dịch vụ • ${totalDur} phút`;
    document.getElementById('msb-names').textContent = names.join(' + ');
    document.getElementById('msb-total').textContent = formatVNDShort(total);
    document.getElementById('msb-go-btn').href = '/dat-lich.php?service_ids=' + ids.join(',');
  }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

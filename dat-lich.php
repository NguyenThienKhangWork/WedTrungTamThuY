<?php
/**
 * PawNest - Trang Đặt Lịch Hẹn Trực Tuyến (Mục 2.3, FR-20 đến FR-23)
 * Hỗ trợ chọn nhiều dịch vụ trong 1 lịch hẹn, hiển thị ảnh thật & áp dụng mã giảm giá
 */

declare(strict_types=1);

$page_title = 'Đặt Lịch Hẹn Chăm Sóc & Khám Thú Y | PawNest';
$page_desc = 'Đặt lịch hẹn khám chữa bệnh, tiêm phòng và spa cho thú cưng tại PawNest trong vòng 1 phút. Chọn nhiều dịch vụ và nhập mã ưu đãi.';
$active_menu = 'booking';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/repository/ServiceRepository.php';

$serviceRepo = new ServiceRepository();
$allServices = $serviceRepo->findActive();

// Hỗ trợ truyền preset ?service_ids=1,2 hoặc ?service=Tên
$presetIdsRaw = trim((string)($_GET['service_ids'] ?? ''));
$presetIds = $presetIdsRaw !== '' ? array_map('intval', explode(',', $presetIdsRaw)) : [];
$preset_service = trim((string)($_GET['service'] ?? ''));
$preset_pet = trim((string)($_GET['pet'] ?? ''));

// Nếu không truyền gì, chọn sẵn dịch vụ đầu tiên nếu có
if (empty($presetIds) && $preset_service === '' && !empty($allServices)) {
    $presetIds = [(int)$allServices[0]['id']];
}
?>

<main class="py-12 px-4 sm:px-6 max-w-4xl mx-auto" id="dat-lich">
  <div class="text-center max-w-xl mx-auto mb-10">
    <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold mb-3">
      <span>⚡ Đặt Lịch Nhanh • Chọn Nhiều Dịch Vụ • Nhập Mã Giảm Giá</span>
    </div>
    <h1 class="font-serif-display text-3xl sm:text-4xl text-[#1a3d1a] tracking-tight">
      Đặt Lịch Hẹn Khám & Spa Thú Cưng
    </h1>
    <p class="text-xs sm:text-sm text-gray-600 mt-2">
      Tích chọn 1 hoặc nhiều dịch vụ cùng lúc cho bé cưng. Hệ thống tự tính tổng thời lượng, chi phí và áp dụng mã ưu đãi tức thì!
    </p>
  </div>

  <div class="clay-card p-6 sm:p-10 bg-white">
    <!-- Hộp thông báo phản hồi (Success / Error) -->
    <div id="ms" style="display: none;" class="p-4 rounded-2xl mb-6 text-xs sm:text-sm"></div>

    <form id="form-booking" class="space-y-6">
      <!-- 1. Chọn nhiều dịch vụ với ảnh thật -->
      <div>
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
          <label class="text-xs sm:text-sm font-bold text-[#1a3d1a]">
            1. Chọn dịch vụ mong muốn (có thể chọn nhiều dịch vụ) <span class="text-red-500">*</span>
          </label>
          <span class="text-[11px] font-semibold text-[#E86A10] bg-amber-50 px-2.5 py-1 rounded-full border border-amber-200">
            <span id="selected-count-badge">0</span> dịch vụ đã chọn
          </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" id="multi-service-grid">
          <?php foreach ($allServices as $s):
            $sid = (int)$s['id'];
            $isChecked = in_array($sid, $presetIds, true)
                || ($preset_service !== '' && mb_strtolower($preset_service, 'UTF-8') === mb_strtolower($s['name'], 'UTF-8'));
          ?>
            <label class="service-checkbox-card cursor-pointer relative block">
              <input
                type="checkbox"
                name="service_ids[]"
                value="<?= $sid ?>"
                data-name="<?= e($s['name']) ?>"
                data-price="<?= (float)$s['price'] ?>"
                data-duration="<?= (int)$s['duration_min'] ?>"
                class="sr-only service-checkbox"
                <?= $isChecked ? 'checked' : '' ?>
              />
              <div class="svc-card-box flex items-center gap-3 p-3 rounded-2xl border-2 border-gray-200 bg-white hover:border-[#1a3d1a]/40 transition-all h-full">
                <div class="w-14 h-14 rounded-xl overflow-hidden bg-emerald-50 shrink-0 border border-gray-100">
                  <img
                    src="<?= e($s['image']) ?>"
                    onerror="this.src='/assets/img/services/default-pet.jpg'"
                    alt="<?= e($s['name']) ?>"
                    class="w-full h-full object-cover"
                  />
                </div>
                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-1.5">
                    <span class="font-bold text-xs sm:text-sm text-[#1a3d1a] truncate"><?= e($s['name']) ?></span>
                  </div>
                  <div class="flex items-center gap-2 text-[11px] text-gray-500 mt-0.5">
                    <span>⏱ <?= (int)$s['duration_min'] ?> phút</span>
                    <span>•</span>
                    <span class="font-extrabold text-[#E86A10]"><?= number_format((float)$s['price'], 0, ',', '.') ?> ₫</span>
                  </div>
                </div>
                <div class="svc-check-circle w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center shrink-0 text-[10px] font-bold text-white">
                  ✓
                </div>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Khung Tóm tắt chi phí & Mã giảm giá -->
      <div class="rounded-2xl bg-[#EFFDF0]/80 border border-emerald-200 p-4 sm:p-5 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
          <span class="font-bold text-[#1a3d1a]">📋 Tóm tắt dịch vụ đã chọn</span>
          <span class="text-gray-600">Tổng thời lượng ước tính: <strong id="booking-duration-display" class="text-[#1a3d1a]">0 phút</strong></span>
        </div>

        <div id="booking-selected-chips" class="flex flex-wrap gap-1.5 text-[11px]"></div>

        <!-- Nhập mã giảm giá -->
        <div class="pt-2 border-t border-emerald-200/70">
          <label class="block text-xs font-bold text-[#1a3d1a] mb-1.5">🎟️ Mã giảm giá / Ưu đãi</label>
          <div class="flex gap-2">
            <input
              type="text"
              id="booking-promo-input"
              placeholder="Nhập mã (VD: PAWNEST10, SPAVIP20...)"
              class="flex-1 px-3.5 py-2 rounded-xl border border-gray-300 bg-white text-xs sm:text-sm uppercase font-mono font-bold focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none"
            />
            <button
              type="button"
              id="booking-promo-btn"
              class="px-4 py-2 rounded-xl bg-[#1a3d1a] hover:bg-[#2a5a2a] text-white font-bold text-xs cursor-pointer transition-all shrink-0">
              Áp dụng
            </button>
            <button
              type="button"
              id="booking-promo-clear"
              class="hidden px-3 py-2 rounded-xl bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold text-xs cursor-pointer shrink-0">
              Bỏ mã
            </button>
          </div>
          <div class="flex flex-wrap items-center gap-1.5 mt-2 text-[10px] text-gray-500">
            <span>Mã gợi ý:</span>
            <button type="button" onclick="applyQuickBookingPromo('PAWNEST10')" class="px-2 py-0.5 rounded-md bg-white border border-amber-200 text-[#E86A10] font-mono font-bold hover:bg-amber-50 cursor-pointer">PAWNEST10 (-10%)</button>
            <button type="button" onclick="applyQuickBookingPromo('WELCOME50K')" class="px-2 py-0.5 rounded-md bg-white border border-amber-200 text-[#E86A10] font-mono font-bold hover:bg-amber-50 cursor-pointer">WELCOME50K (-50k)</button>
            <button type="button" onclick="applyQuickBookingPromo('SPAVIP20')" class="px-2 py-0.5 rounded-md bg-white border border-amber-200 text-[#E86A10] font-mono font-bold hover:bg-amber-50 cursor-pointer">SPAVIP20 (-20%)</button>
          </div>
          <p id="booking-promo-msg" class="hidden mt-2 text-xs font-semibold"></p>
        </div>

        <!-- Tổng tiền -->
        <div class="pt-2 border-t border-emerald-200/70 space-y-1 text-xs">
          <div class="flex justify-between text-gray-600">
            <span>Tạm tính:</span>
            <span id="booking-subtotal-display" class="font-semibold">0 ₫</span>
          </div>
          <div id="booking-discount-row" class="hidden flex justify-between text-emerald-700 font-semibold">
            <span>Giảm giá (<span id="booking-discount-code-label"></span>):</span>
            <span id="booking-discount-display">-0 ₫</span>
          </div>
          <div class="flex justify-between items-center pt-1 text-sm sm:text-base font-extrabold text-[#1a3d1a]">
            <span>Tổng thanh toán ước tính:</span>
            <span id="booking-final-display" class="text-[#E86A10] text-lg">0 ₫</span>
          </div>
        </div>
      </div>

      <!-- 2. Thông tin bé & chủ nuôi -->
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div>
          <label class="block text-xs font-bold text-gray-700 mb-1.5">
            Loài thú cưng <span class="text-red-500">*</span>
          </label>
          <select id="pt" class="w-full px-4 py-3 rounded-2xl border border-gray-200 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input">
            <option value="Chó">Chó cưng 🐶</option>
            <option value="Mèo">Mèo cưng 🐱</option>
            <option value="Thỏ">Thỏ kiểng 🐰</option>
            <option value="Khác">Thú cưng khác 🐾</option>
          </select>
        </div>

        <div>
          <label class="block text-xs font-bold text-gray-700 mb-1.5">
            Tên bé cưng <span class="text-red-500">*</span>
          </label>
          <input
            id="pn"
            type="text"
            placeholder="Ví dụ: Mochi, Bơ..."
            value="<?= e($preset_pet) ?>"
            required
            class="w-full px-4 py-3 rounded-2xl border border-gray-200 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input"
          />
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div>
          <label class="block text-xs font-bold text-gray-700 mb-1.5">
            Họ và tên chủ nuôi <span class="text-red-500">*</span>
          </label>
          <input
            id="nm"
            type="text"
            placeholder="Nguyễn Văn A"
            required
            class="w-full px-4 py-3 rounded-2xl border border-gray-200 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input"
          />
        </div>

        <div>
          <label class="block text-xs font-bold text-gray-700 mb-1.5">
            Số điện thoại nhận tin <span class="text-red-500">*</span>
          </label>
          <input
            id="ph"
            type="tel"
            placeholder="0912345678"
            required
            class="w-full px-4 py-3 rounded-2xl border border-gray-200 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input"
          />
          <span class="text-[10px] text-gray-400 mt-0.5 block">Đủ 10 số, bắt đầu bằng số 0</span>
        </div>
      </div>

      <!-- 3. Ngày hẹn & Khung giờ -->
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div>
          <label class="block text-xs font-bold text-gray-700 mb-1.5">
            Ngày hẹn khám / spa <span class="text-red-500">*</span>
          </label>
          <input
            id="dt"
            type="date"
            required
            class="w-full px-4 py-3 rounded-2xl border border-gray-200 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input"
          />
        </div>

        <div>
          <label class="block text-xs font-bold text-gray-700 mb-1.5">
            Khung giờ mong muốn <span class="text-red-500">*</span>
          </label>
          <select id="tm" class="w-full px-4 py-3 rounded-2xl border border-gray-200 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input">
            <option value="08:00">08:00 sáng</option>
            <option value="09:30" selected>09:30 sáng</option>
            <option value="11:00">11:00 trưa</option>
            <option value="13:30">13:30 chiều</option>
            <option value="15:00">15:00 chiều</option>
            <option value="16:30">16:30 chiều</option>
            <option value="18:00">18:00 tối</option>
          </select>
        </div>
      </div>

      <div>
        <label class="block text-xs font-bold text-gray-700 mb-1.5">Ghi chú tình trạng bé (tùy chọn)</label>
        <input id="nt" type="text" placeholder="Ví dụ: Bé hơi nhát nước, cần kiểm tra thêm tai..." class="w-full px-4 py-3 rounded-2xl border border-gray-200 text-xs sm:text-sm focus:ring-2 focus:ring-[#1a3d1a] focus:outline-none clay-input" />
      </div>

      <!-- 4. Phương thức thanh toán -->
      <div>
        <label class="block text-xs font-bold text-gray-700 mb-3">
          Phương thức thanh toán <span class="text-red-500">*</span>
        </label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" id="payment-options">
          <label for="pay-store" class="payment-opt cursor-pointer">
            <input type="radio" id="pay-store" name="payment_method" value="at_store" class="sr-only" checked />
            <div class="payment-opt-box flex items-center gap-3 p-4 rounded-2xl border-2 border-[#1a3d1a] bg-emerald-50 transition-all">
              <div class="w-10 h-10 rounded-full bg-[#1a3d1a] text-white flex items-center justify-center shrink-0 text-lg">🏪</div>
              <div>
                <p class="font-bold text-[#1a3d1a] text-sm">Thanh toán tại quán</p>
                <p class="text-xs text-gray-500 mt-0.5">Trả tiền mặt hoặc thẻ khi đến cơ sở</p>
              </div>
              <div class="ml-auto w-5 h-5 rounded-full border-2 border-[#1a3d1a] flex items-center justify-center shrink-0">
                <div class="pay-dot w-2.5 h-2.5 rounded-full bg-[#1a3d1a]"></div>
              </div>
            </div>
          </label>

          <label for="pay-qr" class="payment-opt cursor-pointer">
            <input type="radio" id="pay-qr" name="payment_method" value="bank_transfer" class="sr-only" />
            <div class="payment-opt-box flex items-center gap-3 p-4 rounded-2xl border-2 border-gray-200 bg-white transition-all">
              <div class="w-10 h-10 rounded-full bg-blue-600 text-white flex items-center justify-center shrink-0 text-lg">📱</div>
              <div>
                <p class="font-bold text-gray-800 text-sm">Chuyển khoản QR Code</p>
                <p class="text-xs text-gray-500 mt-0.5">Quét mã VietQR — đúng số tiền sau giảm giá</p>
              </div>
              <div class="ml-auto w-5 h-5 rounded-full border-2 border-gray-300 flex items-center justify-center shrink-0">
                <div class="pay-dot w-2.5 h-2.5 rounded-full bg-transparent"></div>
              </div>
            </div>
          </label>
        </div>
      </div>

      <!-- Điều khoản -->
      <div class="flex items-start gap-2.5 pt-2">
        <input type="checkbox" id="consent" checked required class="mt-1 rounded text-[#E86A10] focus:ring-[#E86A10]" />
        <label for="consent" class="text-xs text-gray-500 leading-snug">
          Tôi đồng ý cho PawNest liên hệ qua số điện thoại để xác nhận lịch hẹn và lưu trữ thông tin chăm sóc bé cưng theo chính sách bảo vệ dữ liệu cá nhân.
        </label>
      </div>

      <div class="pt-4">
        <button
          type="submit"
          class="w-full py-4 rounded-full bg-[#E86A10] hover:bg-[#d45e0d] text-white font-bold text-sm tracking-wide shadow-lg transition-all active:scale-98 clay-btn-orange cursor-pointer"
        >
          Xác Nhận Đặt Lịch Hẹn Ngay
        </button>
      </div>
    </form>
  </div>

  <style>
    .service-checkbox-card input:checked ~ .svc-card-box { border-color: #E86A10; background-color: #FFF7ED; box-shadow: 0 4px 12px rgba(232, 106, 16, 0.12); }
    .service-checkbox-card input:checked ~ .svc-card-box .svc-check-circle { background-color: #E86A10; border-color: #E86A10; }
    .service-checkbox-card input:not(:checked) ~ .svc-card-box .svc-check-circle { background-color: transparent; color: transparent; }
    .payment-opt input:checked ~ .payment-opt-box { border-color: #1a3d1a; background-color: #f0fdf4; }
    .payment-opt input:not(:checked) ~ .payment-opt-box { border-color: #e5e7eb; background-color: #fff; }
    .payment-opt input:checked ~ .payment-opt-box .pay-dot { background-color: #1a3d1a; }
    .payment-opt input:not(:checked) ~ .payment-opt-box .pay-dot { background-color: transparent; }
  </style>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

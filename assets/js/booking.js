/**
 * PawNest & CozyPaws - Xử lý Đặt lịch hẹn trực tuyến (Multi-service & Promo Code)
 */

document.addEventListener('DOMContentLoaded', () => {
  const formBooking = document.getElementById('form-booking') || document.getElementById('f');
  const alertBox    = document.getElementById('ms');
  const inputDate   = document.getElementById('dt');
  const selectSlot  = document.getElementById('tm');
  const checkboxes  = Array.from(document.querySelectorAll('.service-checkbox'));

  if (!formBooking || !inputDate) return;

  let appliedBookingPromo = null; // { code, discount_amount, final_amount, label }

  const fmtVND = (n) => new Intl.NumberFormat('vi-VN').format(Math.round(n || 0)) + ' ₫';

  // 1. Không cho chọn ngày trong quá khứ & mặc định hôm nay
  const today = new Date().toISOString().split('T')[0];
  inputDate.min = today;
  if (!inputDate.value) {
    inputDate.value = today;
  }

  // Tự động điền thông tin nếu khách đã đăng nhập
  try {
    const savedUser = JSON.parse(localStorage.getItem('pawnest_customer') || 'null');
    if (savedUser) {
      const nmInput = document.getElementById('nm');
      const phInput = document.getElementById('ph');
      if (nmInput && !nmInput.value && savedUser.name) nmInput.value = savedUser.name;
      if (phInput && !phInput.value && savedUser.phone) phInput.value = savedUser.phone;
    }
  } catch (e) {}

  // Lấy danh sách các dịch vụ đang tích chọn
  function getSelectedServices() {
    const ids = [];
    const names = [];
    let subtotal = 0;
    let duration = 0;

    checkboxes.forEach(cb => {
      if (cb.checked) {
        ids.push(parseInt(cb.value, 10));
        names.push(cb.dataset.name || '');
        subtotal += parseFloat(cb.dataset.price || '0');
        duration += parseInt(cb.dataset.duration || '45', 10);
      }
    });

    return { ids, names, subtotal, duration };
  }

  // Cập nhật UI tóm tắt chi phí, thời lượng & chip dịch vụ
  function renderBookingSummary() {
    const { ids, names, subtotal, duration } = getSelectedServices();

    const countEl = document.getElementById('selected-count-badge');
    const durEl   = document.getElementById('booking-duration-display');
    const subEl   = document.getElementById('booking-subtotal-display');
    const chipsEl = document.getElementById('booking-selected-chips');
    const discRow = document.getElementById('booking-discount-row');
    const discCodeEl = document.getElementById('booking-discount-code-label');
    const discAmtEl  = document.getElementById('booking-discount-display');
    const finalEl    = document.getElementById('booking-final-display');

    if (countEl) countEl.textContent = String(ids.length);
    if (durEl) durEl.textContent = `${duration} phút`;
    if (subEl) subEl.textContent = fmtVND(subtotal);

    if (chipsEl) {
      if (names.length === 0) {
        chipsEl.innerHTML = '<span class="text-red-500 italic">Chưa chọn dịch vụ nào — vui lòng tích chọn ít nhất 1 dịch vụ phía trên.</span>';
      } else {
        chipsEl.innerHTML = ids.map((id, idx) => `
          <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white border border-emerald-200 text-[#1a3d1a] font-semibold shadow-2xs">
            <span>✓ ${names[idx]}</span>
            <button type="button" onclick="uncheckBookingService(${id})" class="text-gray-400 hover:text-red-600 font-bold ml-0.5 cursor-pointer" title="Bỏ chọn">×</button>
          </span>
        `).join('');
      }
    }

    const discountAmt = appliedBookingPromo ? parseFloat(appliedBookingPromo.discount_amount || '0') : 0;
    const finalAmt = Math.max(0, subtotal - discountAmt);

    if (discRow && appliedBookingPromo && discountAmt > 0) {
      discRow.classList.remove('hidden');
      if (discCodeEl) discCodeEl.textContent = appliedBookingPromo.code;
      if (discAmtEl) discAmtEl.textContent = '-' + fmtVND(discountAmt);
    } else if (discRow) {
      discRow.classList.add('hidden');
    }

    if (finalEl) finalEl.textContent = fmtVND(finalAmt);
  }

  window.uncheckBookingService = (id) => {
    const target = checkboxes.find(cb => parseInt(cb.value, 10) === id);
    if (target) {
      target.checked = false;
      onServicesChanged();
    }
  };

  async function validateBookingPromo(silent = false) {
    const promoInput = document.getElementById('booking-promo-input');
    const promoMsg   = document.getElementById('booking-promo-msg');
    const clearBtn   = document.getElementById('booking-promo-clear');
    const code = promoInput ? promoInput.value.trim().toUpperCase() : '';
    const { subtotal } = getSelectedServices();

    if (!code) {
      appliedBookingPromo = null;
      clearBtn?.classList.add('hidden');
      if (!silent && promoMsg) {
        promoMsg.className = 'text-xs font-semibold text-red-600 mt-1';
        promoMsg.textContent = 'Vui lòng nhập mã giảm giá.';
        promoMsg.classList.remove('hidden');
      }
      renderBookingSummary();
      return;
    }

    if (subtotal <= 0) {
      appliedBookingPromo = null;
      if (!silent && promoMsg) {
        promoMsg.className = 'text-xs font-semibold text-amber-700 mt-1';
        promoMsg.textContent = 'Vui lòng chọn ít nhất 1 dịch vụ trước khi áp mã.';
        promoMsg.classList.remove('hidden');
      }
      renderBookingSummary();
      return;
    }

    try {
      const res = await fetch('/api/discount_validate.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ code, amount: subtotal, context: 'service' })
      });
      const data = await res.json();
      if (data.success) {
        appliedBookingPromo = data;
        clearBtn?.classList.remove('hidden');
        if (promoMsg) {
          promoMsg.className = 'text-xs font-semibold text-emerald-700 mt-1';
          promoMsg.textContent = '✓ ' + data.message;
          promoMsg.classList.remove('hidden');
        }
      } else {
        appliedBookingPromo = null;
        clearBtn?.classList.add('hidden');
        if (promoMsg) {
          promoMsg.className = 'text-xs font-semibold text-red-600 mt-1';
          promoMsg.textContent = '⚠️ ' + (data.message || 'Mã giảm giá không hợp lệ.');
          promoMsg.classList.remove('hidden');
        }
      }
    } catch (err) {
      if (!silent && promoMsg) {
        promoMsg.className = 'text-xs font-semibold text-red-600 mt-1';
        promoMsg.textContent = 'Không kiểm tra được mã giảm giá.';
        promoMsg.classList.remove('hidden');
      }
    }
    renderBookingSummary();
  }

  function clearBookingPromo() {
    appliedBookingPromo = null;
    const promoInput = document.getElementById('booking-promo-input');
    const promoMsg   = document.getElementById('booking-promo-msg');
    const clearBtn   = document.getElementById('booking-promo-clear');
    if (promoInput) promoInput.value = '';
    if (promoMsg) promoMsg.classList.add('hidden');
    if (clearBtn) clearBtn.classList.add('hidden');
    renderBookingSummary();
  }

  window.applyQuickBookingPromo = (code) => {
    const promoInput = document.getElementById('booking-promo-input');
    if (promoInput) promoInput.value = code;
    validateBookingPromo(false);
  };

  function onServicesChanged() {
    if (appliedBookingPromo) {
      validateBookingPromo(true);
    } else {
      renderBookingSummary();
    }
    loadSlots();
  }

  checkboxes.forEach(cb => cb.addEventListener('change', onServicesChanged));

  const promoBtn = document.getElementById('booking-promo-btn');
  const promoClearBtn = document.getElementById('booking-promo-clear');
  const promoInput = document.getElementById('booking-promo-input');
  if (promoBtn) promoBtn.addEventListener('click', () => validateBookingPromo(false));
  if (promoClearBtn) promoClearBtn.addEventListener('click', clearBookingPromo);
  if (promoInput) {
    promoInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        validateBookingPromo(false);
      }
    });
  }

  // 2. Nút "Chọn gói này" trên trang chủ -> tích chọn gói tương ứng trong danh sách nhiều dịch vụ
  document.querySelectorAll('.select-pkg-btn').forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      const pkg = (btn.dataset.pk || btn.getAttribute('data-pk') || '').toLowerCase();
      if (pkg && checkboxes.length > 0) {
        const match = checkboxes.find(cb => (cb.dataset.name || '').toLowerCase().includes(pkg) || pkg.includes((cb.dataset.name || '').toLowerCase()));
        if (match) {
          match.checked = true;
          onServicesChanged();
        }
      }
      const bookingSection = document.getElementById('dat-lich');
      if (bookingSection) {
        bookingSection.scrollIntoView({ behavior: 'smooth' });
      }
      const nameInput = document.getElementById('nm');
      if (nameInput) {
        setTimeout(() => nameInput.focus({ preventScroll: true }), 400);
      }
    });
  });

  // 3. Tải danh sách khung giờ trống từ API
  async function loadSlots() {
    if (!selectSlot) return;
    const dateVal = inputDate.value;
    const { ids } = getSelectedServices();
    const firstId = ids[0] || '';

    try {
      const res = await fetch(`/api/slots.php?date=${encodeURIComponent(dateVal)}&service_id=${encodeURIComponent(firstId)}`);
      if (res.ok) {
        const payload = await res.json();
        const slots = Array.isArray(payload) ? payload : (payload.slots || []);
        if (Array.isArray(slots) && slots.length > 0) {
          const prevVal = selectSlot.value;
          selectSlot.innerHTML = '';
          slots.forEach(s => {
            const val = s.time || s;
            const opt = document.createElement('option');
            opt.value = val;
            opt.textContent = s.time ? `${s.time} (Còn ${s.remaining ?? 3} chỗ)` : val;
            if (val === prevVal) opt.selected = true;
            selectSlot.appendChild(opt);
          });
        }
      }
    } catch (err) {}
  }

  inputDate.addEventListener('change', loadSlots);
  renderBookingSummary();
  loadSlots();

  // 4. Xử lý gửi Form Đặt lịch nhiều dịch vụ qua AJAX
  formBooking.addEventListener('submit', async (e) => {
    e.preventDefault();

    const { ids, names, subtotal } = getSelectedServices();
    const nm = document.getElementById('nm')?.value.trim();
    const ph = document.getElementById('ph')?.value.replace(/\s/g, '');
    const pn = document.getElementById('pn')?.value.trim();
    const pt = document.getElementById('pt')?.value;
    const nt = document.getElementById('nt')?.value.trim() || '';
    const dt = inputDate?.value;
    const tm = selectSlot?.value;
    const payMethod = document.querySelector('input[name="payment_method"]:checked')?.value || 'at_store';
    const typedPromo = document.getElementById('booking-promo-input')?.value.trim().toUpperCase() || '';
    const discountCode = appliedBookingPromo ? appliedBookingPromo.code : typedPromo;

    if (ids.length === 0) {
      if (alertBox) {
        alertBox.style.display = 'block';
        alertBox.className = 'p-4 rounded-2xl mb-5 text-xs sm:text-sm bg-red-50 text-red-700 border border-red-200';
        alertBox.textContent = 'Vui lòng chọn ít nhất 1 dịch vụ chăm sóc cho bé cưng.';
        alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
      return;
    }

    if (!nm || !pn || !dt || !ph) {
      if (alertBox) {
        alertBox.style.display = 'block';
        alertBox.className = 'p-4 rounded-2xl mb-5 text-xs sm:text-sm bg-red-50 text-red-700 border border-red-200';
        alertBox.textContent = 'Vui lòng điền đầy đủ họ tên chủ nuôi, số điện thoại, tên bé cưng và ngày hẹn.';
      }
      return;
    }

    if (!/^0\d{9}$/.test(ph)) {
      if (alertBox) {
        alertBox.style.display = 'block';
        alertBox.className = 'p-4 rounded-2xl mb-5 text-xs sm:text-sm bg-red-50 text-red-700 border border-red-200';
        alertBox.textContent = 'Số điện thoại cần đủ 10 số, bắt đầu bằng số 0 (Ví dụ: 0912345678).';
      }
      return;
    }

    if (alertBox) {
      alertBox.style.display = 'block';
      alertBox.className = 'p-4 rounded-2xl mb-5 text-xs sm:text-sm bg-blue-50 text-blue-700 border border-blue-200';
      alertBox.textContent = 'Đang xử lý thông tin đặt lịch...';
    }

    try {
      const res = await fetch('/api/appointments.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          owner_name:     nm,
          phone:          ph,
          pet_name:       pn,
          pet_type:       pt,
          service_ids:    ids,
          service_names:  names,
          service_name:   names.join(', '),
          discount_code:  discountCode,
          date:           dt,
          time:           tm,
          note:           nt,
          payment_method: payMethod
        })
      });

      const data = await res.json();
      if (res.ok && data.success) {
        const [y, mo, d] = dt.split('-');
        const promoSummary = (data.discount_code && data.discount_amount > 0)
          ? ` (Áp dụng mã <strong>${data.discount_code}</strong>: giảm <strong>${fmtVND(data.discount_amount)}</strong>)`
          : '';

        if (alertBox) {
          alertBox.className = 'p-4 rounded-2xl mb-5 text-xs sm:text-sm bg-[#EFFDF0] text-[#1a3d1a] border border-[#1a3d1a]/25 shadow-sm';
          alertBox.innerHTML = `
            <div class="font-bold text-sm mb-1 text-emerald-800">🎉 Đặt lịch hẹn thành công! (Mã lịch: #${data.appointment_id})</div>
            <div>Bé <strong>${pn}</strong> (${pt.toLowerCase()}): <strong>${data.service_names || names.join(', ')}</strong> lúc <strong>${tm} ngày ${d}/${mo}/${y}</strong>.</div>
            <div class="mt-1">Tổng thời lượng: <strong>${data.total_duration || 60} phút</strong> • Thanh toán: <strong class="text-[#E86A10]">${fmtVND(data.total_price ?? subtotal)}</strong>${promoSummary}</div>
            <div class="text-[11px] text-gray-600 mt-1.5">PawNest sẽ gọi điện đến số <strong>${ph}</strong> để xác nhận trong 15-30 phút!</div>
          `;
          alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        if (payMethod === 'bank_transfer' && typeof openQrModal === 'function') {
          openQrModal(
            pn,
            data.service_names || names[0] || '',
            data.appointment_id || 0,
            data.total_price ?? subtotal,
            data.vietqr?.memo || null
          );
        }

        formBooking.reset();
        inputDate.value = today;
        if (checkboxes[0]) checkboxes[0].checked = true;
        clearBookingPromo();
        renderBookingSummary();
        if (typeof window.refreshCustomerNotifications === 'function') {
          window.refreshCustomerNotifications();
        }
        return;
      } else {
        if (alertBox) {
          alertBox.className = 'p-4 rounded-2xl mb-5 text-xs sm:text-sm bg-red-50 text-red-700 border border-red-200';
          alertBox.textContent = data.message || 'Không thể đặt lịch, vui lòng kiểm tra lại thông tin.';
        }
        return;
      }
    } catch (err) {
      if (alertBox) {
        alertBox.className = 'p-4 rounded-2xl mb-5 text-xs sm:text-sm bg-red-50 text-red-700 border border-red-200';
        alertBox.textContent = 'Lỗi kết nối máy chủ. Vui lòng thử lại sau.';
      }
    }
  });
});

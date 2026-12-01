/**
 * PawNest & CozyPaws - JavaScript Tương tác chính (ES6+ thuần)
 * Tuân thủ mục 5.1 (không framework) & 4.6 (chuyển động có chủ đích)
 */

document.addEventListener('DOMContentLoaded', () => {
  // 1. Khởi tạo biểu tượng Lucide nếu có
  try {
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
      lucide.createIcons();
    }
  } catch (e) {}

  // 2. ================= HIỆU ỨNG TƯƠNG TÁC 3D PARALLAX & TILT =================
  (function init3DHeroParallax() {
    const heroSection = document.getElementById('top');
    const heading = document.getElementById('hero-heading-3d');
    const cardLeft = document.getElementById('hero-card-left');
    const cardRight = document.getElementById('hero-card-right');
    const glareLeft = document.getElementById('glare-card-left');
    const glareRight = document.getElementById('glare-card-right');
    const petCenter = document.getElementById('hero-pet-center');
    const petLeft = document.getElementById('hero-pet-left');
    const petRight = document.getElementById('hero-pet-right');
    const overlayCenter = document.getElementById('hero-overlay-center');

    if (!heroSection || !cardLeft) return;

    let targetX = 0, targetY = 0;
    let currentX = 0, currentY = 0;
    let isHovering = false;
    let rafId = null;

    heroSection.addEventListener('mousemove', (e) => {
      const rect = heroSection.getBoundingClientRect();
      const x = e.clientX - rect.left;
      const y = e.clientY - rect.top;
      targetX = ((x / rect.width) * 2) - 1;
      targetY = ((y / rect.height) * 2) - 1;
      isHovering = true;

      // Phản chiếu tia sáng theo vị trí chuột (Glare)
      if (cardLeft && glareLeft) {
        const cRect = cardLeft.getBoundingClientRect();
        const gx = Math.max(0, Math.min(100, ((e.clientX - cRect.left) / cRect.width) * 100));
        const gy = Math.max(0, Math.min(100, ((e.clientY - cRect.top) / cRect.height) * 100));
        glareLeft.style.background = `radial-gradient(circle at ${gx}% ${gy}%, rgba(255,255,255,0.45) 0%, rgba(255,255,255,0) 65%)`;
      }
      if (cardRight && glareRight) {
        const cRect = cardRight.getBoundingClientRect();
        const gx = Math.max(0, Math.min(100, ((e.clientX - cRect.left) / cRect.width) * 100));
        const gy = Math.max(0, Math.min(100, ((e.clientY - cRect.top) / cRect.height) * 100));
        glareRight.style.background = `radial-gradient(circle at ${gx}% ${gy}%, rgba(255,255,255,0.45) 0%, rgba(255,255,255,0) 65%)`;
      }

      if (!rafId) {
        rafId = requestAnimationFrame(updatePhysics);
      }
    });

    heroSection.addEventListener('mouseleave', () => {
      targetX = 0;
      targetY = 0;
      isHovering = false;
    });

    function updatePhysics() {
      // Nội suy lerp mượt mà 0.08
      currentX += (targetX - currentX) * 0.08;
      currentY += (targetY - currentY) * 0.08;

      if (cardLeft) {
        const rotX = currentY * -16;
        const rotY = currentX * 16;
        cardLeft.style.transform = `perspective(1000px) rotateX(${rotX.toFixed(2)}deg) rotateY(${rotY.toFixed(2)}deg) translateZ(30px)`;
      }

      if (cardRight) {
        const rotX = currentY * -16;
        const rotY = currentX * 16;
        cardRight.style.transform = `perspective(1000px) rotateX(${rotX.toFixed(2)}deg) rotateY(${rotY.toFixed(2)}deg) translateZ(30px)`;
      }

      if (heading) {
        const tx = currentX * 10;
        const ty = currentY * 6;
        heading.style.transform = `perspective(1000px) translate3d(${tx.toFixed(2)}px, ${ty.toFixed(2)}px, 35px)`;
      }

      if (petCenter) {
        const tx = currentX * 14;
        const ty = currentY * 8;
        petCenter.style.transform = `perspective(1000px) translate3d(${tx.toFixed(2)}px, ${ty.toFixed(2)}px, 20px)`;
      }

      if (petLeft) {
        const tx = currentX * 7;
        const ty = currentY * 4;
        petLeft.style.transform = `perspective(1000px) translate3d(${tx.toFixed(2)}px, ${ty.toFixed(2)}px, 10px)`;
      }
      if (petRight) {
        const tx = currentX * 7;
        const ty = currentY * 4;
        petRight.style.transform = `perspective(1000px) translate3d(${tx.toFixed(2)}px, ${ty.toFixed(2)}px, 10px)`;
      }

      if (overlayCenter) {
        const tx = currentX * 6;
        overlayCenter.style.transform = `translate3d(${tx.toFixed(2)}px, 0, 45px)`;
      }

      if (Math.abs(targetX - currentX) > 0.001 || Math.abs(targetY - currentY) > 0.001 || isHovering) {
        rafId = requestAnimationFrame(updatePhysics);
      } else {
        rafId = null;
      }
    }
  })();

  // 3. ================= XỬ LÝ MODAL ĐĂNG NHẬP / ĐĂNG KÝ =================
  (function initCustomerAuth() {
    const authModal = document.getElementById('auth-modal');
    const btnOpenAuth = document.getElementById('btn-auth-modal');
    const btnCloseAuth = document.getElementById('close-auth-modal');
    const tabLogin = document.getElementById('tab-login');
    const tabRegister = document.getElementById('tab-register');
    const formLogin = document.getElementById('form-customer-login');
    const formRegister = document.getElementById('form-customer-register');
    const authAlert = document.getElementById('auth-alert');
    const authFormsContainer = document.getElementById('auth-forms-container');
    const userProfileBox = document.getElementById('user-profile-box');
    const navUserLabel = document.getElementById('nav-user-label');
    const navProfileLink = document.getElementById('nav-profile-link');
    const navNotifWrap = document.getElementById('nav-notif-wrap');
    const navNotifBadge = document.getElementById('nav-notif-badge');
    const navNotifDropdown = document.getElementById('nav-notif-dropdown');
    const navNotifList = document.getElementById('nav-notif-list');
    const navNotifSub = document.getElementById('nav-notif-sub');
    const btnNotifReadAll = document.getElementById('btn-notif-read-all');
    const btnLogout = document.getElementById('btn-logout');

    if (!authModal || !btnOpenAuth) return;

    function escHtml(str) {
      return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function updateNotifBadge(count) {
      if (!navNotifBadge) return;
      const n = Number(count || 0);
      if (n > 0) {
        navNotifBadge.textContent = n > 9 ? '9+' : String(n);
        navNotifBadge.classList.remove('hidden');
        navNotifBadge.classList.add('flex');
      } else {
        navNotifBadge.classList.add('hidden');
        navNotifBadge.classList.remove('flex');
      }
      if (navNotifSub) {
        navNotifSub.textContent = n > 0
          ? `${n} thông báo chưa đọc`
          : 'Tất cả thông báo đã được xem';
      }
    }

    async function loadCustomerNotifications() {
      if (!navNotifList) return;
      try {
        const res = await fetch('/api/notifications.php?scope=customer&limit=12', { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        if (!data.success || !data.logged_in) {
          updateNotifBadge(0);
          return;
        }
        updateNotifBadge(data.unread_count || 0);
        const items = Array.isArray(data.notifications) ? data.notifications : [];
        if (items.length === 0) {
          navNotifList.innerHTML = '<div class="p-6 text-center text-gray-400 text-xs">Chưa có thông báo nào.</div>';
          return;
        }
        navNotifList.innerHTML = items.map(n => {
          const unread = Number(n.is_read) === 0;
          return `
            <button type="button" data-notif-id="${n.id}" data-target-url="${escHtml(n.target_url || '/ho-so.php?tab=notifications')}"
              class="paw-notif-item w-full text-left px-4 py-3 flex items-start gap-2.5 transition-colors cursor-pointer ${unread ? 'bg-[#EFFDF0]/70 hover:bg-emerald-50' : 'bg-white hover:bg-gray-50'}">
              <div class="w-8 h-8 rounded-xl ${unread ? 'bg-white border border-emerald-200' : 'bg-gray-100'} flex items-center justify-center text-sm shrink-0">${escHtml(n.icon || '🔔')}</div>
              <div class="flex-1 min-w-0">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-[11px] font-bold text-[#1a3d1a] truncate">${escHtml(n.title || n.type_label)}</span>
                  ${unread ? '<span class="w-2 h-2 rounded-full bg-[#E86A10] shrink-0"></span>' : ''}
                </div>
                <p class="text-[11px] text-gray-600 line-clamp-2 mt-0.5 leading-snug">${escHtml(n.message || '')}</p>
                <div class="flex items-center gap-2 mt-1 text-[10px] text-gray-400">
                  <span>${escHtml(n.relative_time || '')}</span>
                  <span>•</span>
                  <span class="uppercase font-semibold">${escHtml(n.channel || 'in_app')}</span>
                </div>
              </div>
            </button>
          `;
        }).join('');

        navNotifList.querySelectorAll('.paw-notif-item').forEach(btn => {
          btn.onclick = async () => {
            const nid = Number(btn.getAttribute('data-notif-id'));
            const url = btn.getAttribute('data-target-url') || '/ho-so.php?tab=notifications';
            try {
              const r = await fetch('/api/notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'mark_read', id: nid })
              });
              const d = await r.json();
              if (d.success) updateNotifBadge(d.unread_count);
            } catch (e) {}
            if (url) window.location.href = url;
          };
        });
      } catch (e) {}
    }

    function togglePawNotifMenu(e) {
      if (e && e.preventDefault) e.preventDefault();
      if (e && e.stopPropagation) e.stopPropagation();
      if (!navNotifDropdown) return false;
      const opening = navNotifDropdown.classList.contains('hidden');
      navNotifDropdown.classList.toggle('hidden');
      if (opening) {
        loadCustomerNotifications();
      }
      return false;
    }
    window.togglePawNotifMenu = togglePawNotifMenu;
    window.refreshCustomerNotifications = loadCustomerNotifications;

    if (btnNotifReadAll) {
      btnNotifReadAll.onclick = async (e) => {
        e.stopPropagation();
        try {
          const r = await fetch('/api/notifications.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'mark_all_read' })
          });
          const d = await r.json();
          if (d.success) {
            updateNotifBadge(0);
            loadCustomerNotifications();
            if (window.location.href.includes('tab=notifications')) {
              window.location.reload();
            }
          }
        } catch (err) {}
      };
    }

    document.addEventListener('click', (e) => {
      if (navNotifDropdown && !navNotifDropdown.classList.contains('hidden') && navNotifWrap && !navNotifWrap.contains(e.target)) {
        navNotifDropdown.classList.add('hidden');
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && navNotifDropdown && !navNotifDropdown.classList.contains('hidden')) {
        navNotifDropdown.classList.add('hidden');
      }
    });

    function readStoredCustomer() {
      try {
        const raw = localStorage.getItem('pawnest_customer');
        if (!raw) return null;
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object' && parsed.name) {
          return parsed;
        }
      } catch (e) {}
      try {
        localStorage.removeItem('pawnest_customer');
      } catch (e) {}
      return null;
    }

    function saveStoredCustomer(userObj) {
      try {
        if (userObj && typeof userObj === 'object') {
          localStorage.setItem('pawnest_customer', JSON.stringify(userObj));
        } else {
          localStorage.removeItem('pawnest_customer');
        }
      } catch (e) {}
    }

    function syncNavAuthUI(userObj) {
      if (userObj && userObj.name) {
        if (navUserLabel) navUserLabel.textContent = userObj.name;
        if (navProfileLink) {
          navProfileLink.classList.remove('hidden');
          navProfileLink.classList.add('inline-flex');
        }
        if (navNotifWrap) {
          navNotifWrap.classList.remove('hidden');
          navNotifWrap.classList.add('inline-flex');
        }
        loadCustomerNotifications();
      } else {
        if (navUserLabel) navUserLabel.textContent = 'Đăng nhập';
        if (navProfileLink) {
          navProfileLink.classList.add('hidden');
          navProfileLink.classList.remove('inline-flex');
        }
        if (navNotifWrap) {
          navNotifWrap.classList.add('hidden');
          navNotifWrap.classList.remove('inline-flex');
        }
        if (navNotifDropdown) {
          navNotifDropdown.classList.add('hidden');
        }
        updateNotifBadge(0);
      }
    }

    function openAuthModal(e) {
      if (e && e.preventDefault) e.preventDefault();
      authModal.classList.remove('hidden');
      const currentUser = readStoredCustomer();
      if (currentUser && currentUser.name && userProfileBox && authFormsContainer) {
        authFormsContainer.classList.add('hidden');
        userProfileBox.classList.remove('hidden');
        const pName = document.getElementById('profile-name');
        const pPhone = document.getElementById('profile-phone');
        if (pName) pName.textContent = currentUser.name;
        if (pPhone) pPhone.textContent = currentUser.phone || '';
      } else if (authFormsContainer && userProfileBox) {
        authFormsContainer.classList.remove('hidden');
        userProfileBox.classList.add('hidden');
        if (authAlert) authAlert.classList.add('hidden');
      }
      return false;
    }

    function closeAuthModal() {
      authModal.classList.add('hidden');
    }

    // Đồng bộ trạng thái đăng nhập an toàn với Session máy chủ & dọn dẹp localStorage hỏng
    const hasServerFlag = typeof window.__PAWNEST_SERVER_CUSTOMER__ !== 'undefined';
    if (hasServerFlag) {
      const serverUser = window.__PAWNEST_SERVER_CUSTOMER__;
      if (serverUser && typeof serverUser === 'object' && serverUser.name) {
        saveStoredCustomer(serverUser);
        syncNavAuthUI(serverUser);
      } else {
        saveStoredCustomer(null);
        syncNavAuthUI(null);
      }
    } else {
      const savedUser = readStoredCustomer();
      syncNavAuthUI(savedUser);
    }

    window.openPawAuthModal = openAuthModal;
    window.closePawAuthModal = closeAuthModal;
    btnOpenAuth.onclick = openAuthModal;

    if (btnCloseAuth) {
      btnCloseAuth.onclick = closeAuthModal;
    }

    authModal.onclick = (e) => {
      if (e.target === authModal) closeAuthModal();
    };

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !authModal.classList.contains('hidden')) {
        closeAuthModal();
      }
    });

    if (tabLogin && tabRegister && formLogin && formRegister) {
      tabLogin.onclick = () => {
        tabLogin.className = 'flex-1 pb-2 font-bold text-sm border-b-2 border-[#1a3d1a] text-[#1a3d1a] cursor-pointer';
        tabRegister.className = 'flex-1 pb-2 font-semibold text-sm border-b-2 border-transparent text-gray-400 hover:text-gray-700 cursor-pointer';
        formLogin.classList.remove('hidden');
        formRegister.classList.add('hidden');
        if (authAlert) authAlert.classList.add('hidden');
      };

      tabRegister.onclick = () => {
        tabRegister.className = 'flex-1 pb-2 font-bold text-sm border-b-2 border-[#1a3d1a] text-[#1a3d1a] cursor-pointer';
        tabLogin.className = 'flex-1 pb-2 font-semibold text-sm border-b-2 border-transparent text-gray-400 hover:text-gray-700 cursor-pointer';
        formRegister.classList.remove('hidden');
        formLogin.classList.add('hidden');
        if (authAlert) authAlert.classList.add('hidden');
      };
    }

    // Gửi form đăng ký
    if (formRegister) {
      formRegister.onsubmit = async (e) => {
        e.preventDefault();
        const fullName = document.getElementById('reg-name')?.value.trim();
        const phone    = document.getElementById('reg-phone')?.value.trim();
        const email    = document.getElementById('reg-email')?.value.trim();
        const password = document.getElementById('reg-pass')?.value.trim();
        const submitBtn = formRegister.querySelector('button[type="submit"]');
        const origLabel = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'Đang tạo tài khoản...';
        }

        try {
          const res = await fetch('/api/customer_auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'register', full_name: fullName, phone, email, password })
          });
          const data = await res.json();
          if (authAlert) {
            authAlert.classList.remove('hidden');
            if (data.success) {
              authAlert.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-green-50 text-green-700 border border-green-200';
              authAlert.textContent = data.message || 'Đăng ký thành công!';
              const userObj = data.customer || { name: fullName, phone };
              saveStoredCustomer(userObj);
              syncNavAuthUI(userObj);
              setTimeout(() => {
                closeAuthModal();
                if (window.location.pathname.includes('ho-so.php')) {
                  window.location.href = '/ho-so.php';
                }
              }, 900);
            } else {
              authAlert.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
              authAlert.textContent = data.message || 'Đăng ký thất bại.';
            }
          }
        } catch (err) {
          if (authAlert) {
            authAlert.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
            authAlert.textContent = 'Lỗi kết nối máy chủ khi đăng ký. Vui lòng thử lại.';
            authAlert.classList.remove('hidden');
          }
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = origLabel;
          }
        }
      };
    }

    // Gửi form đăng nhập
    if (formLogin) {
      formLogin.onsubmit = async (e) => {
        e.preventDefault();
        const identifier = document.getElementById('login-identifier')?.value.trim();
        const password = document.getElementById('login-password')?.value.trim();
        const submitBtn = formLogin.querySelector('button[type="submit"]');
        const origLabel = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'Đang đăng nhập...';
        }

        try {
          const res = await fetch('/api/customer_auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'login', identifier, password })
          });
          const data = await res.json();
          if (data.success) {
            const userObj = data.customer || { name: identifier, phone: identifier };
            saveStoredCustomer(userObj);
            syncNavAuthUI(userObj);
            if (authAlert) {
              authAlert.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-green-50 text-green-700 border border-green-200';
              authAlert.textContent = data.message || 'Đăng nhập thành công!';
              authAlert.classList.remove('hidden');
            }
            setTimeout(() => {
              closeAuthModal();
              if (window.location.pathname.includes('ho-so.php')) {
                window.location.href = '/ho-so.php';
              }
            }, 700);
          } else {
            if (authAlert) {
              authAlert.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
              authAlert.textContent = data.message || 'Sai thông tin đăng nhập.';
              authAlert.classList.remove('hidden');
            }
          }
        } catch (err) {
          if (authAlert) {
            authAlert.className = 'p-3 rounded-xl mb-4 text-xs font-semibold bg-red-50 text-red-700 border border-red-200';
            authAlert.textContent = 'Lỗi kết nối máy chủ khi đăng nhập. Vui lòng thử lại.';
            authAlert.classList.remove('hidden');
          }
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = origLabel;
          }
        }
      };
    }

    // Đăng xuất
    if (btnLogout) {
      btnLogout.onclick = async () => {
        saveStoredCustomer(null);
        syncNavAuthUI(null);
        try {
          await fetch('/api/customer_auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'logout' })
          });
        } catch (e) {}
        closeAuthModal();
        if (window.location.pathname.includes('ho-so.php')) {
          window.location.href = '/index.php';
        }
      };
    }
  })();
});

/* ==========================================================================
   MASTER FRAME PESERTA JS (SIDEBAR, COLLAPSE, TOOLTIP, RIPPLE, SCROLL, MODAL)
   Lokasi: public/assets-dashboard/js/frame-peserta.js
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    const shell = document.getElementById('fp-shell');
    const sidebar = document.getElementById('fp-sidebar');
    const header = document.getElementById('fp-header');
    const scrollProgress = document.getElementById('fp-scroll-progress');
    const overlay = document.getElementById('fp-overlay');
    const btnOpen = document.getElementById('fp-sb-open');
    const btnClose = document.getElementById('fp-sb-close');
    const btnMore = document.getElementById('fp-mn-more');
    const btnCollapse = document.getElementById('fp-collapse-btn');
    const floatTooltip = document.getElementById('fp-float-tooltip');

    /* 1. SIDEBAR COLLAPSE DESKTOP (TERSIMPAN DI LOCALSTORAGE) */
    if (window.innerWidth > 768 && localStorage.getItem('fp_sidebar_collapsed') === '1') {
        shell?.classList.add('is-collapsed');
    }

    btnCollapse?.addEventListener('click', () => {
        shell?.classList.toggle('is-collapsed');
        const collapsed = shell?.classList.contains('is-collapsed') ? '1' : '0';
        localStorage.setItem('fp_sidebar_collapsed', collapsed);
        hideFloatingTooltip();
    });

    /* 2. FLOATING TOOLTIP SAAT SIDEBAR COLLAPSED (ANTI-TERPOTONG OVERFLOW) */
    function showFloatingTooltip(el) {
        if (!floatTooltip || window.innerWidth <= 768) return;
        if (!shell?.classList.contains('is-collapsed')) return;

        const text = el.getAttribute('data-tooltip');
        if (!text) return;

        const rect = el.getBoundingClientRect();
        floatTooltip.textContent = text;
        floatTooltip.style.left = `${rect.right + 12}px`;
        floatTooltip.style.top = `${rect.top + rect.height / 2}px`;
        floatTooltip.classList.add('visible');
        floatTooltip.setAttribute('aria-hidden', 'false');
    }

    function hideFloatingTooltip() {
        if (!floatTooltip) return;
        floatTooltip.classList.remove('visible');
        floatTooltip.setAttribute('aria-hidden', 'true');
    }

    sidebar?.querySelectorAll('[data-tooltip]').forEach((item) => {
        item.addEventListener('mouseenter', () => showFloatingTooltip(item));
        item.addEventListener('mouseleave', hideFloatingTooltip);
        item.addEventListener('focus', () => showFloatingTooltip(item));
        item.addEventListener('blur', hideFloatingTooltip);
    });

    /* 3. DRAWER SIDEBAR MOBILE */
    function openDrawer() {
        sidebar?.classList.add('open');
        overlay?.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeDrawer() {
        sidebar?.classList.remove('open');
        overlay?.classList.remove('active');
        document.body.style.overflow = '';
    }

    btnOpen?.addEventListener('click', openDrawer);
    btnMore?.addEventListener('click', openDrawer);
    btnClose?.addEventListener('click', closeDrawer);
    overlay?.addEventListener('click', closeDrawer);

    /* 4. DROPDOWN PROFIL HEADER */
    const profileMenu = document.getElementById('fp-profile-menu');
    const profileBtn = document.getElementById('fp-profile-btn');
    const profileDropdown = document.getElementById('fp-profile-dropdown');

    function closeProfileDropdown() {
        profileDropdown?.classList.remove('open');
        profileMenu?.classList.remove('is-open');
        profileBtn?.setAttribute('aria-expanded', 'false');
    }

    profileBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        const isOpen = profileDropdown?.classList.toggle('open');
        profileMenu?.classList.toggle('is-open', !!isOpen);
        profileBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    document.addEventListener('click', (e) => {
        if (profileDropdown && !profileDropdown.contains(e.target) && !profileBtn?.contains(e.target)) {
            closeProfileDropdown();
        }
    });

    /* 5. HEADER SCROLL ELEVATION & READING PROGRESS BAR */
    let scrollTicking = false;
    function updateHeaderOnScroll() {
        const scrollTop = window.scrollY || document.documentElement.scrollTop;
        const docHeight = document.documentElement.scrollHeight - document.documentElement.clientHeight;

        header?.classList.toggle('is-scrolled', scrollTop > 10);

        if (scrollProgress) {
            const pct = docHeight > 0 ? Math.min(100, Math.max(0, (scrollTop / docHeight) * 100)) : 0;
            scrollProgress.style.width = `${pct}%`;
        }
        scrollTicking = false;
    }

    window.addEventListener('scroll', () => {
        if (!scrollTicking) {
            window.requestAnimationFrame(updateHeaderOnScroll);
            scrollTicking = true;
        }
    }, { passive: true });
    updateHeaderOnScroll();

    /* 6. EFEK RIPPLE INTERAKTIF PADA TOMBOL & MENU */
    document.addEventListener('click', (e) => {
        const target = e.target.closest('.fp-btn, .fp-nav-link, .fp-sb-action');
        if (!target || target.disabled) return;

        const rect = target.getBoundingClientRect();
        const size = Math.max(rect.width, rect.height);
        const ripple = document.createElement('span');
        ripple.className = 'fp-ripple';
        ripple.style.width = `${size}px`;
        ripple.style.height = `${size}px`;
        ripple.style.left = `${e.clientX - rect.left - size / 2}px`;
        ripple.style.top = `${e.clientY - rect.top - size / 2}px`;

        target.appendChild(ripple);
        setTimeout(() => ripple.remove(), 580);
    });

    /* 7. ANIMASI TUTUP ALERT HALUS */
    document.querySelectorAll('.fp-alert-close').forEach((btn) => {
        btn.addEventListener('click', () => {
            const alertBox = btn.closest('.fp-alert');
            if (!alertBox) return;
            alertBox.classList.add('is-closing');
            setTimeout(() => alertBox.remove(), 220);
        });
    });

    /* 8. SHORTCUT CTRL+K UNTUK PENCARIAN CEPAT & ESC */
    const globalSearch = document.getElementById('fp-global-search');
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            if (globalSearch) {
                e.preventDefault();
                globalSearch.focus();
                globalSearch.select();
            }
        }
        if (e.key === 'Escape') {
            if (document.activeElement === globalSearch) {
                globalSearch.blur();
            }
            closeDrawer();
            closeProfileDropdown();
            window.closeFpModal?.();
        }
    });

    /* 9. API MODAL GLOBAL (BISA DIPANGGIL OLEH JS TIAP FITUR) */
    const modal = document.getElementById('fp-modal');
    const mIcon = document.getElementById('fp-modal-ic');
    const mTitle = document.getElementById('fp-modal-title');
    const mBody = document.getElementById('fp-modal-body');
    const mExtra = document.getElementById('fp-modal-extra');
    const mClose = document.getElementById('fp-modal-close');
    const mOk = document.getElementById('fp-modal-ok');

    window.openFpModal = function ({ icon = '🚀', title = 'Informasi', body = '', extraHtml = '', okText = 'Mengerti' }) {
        if (mIcon) mIcon.textContent = icon;
        if (mTitle) mTitle.textContent = title;
        if (mBody) mBody.textContent = body;
        if (mExtra) mExtra.innerHTML = extraHtml;
        if (mOk) mOk.textContent = okText;
        modal?.classList.add('open');
        modal?.setAttribute('aria-hidden', 'false');
    };

    window.closeFpModal = function () {
        modal?.classList.remove('open');
        modal?.setAttribute('aria-hidden', 'true');
        setTimeout(() => {
            if (mExtra && !modal?.classList.contains('open')) {
                mExtra.innerHTML = '';
            }
        }, 240);
    };

    mClose?.addEventListener('click', window.closeFpModal);
    mOk?.addEventListener('click', window.closeFpModal);
    modal?.addEventListener('click', (e) => {
        if (e.target === modal) window.closeFpModal();
    });
});
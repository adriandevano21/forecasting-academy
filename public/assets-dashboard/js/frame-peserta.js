/* ==========================================================================
   MASTER FRAME PESERTA JS (SIDEBAR, COLLAPSE, DROPDOWN, SEARCH, MODAL)
   Lokasi: public/assets-dashboard/js/frame-peserta.js
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    const shell = document.getElementById('fp-shell');
    const sidebar = document.getElementById('fp-sidebar');
    const overlay = document.getElementById('fp-overlay');
    const btnOpen = document.getElementById('fp-sb-open');
    const btnClose = document.getElementById('fp-sb-close');
    const btnMore = document.getElementById('fp-mn-more');
    const btnCollapse = document.getElementById('fp-collapse-btn');

    /* 1. SIDEBAR COLLAPSE DESKTOP (TERSIMPAN DI LOCALSTORAGE) */
    if (window.innerWidth > 768 && localStorage.getItem('fp_sidebar_collapsed') === '1') {
        shell?.classList.add('is-collapsed');
    }

    btnCollapse?.addEventListener('click', () => {
        shell?.classList.toggle('is-collapsed');
        const collapsed = shell?.classList.contains('is-collapsed') ? '1' : '0';
        localStorage.setItem('fp_sidebar_collapsed', collapsed);
    });

    /* 2. DRAWER SIDEBAR MOBILE */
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

    /* 3. DROPDOWN PROFIL HEADER */
    const profileBtn = document.getElementById('fp-profile-btn');
    const profileDropdown = document.getElementById('fp-profile-dropdown');

    profileBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        profileDropdown?.classList.toggle('open');
    });

    document.addEventListener('click', (e) => {
        if (profileDropdown && !profileDropdown.contains(e.target) && e.target !== profileBtn) {
            profileDropdown.classList.remove('open');
        }
    });

    /* 4. SHORTCUT CTRL+K UNTUK PENCARIAN CEPAT */
    const globalSearch = document.getElementById('fp-global-search');
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            if (globalSearch) {
                e.preventDefault();
                globalSearch.focus();
            }
        }
        if (e.key === 'Escape') {
            closeDrawer();
            window.closeFpModal?.();
        }
    });

    /* 5. API MODAL GLOBAL (BISA DIPANGGIL OLEH JS TIAP FITUR) */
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
    };

    window.closeFpModal = function () {
        modal?.classList.remove('open');
        if (mExtra) mExtra.innerHTML = '';
    };

    mClose?.addEventListener('click', window.closeFpModal);
    mOk?.addEventListener('click', window.closeFpModal);
    modal?.addEventListener('click', (e) => {
        if (e.target === modal) window.closeFpModal();
    });
});
/* ==========================================================================
   MANAJEMEN PENGGUNA (USERS) — FILTER, SORT, SELECT2 & MODAL
   ========================================================================== */

let activeUserRoleFilter = 'ALL';

const USR_SELECT2_LANG = {
    noResults: () => 'Pilihan tidak ditemukan',
    searching: () => 'Mencari...'
};

/**
 * Inisialisasi seluruh dropdown Select2 di toolbar halaman & event pencarian
 */
document.addEventListener('DOMContentLoaded', () => {
    initUserToolbarSelect2();
    bindUserSearchEvents();
    applyUserTableFilters();
});

function initUserToolbarSelect2() {
    if (typeof window.jQuery === 'undefined' || !jQuery.fn || !jQuery.fn.select2) {
        // Fallback jika Select2 gagal dimuat
        const oauthEl = document.getElementById('usr-filter-oauth');
        const sortEl  = document.getElementById('usr-sort-select');
        if (oauthEl) oauthEl.addEventListener('change', applyUserTableFilters);
        if (sortEl)  sortEl.addEventListener('change', applyUserTableFilters);
        return;
    }

    const $ = window.jQuery;

    $('#usr-filter-oauth').select2({
        width: '100%',
        minimumResultsForSearch: 0,
        language: USR_SELECT2_LANG
    }).on('change', applyUserTableFilters);

    $('#usr-sort-select').select2({
        width: '100%',
        minimumResultsForSearch: 0,
        language: USR_SELECT2_LANG
    }).on('change', applyUserTableFilters);
}

function bindUserSearchEvents() {
    const searchInput = document.getElementById('usr-search-input');
    const clearBtn    = document.getElementById('usr-search-clear');

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            if (clearBtn) {
                clearBtn.style.display = searchInput.value.trim() ? 'inline-flex' : 'none';
            }
            applyUserTableFilters();
        });
    }

    if (clearBtn && searchInput) {
        clearBtn.addEventListener('click', () => {
            searchInput.value = '';
            clearBtn.style.display = 'none';
            searchInput.focus();
            applyUserTableFilters();
        });
    }
}

/**
 * Filter tab Role (Semua / Peserta / Mentor / Admin)
 */
function filterUserRole(role, btnEl) {
    activeUserRoleFilter = role || 'ALL';

    document.querySelectorAll('.usr-filter-btn').forEach((btn) => {
        btn.classList.remove('active');
    });
    if (btnEl) {
        btnEl.classList.add('active');
    }

    applyUserTableFilters();
}

/**
 * Terapkan kombinasi Filter Role + Search + Google OAuth + Sorting
 */
function applyUserTableFilters() {
    const tbody = document.querySelector('#users-table tbody');
    if (!tbody) return;

    const rows = Array.from(tbody.querySelectorAll('tr:not(.usr-static-empty)'));
    const totalCount = rows.length;
    if (totalCount === 0) return;

    const searchInput = document.getElementById('usr-search-input');
    const oauthSelect = document.getElementById('usr-filter-oauth');
    const sortSelect  = document.getElementById('usr-sort-select');
    const resetBtn    = document.getElementById('usr-reset-btn');
    const counterEl   = document.getElementById('usr-visible-counter');
    const emptyEl     = document.getElementById('usr-filter-empty');

    const keyword     = (searchInput?.value || '').trim().toLowerCase();
    const oauthFilter = oauthSelect?.value || 'ALL';
    const sortMode    = sortSelect?.value || 'id_desc';

    // 1. Urutkan baris tabel
    const roleWeight = { admin: 1, instructor: 2, student: 3 };
    rows.sort((a, b) => {
        const idA   = parseInt(a.dataset.id || '0', 10);
        const idB   = parseInt(b.dataset.id || '0', 10);
        const nameA = a.dataset.name || '';
        const nameB = b.dataset.name || '';
        const roleA = roleWeight[a.dataset.role] || 9;
        const roleB = roleWeight[b.dataset.role] || 9;

        switch (sortMode) {
            case 'id_asc':
                return idA - idB;
            case 'name_asc':
                return nameA.localeCompare(nameB, 'id');
            case 'name_desc':
                return nameB.localeCompare(nameA, 'id');
            case 'role_asc':
                return roleA !== roleB ? roleA - roleB : nameA.localeCompare(nameB, 'id');
            case 'id_desc':
            default:
                return idB - idA;
        }
    });

    rows.forEach((tr) => tbody.appendChild(tr));

    // 2. Saring baris berdasarkan Role, OAuth, dan Keyword
    let visibleCount = 0;

    rows.forEach((tr) => {
        const matchRole   = activeUserRoleFilter === 'ALL' || tr.dataset.role === activeUserRoleFilter;
        const matchOAuth  = oauthFilter === 'ALL' || tr.dataset.oauth === oauthFilter;
        const matchSearch = !keyword || (tr.dataset.search || '').includes(keyword);

        const isVisible = matchRole && matchOAuth && matchSearch;
        tr.style.display = isVisible ? '' : 'none';
        if (isVisible) visibleCount++;
    });

    // 3. Perbarui badge penghitung, tombol reset, dan empty state
    if (counterEl) {
        counterEl.textContent = `Menampilkan ${visibleCount} dari ${totalCount} akun`;
    }

    const hasActiveFilter = (
        activeUserRoleFilter !== 'ALL' ||
        oauthFilter !== 'ALL' ||
        keyword !== '' ||
        sortMode !== 'id_desc'
    );

    if (resetBtn) {
        resetBtn.style.display = hasActiveFilter ? 'inline-flex' : 'none';
    }

    if (emptyEl) {
        emptyEl.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

/**
 * Reset seluruh filter & pencarian ke kondisi awal
 */
function resetUserFilters() {
    activeUserRoleFilter = 'ALL';

    document.querySelectorAll('.usr-filter-btn').forEach((btn) => {
        btn.classList.toggle('active', btn.dataset.roleTab === 'ALL');
    });

    const searchInput = document.getElementById('usr-search-input');
    const clearBtn    = document.getElementById('usr-search-clear');
    if (searchInput) searchInput.value = '';
    if (clearBtn) clearBtn.style.display = 'none';

    if (typeof window.jQuery !== 'undefined' && jQuery.fn && jQuery.fn.select2) {
        window.jQuery('#usr-filter-oauth').val('ALL').trigger('change.select2');
        window.jQuery('#usr-sort-select').val('id_desc').trigger('change.select2');
    } else {
        const oauthEl = document.getElementById('usr-filter-oauth');
        const sortEl  = document.getElementById('usr-sort-select');
        if (oauthEl) oauthEl.value = 'ALL';
        if (sortEl) sortEl.value = 'id_desc';
    }

    applyUserTableFilters();
}

/**
 * Format tampilan opsi Role pada Select2 di dalam Modal
 */
function formatRoleOption(state) {
    if (!state.id || !state.element) return state.text;
    const badge = state.element.dataset.badge || 'student';
    const desc  = state.element.dataset.desc || '';

    const container = document.createElement('div');
    container.className = 'usr-s2-role-opt';
    container.innerHTML = `
        <div class="usr-s2-role-top">
            <span class="usr-s2-role-dot is-${badge}"></span>
            <span>${state.text}</span>
        </div>
        ${desc ? `<span class="usr-s2-role-desc">${desc}</span>` : ''}
    `;
    return container;
}

function formatRoleSelection(state) {
    if (!state.id || !state.element) return state.text;
    const badge = state.element.dataset.badge || 'student';

    const container = document.createElement('span');
    container.className = 'usr-s2-role-selected';
    container.innerHTML = `
        <span class="usr-s2-role-dot is-${badge}"></span>
        <span>${state.text}</span>
    `;
    return container;
}

/**
 * Buka Modal Tambah / Edit Pengguna dengan Select2 Role aktif
 */
function openUserModal(data = null) {
    const isEdit = Boolean(data && data.id);

    openSwalFormModal({
        templateId: 'tpl-modal-user',
        title: isEdit ? `✏️ Edit Pengguna: ${data.name}` : '➕ Tambah Pengguna Baru',
        width: 'min(580px, 95vw)',
        confirmText: isEdit ? '💾 Simpan Perubahan' : '💾 Simpan Pengguna',
        didOpen: () => {
            const popup = (typeof Swal !== 'undefined' && Swal.getPopup)
                ? Swal.getPopup()
                : document;

            const idEl    = popup.querySelector('#usr_id');
            const nameEl  = popup.querySelector('#usr_name');
            const emailEl = popup.querySelector('#usr_email');
            const roleEl  = popup.querySelector('#usr_role');
            const pwEl    = popup.querySelector('#usr_password');

            const bannerEl   = popup.querySelector('#usr_modal_banner');
            const bannerIc   = popup.querySelector('#usr_modal_banner_ic');
            const bannerTit  = popup.querySelector('#usr_modal_banner_title');
            const bannerSub  = popup.querySelector('#usr_modal_banner_sub');
            const pwHint     = popup.querySelector('#usr_pw_hint');
            const pwLabHint  = popup.querySelector('#usr_pw_label_hint');

            if (idEl)    idEl.value    = isEdit ? data.id : '';
            if (nameEl)  nameEl.value  = isEdit ? data.name : '';
            if (emailEl) emailEl.value = isEdit ? data.email : '';
            if (roleEl)  roleEl.value  = isEdit ? data.role : 'student';

            if (isEdit) {
                if (bannerEl)  bannerEl.classList.add('is-edit');
                if (bannerIc)  bannerIc.textContent = '🛠️';
                if (bannerTit) bannerTit.textContent = `Mengubah Akun #${data.id}`;
                if (bannerSub) bannerSub.textContent = 'Kosongkan kolom password jika tidak ingin mengganti kata sandi saat ini.';
                if (pwEl)      pwEl.placeholder = 'Biarkan kosong jika tidak mengubah password';
                if (pwLabHint) pwLabHint.textContent = '(Kosongkan jika tidak diubah)';
                if (pwHint)    pwHint.textContent = 'Isi hanya jika Anda ingin mereset password pengguna ini.';
            } else {
                if (bannerEl)  bannerEl.classList.remove('is-edit');
                if (bannerIc)  bannerIc.textContent = '✨';
                if (bannerTit) bannerTit.textContent = 'Akun Pengguna Baru';
                if (bannerSub) bannerSub.innerHTML = 'Jika password dikosongkan, sistem akan memakai default: <code>password123</code>';
                if (pwEl)      pwEl.placeholder = 'Default user baru: password123';
                if (pwLabHint) pwLabHint.textContent = '(Opsional)';
                if (pwHint)    pwHint.textContent = 'Minimal 6 karakter. Kosongkan untuk memakai password default.';
            }

            // Inisialisasi Select2 untuk dropdown Role di dalam SweetAlert2 Modal
            if (roleEl && typeof window.jQuery !== 'undefined' && jQuery.fn && jQuery.fn.select2) {
                const $ = window.jQuery;
                const $role = $(roleEl);

                if ($role.hasClass('select2-hidden-accessible')) {
                    $role.select2('destroy');
                }

                $role.select2({
                    dropdownParent: $(popup),
                    width: '100%',
                    minimumResultsForSearch: 0,
                    language: USR_SELECT2_LANG,
                    templateResult: formatRoleOption,
                    templateSelection: formatRoleSelection
                });

                $role.val(isEdit ? data.role : 'student').trigger('change');
            }
        }
    });
}

/**
 * Toggle tampil/sembunyikan password di modal
 */
function toggleUserPassword(btnEl) {
    const wrap = btnEl?.closest('.usr-pw-wrap');
    const input = wrap?.querySelector('input');
    if (!input) return;

    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    btnEl.textContent = isHidden ? '🙈' : '👁️';
}

/**
 * Salin alamat email ke clipboard dengan umpan balik singkat
 */
function copyUserEmail(email, btnEl) {
    if (!email) return;

    const markCopied = () => {
        if (!btnEl) return;
        btnEl.classList.add('is-copied');
        const originalTitle = btnEl.title;
        btnEl.title = 'Email disalin!';
        setTimeout(() => {
            btnEl.classList.remove('is-copied');
            btnEl.title = originalTitle || 'Salin email';
        }, 1400);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(email).then(markCopied).catch(() => {});
    } else {
        const temp = document.createElement('textarea');
        temp.value = email;
        temp.style.position = 'fixed';
        temp.style.opacity = '0';
        document.body.appendChild(temp);
        temp.select();
        try {
            document.execCommand('copy');
            markCopied();
        } catch (e) {}
        document.body.removeChild(temp);
    }
}
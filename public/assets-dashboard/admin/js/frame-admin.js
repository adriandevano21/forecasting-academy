/* ==========================================================================
   MASTER TEMPLATE FRAME JS — FORECASTING ACADEMY ADMIN (FULL & COMPLETE)
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    const shell      = document.getElementById('fa-admin-shell');
    const sidebar    = document.getElementById('fa-sidebar');
    const overlay    = document.getElementById('fa-sidebar-overlay');
    const collapseBt = document.getElementById('fa-collapse-btn');
    const openBtn    = document.getElementById('fa-sb-open');
    const closeBtn   = document.getElementById('fa-sb-close');
    const searchInp  = document.getElementById('fa-quick-search');

    // 1. Pulihkan status collapse sidebar pada layar desktop
    const syncCollapseByViewport = () => {
        if (window.innerWidth <= 768) {
            shell?.classList.remove('collapsed');
        } else if (localStorage.getItem('fa_admin_sb_collapsed') === '1') {
            shell?.classList.add('collapsed');
        }
    };
    syncCollapseByViewport();
    window.addEventListener('resize', syncCollapseByViewport);

    collapseBt?.addEventListener('click', () => {
        if (window.innerWidth <= 768) return;
        shell?.classList.toggle('collapsed');
        const isCollapsed = shell?.classList.contains('collapsed') ? '1' : '0';
        localStorage.setItem('fa_admin_sb_collapsed', isCollapsed);
    });

    // 2. Mobile Drawer
    const closeDrawer = () => {
        sidebar?.classList.remove('open');
        overlay?.classList.remove('show');
    };
    openBtn?.addEventListener('click', () => {
        sidebar?.classList.add('open');
        overlay?.classList.add('show');
    });
    closeBtn?.addEventListener('click', closeDrawer);
    overlay?.addEventListener('click', closeDrawer);

    // 3. Global Quick Search Tabel Aktif (Ctrl+K)
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            searchInp?.focus();
        }
    });

    searchInp?.addEventListener('input', () => {
        const keyword = searchInp.value.toLowerCase().trim();
        document.querySelectorAll('.adm-table tbody tr').forEach(row => {
            row.style.display = row.innerText.toLowerCase().includes(keyword) ? '' : 'none';
        });
    });

    // 4. Flash Notification Laravel via SweetAlert2 (Toast Bersih Tanpa Backdrop Gelap)
    const flashSuccess = document.body.dataset.flashSuccess?.trim();
    const flashError   = document.body.dataset.flashError?.trim();

    if (flashSuccess) {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: flashSuccess,
            backdrop: false,
            showConfirmButton: false,
            timer: 3200,
            timerProgressBar: true,
            customClass: { popup: 'fa-swal-toast' },
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
        });
    }

    if (flashError) {
        openSwalUnifiedAlert({
            variant: 'danger',
            title: 'Proses Gagal Dijalankan',
            subtitle: 'Sistem mendeteksi kendala pada data yang dikirimkan.',
            message: flashError
        });
    }
});

// =========================================================================
// UNIFIED MODAL HELPERS & ICONS
// =========================================================================
const FA_MODAL_ICONS = {
    create: `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 8v8M8 12h8"/></svg>`,
    edit:   `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 7.125L16.875 4.5M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/></svg>`,
    danger: `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>`,
    logout: `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"/></svg>`,
    save:   `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>`,
    warn:   `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>`
};

const FA_TABLE_LABELS = {
    tryouts: 'Master Paket Tryout',
    questions: 'Bank Soal & Opsi Jawaban',
    materials: 'Video Materi & Modul',
    packages: 'Katalog Paket & Bundling',
    programs: 'Program Utama',
    subjects: 'Mata Uji',
    topics: 'Bab & Sub-Bab',
    site_settings: 'Pengaturan Beranda',
    landing_menus: 'Menu Navigasi',
    landing_features: 'Fitur Unggulan',
    users: 'Akun Pengguna',
    transactions: 'Data Transaksi',
    user_accesses: 'Hak Akses Paket',
    competency_diagnostics: 'Rapor Competency Diagnostic'
};

function getAdminBaseUrl() {
    return (document.body.dataset.adminBase || '/control-admin').replace(/\/$/, '');
}

function cleanModalLabel(text = '') {
    return String(text).replace(/^[\s✏️➕🗑️🚪💾⚙️⚠️🎯🗂️📦🎬📚🌐👥💳]+/u, '').trim();
}

function escapeHtml(str = '') {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function buildUnifiedHeader(variant, rawTitle, subtitle) {
    const titleText = escapeHtml(cleanModalLabel(rawTitle));
    const subText   = escapeHtml(subtitle);
    const iconSvg   = FA_MODAL_ICONS[variant] || FA_MODAL_ICONS.create;

    return `
        <div class="fa-mh-wrap">
            <div class="fa-mh-icon ic-${variant}">${iconSvg}</div>
            <div class="fa-mh-text">
                <div class="fa-mh-title">${titleText}</div>
                <div class="fa-mh-sub">${subText}</div>
            </div>
        </div>
    `;
}

function submitNativeForm(form) {
    HTMLFormElement.prototype.submit.call(form);
}

// =========================================================================
// 1. MODAL FORM TAMBAH & EDIT
// =========================================================================
function openSwalFormModal({
    templateId,
    title = 'Form Data',
    subtitle = null,
    variant = null,
    width = '640px',
    confirmText = 'Simpan Data',
    didOpen = null
}) {
    const tpl = document.getElementById(templateId);
    if (!tpl) {
        console.error(`Template modal #${templateId} tidak ditemukan.`);
        return;
    }

    const detectedVariant = variant || (/edit|ubah/i.test(title) ? 'edit' : 'create');
    const defaultSub = detectedVariant === 'edit'
        ? 'Perbarui data di bawah ini, lalu klik Simpan untuk menyinkronkan ke database.'
        : 'Lengkapi kolom wajib di bawah ini untuk menambahkan data baru.';

    const btnLabel = escapeHtml(cleanModalLabel(confirmText));
    const confirmBtnClass = detectedVariant === 'edit'
        ? 'fa-swal-btn fa-swal-edit-btn'
        : 'fa-swal-btn fa-swal-confirm';

    Swal.fire({
        title: buildUnifiedHeader(detectedVariant, title, subtitle || defaultSub),
        html: tpl.innerHTML,
        width: width,
        showCloseButton: true,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: `${FA_MODAL_ICONS.save}<span>${btnLabel}</span>`,
        cancelButtonText: 'Batal',
        focusConfirm: false,
        allowEnterKey: false,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        buttonsStyling: false,
        customClass: {
            popup: `fa-swal-popup variant-${detectedVariant}`,
            title: 'fa-swal-title',
            closeButton: 'fa-swal-close',
            htmlContainer: 'fa-swal-html',
            actions: 'fa-swal-actions',
            confirmButton: confirmBtnClass,
            cancelButton: 'fa-swal-btn fa-swal-cancel'
        },
        didOpen: (popup) => {
            if (typeof didOpen === 'function') didOpen(popup);

            const htmlBox = popup.querySelector('.swal2-html-container');
            if (htmlBox) htmlBox.scrollTop = 0;

            const form = popup.querySelector('form');
            if (form) {
                const clearErr = (e) => {
                    e.target.classList.remove('is-invalid');
                    Swal.resetValidationMessage();
                };
                form.addEventListener('input', clearErr);
                form.addEventListener('change', clearErr);

                form.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && e.target.tagName !== 'BUTTON') {
                        e.preventDefault();
                        Swal.clickConfirm();
                    }
                });
            }
        },
        preConfirm: () => {
            const popup = Swal.getPopup();
            const form  = popup?.querySelector('form');
            if (!form) {
                Swal.showValidationMessage('Form tidak ditemukan di dalam modal.');
                return false;
            }

            form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));

            if (!form.checkValidity()) {
                const firstInvalid = form.querySelector(':invalid');
                if (firstInvalid) {
                    firstInvalid.classList.add('is-invalid');
                    firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstInvalid.focus();

                    const labelEl   = firstInvalid.closest('div')?.querySelector('label');
                    const labelText = labelEl ? labelEl.innerText.trim() : (firstInvalid.name || 'Kolom ini');
                    Swal.showValidationMessage(`Periksa "${labelText}": ${firstInvalid.validationMessage}`);
                } else {
                    Swal.showValidationMessage('Mohon lengkapi seluruh kolom wajib dengan format yang benar.');
                }
                return false;
            }

            Swal.showLoading();
            submitNativeForm(form);
            return new Promise(() => {});
        }
    });
}

// =========================================================================
// 2. MODAL KONFIRMASI HAPUS
// =========================================================================
function deleteRecord(table, id, customItemName = null) {
    const tableLabel = FA_TABLE_LABELS[table] || table;

    let itemName = customItemName;
    if (!itemName && typeof window.event !== 'undefined' && window.event?.target) {
        const row      = window.event.target.closest('tr');
        const strongEl = row?.querySelector('td strong');
        if (strongEl && strongEl.innerText.trim()) {
            itemName = strongEl.innerText.trim();
        }
    }
    if (!itemName) itemName = `${tableLabel} #${id}`;

    Swal.fire({
        title: buildUnifiedHeader(
            'danger',
            `Hapus ${tableLabel}`,
            'Konfirmasi penghapusan data permanen dari database.'
        ),
        html: `
            <div class="fa-confirm-card">
                <div class="fa-confirm-target">
                    <div class="fa-confirm-target-info">
                        <small>Data yang akan dihapus (${escapeHtml(tableLabel)})</small>
                        <strong>${escapeHtml(itemName)}</strong>
                    </div>
                    <span class="fa-confirm-id-pill">ID #${escapeHtml(id)}</span>
                </div>
                <div class="fa-confirm-notice notice-danger">
                    ${FA_MODAL_ICONS.warn}
                    <div>
                        <strong>Tindakan tidak dapat dibatalkan.</strong> Data terkait (opsi jawaban, aturan kuota, atau relasi bundling) akan ikut dibersihkan secara otomatis.
                    </div>
                </div>
            </div>
        `,
        width: 'min(490px, 94vw)',
        showCloseButton: true,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: `${FA_MODAL_ICONS.danger}<span>Ya, Hapus Permanen</span>`,
        cancelButtonText: 'Batal',
        focusCancel: true,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        buttonsStyling: false,
        customClass: {
            popup: 'fa-swal-popup variant-danger',
            title: 'fa-swal-title',
            closeButton: 'fa-swal-close',
            htmlContainer: 'fa-swal-html',
            actions: 'fa-swal-actions',
            confirmButton: 'fa-swal-btn fa-swal-danger',
            cancelButton: 'fa-swal-btn fa-swal-cancel'
        },
        preConfirm: () => {
            const form = document.getElementById('universal-delete-form');
            if (!form) {
                Swal.showValidationMessage('Form hapus universal tidak ditemukan.');
                return false;
            }
            form.action = `${getAdminBaseUrl()}/delete/${table}/${id}`;
            Swal.showLoading();
            submitNativeForm(form);
            return new Promise(() => {});
        }
    });
}

// =========================================================================
// 3. MODAL KONFIRMASI LOGOUT
// =========================================================================
function confirmLogout() {
    Swal.fire({
        title: buildUnifiedHeader(
            'logout',
            'Keluar dari Panel Admin',
            'Konfirmasi untuk mengakhiri sesi Control Center Anda.'
        ),
        html: `
            <div class="fa-confirm-card">
                <div class="fa-confirm-notice notice-warning">
                    ${FA_MODAL_ICONS.warn}
                    <div>
                        Pastikan seluruh perubahan data sudah tersimpan. Anda perlu login kembali untuk mengakses halaman <strong>Control Center</strong>.
                    </div>
                </div>
            </div>
        `,
        width: 'min(450px, 94vw)',
        showCloseButton: true,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: `${FA_MODAL_ICONS.logout}<span>Ya, Keluar Sekarang</span>`,
        cancelButtonText: 'Batal',
        focusCancel: true,
        allowOutsideClick: () => !Swal.isLoading(),
        buttonsStyling: false,
        customClass: {
            popup: 'fa-swal-popup variant-logout',
            title: 'fa-swal-title',
            closeButton: 'fa-swal-close',
            htmlContainer: 'fa-swal-html',
            actions: 'fa-swal-actions',
            confirmButton: 'fa-swal-btn fa-swal-warning-btn',
            cancelButton: 'fa-swal-btn fa-swal-cancel'
        },
        preConfirm: () => {
            const form = document.getElementById('fa-logout-form');
            if (!form) return false;
            Swal.showLoading();
            submitNativeForm(form);
            return new Promise(() => {});
        }
    });
}

// =========================================================================
// 4. ALERT ERROR, TOGGLE STATUS & SYNC METADATA TOPIK
// =========================================================================
function openSwalUnifiedAlert({ variant = 'danger', title = 'Informasi', subtitle = '', message = '' }) {
    Swal.fire({
        title: buildUnifiedHeader(variant, title, subtitle || 'Pemberitahuan sistem.'),
        html: `
            <div class="fa-confirm-card">
                <div class="fa-confirm-notice notice-${variant === 'danger' ? 'danger' : 'warning'}">
                    ${FA_MODAL_ICONS.warn}
                    <div>${escapeHtml(message)}</div>
                </div>
            </div>
        `,
        width: 'min(460px, 94vw)',
        showCloseButton: true,
        confirmButtonText: 'Mengerti',
        buttonsStyling: false,
        customClass: {
            popup: `fa-swal-popup variant-${variant}`,
            title: 'fa-swal-title',
            closeButton: 'fa-swal-close',
            htmlContainer: 'fa-swal-html',
            actions: 'fa-swal-actions',
            confirmButton: 'fa-swal-btn fa-swal-confirm'
        }
    });
}

function toggleStatus(table, id, column) {
    Swal.fire({
        html: `
            <div class="fa-loader-inline">
                <div class="fa-spinner-ring"></div>
                <div>
                    <strong style="display:block; font-size:14px; color:#0f172a;">Memperbarui status...</strong>
                    <small style="color:#64748b; font-size:12px;">Menyimpan perubahan ke database.</small>
                </div>
            </div>
        `,
        width: '360px',
        showConfirmButton: false,
        allowOutsideClick: false,
        allowEscapeKey: false,
        customClass: { popup: 'fa-swal-loader' }
    });

    const form = document.getElementById('universal-toggle-form');
    if (form) {
        form.action = `${getAdminBaseUrl()}/toggle/${table}/${id}/${column}`;
        submitNativeForm(form);
    }
}

function syncTopicMetadata(selectEl, catInputId, chapInputId, subChapInputId) {
    const opt = selectEl.options[selectEl.selectedIndex];
    if (!opt) return;
    const cat  = opt.getAttribute('data-category');
    const chap = opt.getAttribute('data-chapter');
    const sub  = opt.getAttribute('data-subchapter');

    if (cat && document.getElementById(catInputId)) document.getElementById(catInputId).value = cat;
    if (chap && document.getElementById(chapInputId)) document.getElementById(chapInputId).value = chap;
    if (sub && document.getElementById(subChapInputId)) document.getElementById(subChapInputId).value = sub;
}
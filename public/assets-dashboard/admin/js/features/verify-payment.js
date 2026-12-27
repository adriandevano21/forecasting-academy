/* ==========================================================================
   JS FITUR VERIFIKASI PEMBAYARAN QRIS — SORTING, SEARCH, DELETE & BULK MANUAL
   ========================================================================== */

const VP_STATE = {
    sortKey: 'default',
    sortDir: 'asc',
    manualSelectedIds: new Set(),
    manualMatchedEmailIds: new Set(),
    manualActiveTab: 'picker'
};

function getTrxById(id) {
    const map = window.__VP_TRX_MAP__ || {};
    return map[id] || map[String(id)] || null;
}

function formatRupiah(num) {
    const n = Number(num || 0);
    return 'Rp ' + n.toLocaleString('id-ID');
}

/* ==========================================================================
   INISIALISASI TABEL: LIVE SEARCH, SORTING, & MULTI-SELECT CHECKBOX
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('vp-search-input');
    const searchClear = document.getElementById('vp-search-clear');
    const quickSort   = document.getElementById('vp-quick-sort');
    const checkAll    = document.getElementById('vp-check-all');

    // 1. Live Search
    if (searchInput) {
        searchInput.addEventListener('input', () => {
            if (searchClear) {
                searchClear.style.display = searchInput.value.trim() ? 'block' : 'none';
            }
            applyTableSearch();
        });
    }

    if (searchClear && searchInput) {
        searchClear.addEventListener('click', () => {
            searchInput.value = '';
            searchClear.style.display = 'none';
            applyTableSearch();
            searchInput.focus();
        });
    }

    // 2. Klik Header Kolom untuk Sorting
    document.querySelectorAll('#verify-payment-table thead th.vp-sortable').forEach(th => {
        th.addEventListener('click', () => {
            const key = th.dataset.sortKey;
            if (!key) return;

            if (VP_STATE.sortKey === key) {
                VP_STATE.sortDir = VP_STATE.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                VP_STATE.sortKey = key;
                VP_STATE.sortDir = (key === 'date' || key === 'amount') ? 'desc' : 'asc';
            }

            applyTableSort(VP_STATE.sortKey, VP_STATE.sortDir);
            syncQuickSortDropdown();
        });
    });

    // 3. Dropdown Quick Sort
    if (quickSort) {
        quickSort.addEventListener('change', () => {
            const [key, dir] = String(quickSort.value || 'default:asc').split(':');
            VP_STATE.sortKey = key || 'default';
            VP_STATE.sortDir = dir || 'asc';
            applyTableSort(VP_STATE.sortKey, VP_STATE.sortDir);
        });
    }

    // 4. Checkbox Pilih Semua & Per Baris
    if (checkAll) {
        checkAll.addEventListener('change', () => {
            const checked = checkAll.checked;
            getVisibleDataRows().forEach(row => {
                const cb = row.querySelector('.vp-row-check');
                if (cb) {
                    cb.checked = checked;
                    row.classList.toggle('is-checked', checked);
                }
            });
            updateBulkBar();
        });
    }

    document.querySelectorAll('.vp-row-check').forEach(cb => {
        cb.addEventListener('change', () => {
            const row = cb.closest('.vp-data-row');
            if (row) row.classList.toggle('is-checked', cb.checked);
            syncCheckAllState();
            updateBulkBar();
        });
    });
});

function getAllDataRows() {
    return Array.from(document.querySelectorAll('#vp-table-body tr.vp-data-row'));
}

function getVisibleDataRows() {
    return getAllDataRows().filter(row => row.style.display !== 'none');
}

function applyTableSearch() {
    const kw = (document.getElementById('vp-search-input')?.value || '').trim().toLowerCase();
    const rows = getAllDataRows();
    let visibleCount = 0;

    rows.forEach(row => {
        const hay = row.dataset.search || '';
        const match = !kw || hay.includes(kw);
        row.style.display = match ? '' : 'none';
        if (match) visibleCount++;
    });

    const cntEl = document.getElementById('vp-visible-count');
    if (cntEl) cntEl.textContent = String(visibleCount);

    const noRow = document.getElementById('vp-no-search-row');
    if (noRow) {
        noRow.style.display = (rows.length > 0 && visibleCount === 0) ? '' : 'none';
    }

    syncCheckAllState();
    updateBulkBar();
}

function applyTableSort(key, dir) {
    const tbody = document.getElementById('vp-table-body');
    if (!tbody) return;

    const rows = getAllDataRows();
    if (rows.length === 0) return;

    const noSearchRow = document.getElementById('vp-no-search-row');
    const multiplier = dir === 'desc' ? -1 : 1;

    rows.sort((a, b) => {
        if (key === 'default') {
            return (Number(a.dataset.defaultOrder || 0) - Number(b.dataset.defaultOrder || 0));
        }

        if (key === 'date' || key === 'amount' || key === 'status') {
            const av = Number(a.dataset[`sort${capitalize(key)}`] || 0);
            const bv = Number(b.dataset[`sort${capitalize(key)}`] || 0);
            if (av !== bv) return (av - bv) * multiplier;
            // Tie-breaker: terbaru di atas
            return Number(b.dataset.sortDate || 0) - Number(a.dataset.sortDate || 0);
        }

        const av = String(a.dataset[`sort${capitalize(key)}`] || '');
        const bv = String(b.dataset[`sort${capitalize(key)}`] || '');
        const cmp = av.localeCompare(bv, 'id', { sensitivity: 'base' });
        if (cmp !== 0) return cmp * multiplier;
        return Number(b.dataset.sortDate || 0) - Number(a.dataset.sortDate || 0);
    });

    rows.forEach(r => tbody.appendChild(r));
    if (noSearchRow) tbody.appendChild(noSearchRow);

    // Update indikator panah header
    document.querySelectorAll('#verify-payment-table thead th.vp-sortable').forEach(th => {
        th.classList.remove('is-sort-asc', 'is-sort-desc');
        if (th.dataset.sortKey === key) {
            th.classList.add(dir === 'asc' ? 'is-sort-asc' : 'is-sort-desc');
        }
    });
}

function capitalize(str) {
    return str ? str.charAt(0).toUpperCase() + str.slice(1) : '';
}

function syncQuickSortDropdown() {
    const quickSort = document.getElementById('vp-quick-sort');
    if (!quickSort) return;
    const targetVal = `${VP_STATE.sortKey}:${VP_STATE.sortDir}`;
    const hasOption = Array.from(quickSort.options).some(o => o.value === targetVal);
    if (hasOption) quickSort.value = targetVal;
}

function syncCheckAllState() {
    const checkAll = document.getElementById('vp-check-all');
    if (!checkAll) return;

    const visibleRows = getVisibleDataRows();
    if (visibleRows.length === 0) {
        checkAll.checked = false;
        checkAll.indeterminate = false;
        return;
    }

    const checkedCount = visibleRows.filter(r => r.querySelector('.vp-row-check')?.checked).length;
    checkAll.checked = checkedCount === visibleRows.length;
    checkAll.indeterminate = checkedCount > 0 && checkedCount < visibleRows.length;
}

function getCheckedRows() {
    return getAllDataRows().filter(r => r.querySelector('.vp-row-check')?.checked);
}

function updateBulkBar() {
    const bulkBar = document.getElementById('vp-bulk-bar');
    if (!bulkBar) return;

    const checkedRows = getCheckedRows();
    if (checkedRows.length === 0) {
        bulkBar.style.display = 'none';
        return;
    }

    const totalAmt = checkedRows.reduce((sum, r) => sum + Number(r.dataset.amount || 0), 0);
    document.getElementById('vp-bulk-count').textContent = String(checkedRows.length);
    document.getElementById('vp-bulk-amount-summary').textContent = `Total nominal terpilih: ${formatRupiah(totalAmt)}`;
    bulkBar.style.display = 'flex';
}

function clearRowSelections() {
    getAllDataRows().forEach(row => {
        const cb = row.querySelector('.vp-row-check');
        if (cb) cb.checked = false;
        row.classList.remove('is-checked');
    });
    syncCheckAllState();
    updateBulkBar();
}

/* ==========================================================================
   SALIN KODE INVOICE 1-KLIK
   ========================================================================== */
function copyInvoiceCode(btnEl, invoiceCode) {
    if (!invoiceCode) return;
    const onCopied = () => {
        const hint = btnEl.querySelector('.vp-copy-hint');
        btnEl.classList.add('is-copied');
        if (hint) hint.textContent = '✓';
        setTimeout(() => {
            btnEl.classList.remove('is-copied');
            if (hint) hint.textContent = '📋';
        }, 1200);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(invoiceCode).then(onCopied).catch(() => {});
    } else {
        const ta = document.createElement('textarea');
        ta.value = invoiceCode;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        onCopied();
    }
}

/* ==========================================================================
   1. MODAL KONFIRMASI APPROVE / REJECT / REVERT / DELETE SATUAN & BULK
   ========================================================================== */
function submitActionForm(url, method = 'POST', reason = '', revokeAccess = true) {
    const form = document.getElementById('vp-action-form');
    if (!form) return false;
    form.action = url;
    document.getElementById('vp-action-method').value = method;
    document.getElementById('vp-action-reason').value = reason;
    document.getElementById('vp-action-revoke').value = revokeAccess ? '1' : '0';
    Swal.showLoading();
    submitNativeForm(form);
    return new Promise(() => {});
}

function confirmApprovePayment(btnEl, trxId) {
    const actionUrl = btnEl?.dataset?.url;
    const trx = getTrxById(trxId);
    if (!actionUrl || !trx) return;

    Swal.fire({
        title: buildUnifiedHeader(
            'create',
            'Verifikasi & Setujui Pembayaran',
            'Konfirmasi dana QRIS telah masuk dan aktifkan paket belajar peserta.'
        ),
        html: `
            <div class="fa-confirm-card">
                <div class="fa-confirm-target">
                    <div class="fa-confirm-target-info">
                        <small>${escapeHtml(trx.user_name)} (${escapeHtml(trx.user_email)})</small>
                        <strong>${escapeHtml(trx.package_name)}</strong>
                    </div>
                    <span class="fa-confirm-id-pill">${escapeHtml(trx.amount_fmt)}</span>
                </div>
                <div class="vp-modal-info">
                    Invoice <strong>${escapeHtml(trx.invoice_code)}</strong> akan diubah menjadi <strong>LUNAS (PAID)</strong> dan hak akses paket aktif otomatis selama <strong>${escapeHtml(trx.package_days)} hari</strong>.
                </div>
            </div>
        `,
        width: 'min(510px, 94vw)',
        showCloseButton: true,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: `${FA_MODAL_ICONS.save}<span>Ya, Setujui & Aktifkan</span>`,
        cancelButtonText: 'Batal',
        focusConfirm: false,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        buttonsStyling: false,
        customClass: {
            popup: 'fa-swal-popup variant-create',
            title: 'fa-swal-title',
            closeButton: 'fa-swal-close',
            htmlContainer: 'fa-swal-html',
            actions: 'fa-swal-actions',
            confirmButton: 'fa-swal-btn fa-swal-confirm',
            cancelButton: 'fa-swal-btn fa-swal-cancel'
        },
        preConfirm: () => submitActionForm(actionUrl, 'POST', '', true)
    });
}

function confirmRejectPayment(btnEl, trxId) {
    const actionUrl = btnEl?.dataset?.url;
    const trx = getTrxById(trxId);
    if (!actionUrl || !trx) return;

    Swal.fire({
        title: buildUnifiedHeader(
            'danger',
            'Tolak Pembayaran QRIS',
            'Tandai invoice ini sebagai ditolak / tidak valid.'
        ),
        html: `
            <div class="fa-confirm-card">
                <div class="fa-confirm-target">
                    <div class="fa-confirm-target-info">
                        <small>${escapeHtml(trx.user_name)} • ${escapeHtml(trx.package_name)}</small>
                        <strong>${escapeHtml(trx.invoice_code)}</strong>
                    </div>
                    <span class="fa-confirm-id-pill">${escapeHtml(trx.amount_fmt)}</span>
                </div>
                <div>
                    <label class="adm-label">Alasan Penolakan (Opsional)</label>
                    <input type="text" id="swal-reject-reason" class="adm-input" placeholder="Misal: Dana tidak ditemukan di mutasi QRIS">
                </div>
                <div class="fa-confirm-notice notice-danger">
                    ${FA_MODAL_ICONS.warn}
                    <div>Peserta tidak akan mendapatkan akses paket belajar dari transaksi ini.</div>
                </div>
            </div>
        `,
        width: 'min(500px, 94vw)',
        showCloseButton: true,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: `${FA_MODAL_ICONS.danger}<span>Ya, Tolak Transaksi</span>`,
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
            const reasonVal = document.getElementById('swal-reject-reason')?.value || '';
            return submitActionForm(actionUrl, 'POST', reasonVal, true);
        }
    });
}

function confirmRevertPayment(btnEl, trxId) {
    const actionUrl = btnEl?.dataset?.url;
    const trx = getTrxById(trxId);
    if (!actionUrl || !trx) return;

    Swal.fire({
        title: buildUnifiedHeader(
            'logout',
            'Kembalikan Status ke Pending',
            'Batalkan status saat ini dan kembalikan transaksi ke antrean verifikasi.'
        ),
        html: `
            <div class="fa-confirm-card">
                <div class="fa-confirm-target">
                    <div class="fa-confirm-target-info">
                        <small>${escapeHtml(trx.user_name)} • ${escapeHtml(trx.package_name)}</small>
                        <strong>${escapeHtml(trx.invoice_code)}</strong>
                    </div>
                    <span class="fa-confirm-id-pill">${escapeHtml(trx.status_label)}</span>
                </div>
                <div class="fa-confirm-notice notice-warning">
                    ${FA_MODAL_ICONS.warn}
                    <div>
                        Status transaksi akan dikembalikan menjadi <strong>PENDING</strong>. Jika sebelumnya berstatus Lunas, hak akses paket terkait akan ikut dicabut otomatis.
                    </div>
                </div>
            </div>
        `,
        width: 'min(500px, 94vw)',
        showCloseButton: true,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: `${FA_MODAL_ICONS.save}<span>Ya, Kembalikan ke Pending</span>`,
        cancelButtonText: 'Batal',
        focusCancel: true,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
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
        preConfirm: () => submitActionForm(actionUrl, 'POST', '', true)
    });
}

function confirmDeletePayment(btnEl, trxId) {
    const actionUrl = btnEl?.dataset?.url;
    const trx = getTrxById(trxId);
    if (!actionUrl || !trx) return;

    const isPaid = trx.status_raw === 'paid';

    Swal.fire({
        title: buildUnifiedHeader(
            'danger',
            'Hapus Transaksi Permanen',
            'Data invoice akan dihapus dari antrean verifikasi pembayaran.'
        ),
        html: `
            <div class="fa-confirm-card">
                <div class="fa-confirm-target">
                    <div class="fa-confirm-target-info">
                        <small>${escapeHtml(trx.user_name)} • ${escapeHtml(trx.package_name)}</small>
                        <strong>${escapeHtml(trx.invoice_code)} (${escapeHtml(trx.status_label)})</strong>
                    </div>
                    <span class="fa-confirm-id-pill">${escapeHtml(trx.amount_fmt)}</span>
                </div>
                ${isPaid ? `
                    <label class="vp-revoke-check">
                        <input type="checkbox" id="swal-delete-revoke" checked>
                        <span>Cabut juga hak akses paket peserta terkait (jika tidak ada transaksi lunas lain untuk paket ini).</span>
                    </label>
                ` : ''}
                <div class="fa-confirm-notice notice-danger">
                    ${FA_MODAL_ICONS.warn}
                    <div>Tindakan ini bersifat permanen dan tidak dapat dibatalkan.</div>
                </div>
            </div>
        `,
        width: 'min(510px, 94vw)',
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
            const revokeChk = document.getElementById('swal-delete-revoke');
            const shouldRevoke = revokeChk ? revokeChk.checked : true;
            return submitActionForm(actionUrl, 'DELETE', '', shouldRevoke);
        }
    });
}

function confirmBulkDeletePayments() {
    const checkedRows = getCheckedRows();
    if (checkedRows.length === 0) return;

    const ids = checkedRows.map(r => Number(r.dataset.id));
    const paidCount = checkedRows.filter(r => r.dataset.status === 'paid').length;
    const totalAmt = checkedRows.reduce((sum, r) => sum + Number(r.dataset.amount || 0), 0);

    Swal.fire({
        title: buildUnifiedHeader(
            'danger',
            `Hapus ${ids.length} Transaksi Terpilih`,
            'Menghapus beberapa data transaksi sekaligus dari antrean verifikasi.'
        ),
        html: `
            <div class="fa-confirm-card">
                <div class="fa-confirm-target">
                    <div class="fa-confirm-target-info">
                        <small>Total Dipilih</small>
                        <strong>${ids.length} Transaksi${paidCount > 0 ? ` (${paidCount} berstatus Lunas)` : ''}</strong>
                    </div>
                    <span class="fa-confirm-id-pill">${escapeHtml(formatRupiah(totalAmt))}</span>
                </div>
                ${paidCount > 0 ? `
                    <label class="vp-revoke-check">
                        <input type="checkbox" id="swal-bulk-delete-revoke" checked>
                        <span>Cabut hak akses paket terkait untuk transaksi berstatus <strong>Lunas</strong> yang dihapus.</span>
                    </label>
                ` : ''}
                <div class="fa-confirm-notice notice-danger">
                    ${FA_MODAL_ICONS.warn}
                    <div>Seluruh transaksi yang dicentang akan dihapus permanen dari database.</div>
                </div>
            </div>
        `,
        width: 'min(520px, 94vw)',
        showCloseButton: true,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: `${FA_MODAL_ICONS.danger}<span>Hapus ${ids.length} Transaksi</span>`,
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
            const form = document.getElementById('vp-bulk-delete-form');
            const container = document.getElementById('vp-bulk-ids-container');
            if (!form || !container) return false;

            const revokeChk = document.getElementById('swal-bulk-delete-revoke');
            document.getElementById('vp-bulk-revoke').value = (revokeChk ? revokeChk.checked : true) ? '1' : '0';

            container.innerHTML = ids
                .map(id => `<input type="hidden" name="transaction_ids[]" value="${id}">`)
                .join('');

            Swal.showLoading();
            submitNativeForm(form);
            return new Promise(() => {});
        }
    });
}

/* ==========================================================================
   2. MODAL DETAIL TRANSAKSI & INVOICE
   ========================================================================== */
function openPaymentDetailModal(trxId) {
    const trx = getTrxById(trxId);
    if (!trx) return;

    Swal.fire({
        title: buildUnifiedHeader(
            'edit',
            `Detail Invoice ${trx.invoice_code}`,
            'Rincian lengkap pesanan & status aktivasi paket peserta.'
        ),
        html: `
            <div class="vp-detail-grid">
                <div class="vp-detail-box">
                    <small>Kode Invoice</small>
                    <strong>${escapeHtml(trx.invoice_code)}</strong>
                </div>
                <div class="vp-detail-box">
                    <small>Status Pembayaran</small>
                    <strong>${escapeHtml(trx.status_label)}</strong>
                </div>
                <div class="vp-detail-box">
                    <small>Nama Peserta</small>
                    <strong>${escapeHtml(trx.user_name)}</strong>
                </div>
                <div class="vp-detail-box">
                    <small>Email Peserta</small>
                    <strong>${escapeHtml(trx.user_email)}</strong>
                </div>
                <div class="vp-detail-box">
                    <small>Paket Belajar</small>
                    <strong>${escapeHtml(trx.package_name)}</strong>
                </div>
                <div class="vp-detail-box">
                    <small>Nominal & Metode</small>
                    <strong>${escapeHtml(trx.amount_fmt)} (${escapeHtml(trx.method)})</strong>
                </div>
                <div class="vp-detail-box">
                    <small>Tanggal Pesanan</small>
                    <strong>${escapeHtml(trx.created_at)}</strong>
                </div>
                <div class="vp-detail-box">
                    <small>Waktu Diverifikasi Lunas</small>
                    <strong>${escapeHtml(trx.paid_at)}</strong>
                </div>
            </div>
            ${trx.notes ? `
                <div class="vp-detail-box mt-10">
                    <small>Catatan / Masa Aktif</small>
                    <strong>${escapeHtml(trx.notes)}</strong>
                </div>
            ` : ''}
        `,
        width: 'min(600px, 94vw)',
        showCloseButton: true,
        confirmButtonText: 'Tutup',
        buttonsStyling: false,
        customClass: {
            popup: 'fa-swal-popup variant-edit',
            title: 'fa-swal-title',
            closeButton: 'fa-swal-close',
            htmlContainer: 'fa-swal-html',
            actions: 'fa-swal-actions',
            confirmButton: 'fa-swal-btn fa-swal-confirm'
        }
    });
}

/* ==========================================================================
   3. MODAL AKTIVASI MANUAL & BULK MULTI-USER UNTUK PAKET YANG SAMA
   ========================================================================== */
function openManualActivateModal() {
    const tpl = document.getElementById('tpl-modal-manual-activate');
    if (!tpl) return;

    VP_STATE.manualSelectedIds = new Set();
    VP_STATE.manualMatchedEmailIds = new Set();
    VP_STATE.manualActiveTab = 'picker';

    Swal.fire({
        title: buildUnifiedHeader(
            'create',
            'Aktivasi Manual / Bulk Paket Peserta',
            'Aktifkan 1 atau banyak peserta sekaligus pada paket belajar yang sama.'
        ),
        html: tpl.innerHTML,
        width: 'min(760px, 96vw)',
        showCloseButton: true,
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText: `${FA_MODAL_ICONS.save}<span>Aktifkan Paket Sekarang</span>`,
        cancelButtonText: 'Batal',
        focusConfirm: false,
        allowOutsideClick: () => !Swal.isLoading(),
        allowEscapeKey: () => !Swal.isLoading(),
        buttonsStyling: false,
        customClass: {
            popup: 'fa-swal-popup variant-create',
            title: 'fa-swal-title',
            closeButton: 'fa-swal-close',
            htmlContainer: 'fa-swal-html',
            actions: 'fa-swal-actions',
            confirmButton: 'fa-swal-btn fa-swal-confirm',
            cancelButton: 'fa-swal-btn fa-swal-cancel'
        },
        didOpen: () => {
            renderManualUserList();
            updateManualBulkSummary();
        },
        preConfirm: () => {
            const form = document.getElementById('vp-manual-bulk-form');
            const pkgEl = document.getElementById('ma_package_id');
            const amtEl = document.getElementById('ma_amount');
            const daysEl = document.getElementById('ma_days');

            if (!pkgEl?.value) {
                Swal.showValidationMessage('Silakan pilih paket belajar terlebih dahulu.');
                return false;
            }
            if (amtEl?.value === '' || Number(amtEl.value) < 0) {
                Swal.showValidationMessage('Nominal pembayaran per peserta wajib diisi (minimal 0).');
                return false;
            }
            if (!daysEl?.value || Number(daysEl.value) < 1) {
                Swal.showValidationMessage('Masa aktif paket minimal 1 hari.');
                return false;
            }

            const combinedIds = getCombinedManualUserIds();
            if (combinedIds.length === 0) {
                Swal.showValidationMessage('Pilih minimal 1 peserta melalui daftar akun atau tempel email yang terdaftar.');
                return false;
            }

            syncHiddenManualUserInputs();
            Swal.showLoading();
            submitNativeForm(form);
            return new Promise(() => {});
        }
    });
}

function getFilteredManualUsers() {
    const allUsers = window.__VP_STUDENTS__ || [];
    const kw = (document.getElementById('ma-user-search')?.value || '').trim().toLowerCase();
    const role = (document.getElementById('ma-role-filter')?.value || 'all').toLowerCase();

    return allUsers.filter(u => {
        const matchRole = role === 'all' || u.role === role;
        const matchKw = !kw || u.name.toLowerCase().includes(kw) || u.email.toLowerCase().includes(kw);
        return matchRole && matchKw;
    });
}

function renderManualUserList() {
    const listEl = document.getElementById('ma-user-checklist');
    const metaEl = document.getElementById('ma-list-meta');
    if (!listEl) return;

    const filtered = getFilteredManualUsers();
    const totalAll = (window.__VP_STUDENTS__ || []).length;

    if (metaEl) {
        metaEl.textContent = `Menampilkan ${filtered.length} dari ${totalAll} akun`;
    }

    if (filtered.length === 0) {
        listEl.innerHTML = `<div style="grid-column:1/-1; text-align:center; padding:18px; color:#64748b; font-size:12px;">Tidak ada akun yang cocok dengan filter.</div>`;
        return;
    }

    listEl.innerHTML = filtered.map(u => {
        const isPicked = VP_STATE.manualSelectedIds.has(u.id);
        const roleCls = `role-${escapeHtml(u.role)}`;
        return `
            <label class="vp-uchk-item ${isPicked ? 'is-picked' : ''}" data-uid="${u.id}">
                <input type="checkbox" ${isPicked ? 'checked' : ''} onchange="toggleManualUser(${u.id}, this)">
                <div class="vp-uchk-meta">
                    <div class="vp-uchk-name">
                        <span>${escapeHtml(u.name)}</span>
                        <em class="vp-role-mini ${roleCls}">${escapeHtml(u.role)}</em>
                    </div>
                    <span class="vp-uchk-email">${escapeHtml(u.email)}</span>
                </div>
            </label>
        `;
    }).join('');
}

function toggleManualUser(userId, checkboxEl) {
    const id = Number(userId);
    if (checkboxEl.checked) {
        VP_STATE.manualSelectedIds.add(id);
    } else {
        VP_STATE.manualSelectedIds.delete(id);
    }
    checkboxEl.closest('.vp-uchk-item')?.classList.toggle('is-picked', checkboxEl.checked);
    updateManualBulkSummary();
}

function selectAllVisibleManualUsers() {
    getFilteredManualUsers().forEach(u => VP_STATE.manualSelectedIds.add(u.id));
    renderManualUserList();
    updateManualBulkSummary();
}

function clearManualUserSelection() {
    VP_STATE.manualSelectedIds.clear();
    renderManualUserList();
    updateManualBulkSummary();
}

function removeManualUserChip(userId) {
    VP_STATE.manualSelectedIds.delete(Number(userId));
    renderManualUserList();
    updateManualBulkSummary();
}

function switchManualUserTab(tabName) {
    VP_STATE.manualActiveTab = tabName;
    document.querySelectorAll('.vp-mode-tab').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.maTab === tabName);
    });
    const pickerPanel = document.getElementById('ma-panel-picker');
    const emailsPanel = document.getElementById('ma-panel-emails');
    if (pickerPanel) pickerPanel.style.display = tabName === 'picker' ? 'block' : 'none';
    if (emailsPanel) emailsPanel.style.display = tabName === 'emails' ? 'block' : 'none';
}

function analyzeBulkEmailsInput() {
    const raw = document.getElementById('ma-bulk-emails')?.value || '';
    const feedback = document.getElementById('ma-email-feedback');
    const allUsers = window.__VP_STUDENTS__ || [];

    const emailMap = new Map();
    allUsers.forEach(u => emailMap.set(String(u.email).toLowerCase(), u.id));

    const tokens = raw
        .split(/[\r\n,;\s]+/)
        .map(s => s.trim().toLowerCase())
        .filter(Boolean);

    const uniqueTokens = Array.from(new Set(tokens));
    const matchedIds = new Set();
    const notFound = [];

    uniqueTokens.forEach(email => {
        if (emailMap.has(email)) {
            matchedIds.add(emailMap.get(email));
        } else {
            notFound.push(email);
        }
    });

    VP_STATE.manualMatchedEmailIds = matchedIds;

    if (feedback) {
        if (uniqueTokens.length === 0) {
            feedback.innerHTML = 'Email yang cocok dengan akun terdaftar akan otomatis diaktivasi pada paket terpilih.';
        } else {
            const notFoundTxt = notFound.length > 0
                ? `<span style="color:#be123c; font-weight:700;"> • ${notFound.length} tidak terdaftar</span>`
                : '';
            feedback.innerHTML = `<span style="color:#065f46; font-weight:700;">✓ ${matchedIds.size} akun cocok</span>${notFoundTxt}`;
        }
    }

    updateManualBulkSummary();
}

function getCombinedManualUserIds() {
    const combined = new Set([...VP_STATE.manualSelectedIds, ...VP_STATE.manualMatchedEmailIds]);
    return Array.from(combined);
}

function syncHiddenManualUserInputs() {
    const container = document.getElementById('ma-hidden-user-ids');
    if (!container) return;
    const ids = Array.from(VP_STATE.manualSelectedIds);
    container.innerHTML = ids
        .map(id => `<input type="hidden" name="user_ids[]" value="${id}">`)
        .join('');
}

function updateManualBulkSummary() {
    const combinedIds = getCombinedManualUserIds();
    const count = combinedIds.length;

    const counterEl = document.getElementById('ma-selected-counter');
    if (counterEl) counterEl.textContent = `${count} Peserta Dipilih`;

    // Render chips hanya dari checklist agar mudah dihapus satu per satu
    const chipsEl = document.getElementById('ma-selected-chips');
    if (chipsEl) {
        const allUsers = window.__VP_STUDENTS__ || [];
        const userMap = new Map(allUsers.map(u => [u.id, u]));
        const pickedList = Array.from(VP_STATE.manualSelectedIds).map(id => userMap.get(id)).filter(Boolean);

        if (pickedList.length > 0) {
            chipsEl.style.display = 'flex';
            chipsEl.innerHTML = pickedList.map(u => `
                <span class="vp-chip">
                    <span>${escapeHtml(u.name)}</span>
                    <button type="button" onclick="removeManualUserChip(${u.id})" title="Hapus dari pilihan">&times;</button>
                </span>
            `).join('');
        } else {
            chipsEl.style.display = 'none';
            chipsEl.innerHTML = '';
        }
    }

    // Update strip ringkasan nominal
    const summaryText = document.getElementById('ma-summary-text');
    if (summaryText) {
        const pkgEl = document.getElementById('ma_package_id');
        const amtPerUser = Number(document.getElementById('ma_amount')?.value || 0);
        const total = count * amtPerUser;

        if (count === 0 || !pkgEl?.value) {
            summaryText.textContent = 'Pilih paket & minimal 1 peserta';
        } else {
            summaryText.textContent = `${count} peserta × ${formatRupiah(amtPerUser)} = ${formatRupiah(total)}`;
        }
    }

    syncHiddenManualUserInputs();
}

function syncManualPackagePrice(selectEl) {
    const opt = selectEl.options[selectEl.selectedIndex];
    if (!opt || !opt.value) {
        updateManualBulkSummary();
        return;
    }

    const price = opt.getAttribute('data-price');
    const days  = opt.getAttribute('data-days');

    const amtInp  = document.getElementById('ma_amount');
    const daysInp = document.getElementById('ma_days');

    if (amtInp && price !== null) amtInp.value = price;
    if (daysInp && days !== null) daysInp.value = days;

    updateManualBulkSummary();
}
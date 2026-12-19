/* ==========================================================================
   JS FITUR VERIFIKASI PEMBAYARAN QRIS — UNIFIED SWEETALERT2 MODALS
   ========================================================================== */

/**
 * 1. Modal Konfirmasi Setujui Pembayaran & Aktifkan Paket (APPROVE)
 */
function confirmApprovePayment(btnEl, trx) {
    const actionUrl = btnEl?.dataset?.url;
    if (!actionUrl) return;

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
        preConfirm: () => {
            const form = document.getElementById('vp-action-form');
            if (!form) return false;
            form.action = actionUrl;
            document.getElementById('vp-action-reason').value = '';
            Swal.showLoading();
            submitNativeForm(form);
            return new Promise(() => {});
        }
    });
}

/**
 * 2. Modal Konfirmasi Tolak Pembayaran (REJECT)
 */
function confirmRejectPayment(btnEl, trx) {
    const actionUrl = btnEl?.dataset?.url;
    if (!actionUrl) return;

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
            const form = document.getElementById('vp-action-form');
            if (!form) return false;
            const reasonVal = document.getElementById('swal-reject-reason')?.value || '';
            form.action = actionUrl;
            document.getElementById('vp-action-reason').value = reasonVal;
            Swal.showLoading();
            submitNativeForm(form);
            return new Promise(() => {});
        }
    });
}

/**
 * 3. Modal Konfirmasi Batalkan Lunas / Kembalikan ke Pending (REVERT)
 */
function confirmRevertPayment(btnEl, trx) {
    const actionUrl = btnEl?.dataset?.url;
    if (!actionUrl) return;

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
        preConfirm: () => {
            const form = document.getElementById('vp-action-form');
            if (!form) return false;
            form.action = actionUrl;
            document.getElementById('vp-action-reason').value = '';
            Swal.showLoading();
            submitNativeForm(form);
            return new Promise(() => {});
        }
    });
}

/**
 * 4. Modal Detail Transaksi & Invoice
 */
function openPaymentDetailModal(trx) {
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
                    <small>Catatan</small>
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

/**
 * 5. Modal Form Aktivasi Paket Manual oleh Admin
 */
function openManualActivateModal() {
    openSwalFormModal({
        templateId: 'tpl-modal-manual-activate',
        title: 'Aktivasi Manual Paket Peserta',
        subtitle: 'Buat transaksi lunas secara manual dan langsung buka akses paket belajar.',
        variant: 'create',
        width: 'min(600px, 95vw)',
        confirmText: 'Aktifkan Paket Sekarang'
    });
}

/**
 * Auto-fill nominal & masa aktif ketika paket dipilih di Modal Aktivasi Manual
 */
function syncManualPackagePrice(selectEl) {
    const opt = selectEl.options[selectEl.selectedIndex];
    if (!opt || !opt.value) return;

    const price = opt.getAttribute('data-price');
    const days  = opt.getAttribute('data-days');

    const amtInp  = document.getElementById('ma_amount');
    const daysInp = document.getElementById('ma_days');

    if (amtInp && price !== null) amtInp.value = price;
    if (daysInp && days !== null) daysInp.value = days;
}
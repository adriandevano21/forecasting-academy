function openTrxModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-trx',
        title: data ? `✏️ Edit Transaksi: ${data.invoice_code}` : '➕ Tambah Transaksi Baru',
        width: 'min(560px, 95vw)',
        confirmText: '💾 Simpan Transaksi',
        didOpen: () => {
            document.getElementById('trx_id').value = data ? data.id : '';
            if (data) {
                document.getElementById('trx_user').value = data.user_id;
                document.getElementById('trx_pkg').value = data.package_id;
            }
            document.getElementById('trx_amt').value = data ? data.total_amount : 149000;
            document.getElementById('trx_status').value = data ? data.payment_status : 'paid';
        }
    });
}

function openAccessModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-access',
        title: data ? '✏️ Edit Masa Aktif Hak Akses' : '➕ Beri Hak Akses Paket Baru',
        width: 'min(540px, 95vw)',
        confirmText: '💾 Simpan Hak Akses',
        didOpen: () => {
            document.getElementById('acc_id').value = data ? data.id : '';
            if (data) {
                document.getElementById('acc_user').value = data.user_id;
                document.getElementById('acc_pkg').value = data.package_id;
                if (data.expires_at) document.getElementById('acc_exp').value = String(data.expires_at).substring(0, 10);
            }
        }
    });
}
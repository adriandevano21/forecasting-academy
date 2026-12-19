function openUserModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-user',
        title: data ? `✏️ Edit Pengguna: ${data.name}` : '➕ Tambah Pengguna Baru',
        width: 'min(560px, 95vw)',
        confirmText: '💾 Simpan Pengguna',
        didOpen: () => {
            document.getElementById('usr_id').value = data ? data.id : '';
            document.getElementById('usr_name').value = data ? data.name : '';
            document.getElementById('usr_email').value = data ? data.email : '';
            document.getElementById('usr_role').value = data ? data.role : 'student';
        }
    });
}

function filterUserRole(role, btnEl) {
    document.querySelectorAll('.usr-filter-btn').forEach(b => b.classList.remove('active'));
    btnEl.classList.add('active');
    document.querySelectorAll('#users-table tbody tr').forEach(tr => {
        tr.style.display = (role === 'ALL' || tr.dataset.role === role) ? '' : 'none';
    });
}
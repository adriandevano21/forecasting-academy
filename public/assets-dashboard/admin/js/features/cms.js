function openSettingModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-setting',
        title: data ? `✏️ Edit Setting: ${data.label}` : '➕ Tambah Pengaturan Beranda',
        width: 'min(600px, 95vw)',
        confirmText: '💾 Simpan Pengaturan',
        didOpen: () => {
            document.getElementById('set_id').value = data ? data.id : '';
            document.getElementById('set_key').value = data ? data.key : '';
            document.getElementById('set_group').value = data ? data.group : 'hero';
            document.getElementById('set_label').value = data ? data.label : '';
            document.getElementById('set_value').value = data ? data.value : '';
            document.getElementById('set_disp').checked = data ? Boolean(data.is_displayed) : true;
        }
    });
}

function openMenuModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-menu',
        title: data ? `✏️ Edit Menu: ${data.title}` : '➕ Tambah Menu Navigasi',
        width: 'min(540px, 95vw)',
        confirmText: '💾 Simpan Menu',
        didOpen: () => {
            document.getElementById('menu_id').value = data ? data.id : '';
            document.getElementById('menu_title').value = data ? data.title : '';
            document.getElementById('menu_url').value = data ? data.url : '';
            document.getElementById('menu_location').value = data ? data.location : 'navbar';
            document.getElementById('menu_disp').checked = data ? Boolean(data.is_displayed) : true;
        }
    });
}

function openFeatureModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-feature',
        title: data ? `✏️ Edit Fitur: ${data.title}` : '➕ Tambah Kartu Fitur Unggulan',
        width: 'min(580px, 95vw)',
        confirmText: '💾 Simpan Fitur',
        didOpen: () => {
            document.getElementById('feat_id').value = data ? data.id : '';
            document.getElementById('feat_title').value = data ? data.title : '';
            document.getElementById('feat_icon').value = data ? data.icon_key : 'chart';
            document.getElementById('feat_color').value = data ? data.color_theme : 'blue';
            document.getElementById('feat_desc').value = data ? data.description : '';
            document.getElementById('feat_disp').checked = data ? Boolean(data.is_displayed) : true;
        }
    });
}
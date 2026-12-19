function openProgramModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-program',
        title: data ? `✏️ Edit Program: ${data.name}` : '➕ Tambah Program Utama',
        width: 'min(640px, 95vw)',
        confirmText: '💾 Simpan Program',
        didOpen: () => {
            document.getElementById('prog_id').value = data ? data.id : '';
            document.getElementById('prog_name').value = data ? data.name : '';
            document.getElementById('prog_badge').value = data ? (data.badge_text || '') : '';
            document.getElementById('prog_stat').value = data ? (data.custom_stat_label || '') : '';
            document.getElementById('prog_sort').value = data ? data.sort_order : 1;
            document.getElementById('prog_desc').value = data ? (data.description || '') : '';
            document.getElementById('prog_home').checked = data ? Boolean(data.show_on_homepage) : true;
        }
    });
}

function openSubjectModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-subject',
        title: data ? `✏️ Edit Mata Uji: ${data.name}` : '➕ Tambah Mata Uji Baru',
        width: 'min(580px, 95vw)',
        confirmText: '💾 Simpan Mata Uji',
        didOpen: () => {
            document.getElementById('subj_id').value = data ? data.id : '';
            document.getElementById('subj_prog').value = data ? data.program_id : 1;
            document.getElementById('subj_code').value = data ? (data.code || 'TIU') : 'TIU';
            document.getElementById('subj_name').value = data ? data.name : '';
            document.getElementById('subj_pg').value = data ? data.passing_grade : 65;
            document.getElementById('subj_disp').checked = data ? Boolean(data.is_displayed) : true;
        }
    });
}

function openTopicModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-topic',
        title: data ? `✏️ Edit Sub-Bab: ${data.name}` : '➕ Tambah Bab & Sub-Bab Baru',
        width: 'min(600px, 95vw)',
        confirmText: '💾 Simpan Sub-Bab',
        didOpen: () => {
            document.getElementById('top_id').value = data ? data.id : '';
            document.getElementById('top_subj').value = data ? data.subject_id : 1;
            document.getElementById('top_cat').value = data ? (data.category || 'TIU') : 'TIU';
            document.getElementById('top_chapter').value = data ? (data.chapter || '') : '';
            document.getElementById('top_name').value = data ? data.name : '';
            document.getElementById('top_desc').value = data ? (data.description || '') : '';
        }
    });
}
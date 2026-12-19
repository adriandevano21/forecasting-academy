function openDiagModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-diag',
        title: data ? `✏️ Edit Diagnostik: ${data.user_name}` : '➕ Tambah Competency Diagnostic',
        width: 'min(640px, 95vw)',
        confirmText: '💾 Simpan Diagnostik',
        didOpen: () => {
            document.getElementById('diag_id').value = data ? data.id : '';
            if (data) document.getElementById('diag_user').value = data.user_id;
            document.getElementById('diag_ans').value = data ? data.total_answered : 20;
            document.getElementById('diag_cor').value = data ? data.total_correct : 15;
            document.getElementById('diag_time').value = data ? data.total_time_seconds : 800;
            document.getElementById('diag_status').value = data ? data.status_label : 'Unggul';

            const topicSel = document.getElementById('diag_topic');
            if (data) {
                topicSel.value = data.topic_id;
                document.getElementById('diag_cat').value = data.category || 'TIU';
                document.getElementById('diag_chap').value = data.chapter || '';
                document.getElementById('diag_sub').value = data.sub_chapter || '';
            } else if (topicSel.options.length > 0) {
                topicSel.selectedIndex = 0;
                syncTopicMetadata(topicSel, 'diag_cat', 'diag_chap', 'diag_sub');
            }
        }
    });
}
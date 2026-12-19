function openMaterialModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-material',
        title: data ? `✏️ Edit Materi: ${data.title}` : '➕ Tambah Video Materi / Modul Baru',
        width: 'min(680px, 95vw)',
        confirmText: '💾 Simpan Materi',
        didOpen: () => {
            document.getElementById('mat_id').value = data ? data.id : '';
            document.getElementById('mat_inst').value = data ? (data.instructor_id || '') : '';
            document.getElementById('mat_title').value = data ? data.title : '';
            document.getElementById('mat_type').value = data ? data.type : 'video';
            document.getElementById('mat_dur').value = data ? data.duration : 900;
            document.getElementById('mat_url').value = data ? data.content_url : '';
            document.getElementById('mat_free').checked = data ? Boolean(data.is_free_preview) : false;

            const topicSel = document.getElementById('mat_topic');
            if (data) {
                topicSel.value = data.topic_id;
                document.getElementById('mat_category').value = data.category || 'TIU';
                document.getElementById('mat_chapter').value = data.chapter || '';
                document.getElementById('mat_sub_chapter').value = data.sub_chapter || '';
            } else if (topicSel.options.length > 0) {
                topicSel.selectedIndex = 0;
                syncTopicMetadata(topicSel, 'mat_category', 'mat_chapter', 'mat_sub_chapter');
            }
        }
    });
}
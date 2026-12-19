function openQuestionModal(data = null, defaultTryoutId = '', nextNum = 1) {
    openSwalFormModal({
        templateId: 'tpl-modal-question',
        title: data ? `✏️ Edit Soal #${data.id} (No. ${data.question_number})` : `➕ Tambah Butir Soal Baru (No. ${nextNum})`,
        width: 'min(1060px, 96vw)',
        confirmText: '💾 Simpan Soal & Opsi',
        didOpen: () => {
            document.getElementById('q_id').value = data ? data.id : '';
            document.getElementById('q_tryout').value = data ? (data.tryout_id || '') : (defaultTryoutId || '');
            document.getElementById('q_number').value = data ? data.question_number : nextNum;
            document.getElementById('q_ideal').value = data ? data.ideal_time_seconds : 50;
            document.getElementById('q_text').value = data ? data.question_text : '';
            document.getElementById('q_img').value = data ? (data.question_image || '') : '';
            document.getElementById('q_disc').value = data ? (data.discussion_text || '') : '';
            document.getElementById('q_disc_img').value = data ? (data.discussion_image || '') : '';
            document.getElementById('q_vid').value = data ? (data.discussion_video_url || '') : '';

            const topicSel = document.getElementById('q_topic');
            if (data) {
                topicSel.value = data.topic_id;
                document.getElementById('q_category').value = data.category || 'TIU';
                document.getElementById('q_chapter').value = data.chapter || '';
                document.getElementById('q_sub_chapter').value = data.sub_chapter || '';
            } else if (topicSel.options.length > 0) {
                topicSel.selectedIndex = 0;
                syncTopicMetadata(topicSel, 'q_category', 'q_chapter', 'q_sub_chapter');
            }

            ['A', 'B', 'C', 'D', 'E'].forEach(lbl => {
                document.getElementById(`opt_text_${lbl}`).value = '';
                document.getElementById(`opt_img_${lbl}`).value = '';
                document.getElementById(`opt_weight_${lbl}`).value = lbl === 'B' ? 5 : 0;
            });

            if (data && Array.isArray(data.options)) {
                data.options.forEach(op => {
                    const lbl = op.option_label;
                    if (document.getElementById(`opt_text_${lbl}`)) {
                        document.getElementById(`opt_text_${lbl}`).value = op.option_text || '';
                        document.getElementById(`opt_img_${lbl}`).value = op.option_image || '';
                        document.getElementById(`opt_weight_${lbl}`).value = op.score_weight ?? 0;
                    }
                });
            }
        }
    });
}
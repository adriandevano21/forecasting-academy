function openPackageModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-package',
        title: data ? `✏️ Edit Paket & Bundling: ${data.name}` : '➕ Rakit Paket Belajar & Bundling Baru',
        width: 'min(1060px, 96vw)',
        confirmText: '💾 Simpan Paket Bundling',
        didOpen: () => {
            document.getElementById('pkg_id').value = data ? data.id : '';
            document.getElementById('pkg_name').value = data ? data.name : '';
            document.getElementById('pkg_type').value = data ? data.type : 'bundling';
            document.getElementById('pkg_badge').value = data ? (data.badge_text || '') : '';
            document.getElementById('pkg_price').value = data ? data.price : '';
            document.getElementById('pkg_disc').value = data ? (data.discount_price || '') : '';
            document.getElementById('pkg_priv_count').value = data ? (data.private_sessions_count || 0) : 0;
            document.getElementById('pkg_desc').value = data ? (data.short_description || '') : '';
            document.getElementById('pkg_days').value = data ? (data.active_period_days || 365) : 365;
            document.getElementById('pkg_sort').value = data ? (data.sort_order || 1) : 1;
            document.getElementById('pkg_home').checked = data ? Boolean(data.show_on_homepage) : true;
            document.getElementById('pkg_feat').checked = data ? Boolean(data.is_featured) : false;

            let featuresArr = [];
            if (data && data.features) {
                try { featuresArr = typeof data.features === 'string' ? JSON.parse(data.features) : data.features; } catch (e) {}
            }
            document.getElementById('pkg_features').value = Array.isArray(featuresArr) ? featuresArr.join('\n') : '';

            const tryoutIds = (data?.tryout_ids || []).map(Number);
            const videoIds  = (data?.video_ids || []).map(Number);
            const pdfIds    = (data?.pdf_ids || []).map(Number);
            const mentorIds = (data?.mentor_ids || []).map(Number);

            document.querySelectorAll('.chk-pkg-tryout').forEach(c => c.checked = tryoutIds.includes(Number(c.value)));
            document.querySelectorAll('.chk-pkg-video').forEach(c => c.checked = videoIds.includes(Number(c.value)));
            document.querySelectorAll('.chk-pkg-pdf').forEach(c => c.checked = pdfIds.includes(Number(c.value)));
            document.querySelectorAll('.chk-pkg-mentor').forEach(c => c.checked = mentorIds.includes(Number(c.value)));
        }
    });
}
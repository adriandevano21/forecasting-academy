/* ============================================================================
   FORECASTING ACADEMY — ADMIN ACTIVITY & ACCESS ERROR MONITORING JS
   Lokasi: public/assets-dashboard/admin/js/activity-logs.js
   ============================================================================ */
document.addEventListener('DOMContentLoaded', () => {
    const subtabBtns = document.querySelectorAll('.al-subtab-btn');
    const panes = document.querySelectorAll('.al-pane');
    const quickSearchInput = document.getElementById('fa-quick-search');

    // 1. Sub-tab Switcher (Aktivitas vs Error Akses) + sinkron parameter URL
    function activateSubtab(targetPaneId, subtabKey) {
        subtabBtns.forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.subtab === targetPaneId);
        });
        panes.forEach((pane) => {
            pane.classList.toggle('active', pane.id === targetPaneId);
        });

        if (subtabKey) {
            const url = new URL(window.location.href);
            url.searchParams.set('log_subtab', subtabKey);
            window.history.replaceState({}, '', url.toString());
        }

        // Terapkan ulang pencarian cepat ke tabel sub-tab yang baru aktif
        if (quickSearchInput && quickSearchInput.value.trim() !== '') {
            applyQuickSearch(quickSearchInput.value);
        }
    }

    subtabBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            activateSubtab(btn.dataset.subtab, btn.dataset.subtabKey);
        });
    });

    // 2. Klik baris pada tabel Rekap Modul / Rekap Error Fitur untuk filter cepat
    document.querySelectorAll('.al-clickable-row[data-quick-filter-url]').forEach((row) => {
        row.addEventListener('click', () => {
            const targetUrl = row.getAttribute('data-quick-filter-url');
            if (targetUrl) {
                window.location.href = targetUrl;
            }
        });
    });

    // 3. Integrasi pencarian cepat Topbar (#fa-quick-search) untuk tabel yang aktif
    function applyQuickSearch(rawQuery) {
        const keyword = rawQuery.trim().toLowerCase();
        const activePane = document.querySelector('.al-pane.active');
        if (!activePane) return;

        const rows = activePane.querySelectorAll('tbody tr.al-searchable-row');
        rows.forEach((row) => {
            const text = row.textContent.toLowerCase();
            row.style.display = !keyword || text.includes(keyword) ? '' : 'none';
        });
    }

    if (quickSearchInput) {
        quickSearchInput.addEventListener('input', (e) => {
            applyQuickSearch(e.target.value);
        });
    }

    // 4. Inspeksi Detail JSON Log menggunakan SweetAlert2
    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    document.querySelectorAll('.btn-inspect-log').forEach((btn) => {
        btn.addEventListener('click', () => {
            const title = btn.getAttribute('data-log-title') || 'Detail Log';
            const jsonText = btn.getAttribute('data-log-json') || '{}';

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: title,
                    html: `<pre class="al-swal-pre">${escapeHtml(jsonText)}</pre>`,
                    width: 740,
                    showCancelButton: true,
                    confirmButtonText: '📋 Salin JSON',
                    cancelButtonText: 'Tutup',
                    confirmButtonColor: '#2563eb',
                    cancelButtonColor: '#64748b',
                }).then((result) => {
                    if (result.isConfirmed && navigator.clipboard) {
                        navigator.clipboard.writeText(jsonText).then(() => {
                            Swal.fire({
                                toast: true,
                                position: 'top-end',
                                icon: 'success',
                                title: 'Detail JSON disalin ke clipboard',
                                showConfirmButton: false,
                                timer: 1800,
                            });
                        });
                    }
                });
            } else {
                alert(`${title}\n\n${jsonText}`);
            }
        });
    });

    // 5. Konfirmasi Bersihkan Log Lama (>30 Hari) dengan SweetAlert2
    const pruneBtn = document.getElementById('btn-prune-logs');
    const pruneForm = document.getElementById('form-prune-logs');
    if (pruneBtn && pruneForm) {
        pruneBtn.addEventListener('click', () => {
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Bersihkan Log Lama?',
                    text: 'Log aktivitas dan log error berstatus Resolved yang lebih dari 30 hari akan dihapus permanen. Error berstatus Open tetap dipertahankan.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ef4444',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Ya, Bersihkan',
                    cancelButtonText: 'Batal',
                }).then((res) => {
                    if (res.isConfirmed) {
                        pruneForm.submit();
                    }
                });
            } else if (confirm('Hapus log aktivitas dan error resolved yang lebih dari 30 hari?')) {
                pruneForm.submit();
            }
        });
    }
});
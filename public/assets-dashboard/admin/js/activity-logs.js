/* ============================================================================
   FORECASTING ACADEMY — ADMIN ACTIVITY & ACCESS ERROR MONITORING JS
   Lokasi: public/assets-dashboard/admin/js/activity-logs.js
   ============================================================================ */
document.addEventListener('DOMContentLoaded', () => {
    const subtabBtns = document.querySelectorAll('.al-subtab-btn');
    const panes = document.querySelectorAll('.al-pane');
    const quickSearchInput = document.getElementById('fa-quick-search');
    const pruneReturnSubtabInput = document.getElementById('prune-return-subtab');

    // =========================================================================
    // 1. INISIALISASI SELECT2 UNTUK SELURUH DROPDOWN (.al-select2)
    // =========================================================================
    const hasSelect2 = () =>
        typeof window.jQuery !== 'undefined' &&
        typeof window.jQuery.fn !== 'undefined' &&
        typeof window.jQuery.fn.select2 === 'function';

    function initSelect2(scope = document) {
        if (!hasSelect2()) return;
        const $ = window.jQuery;

        $(scope)
            .find('select.al-select2')
            .each(function () {
                const $el = $(this);
                if ($el.hasClass('select2-hidden-accessible')) {
                    $el.select2('destroy');
                }

                const placeholder = $el.data('placeholder') || 'Pilih opsi...';
                const optionCount = $el.find('option').length;

                $el.select2({
                    width: '100%',
                    placeholder: placeholder,
                    dropdownCssClass: 'al-select2-dropdown',
                    minimumResultsForSearch: optionCount > 6 ? 0 : 6,
                    language: {
                        noResults: () => 'Data tidak ditemukan',
                        searching: () => 'Mencari...',
                    },
                });
            });
    }

    initSelect2(document);

    // =========================================================================
    // 2. SUB-TAB SWITCHER (AKTIVITAS VS ERROR AKSES) + SINKRON URL & SELECT2
    // =========================================================================
    function activateSubtab(targetPaneId, subtabKey) {
        subtabBtns.forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.subtab === targetPaneId);
        });

        let activePaneEl = null;
        panes.forEach((pane) => {
            const isTarget = pane.id === targetPaneId;
            pane.classList.toggle('active', isTarget);
            if (isTarget) activePaneEl = pane;
        });

        if (subtabKey) {
            const url = new URL(window.location.href);
            url.searchParams.set('log_subtab', subtabKey);
            window.history.replaceState({}, '', url.toString());

            if (pruneReturnSubtabInput) {
                pruneReturnSubtabInput.value = subtabKey;
            }
        }

        // Pastikan lebar Select2 di dalam pane yang baru tampil dihitung ulang dengan rapi
        if (activePaneEl) {
            initSelect2(activePaneEl);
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

    // =========================================================================
    // 3. TOGGLE PANEL HAPUS LOG BERDASARKAN PILIHAN
    // =========================================================================
    const btnToggleCleanup = document.getElementById('btn-toggle-cleanup');
    const cleanupForm = document.getElementById('form-prune-logs');

    if (btnToggleCleanup && cleanupForm) {
        const storageKey = 'fa_al_cleanup_collapsed';

        const applyCleanupVisibility = (collapsed) => {
            cleanupForm.classList.toggle('is-collapsed', collapsed);
            btnToggleCleanup.setAttribute('aria-expanded', String(!collapsed));
            btnToggleCleanup.textContent = collapsed
                ? '⚙️ Buka Panel Hapus Log'
                : '🔽 Sembunyikan Panel Hapus';

            if (!collapsed) {
                initSelect2(cleanupForm);
            }
        };

        // Pertahankan preferensi terakhir di localStorage (default terbuka)
        const savedState = window.localStorage?.getItem(storageKey) === '1';
        applyCleanupVisibility(savedState);

        btnToggleCleanup.addEventListener('click', () => {
            const willCollapse = !cleanupForm.classList.contains('is-collapsed');
            applyCleanupVisibility(willCollapse);
            try {
                window.localStorage?.setItem(storageKey, willCollapse ? '1' : '0');
            } catch (_) {
                // Abaikan jika storage diblokir browser
            }
        });
    }

    // =========================================================================
    // 4. KLIK BARIS TABEL REKAP UNTUK FILTER CEPAT
    // =========================================================================
    document.querySelectorAll('.al-clickable-row[data-quick-filter-url]').forEach((row) => {
        row.addEventListener('click', () => {
            const targetUrl = row.getAttribute('data-quick-filter-url');
            if (targetUrl) {
                window.location.href = targetUrl;
            }
        });
    });

    // =========================================================================
    // 5. INTEGRASI PENCARIAN CEPAT TOPBAR (#fa-quick-search)
    // =========================================================================
    function applyQuickSearch(rawQuery) {
        const keyword = rawQuery.trim().toLowerCase();
        const activePane = document.querySelector('.al-pane.active');
        if (!activePane) return;

        const rows = activePane.querySelectorAll('tbody tr.al-searchable-row');
        rows.forEach((row) => {
            const text = row.textContent.toLowerCase();
            row.style.display = !keyword || text.includes(keyword) ? '' : 'none';
        });

        // Perbarui status checkbox master setelah baris difilter
        const target = activePane.id === 'pane-errors' ? 'errors' : 'activities';
        updateBulkState(target);
    }

    if (quickSearchInput) {
        quickSearchInput.addEventListener('input', (e) => {
            applyQuickSearch(e.target.value);
        });
    }

    // =========================================================================
    // 6. MANAJEMEN CHECKBOX PILIH MASSAL & HAPUS TERPILIH (ACTIVITIES / ERRORS)
    // =========================================================================
    function getRowCheckboxes(target) {
        return Array.from(document.querySelectorAll(`.al-chk-row.chk-${target}`));
    }

    function getVisibleRowCheckboxes(target) {
        return getRowCheckboxes(target).filter((chk) => {
            const row = chk.closest('tr');
            return row && row.style.display !== 'none';
        });
    }

    function updateBulkState(target) {
        const allChks = getRowCheckboxes(target);
        const visibleChks = getVisibleRowCheckboxes(target);
        const checkedChks = allChks.filter((c) => c.checked);
        const visibleCheckedCount = visibleChks.filter((c) => c.checked).length;

        const countEl = document.getElementById(`count-selected-${target}`);
        const bulkBar = document.getElementById(`bulk-bar-${target}`);
        const masterChk = document.getElementById(`chk-all-${target}`);
        const deleteBtn = document.querySelector(`.btn-submit-bulk-delete[data-target="${target}"]`);

        if (countEl) {
            countEl.textContent = String(checkedChks.length);
        }
        if (bulkBar) {
            bulkBar.classList.toggle('has-selection', checkedChks.length > 0);
        }
        if (deleteBtn) {
            deleteBtn.disabled = checkedChks.length === 0;
        }

        allChks.forEach((chk) => {
            const tr = chk.closest('tr');
            if (tr) tr.classList.toggle('is-selected', chk.checked);
        });

        if (masterChk) {
            if (visibleChks.length === 0) {
                masterChk.checked = false;
                masterChk.indeterminate = false;
            } else if (visibleCheckedCount === visibleChks.length) {
                masterChk.checked = true;
                masterChk.indeterminate = false;
            } else if (visibleCheckedCount > 0) {
                masterChk.checked = false;
                masterChk.indeterminate = true;
            } else {
                masterChk.checked = false;
                masterChk.indeterminate = false;
            }
        }
    }

    // Master checkbox (pilih semua baris yang sedang tampil)
    document.querySelectorAll('.al-chk-master').forEach((master) => {
        master.addEventListener('change', () => {
            const target = master.dataset.target;
            const visibleChks = getVisibleRowCheckboxes(target);
            visibleChks.forEach((chk) => {
                chk.checked = master.checked;
            });
            updateBulkState(target);
        });
    });

    // Checkbox per baris
    document.querySelectorAll('.al-chk-row').forEach((chk) => {
        chk.addEventListener('change', () => {
            updateBulkState(chk.dataset.target);
        });
    });

    // Tombol Batal Pilih
    document.querySelectorAll('.btn-clear-selection').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.target;
            getRowCheckboxes(target).forEach((chk) => {
                chk.checked = false;
            });
            updateBulkState(target);
        });
    });

    // Tombol Hapus Terpilih (Checkbox)
    document.querySelectorAll('.btn-submit-bulk-delete').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.target;
            const formId = btn.dataset.formId;
            const form = document.getElementById(formId);
            const selectedCount = getRowCheckboxes(target).filter((c) => c.checked).length;

            if (!form || selectedCount === 0) return;

            const label = target === 'errors' ? 'log error akses' : 'log aktivitas user';

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: `Hapus ${selectedCount} Baris Terpilih?`,
                    html: `Sebanyak <strong>${selectedCount} ${label}</strong> yang Anda centang akan dihapus permanen dari database.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: '🗑️ Ya, Hapus Terpilih',
                    cancelButtonText: 'Batal',
                }).then((res) => {
                    if (res.isConfirmed) {
                        form.submit();
                    }
                });
            } else if (confirm(`Hapus permanen ${selectedCount} ${label} yang dipilih?`)) {
                form.submit();
            }
        });
    });

    updateBulkState('activities');
    updateBulkState('errors');

    // =========================================================================
    // 7. KONFIRMASI HAPUS LOG BERDASARKAN PILIHAN KRITERIA (#btn-prune-logs)
    // =========================================================================
    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function getSelectedOptionText(selectId) {
        const el = document.getElementById(selectId);
        if (!el || el.selectedIndex < 0) return '-';
        return el.options[el.selectedIndex].text.trim();
    }

    const pruneBtn = document.getElementById('btn-prune-logs');
    const pruneForm = document.getElementById('form-prune-logs');

    if (pruneBtn && pruneForm) {
        pruneBtn.addEventListener('click', () => {
            const targetVal = document.getElementById('del-target')?.value || 'both_resolved';
            const rangeVal = document.getElementById('del-range')?.value || 'older_30';

            const targetText = getSelectedOptionText('del-target');
            const rangeText = getSelectedOptionText('del-range');
            const moduleText = getSelectedOptionText('del-module');
            const userText = getSelectedOptionText('del-user-scope');

            const isHighRisk =
                rangeVal === 'all' ||
                targetVal === 'all_logs' ||
                targetVal === 'errors_all' ||
                targetVal === 'errors_open';

            const warnNote = isHighRisk
                ? `<div class="al-swal-warn">⚠️ Perhatian: Opsi ini mencakup penghapusan menyeluruh atau log error berstatus Open. Data yang terhapus tidak dapat dikembalikan.</div>`
                : '';

            const summaryHtml = `
                <div class="al-swal-summary">
                    <div><span>Target Jenis Log</span><strong>${escapeHtml(targetText)}</strong></div>
                    <div><span>Rentang Waktu</span><strong>${escapeHtml(rangeText)}</strong></div>
                    <div><span>Modul / Fitur</span><strong>${escapeHtml(moduleText)}</strong></div>
                    <div><span>Cakupan Pengguna</span><strong>${escapeHtml(userText)}</strong></div>
                </div>
                ${warnNote}
            `;

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Konfirmasi Hapus Log?',
                    html: summaryHtml,
                    icon: 'warning',
                    width: 560,
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: '🗑️ Ya, Hapus Permanen',
                    cancelButtonText: 'Batal',
                }).then((res) => {
                    if (res.isConfirmed) {
                        pruneForm.submit();
                    }
                });
            } else {
                const plain = `Hapus permanen log dengan kriteria:\n- Target: ${targetText}\n- Rentang: ${rangeText}\n- Modul/Fitur: ${moduleText}\n- Pengguna: ${userText}`;
                if (confirm(plain)) {
                    pruneForm.submit();
                }
            }
        });
    }

    // =========================================================================
    // 8. TOGGLE STATUS RESOLVE / REOPEN ERROR (FORM TERPISAH ANTI-NESTED FORM)
    // =========================================================================
    const hiddenResolveForm = document.getElementById('form-toggle-resolve-error');
    if (hiddenResolveForm) {
        document.querySelectorAll('.btn-trigger-resolve').forEach((btn) => {
            btn.addEventListener('click', () => {
                const actionUrl = btn.getAttribute('data-resolve-url');
                if (!actionUrl) return;
                btn.disabled = true;
                hiddenResolveForm.setAttribute('action', actionUrl);
                hiddenResolveForm.submit();
            });
        });
    }

    // =========================================================================
    // 9. INSPEKSI DETAIL JSON LOG MENGGUNAKAN SWEETALERT2
    // =========================================================================
    document.querySelectorAll('.btn-inspect-log').forEach((btn) => {
        btn.addEventListener('click', () => {
            const title = btn.getAttribute('data-log-title') || 'Detail Log';
            const jsonText = btn.getAttribute('data-log-json') || '{}';

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: title,
                    html: `<pre class="al-swal-pre">${escapeHtml(jsonText)}</pre>`,
                    width: 760,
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
});
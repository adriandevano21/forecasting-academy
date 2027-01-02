/* ==========================================================================
   KATALOG PAKET & STUDIO BUNDLING INTERAKTIF
   Select2 + Upload Dropzone + Google Drive Auto-Fallback + Checklist Builder
   ========================================================================== */

(function () {
    'use strict';

    let featureItems = [];
    let isRawFeatureMode = false;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatFileSize(bytes) {
        if (!bytes) return '0 KB';
        if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    function formatRupiah(num) {
        const n = Math.max(0, Number(num) || 0);
        return 'Rp ' + n.toLocaleString('id-ID');
    }

    // ----------------------------------------------------------------------
    // 0. HELPER KONVERSI & AUTO-FALLBACK GAMBAR GOOGLE DRIVE
    // ----------------------------------------------------------------------
    function extractGoogleDriveFileId(rawUrl) {
        if (!rawUrl || typeof rawUrl !== 'string') return null;
        const url = rawUrl.trim();
        if (!/(drive\.google\.com|docs\.google\.com|lh3\.googleusercontent\.com)/i.test(url)) {
            return null;
        }
        const patterns = [
            /\/file\/d\/([a-zA-Z0-9_-]+)/,
            /\/d\/([a-zA-Z0-9_-]+)/,
            /[?&]id=([a-zA-Z0-9_-]+)/,
        ];
        for (const regex of patterns) {
            const match = url.match(regex);
            if (match && match[1]) return match[1];
        }
        return null;
    }

    function buildImageCandidates(rawUrl) {
        const clean = String(rawUrl || '').trim();
        if (!clean) return [];
        if (clean.startsWith('data:')) return [clean];

        const driveId = extractGoogleDriveFileId(clean);
        if (driveId) {
            return [
                `https://drive.google.com/thumbnail?id=${driveId}&sz=w1600`,
                `https://lh3.googleusercontent.com/d/${driveId}=w1600`,
                `https://drive.google.com/uc?export=view&id=${driveId}`,
            ];
        }

        return [clean];
    }

    function hydrateTableDriveThumbs() {
        document.querySelectorAll('img.js-gdrive-thumb').forEach((img) => {
            const rawSrc = img.getAttribute('data-raw-src') || img.getAttribute('src') || '';
            const candidates = buildImageCandidates(rawSrc);
            if (candidates.length <= 1) return;

            let idx = 0;
            img.referrerPolicy = 'no-referrer';
            img.addEventListener('error', () => {
                idx++;
                if (idx < candidates.length) {
                    img.src = candidates[idx];
                }
            });
        });
    }

    // ----------------------------------------------------------------------
    // 1. FILTER TOOLBAR & EXPAND ISI BUNDLING DI TABEL UTAMA
    // ----------------------------------------------------------------------
    function initPageFilterSelect2() {
        if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) return;
        const $ = window.jQuery;

        $('.pkg-s2-filter').each(function () {
            const $el = $(this);
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.select2('destroy');
            }
            $el.select2({
                width: '100%',
                minimumResultsForSearch: 6,
                placeholder: $el.data('placeholder') || 'Pilih...',
            });
            $el.off('change.pkgFilter').on('change.pkgFilter', applyPackageTableFilters);
        });
    }

    function applyPackageTableFilters() {
        const searchVal = (document.getElementById('pkg-table-search')?.value || '').trim().toLowerCase();
        const typeVal   = document.getElementById('pkg-filter-type')?.value || 'ALL';
        const quotaVal  = document.getElementById('pkg-filter-quota')?.value || 'ALL';
        const homeVal   = document.getElementById('pkg-filter-home')?.value || 'ALL';

        const rows = document.querySelectorAll('#pkg-data-table tbody tr.pkg-row');
        let visibleCount = 0;

        rows.forEach((row) => {
            const matchSearch = !searchVal || (row.dataset.search || '').includes(searchVal);
            const matchType   = typeVal === 'ALL' || row.dataset.type === typeVal;
            const matchQuota  = quotaVal === 'ALL' || row.dataset.quota === quotaVal;
            const matchHome   = homeVal === 'ALL' || row.dataset.home === homeVal;

            const show = matchSearch && matchType && matchQuota && matchHome;
            row.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        const emptyEl = document.getElementById('pkg-filter-empty');
        if (emptyEl) {
            emptyEl.style.display = rows.length > 0 && visibleCount === 0 ? 'block' : 'none';
        }
    }

    window.togglePkgInventoryExpand = function (pkgId, btnEl) {
        const card = document.getElementById(`pkg-inv-${pkgId}`);
        if (!card || !btnEl) return;

        const expanded = card.classList.toggle('is-expanded');
        btnEl.textContent = expanded
            ? '− Sembunyikan'
            : (btnEl.dataset.moreLabel || '+ Lihat lainnya');
    };

    function bindToolbarEvents() {
        const searchEl = document.getElementById('pkg-table-search');
        if (searchEl) {
            searchEl.addEventListener('input', applyPackageTableFilters);
        }

        const resetBtn = document.getElementById('pkg-reset-filter');
        if (resetBtn) {
            resetBtn.addEventListener('click', () => {
                if (searchEl) searchEl.value = '';
                ['pkg-filter-type', 'pkg-filter-quota', 'pkg-filter-home'].forEach((id) => {
                    const sel = document.getElementById(id);
                    if (!sel) return;
                    sel.value = 'ALL';
                    if (window.jQuery && window.jQuery(sel).hasClass('select2-hidden-accessible')) {
                        window.jQuery(sel).val('ALL').trigger('change.select2');
                    }
                });
                applyPackageTableFilters();
            });
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindToolbarEvents();
        initPageFilterSelect2();
        hydrateTableDriveThumbs();
    });

    window.addEventListener('pkg:select2-ready', initPageFilterSelect2);

    // ----------------------------------------------------------------------
    // 2. TAB MODAL & SELECT2 DI DALAM SWEETALERT2
    // ----------------------------------------------------------------------
    function switchModalMainTab(tabKey) {
        const form = document.getElementById('pkg-modal-form');
        if (!form) return;

        form.querySelectorAll('.pm-tab').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.pmTab === tabKey);
        });
        form.querySelectorAll('.pm-pane').forEach((pane) => {
            pane.classList.toggle('is-active', pane.dataset.pmPane === tabKey);
        });
    }

    function switchBundlingSubTab(subKey) {
        const form = document.getElementById('pkg-modal-form');
        if (!form) return;

        form.querySelectorAll('.bp-subtab').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.bpTab === subKey);
        });
        form.querySelectorAll('.bp-panel').forEach((panel) => {
            panel.classList.toggle('is-active', panel.dataset.bpPanel === subKey);
        });
    }

    function initModalSelect2() {
        if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) return;
        const $ = window.jQuery;
        const $popup = $('.swal2-popup');
        const $parent = $popup.length ? $popup : $(document.body);

        $('#pkg-modal-form .pm-s2-modal').each(function () {
            const $sel = $(this);
            if ($sel.hasClass('select2-hidden-accessible')) {
                $sel.select2('destroy');
            }
            $sel.select2({
                width: '100%',
                dropdownParent: $parent,
                minimumResultsForSearch: 6,
            });
        });

        $('#pkg-modal-form .bp-cat-filter, #pkg-modal-form .bp-mode-filter')
            .off('change.bpFilter')
            .on('change.bpFilter', function () {
                const group = this.dataset.bpFilter || this.dataset.bpMode;
                if (group) filterBundlingGroup(group);
            });
    }

    // ----------------------------------------------------------------------
    // 3. UPLOAD THUMBNAIL MODERN (DROPZONE + PREVIEW + GOOGLE DRIVE FALLBACK)
    // ----------------------------------------------------------------------
    function setThumbMeta(text, isError = false) {
        const metaEl = document.getElementById('pm-file-meta');
        if (!metaEl) return;

        if (!text) {
            metaEl.style.display = 'none';
            metaEl.textContent = '';
            metaEl.classList.remove('is-error');
            return;
        }
        metaEl.textContent = text;
        metaEl.classList.toggle('is-error', isError);
        metaEl.style.display = 'inline-flex';
    }

    function updateThumbnailPreview(srcUrl) {
        const img       = document.getElementById('pm-thumb-img');
        const empty     = document.getElementById('pm-thumb-empty');
        const btnText   = document.getElementById('pm-btn-upload-text');
        const removeBtn = document.getElementById('pm-btn-remove-thumb');
        if (!img || !empty) return;

        const candidates = buildImageCandidates(srcUrl);
        if (candidates.length === 0) {
            img.onerror = null;
            img.onload = null;
            img.style.display = 'none';
            img.src = '';
            empty.style.display = 'flex';
            if (btnText) btnText.textContent = 'Pilih Gambar';
            if (removeBtn) removeBtn.style.display = 'none';
            return;
        }

        const isDrive = Boolean(extractGoogleDriveFileId(srcUrl));
        let attemptIdx = 0;

        img.referrerPolicy = 'no-referrer';
        img.onload = () => {
            img.style.display = 'block';
            empty.style.display = 'none';
            if (btnText) btnText.textContent = 'Ganti Gambar';
            if (removeBtn) removeBtn.style.display = 'inline-flex';
        };
        img.onerror = () => {
            attemptIdx++;
            if (attemptIdx < candidates.length) {
                img.src = candidates[attemptIdx];
            } else {
                img.onerror = null;
                img.style.display = 'none';
                empty.style.display = 'flex';
                if (btnText) btnText.textContent = 'Pilih Gambar';
                if (removeBtn) removeBtn.style.display = 'inline-flex';
                if (isDrive) {
                    setThumbMeta('⚠️ Gambar Google Drive gagal dimuat. Pastikan akses diatur ke "Siapa saja yang memiliki link".', true);
                } else {
                    setThumbMeta('⚠️ Gambar tidak dapat dimuat. Periksa kembali tautan URL gambar.', true);
                }
            }
        };

        img.src = candidates[0];
    }

    function handleThumbnailFileSelected(file) {
        const fileInput = document.getElementById('pkg_thumbnail_file');
        const removeEl  = document.getElementById('pkg_remove_thumbnail');
        if (!file) return;

        const allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!allowed.includes(file.type)) {
            setThumbMeta('⚠️ Format harus JPG, PNG, atau WEBP.', true);
            if (fileInput) fileInput.value = '';
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            setThumbMeta('⚠️ Ukuran file melebihi 2 MB. Pilih gambar lebih kecil.', true);
            if (fileInput) fileInput.value = '';
            return;
        }

        if (removeEl) removeEl.value = '0';
        setThumbMeta(`✅ ${file.name} (${formatFileSize(file.size)})`, false);

        const reader = new FileReader();
        reader.onload = (ev) => updateThumbnailPreview(ev.target.result);
        reader.readAsDataURL(file);
    }

    function bindThumbnailUploader() {
        const dropzone   = document.getElementById('pm-thumb-dropzone');
        const previewBox = document.getElementById('pm-thumb-preview');
        const fileInput  = document.getElementById('pkg_thumbnail_file');
        const urlInput   = document.getElementById('pkg_thumbnail');
        const removeEl   = document.getElementById('pkg_remove_thumbnail');
        const btnTrigger = document.getElementById('pm-btn-trigger-upload');
        const btnUrl     = document.getElementById('pm-btn-toggle-url');
        const urlDrawer  = document.getElementById('pm-url-drawer');
        const btnRemove  = document.getElementById('pm-btn-remove-thumb');

        if (!dropzone || !fileInput) return;

        const triggerPicker = () => fileInput.click();
        btnTrigger?.addEventListener('click', triggerPicker);
        previewBox?.addEventListener('click', triggerPicker);

        fileInput.addEventListener('change', (e) => {
            const file = e.target.files?.[0];
            if (file) handleThumbnailFileSelected(file);
        });

        // Drag & Drop gambar langsung ke area upload
        ['dragenter', 'dragover'].forEach((evName) => {
            dropzone.addEventListener(evName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('is-dragover');
            });
        });

        ['dragleave', 'drop'].forEach((evName) => {
            dropzone.addEventListener(evName, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('is-dragover');
            });
        });

        dropzone.addEventListener('drop', (e) => {
            const file = e.dataTransfer?.files?.[0];
            if (!file) return;
            try {
                const dt = new DataTransfer();
                dt.items.add(file);
                fileInput.files = dt.files;
            } catch (_) {}
            handleThumbnailFileSelected(file);
        });

        btnUrl?.addEventListener('click', () => {
            if (!urlDrawer) return;
            const opening = urlDrawer.style.display === 'none';
            urlDrawer.style.display = opening ? 'block' : 'none';
            btnUrl.classList.toggle('is-open', opening);
            if (opening) urlInput?.focus();
        });

        urlInput?.addEventListener('input', (e) => {
            const val = e.target.value.trim();
            if (removeEl) removeEl.value = '0';
            if (fileInput) fileInput.value = '';
            if (!val) {
                setThumbMeta('');
            } else if (extractGoogleDriveFileId(val)) {
                setThumbMeta('🔗 Link Google Drive terdeteksi (otomatis dikonversi ke pratinjau)');
            } else {
                setThumbMeta('🔗 Menggunakan tautan URL gambar');
            }
            updateThumbnailPreview(val);
        });

        btnRemove?.addEventListener('click', () => {
            if (fileInput) fileInput.value = '';
            if (urlInput) urlInput.value = '';
            if (removeEl) removeEl.value = '1';
            setThumbMeta('');
            updateThumbnailPreview('');
        });
    }

    // ----------------------------------------------------------------------
    // 4. CHECKLIST FITUR ETALASE INTERAKTIF (USER-FRIENDLY BUILDER)
    // ----------------------------------------------------------------------
    function syncFeaturesTextarea() {
        const ta = document.getElementById('pkg_features');
        const cleaned = featureItems.map((s) => s.trim()).filter(Boolean);
        if (ta) ta.value = cleaned.join('\n');

        const badge = document.getElementById('pm-features-count');
        if (badge) badge.textContent = `${cleaned.length} poin`;

        const lowerSet = new Set(cleaned.map((s) => s.toLowerCase()));
        document.querySelectorAll('#pkg-modal-form .pm-sug-chip').forEach((chip) => {
            const txt = (chip.dataset.featSug || '').trim().toLowerCase();
            chip.classList.toggle('is-added', lowerSet.has(txt));
        });
    }

    function renderFeatureBuilderList() {
        const listEl = document.getElementById('pm-feat-list');
        if (!listEl) return;

        syncFeaturesTextarea();

        if (!featureItems.length) {
            listEl.innerHTML = '<div class="pm-feat-empty">Belum ada poin fitur etalase. Ketik di atas atau klik salah satu saran cepat.</div>';
            return;
        }

        listEl.innerHTML = featureItems.map((txt, idx) => `
            <div class="pm-feat-item" data-feat-idx="${idx}">
                <span class="pm-feat-check" aria-hidden="true">✓</span>
                <input type="text" class="pm-feat-text-input" value="${escapeHtml(txt)}"
                    data-feat-edit="${idx}" placeholder="Tulis keunggulan paket...">
                <div class="pm-feat-item-acts">
                    <button type="button" class="pm-feat-ic-btn" data-feat-up="${idx}"
                        title="Geser ke atas" ${idx === 0 ? 'disabled' : ''}>↑</button>
                    <button type="button" class="pm-feat-ic-btn" data-feat-down="${idx}"
                        title="Geser ke bawah" ${idx === featureItems.length - 1 ? 'disabled' : ''}>↓</button>
                    <button type="button" class="pm-feat-ic-btn is-del" data-feat-del="${idx}"
                        title="Hapus poin">×</button>
                </div>
            </div>
        `).join('');
    }

    function addFeatureItem(text) {
        const clean = String(text || '').trim();
        if (!clean) return;
        featureItems.push(clean);
        renderFeatureBuilderList();
        const listEl = document.getElementById('pm-feat-list');
        if (listEl) listEl.scrollTop = listEl.scrollHeight;
    }

    function bindFeatureBuilder() {
        const newInput    = document.getElementById('pm-feat-new-input');
        const addBtn      = document.getElementById('pm-feat-add-btn');
        const listEl      = document.getElementById('pm-feat-list');
        const toggleBtn   = document.getElementById('pm-feat-toggle-raw');
        const visualPanel = document.getElementById('pm-feat-visual-panel');
        const rawPanel    = document.getElementById('pm-feat-raw-panel');
        const rawTextarea = document.getElementById('pkg_features');

        const commitNewInput = () => {
            if (!newInput) return;
            const val = newInput.value.trim();
            if (!val) {
                newInput.focus();
                return;
            }
            addFeatureItem(val);
            newInput.value = '';
            newInput.focus();
        };

        addBtn?.addEventListener('click', commitNewInput);
        newInput?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                commitNewInput();
            }
        });

        document.querySelectorAll('#pkg-modal-form .pm-sug-chip').forEach((chip) => {
            chip.addEventListener('click', () => {
                const txt = (chip.dataset.featSug || '').trim();
                if (!txt) return;
                const existingIdx = featureItems.findIndex((s) => s.trim().toLowerCase() === txt.toLowerCase());
                if (existingIdx >= 0) {
                    featureItems.splice(existingIdx, 1);
                    renderFeatureBuilderList();
                } else {
                    addFeatureItem(txt);
                }
            });
        });

        listEl?.addEventListener('input', (e) => {
            const inp = e.target.closest('.pm-feat-text-input');
            if (!inp) return;
            const idx = Number(inp.dataset.featEdit);
            if (!Number.isNaN(idx) && featureItems[idx] !== undefined) {
                featureItems[idx] = inp.value;
                syncFeaturesTextarea();
            }
        });

        listEl?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && e.target.classList.contains('pm-feat-text-input')) {
                e.preventDefault();
                e.target.blur();
            }
        });

        listEl?.addEventListener('click', (e) => {
            const upBtn   = e.target.closest('[data-feat-up]');
            const downBtn = e.target.closest('[data-feat-down]');
            const delBtn  = e.target.closest('[data-feat-del]');

            if (upBtn) {
                const i = Number(upBtn.dataset.featUp);
                if (i > 0) {
                    [featureItems[i - 1], featureItems[i]] = [featureItems[i], featureItems[i - 1]];
                    renderFeatureBuilderList();
                }
            } else if (downBtn) {
                const i = Number(downBtn.dataset.featDown);
                if (i < featureItems.length - 1) {
                    [featureItems[i + 1], featureItems[i]] = [featureItems[i], featureItems[i + 1]];
                    renderFeatureBuilderList();
                }
            } else if (delBtn) {
                const i = Number(delBtn.dataset.featDel);
                featureItems.splice(i, 1);
                renderFeatureBuilderList();
            }
        });

        toggleBtn?.addEventListener('click', () => {
            isRawFeatureMode = !isRawFeatureMode;
            if (isRawFeatureMode) {
                syncFeaturesTextarea();
                if (visualPanel) visualPanel.style.display = 'none';
                if (rawPanel) rawPanel.style.display = 'block';
                toggleBtn.textContent = '✨ Mode Daftar Interaktif';
                toggleBtn.classList.add('is-active');
                rawTextarea?.focus();
            } else {
                const lines = (rawTextarea?.value || '').split('\n').map((l) => l.trim()).filter(Boolean);
                featureItems = lines;
                if (rawPanel) rawPanel.style.display = 'none';
                if (visualPanel) visualPanel.style.display = 'block';
                toggleBtn.textContent = '📝 Mode Teks Massal';
                toggleBtn.classList.remove('is-active');
                renderFeatureBuilderList();
            }
        });

        rawTextarea?.addEventListener('input', () => {
            const lines = rawTextarea.value.split('\n').map((l) => l.trim()).filter(Boolean);
            featureItems = lines;
            const badge = document.getElementById('pm-features-count');
            if (badge) badge.textContent = `${lines.length} poin`;
        });
    }

    // ----------------------------------------------------------------------
    // 5. LIVE HARGA, KUOTA & JADWAL
    // ----------------------------------------------------------------------
    function updatePricePreview() {
        const price   = Number(document.getElementById('pkg_price')?.value || 0);
        const disc    = Number(document.getElementById('pkg_disc')?.value || 0);
        const finalEl = document.getElementById('pm-final-price');
        const saveEl  = document.getElementById('pm-save-pill');

        if (!finalEl || !saveEl) return;

        if (disc > 0 && price > 0 && disc < price) {
            const pct = Math.round(((price - disc) / price) * 100);
            finalEl.textContent = formatRupiah(disc);
            saveEl.textContent  = `Hemat ${pct}% (${formatRupiah(price - disc)})`;
            saveEl.style.display = 'inline-block';
        } else {
            finalEl.textContent = formatRupiah(price);
            saveEl.style.display = 'none';
        }
    }

    function updateQuotaLiveMeter() {
        const isFull   = Boolean(document.getElementById('pkg_is_full')?.checked);
        const maxVal   = Number(document.getElementById('pkg_max_quota')?.value || 0);
        const enrolled = Math.max(0, Number(document.getElementById('pkg_enrolled_count')?.value || 0));

        const card    = document.getElementById('pm-full-card');
        const labelEl = document.getElementById('pm-qm-label');
        const pctEl   = document.getElementById('pm-qm-pct');
        const fillEl  = document.getElementById('pm-qm-fill');
        const tabDot  = document.getElementById('pm-quota-status-dot');

        if (card) card.classList.toggle('is-active-full', isFull);

        let dotState = 'ok';

        if (maxVal > 0) {
            const pct = Math.min(100, Math.round((enrolled / maxVal) * 100));
            const rem = Math.max(0, maxVal - enrolled);
            if (fillEl) {
                fillEl.style.width = `${pct}%`;
                fillEl.style.background = (isFull || rem === 0) ? '#e11d48' : (pct >= 80 || rem <= 5 ? '#f59e0b' : '#10b981');
            }
            if (labelEl) {
                labelEl.textContent = rem === 0
                    ? `Kuota tercapai (${enrolled}/${maxVal} peserta)`
                    : `${enrolled} dari ${maxVal} terisi · Sisa ${rem} kursi`;
            }
            if (pctEl) pctEl.textContent = isFull ? 'FULL (Manual)' : `${pct}%`;
            if (isFull || rem === 0) dotState = 'full';
            else if (pct >= 80 || rem <= 5) dotState = 'warn';
        } else {
            if (fillEl) {
                fillEl.style.width = isFull ? '100%' : '20%';
                fillEl.style.background = isFull ? '#e11d48' : '#10b981';
            }
            if (labelEl) labelEl.textContent = `Kuota Unlimited (∞) · ${enrolled} peserta terdaftar`;
            if (pctEl) pctEl.textContent = isFull ? 'FULL (Manual)' : 'Terbuka';
            if (isFull) dotState = 'full';
        }

        if (tabDot) {
            tabDot.classList.remove('is-full', 'is-warn');
            if (dotState === 'full') tabDot.classList.add('is-full');
            if (dotState === 'warn') tabDot.classList.add('is-warn');
        }
    }

    function updateScheduleLiveBadge() {
        const openStr  = document.getElementById('pkg_reg_open')?.value || '';
        const closeStr = document.getElementById('pkg_reg_close')?.value || '';
        const badge    = document.getElementById('pm-sched-live-badge');
        if (!badge) return;

        badge.classList.remove('is-warn', 'is-closed');

        if (!openStr && !closeStr) {
            badge.textContent = '🟢 Pendaftaran selalu terbuka tanpa batas jadwal.';
            return;
        }

        const now   = new Date();
        const open  = openStr ? new Date(openStr) : null;
        const close = closeStr ? new Date(closeStr) : null;

        if (open && close && close < open) {
            badge.classList.add('is-closed');
            badge.textContent = '⚠️ Waktu tutup lebih awal dari waktu buka — harap perbaiki jadwal.';
        } else if (open && now < open) {
            badge.classList.add('is-warn');
            badge.textContent = '🕒 Status saat ini: Pendaftaran belum dibuka (terjadwal).';
        } else if (close && now > close) {
            badge.classList.add('is-closed');
            badge.textContent = '⛔ Status saat ini: Masa pendaftaran telah berakhir.';
        } else {
            badge.textContent = '🟢 Status saat ini: Pendaftaran sedang berlangsung sesuai jadwal.';
        }
    }

    // ----------------------------------------------------------------------
    // 6. STUDIO PENGATURAN ISI BUNDLING + SUMMARY DOCK TERKELOMPOK
    // ----------------------------------------------------------------------
    function filterBundlingGroup(group) {
        const form = document.getElementById('pkg-modal-form');
        if (!form) return;

        const searchEl = form.querySelector(`.bp-search[data-bp-search="${group}"]`);
        const catEl    = form.querySelector(`.bp-cat-filter[data-bp-filter="${group}"]`);
        const modeEl   = form.querySelector(`.bp-mode-filter[data-bp-mode="${group}"]`);

        const q    = (searchEl?.value || '').trim().toLowerCase();
        const cat  = catEl ? catEl.value : 'ALL';
        const mode = modeEl ? modeEl.value : 'ALL';

        form.querySelectorAll(`.bp-card[data-bp-type="${group}"]`).forEach((card) => {
            const chk     = card.querySelector('.bp-chk');
            const isSel   = Boolean(chk?.checked);
            const hay     = card.dataset.bpSearch || '';
            const cardCat = card.dataset.bpCat || '';

            const matchQ    = !q || hay.includes(q);
            const matchCat  = cat === 'ALL' || cardCat === cat;
            const matchMode = mode === 'ALL' || (mode === 'SELECTED' && isSel);

            card.style.display = (matchQ && matchCat && matchMode) ? '' : 'none';
        });
    }

    function syncBundlingUI() {
        const form = document.getElementById('pkg-modal-form');
        if (!form) return;

        const grouped = { tryout: [], video: [], pdf: [], private: [] };

        form.querySelectorAll('.bp-card').forEach((card) => {
            const chk   = card.querySelector('.bp-chk');
            const type  = card.dataset.bpType;
            const isSel = Boolean(chk?.checked);

            card.classList.toggle('is-selected', isSel);

            if (isSel && grouped[type]) {
                grouped[type].push({
                    type,
                    id: card.dataset.bpId,
                    code: card.dataset.bpCode || '',
                    label: card.dataset.bpLabel || 'Item',
                });
            }
        });

        const privSessions = Math.max(0, Number(document.getElementById('pkg_priv_count')?.value || 0));

        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = String(val);
        };

        // Update badge sub-tab
        setTxt('bp-cnt-tryout', grouped.tryout.length);
        setTxt('bp-cnt-video', grouped.video.length);
        setTxt('bp-cnt-pdf', grouped.pdf.length);
        setTxt('bp-cnt-private', grouped.private.length);

        // Update kartu metrik di Bundling Summary Dock
        setTxt('bp-dm-tryout', grouped.tryout.length);
        setTxt('bp-dm-video', grouped.video.length);
        setTxt('bp-dm-pdf', grouped.pdf.length);
        setTxt('bp-dm-private', privSessions > 0 ? `${privSessions}x` : grouped.private.length);
        setTxt('bp-dm-private-lbl', grouped.private.length > 0 ? `Private (${grouped.private.length})` : 'Private');

        form.querySelector('.bp-dm-tile.is-to')?.classList.toggle('has-items', grouped.tryout.length > 0);
        form.querySelector('.bp-dm-tile.is-vid')?.classList.toggle('has-items', grouped.video.length > 0);
        form.querySelector('.bp-dm-tile.is-pdf')?.classList.toggle('has-items', grouped.pdf.length > 0);
        form.querySelector('.bp-dm-tile.is-priv')?.classList.toggle('has-items', grouped.private.length > 0 || privSessions > 0);

        const totalSelected = grouped.tryout.length + grouped.video.length + grouped.pdf.length + grouped.private.length;
        setTxt('pm-total-bundle-badge', totalSelected);
        setTxt('bp-dock-total-pill', `${totalSelected} Item`);

        const clearBtn = document.getElementById('bp-dock-clear-all');
        if (clearBtn) {
            clearBtn.style.display = (totalSelected > 0 || privSessions > 0) ? 'inline-flex' : 'none';
        }

        // Render Daftar Item Terkelompok
        const dockBody = document.getElementById('bp-dock-groups');
        if (!dockBody) return;

        if (totalSelected === 0 && privSessions === 0) {
            dockBody.innerHTML = '<div class="bp-dock-empty">Belum ada item yang dipilih. Centang kartu Tryout, Video, Modul PDF, atau Mentor di atas untuk merakit isi paket.</div>';
            return;
        }

        const sectionsConfig = [
            { key: 'tryout',  cls: 'dg-to',   title: '🗂️ Tryout CAT',      items: grouped.tryout },
            { key: 'video',   cls: 'dg-vid',  title: '🎬 Video Belajar',   items: grouped.video },
            { key: 'pdf',     cls: 'dg-pdf',  title: '📄 Modul PDF / Teks', items: grouped.pdf },
            { key: 'private', cls: 'dg-priv', title: `👨‍🏫 Private 1-on-1${privSessions > 0 ? ` (${privSessions}x Sesi)` : ''}`, items: grouped.private },
        ];

        const html = sectionsConfig
            .filter((sec) => sec.items.length > 0 || (sec.key === 'private' && privSessions > 0))
            .map((sec) => {
                const rowsHtml = sec.items.length > 0
                    ? sec.items.map((item) => `
                        <div class="bp-dock-row">
                            <div class="bp-dock-row-info" title="${escapeHtml(item.label)}">
                                ${item.code ? `<span class="bp-dock-code">${escapeHtml(item.code)}</span>` : ''}
                                <span class="bp-dock-name">${escapeHtml(item.label)}</span>
                            </div>
                            <button type="button" class="bp-dock-rm"
                                data-rm-type="${item.type}" data-rm-id="${item.id}" title="Hapus dari paket">×</button>
                        </div>
                    `).join('')
                    : `<div class="bp-dock-row"><span class="bp-dock-name">${privSessions}x Sesi Private (Mentor belum dipilih)</span></div>`;

                return `
                    <div class="bp-dock-group ${sec.cls}">
                        <div class="bp-dock-group-head">
                            <span>${sec.title}</span>
                            <span>${sec.items.length > 0 ? `${sec.items.length} item` : `${privSessions} sesi`}</span>
                        </div>
                        <div class="bp-dock-rows">${rowsHtml}</div>
                    </div>
                `;
            }).join('');

        dockBody.innerHTML = html;
    }

    window.bpBatchToggle = function (group, checked) {
        const form = document.getElementById('pkg-modal-form');
        if (!form) return;

        form.querySelectorAll(`.bp-card[data-bp-type="${group}"]`).forEach((card) => {
            if (card.style.display === 'none') return;
            const chk = card.querySelector('.bp-chk');
            if (chk) chk.checked = checked;
        });
        syncBundlingUI();
    };

    window.bpClearAllSelections = function () {
        const form = document.getElementById('pkg-modal-form');
        if (!form) return;

        form.querySelectorAll('.bp-chk').forEach((chk) => { chk.checked = false; });
        const privInput = document.getElementById('pkg_priv_count');
        if (privInput) privInput.value = 0;

        syncBundlingUI();
        ['tryout', 'video', 'pdf', 'private'].forEach(filterBundlingGroup);
    };

    window.stepPrivateSessions = function (delta) {
        const input = document.getElementById('pkg_priv_count');
        if (!input) return;
        input.value = Math.max(0, (Number(input.value) || 0) + delta);
        syncBundlingUI();
    };

    window.applyFullNotePreset = function (text) {
        const input = document.getElementById('pkg_full_note');
        if (!input) return;
        input.value = text;
        input.focus();
    };

    window.clearPackageSchedule = function () {
        const openEl  = document.getElementById('pkg_reg_open');
        const closeEl = document.getElementById('pkg_reg_close');
        if (openEl) openEl.value = '';
        if (closeEl) closeEl.value = '';
        updateScheduleLiveBadge();
    };

    // ----------------------------------------------------------------------
    // 7. BUKA MODAL TAMBAH / EDIT PAKET
    // ----------------------------------------------------------------------
    window.openPackageModal = function (pkgOrId = null, initialTab = 'info') {
        let data = null;
        if (pkgOrId !== null && typeof pkgOrId === 'object') {
            data = pkgOrId;
        } else if (pkgOrId !== null && window.__ADMIN_PACKAGES_MAP__) {
            data = window.__ADMIN_PACKAGES_MAP__[Number(pkgOrId)] || null;
        }

        openSwalFormModal({
            templateId: 'tpl-modal-package',
            title: data ? `✏️ Edit Paket & Bundling: ${data.name}` : '➕ Rakit Paket Belajar & Bundling Baru',
            width: 'min(980px, 96vw)',
            confirmText: '💾 Simpan Paket Bundling',
            didOpen: () => {
                const form = document.getElementById('pkg-modal-form');
                if (!form) return;

                // Tab 1: Info & Harga
                document.getElementById('pkg_id').value               = data ? data.id : '';
                document.getElementById('pkg_name').value             = data ? (data.name || '') : '';
                document.getElementById('pkg_type').value             = data ? (data.type || 'bundling') : 'bundling';
                document.getElementById('pkg_badge').value            = data ? (data.badge_text || '') : '';
                document.getElementById('pkg_price').value            = data ? (data.price ?? '') : '';
                document.getElementById('pkg_disc').value             = data ? (data.discount_price || '') : '';
                document.getElementById('pkg_desc').value             = data ? (data.short_description || '') : '';
                document.getElementById('pkg_days').value             = data ? (data.active_period_days || 365) : 365;
                document.getElementById('pkg_sort').value             = data ? (data.sort_order ?? 1) : 1;
                document.getElementById('pkg_home').checked           = data ? Boolean(data.show_on_homepage) : true;
                document.getElementById('pkg_feat').checked           = data ? Boolean(data.is_featured) : false;
                document.getElementById('pkg_thumbnail').value        = data ? (data.thumbnail || '') : '';
                document.getElementById('pkg_remove_thumbnail').value = '0';

                const initThumbUrl = data ? (data.thumbnail_url || data.thumbnail || '') : '';
                updateThumbnailPreview(initThumbUrl);
                if (initThumbUrl) {
                    setThumbMeta(
                        extractGoogleDriveFileId(data?.thumbnail || initThumbUrl)
                            ? '🖼️ Thumbnail Google Drive aktif tersimpan'
                            : '🖼️ Thumbnail aktif tersimpan'
                    );
                } else {
                    setThumbMeta('');
                }

                // Checklist Fitur Etalase
                let featuresArr = [];
                if (data && data.features) {
                    try {
                        featuresArr = typeof data.features === 'string' ? JSON.parse(data.features) : data.features;
                    } catch (_) {}
                }
                featureItems = Array.isArray(featuresArr) ? featuresArr.map((s) => String(s).trim()).filter(Boolean) : [];
                isRawFeatureMode = false;

                // Tab 2: Bundling
                document.getElementById('pkg_priv_count').value = data ? (data.private_sessions_count || 0) : 0;

                const tryoutIds = (data?.tryout_ids || []).map(Number);
                const videoIds  = (data?.video_ids || []).map(Number);
                const pdfIds    = (data?.pdf_ids || []).map(Number);
                const mentorIds = (data?.mentor_ids || []).map(Number);

                form.querySelectorAll('.chk-pkg-tryout').forEach((c) => { c.checked = tryoutIds.includes(Number(c.value)); });
                form.querySelectorAll('.chk-pkg-video').forEach((c) => { c.checked = videoIds.includes(Number(c.value)); });
                form.querySelectorAll('.chk-pkg-pdf').forEach((c) => { c.checked = pdfIds.includes(Number(c.value)); });
                form.querySelectorAll('.chk-pkg-mentor').forEach((c) => { c.checked = mentorIds.includes(Number(c.value)); });

                // Tab 3: Kuota, Full & Jadwal
                document.getElementById('pkg_is_full').checked      = data ? Boolean(data.is_full) : false;
                document.getElementById('pkg_max_quota').value      = data && data.max_quota ? data.max_quota : '';
                document.getElementById('pkg_enrolled_count').value = data ? (data.enrolled_count ?? 0) : 0;
                document.getElementById('pkg_full_note').value      = data ? (data.full_note || '') : '';
                document.getElementById('pkg_reg_open').value       = data ? (data.registration_open_at_input || '') : '';
                document.getElementById('pkg_reg_close').value      = data ? (data.registration_close_at_input || '') : '';

                // Inisialisasi Select2, Uploader & Feature Builder
                initModalSelect2();
                bindThumbnailUploader();
                bindFeatureBuilder();

                // Navigasi Tab Utama & Sub-Tab Bundling
                form.querySelectorAll('.pm-tab').forEach((btn) => {
                    btn.addEventListener('click', () => switchModalMainTab(btn.dataset.pmTab));
                });
                form.querySelectorAll('.bp-subtab').forEach((btn) => {
                    btn.addEventListener('click', () => switchBundlingSubTab(btn.dataset.bpTab));
                });
                form.querySelectorAll('.bp-dm-tile[data-jump-tab]').forEach((tile) => {
                    tile.addEventListener('click', () => switchBundlingSubTab(tile.dataset.jumpTab));
                });

                // Event listener Studio Bundling
                form.querySelectorAll('.bp-chk').forEach((chk) => {
                    chk.addEventListener('change', () => {
                        syncBundlingUI();
                        const group = chk.closest('.bp-card')?.dataset.bpType;
                        if (group) filterBundlingGroup(group);
                    });
                });

                form.querySelectorAll('.bp-search').forEach((inp) => {
                    inp.addEventListener('input', () => filterBundlingGroup(inp.dataset.bpSearch));
                });

                document.getElementById('pkg_priv_count').addEventListener('input', syncBundlingUI);

                // Hapus cepat dari Bundling Summary Dock
                const dockGroups = document.getElementById('bp-dock-groups');
                dockGroups?.addEventListener('click', (e) => {
                    const rmBtn = e.target.closest('.bp-dock-rm');
                    if (!rmBtn) return;
                    const type = rmBtn.dataset.rmType;
                    const id   = rmBtn.dataset.rmId;
                    const targetCard = form.querySelector(`.bp-card[data-bp-type="${type}"][data-bp-id="${id}"]`);
                    const chk = targetCard?.querySelector('.bp-chk');
                    if (chk) {
                        chk.checked = false;
                        syncBundlingUI();
                        filterBundlingGroup(type);
                    }
                });

                // Live Kalkulator Harga, Kuota & Jadwal
                document.getElementById('pkg_price').addEventListener('input', updatePricePreview);
                document.getElementById('pkg_disc').addEventListener('input', updatePricePreview);
                document.getElementById('pkg_is_full').addEventListener('change', updateQuotaLiveMeter);
                document.getElementById('pkg_max_quota').addEventListener('input', updateQuotaLiveMeter);
                document.getElementById('pkg_enrolled_count').addEventListener('input', updateQuotaLiveMeter);
                document.getElementById('pkg_reg_open').addEventListener('change', updateScheduleLiveBadge);
                document.getElementById('pkg_reg_close').addEventListener('change', updateScheduleLiveBadge);

                // Pastikan checklist fitur tersinkron sebelum submit & otomatis lompat ke tab invalid
                form.addEventListener('submit', () => {
                    if (!isRawFeatureMode) syncFeaturesTextarea();
                });

                form.addEventListener('invalid', (ev) => {
                    const pane = ev.target.closest('.pm-pane');
                    if (pane && pane.dataset.pmPane) {
                        switchModalMainTab(pane.dataset.pmPane);
                    }
                }, true);

                // Render state awal & buka tab yang diminta
                updatePricePreview();
                renderFeatureBuilderList();
                syncBundlingUI();
                updateQuotaLiveMeter();
                updateScheduleLiveBadge();
                if (initialTab && initialTab !== 'info') {
                    switchModalMainTab(initialTab);
                }
            },
        });
    };
})();
/* ==========================================================================
   BANK SOAL TERPUSAT + SELECT2 + HAPUS MASSAL + GDRIVE IMAGE + MATH + IMPORT 17 KOLOM
   Lokasi: public/assets-dashboard/admin/js/features/questions.js
   ========================================================================== */

(function () {
    let parsedBulkRows = [];
    let bulkFilterMode = 'all';
    let expandedRowUid = null;

    /* ----------------------------------------------------------------------
       0. HELPER NULLABLE ("-" -> null), ESCAPE HTML, SELECT2, GDRIVE & MATH
       ---------------------------------------------------------------------- */
    function normalizeNullable(val) {
        if (val === null || val === undefined) return null;
        const trimmed = String(val).trim();
        if (trimmed === '' || trimmed === '-' || trimmed === '–' || trimmed === '—') {
            return null;
        }
        return trimmed;
    }

    function escBulk(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /**
     * Inisialisasi Select2 pada seluruh dropdown halaman filter maupun dalam modal SweetAlert2.
     */
    function initSelect2Fields(root = document, dropdownParentEl = null) {
        if (typeof window.jQuery === 'undefined' || !window.jQuery.fn || !window.jQuery.fn.select2) {
            return;
        }

        const $ = window.jQuery;
        const selector = dropdownParentEl ? 'select.js-select2-modal' : 'select.js-select2';
        const selects = root.querySelectorAll(selector);

        selects.forEach((sel) => {
            const $sel = $(sel);
            if ($sel.hasClass('select2-hidden-accessible')) {
                $sel.select2('destroy');
            }

            const minSearchAttr = sel.getAttribute('data-minimum-results-for-search');
            const options = {
                width: '100%',
                placeholder: sel.getAttribute('data-placeholder') || '',
                language: {
                    noResults: () => 'Data tidak ditemukan'
                }
            };

            if (minSearchAttr === 'Infinity') {
                options.minimumResultsForSearch = Infinity;
            }

            if (dropdownParentEl) {
                options.dropdownParent = $(dropdownParentEl);
            }

            $sel.select2(options);

            // Auto-submit khusus dropdown filter halaman utama
            if (!dropdownParentEl && sel.getAttribute('data-auto-submit') === '1') {
                $sel.off('change.qFilter').on('change.qFilter', () => {
                    const form = sel.closest('form');
                    if (form) form.submit();
                });
            }
        });
    }

    /**
     * Ekstrak File ID dari berbagai format URL Google Drive.
     */
    function extractGoogleDriveFileId(rawUrl) {
        const url = normalizeNullable(rawUrl);
        if (!url) return null;
        if (!/(drive\.google\.com|docs\.google\.com|lh3\.googleusercontent\.com)/i.test(url)) {
            return null;
        }

        const patterns = [
            /\/file\/d\/([a-zA-Z0-9_-]+)/,
            /\/d\/([a-zA-Z0-9_-]+)/,
            /[?&]id=([a-zA-Z0-9_-]+)/
        ];

        for (const regex of patterns) {
            const match = url.match(regex);
            if (match && match[1]) return match[1];
        }
        return null;
    }

    /**
     * Daftar kandidat URL gambar dengan fallback berlapis khusus Google Drive.
     */
    function buildImageCandidates(rawUrl) {
        const cleanUrl = normalizeNullable(rawUrl);
        if (!cleanUrl) return [];

        const driveId = extractGoogleDriveFileId(cleanUrl);
        if (driveId) {
            return [
                `https://drive.google.com/thumbnail?id=${driveId}&sz=w1600`,
                `https://lh3.googleusercontent.com/d/${driveId}=w1600`,
                `https://drive.google.com/uc?export=view&id=${driveId}`
            ];
        }

        return [cleanUrl];
    }

    /**
     * Memuat gambar dengan referrerpolicy="no-referrer" dan auto-fallback.
     */
    function loadImageWithFallback(imgEl, rawUrl, { onLoaded, onAllFailed } = {}) {
        const candidates = buildImageCandidates(rawUrl);
        if (!imgEl || candidates.length === 0) return;

        let attemptIdx = 0;
        imgEl.onerror = null;
        imgEl.onload = null;
        imgEl.referrerPolicy = 'no-referrer';
        imgEl.dataset.imgFailed = '0';

        imgEl.onload = () => {
            imgEl.dataset.imgFailed = '0';
            imgEl.style.display = '';
            if (typeof onLoaded === 'function') onLoaded();
        };

        imgEl.onerror = () => {
            attemptIdx++;
            if (attemptIdx < candidates.length) {
                imgEl.src = candidates[attemptIdx];
            } else {
                imgEl.onerror = null;
                imgEl.dataset.imgFailed = '1';
                imgEl.style.display = 'none';
                if (typeof onAllFailed === 'function') onAllFailed();
            }
        };

        const targetSrc = candidates[0];
        if (imgEl.getAttribute('src') === targetSrc) {
            imgEl.removeAttribute('src');
        }
        imgEl.src = targetSrc;
    }

    function markBrokenThumb(imgEl) {
        if (!imgEl || !imgEl.parentElement) return;
        if (imgEl.parentElement.querySelector(':scope > .q-img-broken-badge')) return;

        const badge = document.createElement('span');
        badge.className = 'q-img-broken-badge';
        badge.textContent = '⚠️ Gambar gagal dimuat (cek izin publik Google Drive)';
        imgEl.insertAdjacentElement('afterend', badge);
    }

    /**
     * Hidrasi seluruh gambar pada kartu Bank Soal (soal, opsi A-E, pembahasan)
     * + aktifkan Lightbox Zoom saat diklik.
     */
    function hydrateQuestionImages(root = document) {
        root.querySelectorAll('img.js-gdrive-img').forEach((img) => {
            if (img.dataset.imgHydrated === '1') return;
            img.dataset.imgHydrated = '1';

            const rawSrc = normalizeNullable(img.getAttribute('data-raw-src') || img.getAttribute('src'));
            if (!rawSrc) {
                img.style.display = 'none';
                return;
            }

            img.dataset.rawSrc = rawSrc;
            const driveId = extractGoogleDriveFileId(rawSrc);

            const removeBroken = () => {
                const prev = img.parentElement?.querySelector(':scope > .q-img-broken-badge');
                if (prev) prev.remove();
            };

            if (img.complete && img.naturalWidth > 0) {
                img.referrerPolicy = 'no-referrer';
                img.dataset.imgFailed = '0';
            } else if (driveId || (img.complete && img.naturalWidth === 0) || !img.getAttribute('src')) {
                loadImageWithFallback(img, rawSrc, {
                    onLoaded: removeBroken,
                    onAllFailed: () => markBrokenThumb(img)
                });
            } else {
                img.referrerPolicy = 'no-referrer';
                img.addEventListener('error', () => {
                    loadImageWithFallback(img, rawSrc, {
                        onLoaded: removeBroken,
                        onAllFailed: () => markBrokenThumb(img)
                    });
                }, { once: true });
            }

            if (img.classList.contains('q-zoomable-img')) {
                img.addEventListener('click', () => {
                    if (img.dataset.imgFailed === '1') return;
                    const title = img.dataset.imgTitle || 'Pratinjau Gambar';
                    const activeSrc = img.currentSrc || img.src || rawSrc;

                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            title: escBulk(title),
                            html: `
                                <div class="q-zoom-stage">
                                    <img id="q-swal-zoom-img" src="${escBulk(activeSrc)}" alt="${escBulk(title)}" referrerpolicy="no-referrer">
                                </div>
                                <div style="margin-top:8px;">
                                    <a href="${escBulk(rawSrc)}" target="_blank" rel="noopener noreferrer" class="link-mini">🔗 Buka Link Asli di Tab Baru</a>
                                </div>
                            `,
                            width: 'min(820px, 95vw)',
                            showCloseButton: true,
                            showConfirmButton: false,
                            didOpen: (popup) => {
                                const zoomImg = popup.querySelector('#q-swal-zoom-img');
                                if (zoomImg && extractGoogleDriveFileId(rawSrc)) {
                                    zoomImg.addEventListener('error', () => {
                                        loadImageWithFallback(zoomImg, rawSrc);
                                    }, { once: true });
                                }
                            }
                        });
                    } else {
                        window.open(rawSrc, '_blank', 'noopener,noreferrer');
                    }
                });
            }
        });
    }

    /**
     * Live preview gambar di dalam Modal Tambah/Edit Soal (otomatis abaikan isian "-").
     */
    function bindLiveImagePreview(inputEl, previewBoxEl) {
        if (!inputEl || !previewBoxEl) return;
        const imgEl = previewBoxEl.querySelector('img');
        const errEl = previewBoxEl.querySelector('.q-live-img-err');
        if (!imgEl) return;

        let debounceTimer = null;

        const update = () => {
            const val = normalizeNullable(inputEl.value);
            if (!val) {
                previewBoxEl.hidden = true;
                imgEl.onerror = null;
                imgEl.onload = null;
                imgEl.removeAttribute('src');
                if (errEl) errEl.hidden = true;
                return;
            }

            previewBoxEl.hidden = false;
            if (errEl) errEl.hidden = true;

            loadImageWithFallback(imgEl, val, {
                onLoaded: () => {
                    if (errEl) errEl.hidden = true;
                },
                onAllFailed: () => {
                    if (errEl) errEl.hidden = false;
                }
            });
        };

        inputEl.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(update, 280);
        });
        inputEl.addEventListener('change', update);
        update();
    }

    /**
     * Mengubah teks mentah menjadi HTML dengan pecahan susun atas-bawah.
     * Aman dari XSS & tidak merusak URL maupun tanggal (17/08/1945).
     */
    function formatMathHtml(rawText) {
        if (typeof window.formatMathHtml === 'function' && window.formatMathHtml !== formatMathHtml) {
            return window.formatMathHtml(rawText);
        }

        if (rawText === null || rawText === undefined) return '';

        let html = escBulk(rawText);
        const tokens = [];
        const protect = (match) => {
            const key = `__MF_TOKEN_${tokens.length}__`;
            tokens.push(match);
            return key;
        };

        html = html.replace(/https?:\/\/[^\s<]+/gi, protect);
        html = html.replace(/\b\d{1,2}\/\d{1,2}\/\d{2,4}\b/g, protect);
        html = html.replace(/\b\d+\/\d+\/\d+\b/g, protect);

        html = html.replace(
            /(^|[\s(+\-−–*×÷=:,;\[])(\d{1,3})\s+(\d+)\/(\d+)(?=[\s)+\-−–*×÷=.,;:!?\]%]|$)/g,
            '$1<span class="mf-mixed"><span class="mf-whole">$2</span><span class="mf-frac"><span class="mf-num">$3</span><span class="mf-den">$4</span></span></span>'
        );

        html = html.replace(
            /(^|[\s(+\-−–*×÷=:,;\[])(\d+)\/(\d+)(?=[\s)+\-−–*×÷=.,;:!?\]%]|$)/g,
            '$1<span class="mf-frac"><span class="mf-num">$2</span><span class="mf-den">$3</span></span>'
        );

        html = html.replace(
            /([a-zA-Z0-9)])\^(-?\d+)/g,
            '$1<sup class="mf-sup">$2</sup>'
        );

        html = html.replace(/__MF_TOKEN_(\d+)__/g, (_, i) => tokens[Number(i)] || '');
        html = html.replace(/\r\n|\r|\n/g, '<br>');

        return html;
    }

    function renderMathElements(root = document) {
        root.querySelectorAll('.js-math-render').forEach((el) => {
            if (el.dataset.mathRendered === '1') return;
            const raw = el.getAttribute('data-raw-text') ?? el.textContent;
            const formatted = formatMathHtml(raw);
            el.innerHTML = formatted;
            if (formatted.includes('mf-frac')) {
                el.classList.add('mf-has-math');
            }
            el.dataset.mathRendered = '1';
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initSelect2Fields(document, null);
        renderMathElements(document);
        hydrateQuestionImages(document);
        bindBulkSelectionEvents();

        const searchInput = document.getElementById('q-live-search');
        if (searchInput) {
            searchInput.addEventListener('input', filterQuestionsLive);
        }

        let savedDensity = 'full';
        try {
            savedDensity = localStorage.getItem('fa_questions_density') || 'full';
        } catch {}

        if (savedDensity === 'compact') {
            const btn = document.querySelector('.q-dens-btn[data-density="compact"]');
            setQuestionDensity('compact', btn);
        }
    });

    /* ----------------------------------------------------------------------
       1. PENCARIAN INSTAN, MODE RINGKAS, & ACCORDION GRUP
       ---------------------------------------------------------------------- */
    function setQuestionDensity(mode, btnEl) {
        const container = document.getElementById('q-list-container');
        if (container) {
            container.classList.toggle('is-compact', mode === 'compact');
        }
        document.querySelectorAll('.q-dens-btn').forEach((b) => {
            b.classList.toggle('is-active', b.dataset.density === mode);
        });
        if (btnEl) btnEl.classList.add('is-active');
        try {
            localStorage.setItem('fa_questions_density', mode);
        } catch {}
    }

    function toggleQuestionGroup(headerEl) {
        const card = headerEl?.closest('.q-group-card');
        if (card) card.classList.toggle('is-open');
    }

    function toggleAllQuestionGroups(open) {
        document.querySelectorAll('.q-group-card').forEach((card) => {
            card.classList.toggle('is-open', Boolean(open));
        });
    }

    function filterQuestionsLive() {
        const query = (document.getElementById('q-live-search')?.value || '').trim().toLowerCase();
        const cards = document.querySelectorAll('.q-item-card');
        const counter = document.getElementById('q-search-counter');
        let visibleCount = 0;

        cards.forEach((card) => {
            const hay = card.getAttribute('data-search') || '';
            const match = !query || hay.includes(query);
            card.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        document.querySelectorAll('.q-group-card').forEach((group) => {
            const hasVisible = Array.from(group.querySelectorAll('.q-item-card'))
                .some((c) => c.style.display !== 'none');
            group.style.display = hasVisible ? '' : 'none';
            if (query && hasVisible) group.classList.add('is-open');
        });

        if (counter) {
            counter.textContent = query ? `${visibleCount} cocok` : '';
        }

        syncSelectionUI();
    }

    /* ----------------------------------------------------------------------
       2. PILIH BANYAK SOAL (PILIH SEMUA / PER GRUP) & HAPUS MASSAL
       ---------------------------------------------------------------------- */
    function getVisibleItemCheckboxes(root = document) {
        return Array.from(root.querySelectorAll('.q-item-card'))
            .filter((card) => card.style.display !== 'none')
            .map((card) => card.querySelector('.q-item-chk'))
            .filter(Boolean);
    }

    function getAllCheckedIds() {
        return Array.from(document.querySelectorAll('.q-item-chk:checked'))
            .map((chk) => parseInt(chk.value, 10))
            .filter((id) => !isNaN(id) && id > 0);
    }

    function syncSelectionUI() {
        const bulkBar = document.getElementById('q-bulk-bar');
        const selectAllChk = document.getElementById('q-select-all-chk');
        const clearBtn = document.getElementById('q-clear-selection-btn');
        const countText = document.getElementById('q-bulk-count-text');
        const delBtn = document.getElementById('q-bulk-delete-btn');
        const delCnt = document.getElementById('q-bulk-delete-cnt');

        // Highlight kartu yang dicentang
        document.querySelectorAll('.q-item-card').forEach((card) => {
            const chk = card.querySelector('.q-item-chk');
            card.classList.toggle('is-selected', Boolean(chk && chk.checked));
        });

        // Sinkronisasi checkbox per grup accordion
        document.querySelectorAll('.q-group-card').forEach((group) => {
            const groupChk = group.querySelector('.q-group-select-chk');
            if (!groupChk) return;
            const visibleChks = getVisibleItemCheckboxes(group);
            const checkedInGroup = visibleChks.filter((c) => c.checked).length;

            groupChk.checked = visibleChks.length > 0 && checkedInGroup === visibleChks.length;
            groupChk.indeterminate = checkedInGroup > 0 && checkedInGroup < visibleChks.length;
        });

        // Sinkronisasi tombol "Pilih Semua" terhadap item yang sedang tampil
        const visibleAll = getVisibleItemCheckboxes(document);
        const visibleChecked = visibleAll.filter((c) => c.checked).length;
        if (selectAllChk) {
            selectAllChk.checked = visibleAll.length > 0 && visibleChecked === visibleAll.length;
            selectAllChk.indeterminate = visibleChecked > 0 && visibleChecked < visibleAll.length;
        }

        const totalSelected = getAllCheckedIds().length;
        if (bulkBar) bulkBar.classList.toggle('has-selection', totalSelected > 0);
        if (clearBtn) clearBtn.hidden = totalSelected === 0;
        if (delCnt) delCnt.textContent = String(totalSelected);
        if (delBtn) delBtn.disabled = totalSelected === 0;
        if (countText) {
            countText.textContent = totalSelected > 0
                ? `${totalSelected} soal terpilih`
                : 'Belum ada soal dipilih';
        }
    }

    function bindBulkSelectionEvents() {
        const listContainer = document.getElementById('q-list-container');
        const selectAllChk = document.getElementById('q-select-all-chk');
        const clearBtn = document.getElementById('q-clear-selection-btn');

        if (!listContainer && !selectAllChk) return;

        selectAllChk?.addEventListener('change', () => {
            const shouldCheck = selectAllChk.checked;
            getVisibleItemCheckboxes(document).forEach((chk) => {
                chk.checked = shouldCheck;
            });
            syncSelectionUI();
        });

        clearBtn?.addEventListener('click', () => {
            document.querySelectorAll('.q-item-chk').forEach((chk) => {
                chk.checked = false;
            });
            syncSelectionUI();
        });

        listContainer?.addEventListener('change', (e) => {
            const target = e.target;
            if (!(target instanceof HTMLInputElement)) return;

            if (target.classList.contains('q-group-select-chk')) {
                const group = target.closest('.q-group-card');
                if (group) {
                    getVisibleItemCheckboxes(group).forEach((chk) => {
                        chk.checked = target.checked;
                    });
                }
                syncSelectionUI();
            } else if (target.classList.contains('q-item-chk')) {
                syncSelectionUI();
            }
        });

        syncSelectionUI();
    }

    function confirmBulkDeleteQuestions() {
        const selectedIds = getAllCheckedIds();
        if (selectedIds.length === 0) return;

        const form = document.getElementById('form-bulk-delete-questions');
        const jsonInput = document.getElementById('bulk-delete-ids-json');
        if (!form || !jsonInput) return;

        const executeSubmit = () => {
            jsonInput.value = JSON.stringify(selectedIds);
            if (typeof submitNativeForm === 'function') {
                submitNativeForm(form);
            } else {
                HTMLFormElement.prototype.submit.call(form);
            }
        };

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'warning',
                title: `Hapus ${selectedIds.length} Soal Terpilih?`,
                html: `
                    <p style="font-size:13.5px; color:#334155; margin:0;">
                        Sebanyak <strong>${selectedIds.length} butir soal</strong> beserta seluruh opsi jawabannya akan dihapus permanen
                        dan otomatis dilepas dari paket Tryout yang tertaut.
                    </p>
                `,
                showCancelButton: true,
                reverseButtons: true,
                confirmButtonText: `🗑️ Ya, Hapus ${selectedIds.length} Soal`,
                cancelButtonText: 'Batal',
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b'
            }).then((res) => {
                if (res.isConfirmed) {
                    Swal.showLoading();
                    executeSubmit();
                }
            });
        } else if (window.confirm(`Hapus permanen ${selectedIds.length} soal terpilih?`)) {
            executeSubmit();
        }
    }

    /* ----------------------------------------------------------------------
       3. MODAL TAMBAH / EDIT SOAL SATUAN + SELECT2 + LIVE MATH & IMAGE PREVIEW
       ---------------------------------------------------------------------- */
    function bindLiveMathPreview(textareaEl, previewBoxEl) {
        if (!textareaEl || !previewBoxEl) return;
        const bodyEl = previewBoxEl.querySelector('.q-lm-body');
        if (!bodyEl) return;

        const update = () => {
            const val = textareaEl.value || '';
            const html = formatMathHtml(val);
            const hasMath = html.includes('mf-frac') || html.includes('mf-sup');

            if (hasMath) {
                bodyEl.innerHTML = html;
                bodyEl.classList.toggle('mf-has-math', html.includes('mf-frac'));
                previewBoxEl.hidden = false;
            } else {
                previewBoxEl.hidden = true;
                bodyEl.innerHTML = '';
            }
        };

        textareaEl.addEventListener('input', update);
        update();
    }

    function openQuestionModalById(id) {
        const map = window.__QUESTIONS_MAP__ || {};
        const data = map[id] || map[String(id)] || null;
        if (!data) return;
        openQuestionModal(data);
    }

    function openQuestionModal(data = null, defaultTryoutId = '', nextNum = 1) {
        openSwalFormModal({
            templateId: 'tpl-modal-question',
            title: data
                ? `Edit Soal #${data.id} (No. ${data.question_number})`
                : `Tambah Butir Soal Baru (No. ${nextNum})`,
            width: 'min(1060px, 96vw)',
            confirmText: 'Simpan Soal & Opsi',
            didOpen: (popup) => {
                const byId = (id) => popup.querySelector(`#${id}`) || document.getElementById(id);
                const setVal = (id, val) => {
                    const el = byId(id);
                    if (el) el.value = val;
                };

                setVal('q_id', data ? data.id : '');
                setVal('q_tryout', data ? (data.tryout_id || '') : (defaultTryoutId || ''));
                setVal('q_number', data ? data.question_number : nextNum);
                setVal('q_ideal', data ? data.ideal_time_seconds : 50);
                setVal('q_text', data ? data.question_text : '');
                setVal('q_img', data ? (data.question_image || '') : '');
                setVal('q_disc', data ? (data.discussion_text || '') : '');
                setVal('q_disc_img', data ? (data.discussion_image || '') : '');
                setVal('q_vid', data ? (data.discussion_video_url || '') : '');

                const topicSel = byId('q_topic');
                const catSel = byId('q_category');

                const applyTopicMetadata = () => {
                    if (!topicSel) return;
                    const opt = topicSel.options[topicSel.selectedIndex];
                    if (!opt) return;

                    const cat = opt.getAttribute('data-category') || '';
                    const chap = opt.getAttribute('data-chapter') || '';
                    const sub = opt.getAttribute('data-subchapter') || '';

                    if (cat && catSel) {
                        catSel.value = cat;
                        if (typeof window.jQuery !== 'undefined' && window.jQuery(catSel).hasClass('select2-hidden-accessible')) {
                            window.jQuery(catSel).trigger('change.select2');
                        }
                    }
                    if (chap) setVal('q_chapter', chap);
                    if (sub) setVal('q_sub_chapter', sub);
                };

                if (data) {
                    if (topicSel && data.topic_id) topicSel.value = String(data.topic_id);
                    setVal('q_category', data.category || 'TIU');
                    setVal('q_chapter', data.chapter || '');
                    setVal('q_sub_chapter', data.sub_chapter || '');
                } else if (topicSel && topicSel.options.length > 0) {
                    topicSel.selectedIndex = 0;
                    applyTopicMetadata();
                }

                // Inisialisasi Select2 di dalam modal setelah nilai awal terpasang
                initSelect2Fields(popup, popup);

                if (topicSel) {
                    if (typeof window.jQuery !== 'undefined') {
                        window.jQuery(topicSel).off('change.syncMeta').on('change.syncMeta', applyTopicMetadata);
                    } else {
                        topicSel.addEventListener('change', applyTopicMetadata);
                    }
                }

                ['A', 'B', 'C', 'D', 'E'].forEach((lbl) => {
                    setVal(`opt_text_${lbl}`, '');
                    setVal(`opt_img_${lbl}`, '');
                    setVal(`opt_weight_${lbl}`, lbl === 'B' ? 5 : 0);
                });

                if (data && Array.isArray(data.options)) {
                    data.options.forEach((op) => {
                        const lbl = op.option_label;
                        if (byId(`opt_text_${lbl}`)) {
                            setVal(`opt_text_${lbl}`, op.option_text || '');
                            setVal(`opt_img_${lbl}`, op.option_image || '');
                            setVal(`opt_weight_${lbl}`, op.score_weight ?? 0);
                        }
                    });
                }

                bindLiveMathPreview(byId('q_text'), byId('q_text_math_preview'));
                bindLiveMathPreview(byId('q_disc'), byId('q_disc_math_preview'));

                bindLiveImagePreview(byId('q_img'), byId('q_img_live_preview'));
                bindLiveImagePreview(byId('q_disc_img'), byId('q_disc_img_live_preview'));
                ['A', 'B', 'C', 'D', 'E'].forEach((lbl) => {
                    bindLiveImagePreview(byId(`opt_img_${lbl}`), byId(`opt_img_preview_${lbl}`));
                });
            }
        });
    }

    /* ----------------------------------------------------------------------
       4. MODAL IMPORT MASSAL SPREADSHEET (17 KOLOM + "-" -> NULL + SELECT2)
       ---------------------------------------------------------------------- */
    const BI_SHEET_ICON = `
        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
            <rect x="3" y="3" width="18" height="18" rx="3"/>
            <path d="M3 9h18M3 15h18M9 3v18"/>
        </svg>
    `;

    const BI_UPLOAD_ICON = `
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 17v1a2 2 0 002 2h12a2 2 0 002-2v-1"/>
        </svg>
    `;

    function limitText(str, max = 70) {
        const s = String(str ?? '').replace(/\s+/g, ' ').trim();
        return s.length > max ? s.slice(0, max) + '…' : s;
    }

    function parseSpreadsheetMatrix(rawText) {
        const normalized = String(rawText || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n');
        const hasTab = normalized.includes('\t');
        const delimiter = hasTab ? '\t' : (normalized.split(';').length >= 10 ? ';' : '\t');

        const rows = [];
        let currentRow = [];
        let currentField = '';
        let inQuotes = false;

        for (let i = 0; i < normalized.length; i++) {
            const ch = normalized[i];
            const next = normalized[i + 1];

            if (inQuotes) {
                if (ch === '"' && next === '"') {
                    currentField += '"';
                    i++;
                } else if (ch === '"') {
                    inQuotes = false;
                } else {
                    currentField += ch;
                }
            } else {
                if (ch === '"' && currentField === '') {
                    inQuotes = true;
                } else if (ch === delimiter) {
                    currentRow.push(currentField);
                    currentField = '';
                } else if (ch === '\n') {
                    currentRow.push(currentField);
                    rows.push(currentRow);
                    currentRow = [];
                    currentField = '';
                } else {
                    currentField += ch;
                }
            }
        }

        if (currentField !== '' || currentRow.length > 0) {
            currentRow.push(currentField);
            rows.push(currentRow);
        }

        return rows.filter((cols) => cols.some((c) => String(c).trim() !== ''));
    }

    function looksLikeHeaderRow(cols) {
        if (!Array.isArray(cols) || cols.length < 7) return false;
        const c0 = String(cols[0] || '').trim().toLowerCase();
        const c6 = String(cols[6] || '').trim().toLowerCase();
        const headerFirst = ['question_text', 'pertanyaan', 'soal', 'question', 'teks soal'].includes(c0);
        const scoreNonNumeric = c6 !== '' && c6 !== '-' && isNaN(Number(c6));
        return headerFirst || (scoreNonNumeric && /score|bobot|nilai|skor/i.test(c6));
    }

    function openBulkImportModal(defaultTryoutId = '') {
        const tpl = document.getElementById('tpl-modal-bulk-import');
        if (!tpl) return;

        parsedBulkRows = [];
        bulkFilterMode = 'all';
        expandedRowUid = null;

        // Header disederhanakan tanpa subjudul panjang
        const headerHtml = `
            <div class="fa-mh-wrap">
                <div class="fa-mh-icon ic-bulk">${BI_SHEET_ICON}</div>
                <div class="fa-mh-text">
                    <div class="fa-mh-title">Import Massal Soal dari Spreadsheet</div>
                </div>
            </div>
        `;

        Swal.fire({
            title: headerHtml,
            html: tpl.innerHTML,
            width: 'min(1160px, 96vw)',
            showCloseButton: true,
            showCancelButton: true,
            reverseButtons: true,
            confirmButtonText: `${BI_UPLOAD_ICON}<span class="bulk-submit-label">Simpan Soal ke Database</span>`,
            cancelButtonText: 'Batal',
            focusConfirm: false,
            allowEnterKey: false,
            allowOutsideClick: () => !Swal.isLoading(),
            allowEscapeKey: () => !Swal.isLoading(),
            buttonsStyling: false,
            customClass: {
                popup: 'fa-swal-popup variant-bulk',
                title: 'fa-swal-title',
                closeButton: 'fa-swal-close',
                htmlContainer: 'fa-swal-html',
                actions: 'fa-swal-actions',
                confirmButton: 'fa-swal-btn fa-swal-bulk-btn is-empty',
                cancelButton: 'fa-swal-btn fa-swal-cancel'
            },
            didOpen: (popup) => {
                bindBulkModalEvents(popup, defaultTryoutId);
            },
            preConfirm: () => {
                const popup = Swal.getPopup();
                const validRows = parsedBulkRows.filter((r) => r._valid);

                if (validRows.length === 0) {
                    Swal.showValidationMessage('Belum ada baris soal yang valid. Tempel data 17 kolom dari Spreadsheet terlebih dahulu.');
                    return false;
                }

                const form = popup?.querySelector('[data-bulk-form]');
                const jsonInput = popup?.querySelector('[data-bulk-json]');
                if (!form || !jsonInput) {
                    Swal.showValidationMessage('Form import tidak ditemukan di dalam modal.');
                    return false;
                }

                const payload = validRows.map(({ _uid, _rowNum, _valid, _error, _colCount, ...clean }) => clean);
                jsonInput.value = JSON.stringify(payload);

                Swal.showLoading();
                if (typeof submitNativeForm === 'function') {
                    submitNativeForm(form);
                } else {
                    HTMLFormElement.prototype.submit.call(form);
                }
                return new Promise(() => {});
            }
        });
    }

    function bindBulkModalEvents(popup, defaultTryoutId) {
        const tryoutSel = popup.querySelector('[data-bulk-tryout]');
        const textarea = popup.querySelector('[data-bulk-input]');
        const skipHeaderChk = popup.querySelector('[data-bulk-skip-header]');
        const guideDrawer = popup.querySelector('[data-bulk-guide]');
        const tbody = popup.querySelector('[data-bulk-tbody]');

        if (tryoutSel && defaultTryoutId) {
            tryoutSel.value = String(defaultTryoutId);
        }

        // Aktifkan Select2 di dalam Modal Import Massal
        initSelect2Fields(popup, popup);

        const runParse = (autoDetectHeader = false) => {
            parseAndRenderBulk(popup, autoDetectHeader);
        };

        textarea?.addEventListener('input', () => runParse(false));
        textarea?.addEventListener('paste', () => {
            setTimeout(() => runParse(true), 20);
        });
        skipHeaderChk?.addEventListener('change', () => runParse(false));

        popup.querySelector('[data-bulk-action="copy-header"]')?.addEventListener('click', (e) => {
            const btn = e.currentTarget;
            const headers = [
                'question_text',
                'option_A', 'option_B', 'option_C', 'option_D', 'option_E',
                'score_A', 'score_B', 'score_C', 'score_D', 'score_E',
                'discussion_text', 'category', 'chapter', 'sub_chapter',
                'question_image', 'discussion_image'
            ].join('\t');

            const markCopied = () => {
                const old = btn.textContent;
                btn.textContent = '✅ Header 17 Kolom Tersalin!';
                setTimeout(() => { btn.textContent = old; }, 2000);
            };

            if (navigator.clipboard?.writeText) {
                navigator.clipboard.writeText(headers).then(markCopied).catch(() => fallbackCopyText(headers, markCopied));
            } else {
                fallbackCopyText(headers, markCopied);
            }
        });

        popup.querySelector('[data-bulk-action="toggle-guide"]')?.addEventListener('click', (e) => {
            if (!guideDrawer) return;
            const willShow = guideDrawer.hidden;
            guideDrawer.hidden = !willShow;
            e.currentTarget.textContent = willShow ? 'Tutup Urutan ▴' : 'Urutan Kolom ▾';
        });

        popup.querySelector('[data-bulk-action="paste-clipboard"]')?.addEventListener('click', async () => {
            if (!textarea) return;
            try {
                const text = await navigator.clipboard.readText();
                if (!text || !text.trim()) {
                    Swal.showValidationMessage('Clipboard kosong. Salin (Ctrl+C) sel dari Excel/Google Sheets terlebih dahulu.');
                    return;
                }
                Swal.resetValidationMessage();
                textarea.value = text;
                runParse(true);
            } catch {
                textarea.focus();
                Swal.showValidationMessage('Izin clipboard browser dibatasi. Silakan klik kotak teks lalu tekan Ctrl+V.');
            }
        });

        popup.querySelector('[data-bulk-action="fill-sample"]')?.addEventListener('click', () => {
            if (!textarea) return;
            Swal.resetValidationMessage();
            const sample = [
                [
                    'Hasil dari (3/4 ÷ 0,5) + (2/3 × 0,75) - 1/5 adalah...',
                    '1 3/5', '1 4/5', '2 1/5', '1 2/5', '2 2/5',
                    '0', '5', '0', '0', '0',
                    '3/4 ÷ 1/2 = 3/2 = 1,5. Kemudian 2/3 × 3/4 = 1/2 = 0,5. Maka 1,5 + 0,5 - 0,2 = 1,8 = 1 4/5.',
                    'TIU', 'Kemampuan Numerik', 'Hitung Cepat Pecahan',
                    '-', '-'
                ].join('\t'),
                [
                    'Lambang negara Indonesia adalah Garuda Pancasila. Berapakah jumlah bulu pada masing-masing sayap Garuda?',
                    '8 helai', '17 helai', '19 helai', '45 helai', '20 helai',
                    '0', '5', '0', '0', '0',
                    '17 helai bulu pada masing-masing sayap melambangkan tanggal 17 Proklamasi Kemerdekaan RI.',
                    'TWK', 'Pilar Negara', 'Pancasila & Lambang Negara',
                    'https://drive.google.com/file/d/1ExampleSoalImageId/view', '-'
                ].join('\t'),
                [
                    'Saat antrean layanan membeludak menjelang jam tutup loket, sikap terbaik Anda sebagai petugas pelayanan publik adalah...',
                    'Menutup loket tepat waktu sesuai aturan jam kerja',
                    'Meminta warga datang kembali besok pagi',
                    'Tetap melayani seluruh warga yang sudah mengambil nomor antrean dengan ramah',
                    'Mempercepat pelayanan tanpa mengecek kelengkapan berkas',
                    'Mengalihkan seluruh antrean ke rekan kerja lain',
                    '2', '1', '5', '3', '4',
                    '-',
                    'TKP', 'Pelayanan Publik', 'Responsivitas Layanan',
                    '-', '-'
                ].join('\t')
            ].join('\n');

            textarea.value = sample;
            if (skipHeaderChk) skipHeaderChk.checked = false;
            runParse(false);
        });

        popup.querySelector('[data-bulk-action="clear"]')?.addEventListener('click', () => {
            if (textarea) textarea.value = '';
            parsedBulkRows = [];
            bulkFilterMode = 'all';
            expandedRowUid = null;
            setActiveTabUI(popup, 'all');
            renderBulkPreview(popup);
            Swal.resetValidationMessage();
        });

        popup.querySelectorAll('[data-bulk-filter]').forEach((btn) => {
            btn.addEventListener('click', () => {
                bulkFilterMode = btn.getAttribute('data-bulk-filter') || 'all';
                setActiveTabUI(popup, bulkFilterMode);
                renderBulkPreview(popup);
            });
        });

        tbody?.addEventListener('click', (e) => {
            if (e.target.closest('a')) return;

            const delBtn = e.target.closest('[data-bulk-del]');
            if (delBtn) {
                e.stopPropagation();
                const uid = delBtn.getAttribute('data-bulk-del');
                parsedBulkRows = parsedBulkRows.filter((r) => r._uid !== uid);
                if (expandedRowUid === uid) expandedRowUid = null;
                renderBulkPreview(popup);
                return;
            }

            const mainRow = e.target.closest('tr.bi-main-row');
            if (mainRow) {
                const uid = mainRow.getAttribute('data-row-uid');
                expandedRowUid = (expandedRowUid === uid) ? null : uid;
                renderBulkPreview(popup);
            }
        });

        renderBulkPreview(popup);
        textarea?.focus();
    }

    function setActiveTabUI(popup, mode) {
        popup.querySelectorAll('[data-bulk-filter]').forEach((b) => {
            b.classList.toggle('is-active', b.getAttribute('data-bulk-filter') === mode);
        });
    }

    function parseAndRenderBulk(popup, autoDetectHeader = false) {
        const textarea = popup.querySelector('[data-bulk-input]');
        const skipHeaderChk = popup.querySelector('[data-bulk-skip-header]');
        const raw = textarea?.value || '';

        if (!raw.trim()) {
            parsedBulkRows = [];
            expandedRowUid = null;
            renderBulkPreview(popup);
            return;
        }

        let matrix = parseSpreadsheetMatrix(raw);

        if (autoDetectHeader && skipHeaderChk && !skipHeaderChk.checked && matrix.length > 1 && looksLikeHeaderRow(matrix[0])) {
            skipHeaderChk.checked = true;
        }

        const skipHeader = Boolean(skipHeaderChk?.checked);
        if (skipHeader && matrix.length > 0) {
            matrix = matrix.slice(1);
        }

        parsedBulkRows = matrix.map((cols, idx) => {
            const getNull = (i) => (cols[i] !== undefined ? normalizeNullable(cols[i]) : null);
            const parseScore = (val) => {
                const nullable = normalizeNullable(val);
                if (!nullable) return 0;
                const cleaned = nullable.replace(/[^0-9\-]/g, '');
                if (cleaned === '' || cleaned === '-') return 0;
                const n = parseInt(cleaned, 10);
                return isNaN(n) ? 0 : Math.max(0, Math.min(5, n));
            };

            const rowObj = {
                _uid: `row_${idx}_${Date.now()}`,
                _rowNum: idx + 1,
                _colCount: cols.length,
                question_text: getNull(0) ?? '',
                option_A: getNull(1) ?? '',
                option_B: getNull(2) ?? '',
                option_C: getNull(3) ?? '',
                option_D: getNull(4) ?? '',
                option_E: getNull(5) ?? '',
                weight_A: parseScore(cols[6]),
                weight_B: parseScore(cols[7]),
                weight_C: parseScore(cols[8]),
                weight_D: parseScore(cols[9]),
                weight_E: parseScore(cols[10]),
                discussion_text: getNull(11),
                category: (getNull(12) ?? '').toUpperCase(),
                chapter: getNull(13),
                sub_chapter: getNull(14),
                question_image: getNull(15),
                discussion_image: getNull(16),
                _valid: true,
                _error: ''
            };

            const filledOptions = ['A', 'B', 'C', 'D', 'E'].filter((l) => rowObj[`option_${l}`] !== '').length;

            if (cols.length < 13) {
                rowObj._valid = false;
                rowObj._error = `Kurang kolom (${cols.length}/17)`;
            } else if (!rowObj.question_text) {
                rowObj._valid = false;
                rowObj._error = 'Pertanyaan kosong';
            } else if (filledOptions < 2) {
                rowObj._valid = false;
                rowObj._error = 'Opsi jawaban kurang';
            } else if (!rowObj.category) {
                rowObj._valid = false;
                rowObj._error = 'Kategori (Kol 13) kosong';
            }

            return rowObj;
        });

        Swal.resetValidationMessage();
        renderBulkPreview(popup);

        if (parsedBulkRows.length > 0) {
            const previewSec = popup.querySelector('[data-bulk-preview-section]');
            previewSec?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function renderBulkPreview(popup) {
        if (!popup) return;

        const previewSec = popup.querySelector('[data-bulk-preview-section]');
        const emptyBox = popup.querySelector('[data-bulk-empty]');
        const tableShell = popup.querySelector('[data-bulk-table-shell]');
        const tbody = popup.querySelector('[data-bulk-tbody]');
        const detectPill = popup.querySelector('[data-bulk-detect-pill]');
        const confirmBtn = popup.querySelector('.fa-swal-bulk-btn');
        const confirmLbl = confirmBtn?.querySelector('.bulk-submit-label');

        const total = parsedBulkRows.length;
        const validRows = parsedBulkRows.filter((r) => r._valid);
        const validCount = validRows.length;
        const errCount = total - validCount;

        const setTxt = (sel, val) => {
            const el = popup.querySelector(sel);
            if (el) el.textContent = String(val);
        };

        setTxt('[data-kpi-total]', total);
        setTxt('[data-kpi-valid]', validCount);
        setTxt('[data-kpi-err]', errCount);
        setTxt('[data-cnt-all]', total);
        setTxt('[data-cnt-valid]', validCount);
        setTxt('[data-cnt-err]', errCount);

        if (detectPill) {
            detectPill.classList.remove('has-ok', 'has-warn');
            if (total === 0) {
                detectPill.textContent = 'Menunggu data…';
            } else if (errCount === 0) {
                detectPill.textContent = `✓ ${validCount} baris siap disimpan`;
                detectPill.classList.add('has-ok');
            } else {
                detectPill.textContent = `${validCount} siap • ${errCount} bermasalah`;
                detectPill.classList.add('has-warn');
            }
        }

        if (confirmBtn && confirmLbl) {
            if (validCount > 0) {
                confirmLbl.textContent = `Simpan ${validCount} Soal ke Database`;
                confirmBtn.classList.remove('is-empty');
            } else {
                confirmLbl.textContent = 'Simpan Soal ke Database';
                confirmBtn.classList.add('is-empty');
            }
        }

        const catsWrap = popup.querySelector('[data-kpi-cats]');
        if (catsWrap) {
            const counts = {};
            validRows.forEach((r) => {
                const c = r.category || 'LAINNYA';
                counts[c] = (counts[c] || 0) + 1;
            });
            const entries = Object.entries(counts);
            catsWrap.innerHTML = entries.length > 0
                ? entries.map(([cat, cnt]) =>
                    `<span class="badge-cat cat-${escBulk(cat.toLowerCase())}">${escBulk(cat)}: ${cnt}</span>`
                ).join('')
                : '<span class="bi-muted-dash">—</span>';
        }

        previewSec?.classList.toggle('has-data', validCount > 0);

        if (total === 0) {
            if (emptyBox) emptyBox.hidden = false;
            if (tableShell) tableShell.hidden = true;
            if (tbody) tbody.innerHTML = '';
            return;
        }

        if (emptyBox) emptyBox.hidden = true;
        if (tableShell) tableShell.hidden = false;
        if (!tbody) return;

        const filtered = parsedBulkRows.filter((r) => {
            if (bulkFilterMode === 'valid') return r._valid;
            if (bulkFilterMode === 'error') return !r._valid;
            return true;
        });

        if (filtered.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align:center; padding:18px; color:#64748b;">
                        Tidak ada baris pada filter <strong>${escBulk(bulkFilterMode)}</strong>.
                    </td>
                </tr>
            `;
            return;
        }

        const labels = ['A', 'B', 'C', 'D', 'E'];

        tbody.innerHTML = filtered.map((r) => {
            const maxW = Math.max(...labels.map((l) => r[`weight_${l}`]));
            const isExpanded = expandedRowUid === r._uid;

            const qSnippetHtml = formatMathHtml(limitText(r.question_text || '(Pertanyaan kosong)', 92));
            const discSnippetHtml = r.discussion_text
                ? formatMathHtml(limitText(r.discussion_text, 66))
                : '<span class="bi-muted-dash">NULL</span>';

            const optsMini = labels.map((l) => {
                const w = r[`weight_${l}`];
                const isKey = w === maxW && w > 0;
                const optHtml = formatMathHtml(limitText(r[`option_${l}`] || '—', 16));
                return `<span class="bi-opt-chip ${isKey ? 'is-key' : ''}" title="${escBulk(r[`option_${l}`])}">
                    <b>${l}.</b> ${optHtml}
                </span>`;
            }).join('');

            const scoresHtml = labels.map((l) => {
                const w = r[`weight_${l}`];
                const cls = (w === maxW && w > 0) ? 'sc-max' : (w > 0 ? 'sc-mid' : '');
                return `<span class="bi-sc ${cls}">${l}:${w}</span>`;
            }).join('');

            const mediaChips = [];
            if (r.question_image) {
                mediaChips.push('<span class="bi-media-chip" title="Kol 16: question_image">🖼️ Soal</span>');
            }
            if (r.discussion_image) {
                mediaChips.push('<span class="bi-media-chip is-disc" title="Kol 17: discussion_image">🖼️ Bahasan</span>');
            }
            const mediaBadgesHtml = mediaChips.length > 0
                ? `<div class="bi-media-badges">${mediaChips.join('')}</div>`
                : '';

            let html = `
                <tr class="bi-main-row ${r._valid ? '' : 'is-row-err'} ${isExpanded ? 'is-expanded' : ''}" data-row-uid="${escBulk(r._uid)}">
                    <td><strong>${r._rowNum}</strong></td>
                    <td>
                        <div class="bi-q-text ${qSnippetHtml.includes('mf-frac') ? 'mf-has-math' : ''}">${qSnippetHtml}</div>
                        <div class="bi-opt-chips">${optsMini}</div>
                    </td>
                    <td><div class="bi-score-pills">${scoresHtml}</div></td>
                    <td>
                        <div class="bi-disc-snippet ${discSnippetHtml.includes('mf-frac') ? 'mf-has-math' : ''}">${discSnippetHtml}</div>
                        ${mediaBadgesHtml}
                    </td>
                    <td>
                        <span class="badge-cat cat-${escBulk((r.category || 'tiu').toLowerCase())}">${escBulk(r.category || '?')}</span>
                        <span class="bi-meta-path">${escBulk(r.chapter || 'Umum')} › <strong>${escBulk(r.sub_chapter || 'Sub-Bab Umum')}</strong></span>
                    </td>
                    <td>
                        ${r._valid
                            ? '<span class="bi-st-badge ok">✓ Siap</span>'
                            : `<span class="bi-st-badge err">⚠ ${escBulk(r._error)}</span>`}
                    </td>
                    <td>
                        <button type="button" class="bi-del-btn" data-bulk-del="${escBulk(r._uid)}" title="Hapus baris ini">✕</button>
                    </td>
                </tr>
            `;

            if (isExpanded) {
                const fullQHtml = formatMathHtml(r.question_text || '(Pertanyaan kosong)');
                const fullDiscHtml = r.discussion_text
                    ? formatMathHtml(r.discussion_text)
                    : '<span class="bi-muted-dash">NULL (Tidak ada pembahasan)</span>';

                const fullOpts = labels.map((l) => {
                    const w = r[`weight_${l}`];
                    const isKey = w === maxW && w > 0;
                    const optFullHtml = formatMathHtml(r[`option_${l}`] || '(Kosong)');
                    return `
                        <div class="bi-detail-opt ${isKey ? 'is-key' : ''}">
                            <span class="${optFullHtml.includes('mf-frac') ? 'mf-has-math' : ''}"><strong>${l}.</strong> ${optFullHtml}</span>
                            <span>${w} pt</span>
                        </div>
                    `;
                }).join('');

                const qImgBlock = r.question_image
                    ? `
                        <div class="bi-detail-img-wrap">
                            <img src="" data-raw-src="${escBulk(r.question_image)}" alt="Gambar Soal" class="bi-detail-thumb js-gdrive-img" referrerpolicy="no-referrer">
                            <div>
                                <div style="font-size:11px; font-weight:700; color:#0369a1;">🖼️ Gambar Soal (Kol 16)</div>
                                <a href="${escBulk(r.question_image)}" target="_blank" rel="noopener noreferrer" class="link-mini">🔗 Buka Link Gambar</a>
                            </div>
                        </div>
                    `
                    : '';

                const dImgBlock = r.discussion_image
                    ? `
                        <div class="bi-detail-img-wrap">
                            <img src="" data-raw-src="${escBulk(r.discussion_image)}" alt="Gambar Pembahasan" class="bi-detail-thumb js-gdrive-img" referrerpolicy="no-referrer">
                            <div>
                                <div style="font-size:11px; font-weight:700; color:#92400e;">🖼️ Gambar Pembahasan (Kol 17)</div>
                                <a href="${escBulk(r.discussion_image)}" target="_blank" rel="noopener noreferrer" class="link-mini">🔗 Buka Link Gambar</a>
                            </div>
                        </div>
                    `
                    : '';

                html += `
                    <tr class="bi-detail-row">
                        <td colspan="7">
                            <div class="bi-detail-grid">
                                <div>
                                    <div class="bi-detail-q ${fullQHtml.includes('mf-frac') ? 'mf-has-math' : ''}">${fullQHtml}</div>
                                    ${qImgBlock}
                                    <div class="bi-detail-opts mt-8">${fullOpts}</div>
                                </div>
                                <div class="bi-detail-disc">
                                    <div class="bi-detail-disc-lbl">💡 Pembahasan Lengkap (Kolom 12)</div>
                                    <div class="${fullDiscHtml.includes('mf-frac') ? 'mf-has-math' : ''}">${fullDiscHtml}</div>
                                    ${dImgBlock}
                                </div>
                            </div>
                        </td>
                    </tr>
                `;
            }

            return html;
        }).join('');

        // Hidrasi thumbnail Google Drive pada detail baris yang dibuka
        hydrateQuestionImages(tbody);
    }

    function fallbackCopyText(text, onSuccess) {
        const tmp = document.createElement('textarea');
        tmp.value = text;
        tmp.style.position = 'fixed';
        tmp.style.opacity = '0';
        document.body.appendChild(tmp);
        tmp.select();
        try {
            document.execCommand('copy');
            if (typeof onSuccess === 'function') onSuccess();
        } finally {
            document.body.removeChild(tmp);
        }
    }

    // Ekspos fungsi global agar selalu terpanggil dari Blade
    window.formatMathHtml = window.formatMathHtml || formatMathHtml;
    window.renderMathElements = window.renderMathElements || renderMathElements;
    window.hydrateQuestionImages = hydrateQuestionImages;
    window.setQuestionDensity = setQuestionDensity;
    window.toggleQuestionGroup = toggleQuestionGroup;
    window.toggleAllQuestionGroups = toggleAllQuestionGroups;
    window.confirmBulkDeleteQuestions = confirmBulkDeleteQuestions;
    window.openQuestionModalById = openQuestionModalById;
    window.openQuestionModal = openQuestionModal;
    window.openBulkImportModal = openBulkImportModal;
})();
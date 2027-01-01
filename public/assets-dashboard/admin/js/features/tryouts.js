/* ==========================================================================
   TRYOUT & LATIHAN STUDIO + BULK GENERATOR JAVASCRIPT (AJAX + SELECT2)
   Lokasi: public/assets-dashboard/admin/js/features/tryouts.js
   ========================================================================== */

let TRYOUTS_MAP      = window.__TRYOUTS_COMPOSER_MAP__ || {};
let BANK_POOL        = Array.isArray(window.__BANK_QUESTIONS_POOL__) ? window.__BANK_QUESTIONS_POOL__ : [];
let BANK_BY_ID       = new Map(BANK_POOL.map(q => [Number(q.id), q]));
let TEMPLATE_TOPICS  = Array.isArray(window.__TEMPLATE_TOPICS__) ? window.__TEMPLATE_TOPICS__ : [];
let PROGRAMS_LIST    = Array.isArray(window.__PROGRAMS_LIST__) ? window.__PROGRAMS_LIST__ : [];
let NEXT_PACKAGE_NUM = Number(window.__NEXT_PACKAGE_NUM__ || 1);

const DEFAULT_CATEGORIES = ['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'];
let ACTIVE_GROUP_TAB     = 'ALL'; // ALL | tryout | latihan
let SELECT2_READY        = false;

// State Tryout Composer (Split-Screen)
const composerState = {
    tryoutId: null,
    tryout: null,
    selectedIds: [],
    activeRightCat: 'ALL',
    isSubmitting: false,
};

// State Modal Bulk Create (Buat Banyak Tryout / Latihan Sekaligus)
const bulkState = {
    items: [],
    nextUid: 1,
    activeTab: 'latihan',
    isSubmitting: false,
    select2Initialized: false,
};

/* ==========================================================================
   LOADER OTOMATIS JQUERY + SELECT2 (AMAN TANPA KONFLIK LAYOUT)
   ========================================================================== */
function loadScriptOnce(src) {
    return new Promise((resolve, reject) => {
        const existing = document.querySelector(`script[src="${src}"]`);
        if (existing) {
            if (existing.dataset.loaded === '1') return resolve();
            existing.addEventListener('load', () => resolve(), { once: true });
            existing.addEventListener('error', reject, { once: true });
            return;
        }
        const s = document.createElement('script');
        s.src = src;
        s.onload = () => {
            s.dataset.loaded = '1';
            resolve();
        };
        s.onerror = reject;
        document.head.appendChild(s);
    });
}

async function ensureSelect2Ready() {
    if (SELECT2_READY && window.jQuery?.fn?.select2) return true;
    try {
        if (!window.jQuery) {
            await loadScriptOnce('https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js');
        }
        if (!window.jQuery?.fn?.select2) {
            await loadScriptOnce('https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js');
        }
        SELECT2_READY = Boolean(window.jQuery?.fn?.select2);
    } catch (err) {
        console.warn('Gagal memuat Select2 CDN, fallback ke dropdown native:', err);
        SELECT2_READY = false;
    }
    return SELECT2_READY;
}

function initSelect2Element(el, options = {}) {
    if (!el || !window.jQuery?.fn?.select2) return;
    const $el = window.jQuery(el);
    if ($el.hasClass('select2-hidden-accessible')) {
        $el.select2('destroy');
    }
    $el.select2(Object.assign({
        width: '100%',
        language: {
            noResults: () => 'Data tidak ditemukan',
            searching: () => 'Mencari...',
        },
    }, options));
}

function setSelectValue(el, value, triggerChange = false) {
    if (!el) return;
    if (window.jQuery && window.jQuery(el).hasClass('select2-hidden-accessible')) {
        window.jQuery(el).val(value).trigger(triggerChange ? 'change' : 'change.select2');
    } else {
        el.value = value;
        if (triggerChange) el.dispatchEvent(new Event('change'));
    }
}

/* ==========================================================================
   TOAST NOTIFIKASI AJAX
   ========================================================================== */
function showToast(type, message) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: type === 'error' ? 'error' : (type === 'warning' ? 'warning' : 'success'),
            title: message,
            showConfirmButton: false,
            timer: 3400,
            timerProgressBar: true,
        });
    } else {
        alert(message);
    }
}

/* ==========================================================================
   INISIALISASI HALAMAN UTAMA
   ========================================================================== */
document.addEventListener('DOMContentLoaded', async () => {
    applyMathFormatting(document.getElementById('to-dynamic-list-wrap') || document.body);

    const searchInput = document.getElementById('to-live-search');
    if (searchInput) {
        searchInput.addEventListener('input', applyTryoutFilters);
    }

    await ensureSelect2Ready();
    initMainPageSelect2();
    initComposerSelect2();
    initBulkModalSelect2();

    // Auto-open modal dari query parameter jika ada
    const params = new URLSearchParams(window.location.search);
    if (params.get('bulk') === '1') {
        openBulkCreateModal(params.get('mode') || 'latihan');
    } else if (params.get('create') === '1') {
        openTryoutModal(null, params.get('mode') || 'tryout');
    }
    if (params.get('edit')) {
        openTryoutModalById(Number(params.get('edit')));
    }
    if (params.get('compose')) {
        openTryoutComposer(Number(params.get('compose')), params.get('category') || null);
    }

    if (params.get('focus_tryout')) {
        const card = document.getElementById(`tryout-card-${params.get('focus_tryout')}`);
        if (card) {
            setTimeout(() => card.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120);
        }
    }

    // AJAX Submit untuk Tryout Composer & Bulk Create
    document.getElementById('tc-sync-form')?.addEventListener('submit', handleComposerAjaxSubmit);
    document.getElementById('bk-bulk-form')?.addEventListener('submit', handleBulkAjaxSubmit);

    // ESC & klik backdrop untuk semua modal kustom
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (document.getElementById('tc-preview-modal')?.classList.contains('is-open')) {
            closeQuestionPreviewModal();
        } else if (document.getElementById('tc-composer-modal')?.classList.contains('is-open')) {
            closeTryoutComposer();
        } else if (document.getElementById('tc-bulk-modal')?.classList.contains('is-open')) {
            closeBulkCreateModal();
        }
    });

    ['tc-bulk-modal', 'tc-composer-modal', 'tc-preview-modal'].forEach(modalId => {
        const el = document.getElementById(modalId);
        el?.addEventListener('click', (e) => {
            if (e.target !== el) return;
            if (modalId === 'tc-preview-modal') closeQuestionPreviewModal();
            else if (modalId === 'tc-composer-modal') closeTryoutComposer();
            else closeBulkCreateModal();
        });
    });
});

function initMainPageSelect2() {
    document.querySelectorAll('.js-select2-main').forEach(el => {
        initSelect2Element(el, {
            placeholder: el.dataset.placeholder || 'Pilih...',
            minimumResultsForSearch: el.id === 'to-filter-subchapter' ? 0 : 6,
        });

        if (window.jQuery) {
            window.jQuery(el).off('change.toMain').on('change.toMain', () => {
                applyTryoutFilters();
            });
        } else {
            el.addEventListener('change', applyTryoutFilters);
        }
    });
}

function initComposerSelect2() {
    const $parent = window.jQuery ? window.jQuery('#tc-composer-modal') : null;
    document.querySelectorAll('.js-select2-composer').forEach(el => {
        initSelect2Element(el, {
            dropdownParent: $parent || undefined,
            minimumResultsForSearch: (el.id === 'tc-bank-chapter' || el.id === 'tc-bank-subchapter') ? 0 : 6,
        });

        if (window.jQuery) {
            window.jQuery(el).off('change.toComp').on('change.toComp', () => {
                if (el.id === 'tc-bank-cat') {
                    onComposerCatFilterChange();
                } else if (el.id === 'tc-bank-chapter') {
                    rebuildComposerSubChapterOptions();
                    renderComposerBankList();
                } else {
                    renderComposerBankList();
                }
            });
        } else {
            el.addEventListener('change', () => {
                if (el.id === 'tc-bank-cat') onComposerCatFilterChange();
                else if (el.id === 'tc-bank-chapter') {
                    rebuildComposerSubChapterOptions();
                    renderComposerBankList();
                } else renderComposerBankList();
            });
        }
    });
}

/* ==========================================================================
   HELPER: MATH FORMATTER & STRING
   ========================================================================== */
function applyMathFormatting(rootEl) {
    if (!rootEl) return;

    const targets = rootEl.matches?.('.js-math-render')
        ? [rootEl]
        : Array.from(rootEl.querySelectorAll('.js-math-render'));

    if (targets.length === 0) return;

    if (window.MathFormatter) {
        if (typeof window.MathFormatter.renderAll === 'function') {
            window.MathFormatter.renderAll(rootEl);
            return;
        }
        if (typeof window.MathFormatter.renderElement === 'function') {
            targets.forEach(el => {
                if (el.dataset.mathDone === '1') return;
                window.MathFormatter.renderElement(el);
                el.dataset.mathDone = '1';
            });
            return;
        }
        if (typeof window.MathFormatter.formatElement === 'function') {
            targets.forEach(el => {
                if (el.dataset.mathDone === '1') return;
                window.MathFormatter.formatElement(el);
                el.dataset.mathDone = '1';
            });
            return;
        }
        if (typeof window.MathFormatter.format === 'function') {
            targets.forEach(el => {
                if (el.dataset.mathDone === '1') return;
                const raw = el.dataset.rawMath ?? el.textContent ?? '';
                el.dataset.rawMath = raw;
                el.innerHTML = window.MathFormatter.format(raw);
                el.dataset.mathDone = '1';
            });
            return;
        }
    }

    const globalRenderers = ['formatMathElements', 'renderMathElements', 'initMathFormatter', 'applyMathFormatter'];
    for (const fnName of globalRenderers) {
        if (typeof window[fnName] === 'function') {
            window[fnName](rootEl);
            return;
        }
    }

    if (typeof window.formatMathText === 'function') {
        targets.forEach(el => {
            if (el.dataset.mathDone === '1') return;
            const raw = el.dataset.rawMath ?? el.textContent ?? '';
            el.dataset.rawMath = raw;
            el.innerHTML = window.formatMathText(raw);
            el.dataset.mathDone = '1';
        });
    }
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function truncateText(str, maxLen = 135) {
    const clean = String(str ?? '').trim();
    return clean.length > maxLen ? `${clean.slice(0, maxLen)}…` : clean;
}

function getProgramShortLabelById(programId) {
    const found = PROGRAMS_LIST.find(p => String(p.id) === String(programId));
    const raw = (found?.name || '').trim();
    if (/cpns|skd/i.test(raw)) return 'SKD CPNS';
    if (/stis/i.test(raw)) return 'STIS';
    return raw || 'SKD CPNS';
}

function slugInitials(text, maxLen = 5) {
    const words = String(text || '')
        .replace(/[^a-zA-Z0-9\s]/g, ' ')
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (words.length === 0) return 'UMUM';
    if (words.length === 1) return words[0].slice(0, maxLen).toUpperCase();
    return words.map(w => w[0]).join('').slice(0, maxLen).toUpperCase();
}

function getTryoutPresetConfig(presetKey, pkgNum = 1, progLbl = 'SKD CPNS') {
    const padNum = String(pkgNum).padStart(2, '0');
    const map = {
        skd_cpns_full: {
            codePrefix: 'TO-SKD',
            code: `TO-SKD-${padNum}`,
            titlePattern: `Tryout ${progLbl} Paket {n}`,
            title: `Tryout ${progLbl} Paket ${pkgNum}`,
            type: 'full_skd',
            duration: 100,
            rulePreset: 'skd_full',
            instruction: 'Simulasi CAT SKD standar BKN (110 soal, 100 menit). Penuhi ambang batas TWK 65, TIU 80, dan TKP 166.',
            rules: [
                { sort_order: 1, category: 'TWK', display_quota: 30, passing_grade: 65, is_randomized: 1 },
                { sort_order: 2, category: 'TIU', display_quota: 35, passing_grade: 80, is_randomized: 1 },
                { sort_order: 3, category: 'TKP', display_quota: 45, passing_grade: 166, is_randomized: 1 },
            ],
        },
        skd_cpns_mini: {
            codePrefix: 'TO-MINI',
            code: `TO-MINI-${padNum}`,
            titlePattern: `Tryout ${progLbl} Mini Paket {n}`,
            title: `Tryout ${progLbl} Mini Paket ${pkgNum}`,
            type: 'full_skd',
            duration: 45,
            rulePreset: 'skd_mini',
            instruction: 'Tryout pemanasan SKD Mini (30 soal, 45 menit) untuk mengukur kecepatan & akurasi awal.',
            rules: [
                { sort_order: 1, category: 'TWK', display_quota: 10, passing_grade: 30, is_randomized: 1 },
                { sort_order: 2, category: 'TIU', display_quota: 10, passing_grade: 35, is_randomized: 1 },
                { sort_order: 3, category: 'TKP', display_quota: 10, passing_grade: 38, is_randomized: 1 },
            ],
        },
        mtk_stis: {
            codePrefix: 'TO-STIS',
            code: `TO-STIS-${padNum}`,
            titlePattern: 'Tryout MTK STIS Paket {n}',
            title: `Tryout MTK STIS Paket ${pkgNum}`,
            type: 'full_skd',
            duration: 90,
            rulePreset: 'mtk_stis',
            instruction: 'Simulasi Matematika Polstat STIS (40 soal, 90 menit). Perhatikan ketelitian perhitungan.',
            rules: [
                { sort_order: 1, category: 'MTK', display_quota: 40, passing_grade: 65, is_randomized: 1 },
            ],
        },
        psikotes_full: {
            codePrefix: 'TO-PSI',
            code: `TO-PSI-${padNum}`,
            titlePattern: 'Tryout Psikotes Paket {n}',
            title: `Tryout Psikotes Paket ${pkgNum}`,
            type: 'psikologi_koran',
            duration: 60,
            rulePreset: 'psikotes',
            instruction: 'Simulasi Psikotes (60 soal, 60 menit). Kerjakan dengan fokus dan stabil.',
            rules: [
                { sort_order: 1, category: 'PSIKOTES', display_quota: 60, passing_grade: 60, is_randomized: 1 },
            ],
        },
    };
    return map[presetKey] || map.skd_cpns_full;
}

/* ==========================================================================
   SINKRONISASI DOM DARI RESPONSE AJAX (TANPA RELOAD HALAMAN)
   ========================================================================== */
function applyStudioAjaxPayload(studio, scrollToFocused = true) {
    if (!studio) return;

    if (studio.composer_tryouts) TRYOUTS_MAP = studio.composer_tryouts;
    if (Array.isArray(studio.composer_bank)) {
        BANK_POOL  = studio.composer_bank;
        BANK_BY_ID = new Map(BANK_POOL.map(q => [Number(q.id), q]));
    }
    if (Array.isArray(studio.template_topics)) {
        TEMPLATE_TOPICS = studio.template_topics;
        populateBulkTopicsMultiSelect();
    }
    if (studio.next_package_num) {
        NEXT_PACKAGE_NUM = Number(studio.next_package_num);
        const bkStart = document.getElementById('bk-to-start-num');
        if (bkStart) bkStart.value = NEXT_PACKAGE_NUM;
    }

    if (studio.stats) {
        const s = studio.stats;
        const statBindings = {
            'stat-total-tryouts':      s.total_tryouts,
            'stat-tryout-count':       s.tryout_only_count,
            'stat-latihan-count':      s.latihan_only_count,
            'stat-active-tryouts':     s.active_tryouts,
            'stat-ready-tryouts':      s.ready_tryouts,
            'stat-incomplete-tryouts': s.incomplete_tryouts,
            'stat-bank-questions':     s.total_bank_questions,
            'stat-unused-questions':   s.unused_bank_questions,
            'hdr-bank-count':          s.total_bank_questions,
            'tab-cnt-all':             s.total_tryouts,
            'tab-cnt-tryout':          s.tryout_only_count,
            'tab-cnt-latihan':         s.latihan_only_count,
        };
        Object.entries(statBindings).forEach(([elId, val]) => {
            const el = document.getElementById(elId);
            if (!el || val === undefined) return;
            if (String(el.textContent) !== String(val)) {
                el.textContent = val;
                el.classList.remove('stat-updated');
                void el.offsetWidth;
                el.classList.add('stat-updated');
            }
        });
    }

    if (studio.sub_chapters_by_cat) {
        const subSel = document.getElementById('to-filter-subchapter');
        if (subSel) {
            const prevVal = subSel.value || 'ALL';
            let optHtml = '<option value="ALL">Semua Sub-Bab</option>';
            Object.entries(studio.sub_chapters_by_cat).forEach(([catName, subs]) => {
                optHtml += `<optgroup label="Kategori ${escapeHtml(catName)}">`;
                (subs || []).forEach(sub => {
                    optHtml += `<option value="${escapeHtml(sub)}">${escapeHtml(sub)}</option>`;
                });
                optHtml += '</optgroup>';
            });
            subSel.innerHTML = optHtml;
            setSelectValue(subSel, prevVal, false);
        }
    }

    const wrap = document.getElementById('to-dynamic-list-wrap');
    if (wrap && typeof studio.html_cards === 'string') {
        wrap.innerHTML = studio.html_cards;
        applyMathFormatting(wrap);
    }

    applyTryoutFilters();

    if (scrollToFocused && studio.focus_tryout_id) {
        const card = document.getElementById(`tryout-card-${studio.focus_tryout_id}`);
        if (card && card.style.display !== 'none') {
            setTimeout(() => card.scrollIntoView({ behavior: 'smooth', block: 'nearest' }), 100);
        }
    }
}

async function refreshTryoutStudioAjax(focusTryoutId = null, focusCategory = '') {
    const wrap = document.getElementById('to-dynamic-list-wrap');
    wrap?.classList.add('is-loading');

    try {
        const url = new URL(window.__TRYOUTS_PARTIAL_URL__, window.location.origin);
        if (focusTryoutId) url.searchParams.set('focus_tryout', focusTryoutId);
        if (focusCategory) url.searchParams.set('focus_category', focusCategory);

        const res = await fetch(url.toString(), {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const json = await res.json();
        if (!res.ok || !json.success) {
            throw new Error(json.message || 'Gagal menyegarkan data.');
        }

        applyStudioAjaxPayload(json.studio, Boolean(focusTryoutId));
        if (!focusTryoutId) {
            showToast('success', 'Data Tryout & Latihan diperbarui.');
        }
    } catch (err) {
        showToast('error', err.message || 'Gagal menyegarkan data.');
    } finally {
        wrap?.classList.remove('is-loading');
    }
}

/* ==========================================================================
   BAGIAN A: TAB PENGELOMPOKAN, ACCORDION & FILTER SUB-BAB HALAMAN UTAMA
   ========================================================================== */
function setPackageGroupTab(groupKey, btnEl) {
    ACTIVE_GROUP_TAB = groupKey || 'ALL';
    document.querySelectorAll('.to-seg-btn').forEach(b => b.classList.remove('is-active'));
    if (btnEl) btnEl.classList.add('is-active');
    applyTryoutFilters();
}

function toggleTryoutCard(tryoutId) {
    const card = document.getElementById(`tryout-card-${tryoutId}`);
    if (!card) return;
    card.classList.toggle('is-open');
    if (card.classList.contains('is-open')) {
        applyMathFormatting(card);
    }
}

function toggleAllTryoutCards(open) {
    document.querySelectorAll('.to-group-card').forEach(card => {
        if (card.style.display === 'none') return;
        card.classList.toggle('is-open', open);
        if (open) applyMathFormatting(card);
    });
}

function switchTryoutCategoryTab(tryoutId, category, btnEl) {
    const card = document.getElementById(`tryout-card-${tryoutId}`);
    if (!card) return;

    card.querySelectorAll('.to-cat-tab').forEach(b => b.classList.remove('is-active'));
    if (btnEl) btnEl.classList.add('is-active');

    card.querySelectorAll(`.to-cat-panel[data-to-panel="${tryoutId}"]`).forEach(panel => {
        const match = panel.dataset.catPanel === category;
        panel.classList.toggle('is-active', match);
        if (match) applyMathFormatting(panel);
    });
}

function applyTryoutFilters() {
    const q        = (document.getElementById('to-live-search')?.value || '').trim().toLowerCase();
    const progId   = document.getElementById('to-filter-program')?.value || 'ALL';
    const catVal   = (document.getElementById('to-filter-category')?.value || 'ALL').toUpperCase();
    const subVal   = (document.getElementById('to-filter-subchapter')?.value || 'ALL').trim().toLowerCase();
    const readyVal = document.getElementById('to-filter-readiness')?.value || 'ALL';

    const cards = Array.from(document.querySelectorAll('.to-group-card'));
    const countPerGroup = { tryout: 0, latihan: 0 };
    let visibleCount = 0;

    cards.forEach(card => {
        const pkgGroup  = card.dataset.packageGroup || 'tryout';
        const cardCats  = (card.dataset.categories || '').split('||').filter(Boolean);
        const cardSubs  = (card.dataset.subchapters || '').split('||').filter(Boolean);

        const matchGroup = ACTIVE_GROUP_TAB === 'ALL' || pkgGroup === ACTIVE_GROUP_TAB;
        const matchProg  = progId === 'ALL' || String(card.dataset.programId) === String(progId);
        const matchCat   = catVal === 'ALL' || cardCats.includes(catVal);
        const matchSub   = subVal === 'all' || cardSubs.some(s => s === subVal || s.includes(subVal));
        const matchReady = readyVal === 'ALL' || card.dataset.readiness === readyVal;

        let matchText = true;
        if (q !== '') {
            const hay  = card.dataset.search || '';
            const body = card.textContent.toLowerCase();
            matchText  = hay.includes(q) || body.includes(q);
        }

        const show = matchGroup && matchProg && matchCat && matchSub && matchReady && matchText;
        card.style.display = show ? '' : 'none';

        card.querySelectorAll('.to-q-card').forEach(qc => {
            const qSub = (qc.dataset.qSubchapter || '').toLowerCase();
            qc.classList.toggle('is-sub-match', subVal !== 'all' && qSub === subVal);
        });

        if (show) {
            visibleCount++;
            if (countPerGroup[pkgGroup] !== undefined) countPerGroup[pkgGroup]++;
        }
    });

    document.querySelectorAll('.to-section-block').forEach(sec => {
        const grp = sec.dataset.sectionGroup;
        const cntEl = sec.querySelector(`[data-section-count="${grp}"]`);
        if (cntEl) cntEl.textContent = `${countPerGroup[grp] ?? 0} paket`;

        const activeFilterOn = q !== '' || progId !== 'ALL' || catVal !== 'ALL' || subVal !== 'all' || readyVal !== 'ALL';
        if (ACTIVE_GROUP_TAB !== 'ALL' && grp !== ACTIVE_GROUP_TAB) {
            sec.style.display = 'none';
        } else if (activeFilterOn && (countPerGroup[grp] ?? 0) === 0) {
            sec.style.display = 'none';
        } else {
            sec.style.display = '';
        }
    });

    const counter = document.getElementById('to-search-count');
    if (counter) {
        const isFiltered = ACTIVE_GROUP_TAB !== 'ALL' || q !== '' || progId !== 'ALL' || catVal !== 'ALL' || subVal !== 'all' || readyVal !== 'ALL';
        counter.textContent = isFiltered ? `${visibleCount} dari ${cards.length} paket` : '';
    }

    const emptyBox = document.getElementById('to-filter-empty');
    if (emptyBox) {
        emptyBox.style.display = (cards.length > 0 && visibleCount === 0) ? 'block' : 'none';
    }
}

function resetTryoutFilters() {
    ACTIVE_GROUP_TAB = 'ALL';
    document.querySelectorAll('.to-seg-btn').forEach(b => {
        b.classList.toggle('is-active', b.dataset.groupFilter === 'ALL');
    });

    const searchEl = document.getElementById('to-live-search');
    if (searchEl) searchEl.value = '';

    setSelectValue(document.getElementById('to-filter-program'), 'ALL');
    setSelectValue(document.getElementById('to-filter-category'), 'ALL');
    setSelectValue(document.getElementById('to-filter-subchapter'), 'ALL');
    setSelectValue(document.getElementById('to-filter-readiness'), 'ALL');

    applyTryoutFilters();
}

/* ==========================================================================
   BAGIAN B: LEPAS 1 SOAL VIA AJAX (TANPA RELOAD)
   ========================================================================== */
function confirmDetachQuestion(tryoutId, questionId, category, tryoutCode) {
    const executeDetachAjax = async () => {
        const url = window.__DETACH_URL_TEMPLATE__
            .replace('__TID__', encodeURIComponent(tryoutId))
            .replace('__QID__', encodeURIComponent(questionId));

        const formData = new FormData();
        formData.append('_token', window.__CSRF_TOKEN__);
        formData.append('focus_category', category || '');

        const wrap = document.getElementById('to-dynamic-list-wrap');
        wrap?.classList.add('is-loading');

        try {
            const res = await fetch(url, {
                method: 'POST',
                body: formData,
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'Gagal melepas soal.');
            }

            applyStudioAjaxPayload(json.studio, false);
            showToast('success', json.message);
        } catch (err) {
            showToast('error', err.message || 'Terjadi kesalahan saat melepas soal.');
        } finally {
            wrap?.classList.remove('is-loading');
        }
    };

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'warning',
            title: `Lepas Soal #${questionId}?`,
            html: `Soal ini akan dilepas dari kategori <strong>${escapeHtml(category)}</strong> pada <strong>${escapeHtml(tryoutCode)}</strong>.<br><small>Soal tidak dihapus dan tetap aman di Bank Soal.</small>`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Lepas Soal',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        }).then(res => {
            if (res.isConfirmed) executeDetachAjax();
        });
    } else if (confirm(`Lepas soal #${questionId} dari ${tryoutCode} (${category})?`)) {
        executeDetachAjax();
    }
}

/* ==========================================================================
   BAGIAN C: MODAL TAMBAH/EDIT SATUAN + TEMPLATE GENERATOR + SIMPAN AJAX
   ========================================================================== */
function openTryoutModalById(tryoutId) {
    const data = TRYOUTS_MAP[tryoutId] || null;
    openTryoutModal(data, data?.package_group || 'tryout');
}

function getSelectedProgramShortName() {
    const progSel = document.getElementById('to_prog');
    if (!progSel || progSel.selectedIndex < 0) return 'SKD CPNS';
    const raw = (progSel.options[progSel.selectedIndex]?.text || '').trim();
    if (/cpns|skd/i.test(raw)) return 'SKD CPNS';
    if (/stis/i.test(raw)) return 'STIS';
    return raw || 'SKD CPNS';
}

function switchModalTemplateMode(mode) {
    const cleanMode = mode === 'latihan' ? 'latihan' : 'tryout';
    document.querySelectorAll('.tpl-mode-btn').forEach(btn => {
        btn.classList.toggle('is-active', btn.dataset.tplMode === cleanMode);
    });
    document.getElementById('tpl-pane-tryout')?.classList.toggle('is-active', cleanMode === 'tryout');
    document.getElementById('tpl-pane-latihan')?.classList.toggle('is-active', cleanMode === 'latihan');
    updateTemplatePreviewHints();
}

function populateLatihanTopicsDropdown(selectedTopic = '') {
    const sel = document.getElementById('to_tpl_latihan_topic');
    if (!sel) return;

    const grouped = {};
    TEMPLATE_TOPICS.forEach(item => {
        const cat = item.category || 'TIU';
        if (!grouped[cat]) grouped[cat] = [];
        grouped[cat].push(item);
    });

    let html = '<option value=""></option>';
    Object.entries(grouped).forEach(([cat, items]) => {
        html += `<optgroup label="Kategori ${escapeHtml(cat)}">`;
        items.forEach(it => {
            const val   = `${it.category}||${it.sub_chapter}`;
            const avail = Number(it.available_count || 0);
            const label = `${it.sub_chapter} (${it.chapter} • ${avail} soal)`;
            html += `<option value="${escapeHtml(val)}">${escapeHtml(label)}</option>`;
        });
        html += '</optgroup>';
    });

    sel.innerHTML = html;
    if (selectedTopic) {
        const matchOpt = Array.from(sel.options).find(o => o.value.toLowerCase().endsWith(`||${selectedTopic.toLowerCase()}`));
        if (matchOpt) sel.value = matchOpt.value;
    }
}

function updateTemplatePreviewHints() {
    const preset  = document.getElementById('to_tpl_tryout_preset')?.value || 'skd_cpns_full';
    const pkgNum  = Math.max(1, parseInt(document.getElementById('to_tpl_pkg_num')?.value || '1', 10));
    const progLbl = getSelectedProgramShortName();
    const cfg     = getTryoutPresetConfig(preset, pkgNum, progLbl);

    const toHint = document.getElementById('tpl-tryout-preview');
    if (toHint) {
        toHint.innerHTML = `Preview Nama: <strong>${escapeHtml(cfg.title)}</strong>`;
    }

    const rawTopic = document.getElementById('to_tpl_latihan_topic')?.value || '';
    let subName = 'Hitung Cepat & Kesetaraan Bilangan';
    if (rawTopic) {
        subName = rawTopic.includes('||') ? rawTopic.split('||')[1] : rawTopic;
    }
    const latHint = document.getElementById('tpl-latihan-preview');
    if (latHint) {
        latHint.innerHTML = `Preview Nama: <strong>Latihan Soal ${escapeHtml(progLbl)} - [${escapeHtml(subName)}]</strong>`;
    }
}

function applyTryoutTemplateNow() {
    const preset  = document.getElementById('to_tpl_tryout_preset')?.value || 'skd_cpns_full';
    const pkgNum  = Math.max(1, parseInt(document.getElementById('to_tpl_pkg_num')?.value || '1', 10));
    const progLbl = getSelectedProgramShortName();
    const cfg     = getTryoutPresetConfig(preset, pkgNum, progLbl);

    document.getElementById('to_code').value  = cfg.code;
    document.getElementById('to_title').value = cfg.title;
    document.getElementById('to_dur').value   = cfg.duration;
    document.getElementById('to_inst').value  = cfg.instruction;
    setSelectValue(document.getElementById('to_type'), cfg.type);

    applyRulePreset(cfg.rulePreset);
    updateTemplatePreviewHints();
}

function applyLatihanTemplateNow() {
    const rawTopic = (document.getElementById('to_tpl_latihan_topic')?.value || '').trim();
    const sizeVal  = (document.getElementById('to_tpl_latihan_size')?.value || '15|20').split('|');
    const quota    = Math.max(1, parseInt(sizeVal[0] || '15', 10));
    const duration = Math.max(1, parseInt(sizeVal[1] || '20', 10));
    const progLbl  = getSelectedProgramShortName();

    let cat     = 'TIU';
    let subName = '';

    if (rawTopic.includes('||')) {
        const parts = rawTopic.split('||');
        cat     = (parts[0] || 'TIU').toUpperCase();
        subName = (parts[1] || '').trim();
    } else if (rawTopic !== '') {
        subName = rawTopic;
    }

    if (!subName) {
        if (typeof Swal !== 'undefined') {
            Swal.showValidationMessage('Pilih atau ketik nama Sub-Bab terlebih dahulu untuk menerapkan template latihan.');
        }
        return;
    }
    if (typeof Swal !== 'undefined') Swal.resetValidationMessage();

    const codeSuffix = slugInitials(subName, 5);
    document.getElementById('to_code').value  = `LAT-${cat}-${codeSuffix}`;
    document.getElementById('to_title').value = `Latihan Soal ${progLbl} - [${subName}]`;
    document.getElementById('to_dur').value   = duration;
    document.getElementById('to_inst').value  = `Latihan terfokus sub-bab ${subName} (${quota} soal, ${duration} menit). Kerjakan dengan teliti dan pelajari pembahasan setelah selesai.`;
    setSelectValue(document.getElementById('to_type'), 'per_materi');

    const tbody = document.getElementById('category-rules-tbody');
    if (tbody) {
        if (window.jQuery?.fn?.select2) {
            tbody.querySelectorAll('select').forEach(sel => {
                const $s = window.jQuery(sel);
                if ($s.hasClass('select2-hidden-accessible')) $s.select2('destroy');
            });
        }
        tbody.innerHTML = '';
        addCategoryRuleRow({
            sort_order: 1,
            category: DEFAULT_CATEGORIES.includes(cat) ? cat : 'TIU',
            available_pool_count: 0,
            display_quota: quota,
            passing_grade: 0,
            is_randomized: 1,
        });
    }
    updateTemplatePreviewHints();
}

function addCategoryRuleRow(rule = null) {
    const tbody = document.getElementById('category-rules-tbody');
    if (!tbody) return;
    const idx   = tbody.querySelectorAll('tr').length;
    const sort  = rule ? rule.sort_order : (idx + 1);
    const cat   = rule ? rule.category : (DEFAULT_CATEGORIES[idx] || 'TIU');
    const pool  = rule ? (rule.available_pool_count ?? 0) : 0;
    const quota = rule ? rule.display_quota : 10;
    const pg    = rule ? rule.passing_grade : 30;
    const rand  = rule ? (Number(rule.is_randomized) === 1) : true;

    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input type="number" name="rule_sort[]" class="adm-input" value="${sort}" min="1" required></td>
        <td>
            <select name="rule_category[]" class="adm-input js-select2-rule">
                ${DEFAULT_CATEGORIES.map(c => `<option value="${c}" ${c === cat ? 'selected' : ''}>${c}</option>`).join('')}
            </select>
        </td>
        <td><input type="number" name="rule_pool[]" class="adm-input rule-pool-input" value="${pool}" min="0" readonly></td>
        <td><input type="number" name="rule_quota[]" class="adm-input rule-quota-input" value="${quota}" min="1" oninput="recalcTryoutTotals()" required></td>
        <td><input type="number" name="rule_pg[]" class="adm-input" value="${pg}" min="0" required></td>
        <td>
            <select name="rule_random[]" class="adm-input js-select2-rule">
                <option value="1" ${rand ? 'selected' : ''}>🎲 Acak</option>
                <option value="0" ${!rand ? 'selected' : ''}>🔒 Urut</option>
            </select>
        </td>
        <td><button type="button" class="btn-xs btn-danger" onclick="removeCategoryRuleRow(this)">✕</button></td>
    `;
    tbody.appendChild(tr);

    const popupEl = typeof Swal !== 'undefined' ? Swal.getPopup() : null;
    if (window.jQuery?.fn?.select2 && popupEl) {
        tr.querySelectorAll('.js-select2-rule').forEach(sel => {
            initSelect2Element(sel, {
                dropdownParent: window.jQuery(popupEl),
                minimumResultsForSearch: Infinity,
            });
            window.jQuery(sel).on('change', recalcTryoutTotals);
        });
    }

    recalcTryoutTotals();
}

function removeCategoryRuleRow(btnEl) {
    const tr = btnEl.closest('tr');
    if (!tr) return;
    if (window.jQuery?.fn?.select2) {
        tr.querySelectorAll('select').forEach(sel => {
            const $s = window.jQuery(sel);
            if ($s.hasClass('select2-hidden-accessible')) $s.select2('destroy');
        });
    }
    tr.remove();
    recalcTryoutTotals();
}

function applyRulePreset(presetKey) {
    const tbody = document.getElementById('category-rules-tbody');
    if (!tbody) return;
    if (window.jQuery?.fn?.select2) {
        tbody.querySelectorAll('select').forEach(sel => {
            const $s = window.jQuery(sel);
            if ($s.hasClass('select2-hidden-accessible')) $s.select2('destroy');
        });
    }
    tbody.innerHTML = '';

    const presets = {
        skd_full: [
            { sort_order: 1, category: 'TWK', available_pool_count: 0, display_quota: 30, passing_grade: 65, is_randomized: 1 },
            { sort_order: 2, category: 'TIU', available_pool_count: 0, display_quota: 35, passing_grade: 80, is_randomized: 1 },
            { sort_order: 3, category: 'TKP', available_pool_count: 0, display_quota: 45, passing_grade: 166, is_randomized: 1 },
        ],
        skd_mini: [
            { sort_order: 1, category: 'TWK', available_pool_count: 0, display_quota: 10, passing_grade: 30, is_randomized: 1 },
            { sort_order: 2, category: 'TIU', available_pool_count: 0, display_quota: 10, passing_grade: 35, is_randomized: 1 },
            { sort_order: 3, category: 'TKP', available_pool_count: 0, display_quota: 10, passing_grade: 38, is_randomized: 1 },
        ],
        mtk_stis: [
            { sort_order: 1, category: 'MTK', available_pool_count: 0, display_quota: 40, passing_grade: 65, is_randomized: 1 },
        ],
        psikotes: [
            { sort_order: 1, category: 'PSIKOTES', available_pool_count: 0, display_quota: 60, passing_grade: 60, is_randomized: 1 },
        ],
    };

    const rows = presets[presetKey] || presets.skd_mini;
    rows.forEach(r => addCategoryRuleRow(r));

    const durEl = document.getElementById('to_dur');
    if (durEl) {
        if (presetKey === 'skd_full') durEl.value = 100;
        if (presetKey === 'skd_mini') durEl.value = 45;
        if (presetKey === 'mtk_stis') durEl.value = 90;
        if (presetKey === 'psikotes') durEl.value = 60;
    }
}

function recalcTryoutTotals() {
    let totalPool  = 0;
    let totalQuota = 0;
    document.querySelectorAll('.rule-pool-input').forEach(i => totalPool += parseInt(i.value || '0', 10));
    document.querySelectorAll('.rule-quota-input').forEach(i => totalQuota += parseInt(i.value || '0', 10));

    const poolEl  = document.getElementById('to_pool_total');
    const quotaEl = document.getElementById('to_total');
    if (poolEl) poolEl.value = totalPool;
    if (quotaEl) quotaEl.value = totalQuota;
}

async function openTryoutModal(data = null, defaultMode = 'tryout') {
    await ensureSelect2Ready();
    const tpl = document.getElementById('tpl-modal-tryout');
    if (!tpl || typeof Swal === 'undefined') return;

    const modalTitle = data
        ? `⚙️ Edit Pengaturan & Aturan: ${data.code}`
        : (defaultMode === 'latihan' ? '📝 Buat Latihan Soal Per Sub-Bab' : '🎯 Buat Paket Tryout Baru');

    const result = await Swal.fire({
        title: modalTitle,
        html: tpl.innerHTML,
        width: 'min(1020px, 95vw)',
        showCancelButton: true,
        confirmButtonText: '💾 Simpan (AJAX)',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#2563eb',
        focusConfirm: false,
        showLoaderOnConfirm: true,
        allowOutsideClick: () => !Swal.isLoading(),
        didOpen: (popup) => {
            const $popup = window.jQuery ? window.jQuery(popup) : null;

            populateLatihanTopicsDropdown(data?.detected_sub_chapter || '');

            const pkgNumEl = document.getElementById('to_tpl_pkg_num');
            if (pkgNumEl) pkgNumEl.value = NEXT_PACKAGE_NUM;

            if ($popup && window.jQuery.fn.select2) {
                popup.querySelectorAll('.js-select2-modal').forEach(sel => {
                    initSelect2Element(sel, {
                        dropdownParent: $popup,
                        minimumResultsForSearch: 6,
                    });
                });
                popup.querySelectorAll('.js-select2-modal-tags').forEach(sel => {
                    initSelect2Element(sel, {
                        dropdownParent: $popup,
                        tags: true,
                        placeholder: sel.dataset.placeholder || 'Pilih atau ketik sub-bab...',
                        allowClear: true,
                    });
                });

                window.jQuery('#to_tpl_tryout_preset, #to_tpl_latihan_topic, #to_prog').on('change', updateTemplatePreviewHints);
            }
            pkgNumEl?.addEventListener('input', updateTemplatePreviewHints);

            document.getElementById('to_id').value         = data ? data.id : '';
            document.getElementById('to_code').value       = data ? data.code : '';
            document.getElementById('to_title').value      = data ? data.title : '';
            document.getElementById('to_dur').value        = data ? data.duration_minutes : (defaultMode === 'latihan' ? 20 : 100);
            document.getElementById('to_inst').value       = data ? (data.instruction || '') : '';
            document.getElementById('to_active').checked   = data ? Boolean(data.is_active) : true;
            document.getElementById('to_rand_cat').checked = data ? Boolean(data.is_randomized_per_category ?? true) : true;

            const defaultProg = data ? String(data.program_id) : (document.getElementById('to_prog')?.options[0]?.value || '1');
            setSelectValue(document.getElementById('to_prog'), defaultProg);
            setSelectValue(document.getElementById('to_type'), data ? data.type : (defaultMode === 'latihan' ? 'per_materi' : 'full_skd'));

            const tbody = document.getElementById('category-rules-tbody');
            tbody.innerHTML = '';

            if (data && Array.isArray(data.category_rules) && data.category_rules.length > 0) {
                data.category_rules.forEach(r => addCategoryRuleRow(r));
                switchModalTemplateMode(data.package_group || 'tryout');
            } else {
                switchModalTemplateMode(defaultMode);
                if (defaultMode === 'tryout') {
                    applyTryoutTemplateNow();
                } else {
                    addCategoryRuleRow({
                        sort_order: 1,
                        category: 'TIU',
                        available_pool_count: 0,
                        display_quota: 15,
                        passing_grade: 0,
                        is_randomized: 1,
                    });
                }
            }
            recalcTryoutTotals();
            updateTemplatePreviewHints();
        },
        willClose: (popup) => {
            if (window.jQuery?.fn?.select2) {
                popup.querySelectorAll('select').forEach(sel => {
                    const $s = window.jQuery(sel);
                    if ($s.hasClass('select2-hidden-accessible')) $s.select2('destroy');
                });
            }
        },
        preConfirm: async () => {
            const form = document.getElementById('to-modal-form');
            if (!form) return false;
            if (!form.reportValidity()) return false;

            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const json = await res.json();

                if (!res.ok || !json.success) {
                    let errMsg = json.message || 'Gagal menyimpan data.';
                    if (json.errors) {
                        errMsg = Object.values(json.errors).flat().join('<br>');
                    }
                    Swal.showValidationMessage(errMsg);
                    return false;
                }
                return json;
            } catch (err) {
                Swal.showValidationMessage('Koneksi gagal: ' + (err.message || 'Coba lagi.'));
                return false;
            }
        },
    });

    if (result.isConfirmed && result.value?.studio) {
        applyStudioAjaxPayload(result.value.studio, true);
        showToast('success', result.value.message || 'Data berhasil disimpan!');
    }
}

/* ==========================================================================
   BAGIAN D: MODAL BUAT BANYAK TRYOUT / LATIHAN SEKALIGUS (BULK GENERATOR)
   ========================================================================== */
function populateBulkTopicsMultiSelect() {
    const sel = document.getElementById('bk-lat-topics');
    if (!sel) return;

    const prevSelected = window.jQuery && window.jQuery(sel).hasClass('select2-hidden-accessible')
        ? (window.jQuery(sel).val() || [])
        : [];

    const grouped = {};
    TEMPLATE_TOPICS.forEach(item => {
        const cat = item.category || 'TIU';
        if (!grouped[cat]) grouped[cat] = [];
        grouped[cat].push(item);
    });

    let html = '';
    Object.entries(grouped).forEach(([cat, items]) => {
        html += `<optgroup label="Kategori ${escapeHtml(cat)}">`;
        items.forEach(it => {
            const val   = `${it.category}||${it.sub_chapter}`;
            const avail = Number(it.available_count || 0);
            const label = `${it.sub_chapter} — ${it.chapter} (${avail} soal)`;
            html += `<option value="${escapeHtml(val)}">${escapeHtml(label)}</option>`;
        });
        html += '</optgroup>';
    });

    sel.innerHTML = html;

    if (window.jQuery && window.jQuery(sel).hasClass('select2-hidden-accessible')) {
        window.jQuery(sel).val(prevSelected).trigger('change.select2');
    }
}

function initBulkModalSelect2() {
    const modalEl = document.getElementById('tc-bulk-modal');
    if (!modalEl) return;

    populateBulkTopicsMultiSelect();

    const $parent = window.jQuery ? window.jQuery(modalEl) : null;
    if ($parent && window.jQuery.fn.select2) {
        modalEl.querySelectorAll('.js-select2-bulk').forEach(el => {
            initSelect2Element(el, {
                dropdownParent: $parent,
                minimumResultsForSearch: 6,
            });
        });

        const multiSel = document.getElementById('bk-lat-topics');
        if (multiSel) {
            initSelect2Element(multiSel, {
                dropdownParent: $parent,
                tags: true,
                closeOnSelect: false,
                placeholder: multiSel.dataset.placeholder || 'Pilih beberapa Sub-Bab sekaligus...',
            });
        }

        // Sinkronisasi otomatis pola judul/kode/durasi saat preset Tryout atau Program berubah
        window.jQuery('#bk-to-preset, #bk-to-program').off('change.bkPreset').on('change.bkPreset', syncBulkTryoutPresetInputs);
        window.jQuery('#bk-lat-program').off('change.bkLatProg').on('change.bkLatProg', () => {
            const progLbl = getProgramShortLabelById(document.getElementById('bk-lat-program')?.value);
            const patEl   = document.getElementById('bk-lat-title-pattern');
            if (patEl && /^Latihan Soal .* - \[\{sub_bab\}\]$/.test(patEl.value.trim())) {
                patEl.value = `Latihan Soal ${progLbl} - [{sub_bab}]`;
            }
        });
    }

    bulkState.select2Initialized = true;
}

function syncBulkTryoutPresetInputs() {
    const preset  = document.getElementById('bk-to-preset')?.value || 'skd_cpns_full';
    const progId  = document.getElementById('bk-to-program')?.value;
    const progLbl = getProgramShortLabelById(progId);
    const cfg     = getTryoutPresetConfig(preset, 1, progLbl);

    const prefEl = document.getElementById('bk-to-code-prefix');
    const patEl  = document.getElementById('bk-to-title-pattern');
    const durEl  = document.getElementById('bk-to-duration');
    const instEl = document.getElementById('bk-to-instruction');

    if (prefEl) prefEl.value = cfg.codePrefix;
    if (patEl)  patEl.value  = cfg.titlePattern;
    if (durEl)  durEl.value  = cfg.duration;
    if (instEl) instEl.value = cfg.instruction;
}

async function openBulkCreateModal(defaultTab = 'latihan') {
    await ensureSelect2Ready();
    if (!bulkState.select2Initialized) {
        initBulkModalSelect2();
    } else {
        populateBulkTopicsMultiSelect();
    }

    const startEl = document.getElementById('bk-to-start-num');
    if (startEl) startEl.value = NEXT_PACKAGE_NUM;

    switchBulkGeneratorTab(defaultTab === 'tryout' ? 'tryout' : 'latihan');
    renderBulkQueueTable();

    const modal = document.getElementById('tc-bulk-modal');
    if (!modal) return;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

function closeBulkCreateModal() {
    const modal = document.getElementById('tc-bulk-modal');
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}

function switchBulkGeneratorTab(tab) {
    const clean = tab === 'tryout' ? 'tryout' : 'latihan';
    bulkState.activeTab = clean;

    document.querySelectorAll('.bk-tab-btn').forEach(btn => {
        btn.classList.toggle('is-active', btn.dataset.bkTab === clean);
    });
    document.getElementById('bk-pane-latihan')?.classList.toggle('is-active', clean === 'latihan');
    document.getElementById('bk-pane-tryout')?.classList.toggle('is-active', clean === 'tryout');
}

function bulkSelectAllSubChaptersByCat() {
    const catFilter = (document.getElementById('bk-lat-cat-quick')?.value || 'ALL').toUpperCase();
    const multiSel  = document.getElementById('bk-lat-topics');
    if (!multiSel) return;

    const matchingVals = TEMPLATE_TOPICS
        .filter(t => catFilter === 'ALL' || t.category === catFilter)
        .map(t => `${t.category}||${t.sub_chapter}`);

    if (matchingVals.length === 0) {
        showToast('warning', `Tidak ada sub-bab ditemukan untuk kategori ${catFilter}.`);
        return;
    }

    const currentVals = window.jQuery && window.jQuery(multiSel).hasClass('select2-hidden-accessible')
        ? (window.jQuery(multiSel).val() || [])
        : [];

    const merged = Array.from(new Set([...currentVals, ...matchingVals]));
    setSelectValue(multiSel, merged, false);
    showToast('success', `${matchingVals.length} sub-bab (${catFilter}) dipilih.`);
}

function buildUniqueBulkCode(baseCode) {
    const existing = new Set([
        ...Object.values(TRYOUTS_MAP).map(t => String(t.code || '').toUpperCase()),
        ...bulkState.items.map(it => String(it.code || '').toUpperCase()),
    ]);
    let candidate = String(baseCode || 'PKT').toUpperCase().replace(/[^A-Z0-9_-]/g, '');
    if (!existing.has(candidate)) return candidate;
    let suffix = 2;
    while (existing.has(`${candidate}-${suffix}`)) suffix++;
    return `${candidate}-${suffix}`;
}

function findTopicAvailCount(cat, subChapter) {
    const found = TEMPLATE_TOPICS.find(
        t => t.category === String(cat).toUpperCase() && t.sub_chapter.toLowerCase() === String(subChapter).toLowerCase()
    );
    return found ? Number(found.available_count || 0) : null;
}

function generateBulkLatihanRows() {
    const multiSel = document.getElementById('bk-lat-topics');
    const selected = window.jQuery && window.jQuery(multiSel).hasClass('select2-hidden-accessible')
        ? (window.jQuery(multiSel).val() || [])
        : Array.from(multiSel?.selectedOptions || []).map(o => o.value);

    if (!Array.isArray(selected) || selected.length === 0) {
        showToast('warning', 'Pilih minimal 1 Sub-Bab terlebih dahulu.');
        return;
    }

    const programId  = Number(document.getElementById('bk-lat-program')?.value || (PROGRAMS_LIST[0]?.id || 1));
    const codePrefix = (document.getElementById('bk-lat-code-prefix')?.value || 'LAT').trim().toUpperCase();
    const titlePat   = (document.getElementById('bk-lat-title-pattern')?.value || 'Latihan Soal SKD CPNS - [{sub_bab}]').trim();
    const quota      = Math.max(1, parseInt(document.getElementById('bk-lat-quota')?.value || '15', 10));
    const duration   = Math.max(1, parseInt(document.getElementById('bk-lat-duration')?.value || '20', 10));
    const pg         = Math.max(0, parseInt(document.getElementById('bk-lat-pg')?.value || '0', 10));
    const instPat    = (document.getElementById('bk-lat-instruction')?.value || '').trim();
    const autoAttach = Boolean(document.getElementById('bk-lat-auto-attach')?.checked);
    const fallbackCat = (document.getElementById('bk-lat-cat-quick')?.value || 'TIU').toUpperCase();

    let added = 0;
    selected.forEach(rawVal => {
        let cat     = DEFAULT_CATEGORIES.includes(fallbackCat) ? fallbackCat : 'TIU';
        let subName = String(rawVal || '').trim();
        if (subName.includes('||')) {
            const parts = subName.split('||');
            cat     = (parts[0] || cat).toUpperCase();
            subName = (parts[1] || '').trim();
        }
        if (!subName) return;

        const safeCat = DEFAULT_CATEGORIES.includes(cat) ? cat : 'TIU';
        const code    = buildUniqueBulkCode(`${codePrefix}-${safeCat}-${slugInitials(subName, 5)}`);
        const title   = titlePat.includes('{sub_bab}')
            ? titlePat.replace(/\{sub_bab\}/gi, subName)
            : `${titlePat} - [${subName}]`;
        const inst    = instPat.replace(/\{sub_bab\}/gi, subName);

        bulkState.items.push({
            uid: bulkState.nextUid++,
            kind: 'latihan',
            program_id: programId,
            type: 'per_materi',
            code,
            title,
            sub_chapter: subName,
            available_count: findTopicAvailCount(safeCat, subName),
            duration_minutes: duration,
            instruction: inst,
            auto_attach: autoAttach,
            rules: [
                {
                    sort_order: 1,
                    category: safeCat,
                    display_quota: quota,
                    passing_grade: pg,
                    is_randomized: 1,
                },
            ],
        });
        added++;
    });

    // Kosongkan pilihan multi-select agar siap batch berikutnya
    setSelectValue(multiSel, [], false);
    renderBulkQueueTable();
    showToast('success', `${added} Latihan Sub-Bab ditambahkan ke daftar antrean.`);
}

function generateBulkTryoutRows() {
    const programId  = Number(document.getElementById('bk-to-program')?.value || (PROGRAMS_LIST[0]?.id || 1));
    const preset     = document.getElementById('bk-to-preset')?.value || 'skd_cpns_full';
    const startNum   = Math.max(1, parseInt(document.getElementById('bk-to-start-num')?.value || String(NEXT_PACKAGE_NUM), 10));
    const count      = Math.min(30, Math.max(1, parseInt(document.getElementById('bk-to-count')?.value || '3', 10)));
    const codePrefix = (document.getElementById('bk-to-code-prefix')?.value || 'TO-SKD').trim().toUpperCase();
    const titlePat   = (document.getElementById('bk-to-title-pattern')?.value || 'Tryout SKD CPNS Paket {n}').trim();
    const duration   = Math.max(1, parseInt(document.getElementById('bk-to-duration')?.value || '100', 10));
    const instPat    = (document.getElementById('bk-to-instruction')?.value || '').trim();
    const autoAttach = Boolean(document.getElementById('bk-to-auto-attach')?.checked);

    const progLbl = getProgramShortLabelById(programId);
    const cfg     = getTryoutPresetConfig(preset, startNum, progLbl);

    for (let i = 0; i < count; i++) {
        const pkgNo = startNum + i;
        const padNo = String(pkgNo).padStart(2, '0');
        const code  = buildUniqueBulkCode(`${codePrefix}-${padNo}`);
        const title = titlePat.includes('{n}')
            ? titlePat.replace(/\{n\}/gi, String(pkgNo))
            : `${titlePat} ${pkgNo}`;

        bulkState.items.push({
            uid: bulkState.nextUid++,
            kind: 'tryout',
            program_id: programId,
            type: cfg.type,
            code,
            title,
            sub_chapter: '',
            available_count: null,
            duration_minutes: duration,
            instruction: instPat.replace(/\{n\}/gi, String(pkgNo)),
            auto_attach: autoAttach,
            rules: cfg.rules.map(r => Object.assign({}, r)),
        });
    }

    // Naikkan nomor awal otomatis untuk batch berikutnya
    const startEl = document.getElementById('bk-to-start-num');
    if (startEl) startEl.value = startNum + count;

    renderBulkQueueTable();
    showToast('success', `${count} Paket Tryout ditambahkan ke daftar antrean.`);
}

function addManualBulkRow(kind = 'latihan') {
    const isLat     = kind === 'latihan';
    const programId = Number(PROGRAMS_LIST[0]?.id || 1);
    const progLbl   = getProgramShortLabelById(programId);
    const nextIdx   = bulkState.items.length + 1;

    if (isLat) {
        bulkState.items.push({
            uid: bulkState.nextUid++,
            kind: 'latihan',
            program_id: programId,
            type: 'per_materi',
            code: buildUniqueBulkCode(`LAT-TIU-${String(nextIdx).padStart(2, '0')}`),
            title: `Latihan Soal ${progLbl} - [Nama Sub-Bab]`,
            sub_chapter: '',
            available_count: null,
            duration_minutes: 20,
            instruction: 'Kerjakan soal latihan ini dengan teliti.',
            auto_attach: false,
            rules: [{ sort_order: 1, category: 'TIU', display_quota: 15, passing_grade: 0, is_randomized: 1 }],
        });
    } else {
        const pkgNo = NEXT_PACKAGE_NUM + bulkState.items.filter(i => i.kind === 'tryout').length;
        const cfg   = getTryoutPresetConfig('skd_cpns_full', pkgNo, progLbl);
        bulkState.items.push({
            uid: bulkState.nextUid++,
            kind: 'tryout',
            program_id: programId,
            type: 'full_skd',
            code: buildUniqueBulkCode(cfg.code),
            title: cfg.title,
            sub_chapter: '',
            available_count: null,
            duration_minutes: cfg.duration,
            instruction: cfg.instruction,
            auto_attach: false,
            rules: cfg.rules.map(r => Object.assign({}, r)),
        });
    }

    renderBulkQueueTable();
}

function removeBulkQueueRow(uid) {
    bulkState.items = bulkState.items.filter(it => it.uid !== Number(uid));
    renderBulkQueueTable();
}

function clearBulkQueue() {
    if (bulkState.items.length === 0) return;
    bulkState.items = [];
    renderBulkQueueTable();
}

function updateBulkItemField(uid, field, value) {
    const item = bulkState.items.find(it => it.uid === Number(uid));
    if (!item) return;

    if (field === 'program_id' || field === 'duration_minutes') {
        item[field] = Math.max(1, parseInt(value || '1', 10));
    } else if (field === 'auto_attach') {
        item.auto_attach = Boolean(value);
    } else if (field === 'type') {
        item.type = value;
        item.kind = value === 'per_materi' ? 'latihan' : 'tryout';
    } else {
        item[field] = value;
        if (field === 'title') {
            const m = String(value || '').match(/\[([^\]]+)\]/);
            item.sub_chapter = m ? m[1].trim() : item.sub_chapter;
        }
    }
    updateBulkFooterSummary();
}

function updateBulkItemRule(uid, ruleIdx, field, value) {
    const item = bulkState.items.find(it => it.uid === Number(uid));
    if (!item || !item.rules[ruleIdx]) return;

    if (field === 'category') {
        item.rules[ruleIdx].category = String(value).toUpperCase();
    } else if (field === 'display_quota') {
        item.rules[ruleIdx].display_quota = Math.max(1, parseInt(value || '1', 10));
    } else if (field === 'passing_grade') {
        item.rules[ruleIdx].passing_grade = Math.max(0, parseInt(value || '0', 10));
    }
    updateBulkFooterSummary();
}

function addRuleToBulkItem(uid) {
    const item = bulkState.items.find(it => it.uid === Number(uid));
    if (!item) return;
    const usedCats = new Set(item.rules.map(r => r.category));
    const nextCat  = DEFAULT_CATEGORIES.find(c => !usedCats.has(c)) || 'TIU';

    item.rules.push({
        sort_order: item.rules.length + 1,
        category: nextCat,
        display_quota: 15,
        passing_grade: 0,
        is_randomized: 1,
    });
    renderBulkQueueTable();
}

function removeRuleFromBulkItem(uid, ruleIdx) {
    const item = bulkState.items.find(it => it.uid === Number(uid));
    if (!item || item.rules.length <= 1) return;
    item.rules.splice(ruleIdx, 1);
    item.rules.forEach((r, idx) => { r.sort_order = idx + 1; });
    renderBulkQueueTable();
}

function destroyQueueSelect2() {
    const tbody = document.getElementById('bk-queue-tbody');
    if (!tbody || !window.jQuery?.fn?.select2) return;
    tbody.querySelectorAll('select').forEach(sel => {
        const $s = window.jQuery(sel);
        if ($s.hasClass('select2-hidden-accessible')) $s.select2('destroy');
    });
}

function renderBulkQueueTable() {
    const tbody = document.getElementById('bk-queue-tbody');
    if (!tbody) return;

    destroyQueueSelect2();

    if (bulkState.items.length === 0) {
        tbody.innerHTML = `
            <tr class="bk-empty-row">
                <td colspan="8">
                    Belum ada antrean. Pilih beberapa Sub-Bab atau Preset Tryout di atas lalu klik <strong>➕ Tambahkan ke Daftar Antrean</strong>.
                </td>
            </tr>
        `;
        updateBulkFooterSummary();
        return;
    }

    const programOptionsHtml = (selectedId) => PROGRAMS_LIST.map(pr =>
        `<option value="${pr.id}" ${String(pr.id) === String(selectedId) ? 'selected' : ''}>${escapeHtml(pr.name)}</option>`
    ).join('');

    tbody.innerHTML = bulkState.items.map((it, idx) => {
        const isLat = it.kind === 'latihan';
        const availBadge = it.available_count !== null && it.available_count !== undefined
            ? `<span class="bk-avail-badge ${it.available_count > 0 ? 'has-stock' : 'low-stock'}">${it.available_count} soal di bank</span>`
            : '';

        const rulesHtml = it.rules.map((rl, rIdx) => `
            <div class="bk-rule-mini-row">
                <select class="adm-input js-select2-queue" data-uid="${it.uid}" data-ridx="${rIdx}" data-rfield="category">
                    ${DEFAULT_CATEGORIES.map(c => `<option value="${c}" ${c === rl.category ? 'selected' : ''}>${c}</option>`).join('')}
                </select>
                <input type="number" class="adm-input" value="${rl.display_quota}" min="1" title="Kuota Soal"
                    oninput="updateBulkItemRule(${it.uid}, ${rIdx}, 'display_quota', this.value)">
                <input type="number" class="adm-input" value="${rl.passing_grade}" min="0" title="Passing Grade"
                    oninput="updateBulkItemRule(${it.uid}, ${rIdx}, 'passing_grade', this.value)">
                <button type="button" class="bk-rule-mini-del" title="Hapus kategori"
                    ${it.rules.length <= 1 ? 'disabled style="opacity:.35;cursor:not-allowed;"' : ''}
                    onclick="removeRuleFromBulkItem(${it.uid}, ${rIdx})">✕</button>
            </div>
        `).join('');

        return `
            <tr data-bk-uid="${it.uid}">
                <td><span class="bk-row-idx">${idx + 1}</span></td>
                <td>
                    <div class="bk-row-stack">
                        <select class="adm-input js-select2-queue" data-uid="${it.uid}" data-field="type">
                            <option value="per_materi" ${it.type === 'per_materi' ? 'selected' : ''}>📝 Latihan Sub-Bab</option>
                            <option value="full_skd" ${it.type === 'full_skd' ? 'selected' : ''}>🎯 Tryout Full SKD</option>
                            <option value="psikologi_koran" ${it.type === 'psikologi_koran' ? 'selected' : ''}>🎯 Psikotes Koran</option>
                            <option value="hafal_denah" ${it.type === 'hafal_denah' ? 'selected' : ''}>🎯 Hafal Denah</option>
                        </select>
                        <select class="adm-input js-select2-queue" data-uid="${it.uid}" data-field="program_id">
                            ${programOptionsHtml(it.program_id)}
                        </select>
                    </div>
                </td>
                <td>
                    <input type="text" class="adm-input" value="${escapeHtml(it.code)}" required
                        oninput="updateBulkItemField(${it.uid}, 'code', this.value)">
                </td>
                <td>
                    <div class="bk-row-stack">
                        <input type="text" class="adm-input" value="${escapeHtml(it.title)}" required
                            oninput="updateBulkItemField(${it.uid}, 'title', this.value)">
                        ${it.sub_chapter ? `<span class="bk-sub-note" title="${escapeHtml(it.sub_chapter)}">🔖 ${escapeHtml(it.sub_chapter)} ${availBadge}</span>` : (isLat ? '<small class="text-muted">Tips: gunakan [Sub-Bab] di judul</small>' : '')}
                    </div>
                </td>
                <td>
                    <div class="bk-rules-mini-list">
                        <div class="bk-rule-mini-head">
                            <span>Kat</span><span>Kuota</span><span>PG</span><span></span>
                        </div>
                        ${rulesHtml}
                        <button type="button" class="bk-rule-add-link" onclick="addRuleToBulkItem(${it.uid})">
                            + Tambah Kategori
                        </button>
                    </div>
                </td>
                <td>
                    <input type="number" class="adm-input" value="${it.duration_minutes}" min="1" required
                        oninput="updateBulkItemField(${it.uid}, 'duration_minutes', this.value)">
                    <small class="text-muted">menit</small>
                </td>
                <td>
                    <label class="bk-auto-chk" title="Otomatis tarik soal dari Bank Soal saat disimpan">
                        <input type="checkbox" ${it.auto_attach ? 'checked' : ''}
                            onchange="updateBulkItemField(${it.uid}, 'auto_attach', this.checked)">
                        <span>Tarik</span>
                    </label>
                </td>
                <td>
                    <button type="button" class="btn-xs btn-detach" title="Hapus baris"
                        onclick="removeBulkQueueRow(${it.uid})">✕</button>
                </td>
            </tr>
        `;
    }).join('');

    // Aktifkan Select2 pada dropdown di dalam tabel antrean
    const $modalParent = window.jQuery ? window.jQuery('#tc-bulk-modal') : null;
    if ($modalParent && window.jQuery.fn.select2) {
        tbody.querySelectorAll('.js-select2-queue').forEach(sel => {
            initSelect2Element(sel, {
                dropdownParent: $modalParent,
                minimumResultsForSearch: Infinity,
            });
            window.jQuery(sel).on('change', function () {
                const uid    = Number(this.dataset.uid);
                const field  = this.dataset.field;
                const rfield = this.dataset.rfield;
                if (field) {
                    updateBulkItemField(uid, field, this.value);
                } else if (rfield) {
                    updateBulkItemRule(uid, Number(this.dataset.ridx), rfield, this.value);
                }
            });
        });
    }

    updateBulkFooterSummary();
}

function updateBulkFooterSummary() {
    const count      = bulkState.items.length;
    const latCount   = bulkState.items.filter(i => i.type === 'per_materi').length;
    const toCount    = count - latCount;
    const totalQuota = bulkState.items.reduce((sum, it) => sum + it.rules.reduce((s, r) => s + Number(r.display_quota || 0), 0), 0);

    const pillEl = document.getElementById('bk-queue-count');
    if (pillEl) pillEl.textContent = `${count} item`;

    const footEl = document.getElementById('bk-foot-summary');
    if (footEl) {
        if (count === 0) {
            footEl.innerHTML = '0 paket siap dibuat.';
        } else {
            footEl.innerHTML = `Siap membuat <strong>${count} paket</strong> (${toCount} Tryout • ${latCount} Latihan) • Total kuota <strong>${totalQuota}</strong> soal`;
        }
    }

    const submitBtn = document.getElementById('bk-btn-submit');
    if (submitBtn) {
        submitBtn.disabled = count === 0 || bulkState.isSubmitting;
        submitBtn.innerHTML = count > 0 ? `💾 Simpan ${count} Paket Sekaligus` : '💾 Simpan Semua Sekaligus';
    }
}

async function handleBulkAjaxSubmit(e) {
    e.preventDefault();
    if (bulkState.isSubmitting || bulkState.items.length === 0) return;

    // Validasi ringan setiap baris sebelum dikirim
    for (let i = 0; i < bulkState.items.length; i++) {
        const it = bulkState.items[i];
        if (!String(it.code || '').trim() || !String(it.title || '').trim()) {
            showToast('error', `Baris #${i + 1}: Kode dan Judul paket wajib diisi.`);
            return;
        }
    }

    const form      = e.currentTarget;
    const submitBtn = document.getElementById('bk-btn-submit');
    const origLabel = submitBtn ? submitBtn.innerHTML : '💾 Simpan Semua Sekaligus';

    document.getElementById('bk-input-all-active').value = document.getElementById('bk-all-active')?.checked ? '1' : '0';
    document.getElementById('bk-input-all-random').value = document.getElementById('bk-all-random')?.checked ? '1' : '0';
    document.getElementById('bk-items-json').value       = JSON.stringify(bulkState.items);

    bulkState.isSubmitting = true;
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = `⏳ Menyimpan ${bulkState.items.length} paket...`;
    }

    try {
        const res = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const json = await res.json();

        if (!res.ok || !json.success) {
            throw new Error(json.message || 'Gagal menyimpan paket massal.');
        }

        bulkState.items = [];
        closeBulkCreateModal();
        applyStudioAjaxPayload(json.studio, true);
        showToast('success', json.message || 'Semua paket berhasil dibuat!');
    } catch (err) {
        showToast('error', err.message || 'Terjadi kesalahan saat menyimpan paket massal.');
    } finally {
        bulkState.isSubmitting = false;
        if (submitBtn) {
            submitBtn.disabled = bulkState.items.length === 0;
            submitBtn.innerHTML = origLabel;
        }
    }
}

/* ==========================================================================
   BAGIAN E: TRYOUT COMPOSER (FILTER SUB-BAB SELECT2 + SIMPAN AJAX)
   ========================================================================== */
function rebuildComposerChapterOptions() {
    const catSel  = document.getElementById('tc-bank-cat');
    const chapSel = document.getElementById('tc-bank-chapter');
    if (!chapSel) return;

    const activeCat = catSel?.value || 'ALL';
    const prevChap  = chapSel.value || 'ALL';

    const chapters = Array.from(new Set(
        BANK_POOL
            .filter(q => activeCat === 'ALL' || q.category === activeCat)
            .map(q => q.chapter)
            .filter(Boolean)
    )).sort((a, b) => a.localeCompare(b));

    chapSel.innerHTML = '<option value="ALL">Semua Bab</option>' +
        chapters.map(c => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');

    const nextChap = chapters.includes(prevChap) ? prevChap : 'ALL';
    setSelectValue(chapSel, nextChap, false);
}

function rebuildComposerSubChapterOptions(preferredSub = null) {
    const catSel  = document.getElementById('tc-bank-cat');
    const chapSel = document.getElementById('tc-bank-chapter');
    const subSel  = document.getElementById('tc-bank-subchapter');
    if (!subSel) return;

    const activeCat  = catSel?.value || 'ALL';
    const activeChap = chapSel?.value || 'ALL';
    const prevSub    = preferredSub !== null ? preferredSub : (subSel.value || 'ALL');

    const subs = Array.from(new Set(
        BANK_POOL
            .filter(q => (activeCat === 'ALL' || q.category === activeCat) && (activeChap === 'ALL' || q.chapter === activeChap))
            .map(q => q.sub_chapter)
            .filter(Boolean)
    )).sort((a, b) => a.localeCompare(b));

    subSel.innerHTML = '<option value="ALL">Semua Sub-Bab</option>' +
        subs.map(s => `<option value="${escapeHtml(s)}">${escapeHtml(s)}</option>`).join('');

    let nextSub = 'ALL';
    if (prevSub && prevSub !== 'ALL') {
        const matched = subs.find(s => s.toLowerCase() === String(prevSub).toLowerCase());
        if (matched) nextSub = matched;
    }
    setSelectValue(subSel, nextSub, false);
}

function openTryoutComposer(tryoutId, initialCategory = null) {
    const tryout = TRYOUTS_MAP[tryoutId];
    if (!tryout) return;

    composerState.tryoutId    = Number(tryout.id);
    composerState.tryout      = tryout;
    composerState.selectedIds = Array.isArray(tryout.question_ids)
        ? tryout.question_ids.map(Number).filter(id => BANK_BY_ID.has(id))
        : [];

    const firstRuleCat = (tryout.category_rules && tryout.category_rules.length > 0)
        ? String(tryout.category_rules[0].category).toUpperCase()
        : 'ALL';

    const targetCat = initialCategory ? String(initialCategory).toUpperCase() : firstRuleCat;
    composerState.activeRightCat = targetCat || 'ALL';

    document.getElementById('tc-tryout-code').textContent = tryout.code;
    document.getElementById('tc-tryout-meta').textContent = `${tryout.program_name} • ${tryout.duration_minutes} Menit`;
    document.getElementById('tc-modal-title').textContent = `🧩 Susun Soal: ${tryout.title}`;
    document.getElementById('tc-sync-form').action        = tryout.sync_url;

    const kindBadge = document.getElementById('tc-tryout-kind');
    if (kindBadge) {
        const isLat = tryout.package_group === 'latihan';
        kindBadge.textContent = isLat ? '📝 LATIHAN' : '🎯 TRYOUT';
        kindBadge.className   = `to-kind-chip ${isLat ? 'kind-latihan' : 'kind-tryout'}`;
    }

    document.getElementById('tc-bank-search').value = '';
    setSelectValue(document.getElementById('tc-bank-cat'), DEFAULT_CATEGORIES.includes(targetCat) ? targetCat : 'ALL', false);
    setSelectValue(document.getElementById('tc-bank-usage'), 'not_in_this', false);

    rebuildComposerChapterOptions();
    rebuildComposerSubChapterOptions(tryout.package_group === 'latihan' ? (tryout.detected_sub_chapter || 'ALL') : 'ALL');

    renderComposerAll();

    const modal = document.getElementById('tc-composer-modal');
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

function closeTryoutComposer() {
    const modal = document.getElementById('tc-composer-modal');
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
}

async function handleComposerAjaxSubmit(e) {
    e.preventDefault();
    if (composerState.isSubmitting) return;

    const form    = e.currentTarget;
    const saveBtn = document.getElementById('tc-btn-save');
    const origTxt = saveBtn ? saveBtn.innerHTML : '💾 Simpan Susunan Soal';

    document.getElementById('tc-question-ids-json').value = JSON.stringify(composerState.selectedIds);
    const focusCat = composerState.activeRightCat !== 'ALL'
        ? composerState.activeRightCat
        : (document.getElementById('tc-bank-cat')?.value !== 'ALL' ? document.getElementById('tc-bank-cat').value : '');
    document.getElementById('tc-focus-category-input').value = focusCat;

    composerState.isSubmitting = true;
    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerHTML = '⏳ Menyimpan...';
    }

    try {
        const res = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const json = await res.json();

        if (!res.ok || !json.success) {
            throw new Error(json.message || 'Gagal menyimpan susunan soal.');
        }

        closeTryoutComposer();
        applyStudioAjaxPayload(json.studio, true);
        showToast('success', json.message);
    } catch (err) {
        showToast('error', err.message || 'Gagal menyinkronkan soal.');
    } finally {
        composerState.isSubmitting = false;
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = origTxt;
        }
    }
}

function getSelectedCountsByCategory() {
    const counts = {};
    composerState.selectedIds.forEach(id => {
        const q = BANK_BY_ID.get(id);
        if (!q) return;
        counts[q.category] = (counts[q.category] || 0) + 1;
    });
    return counts;
}

function getComposerCategoryMetaList() {
    const rules  = Array.isArray(composerState.tryout?.category_rules) ? composerState.tryout.category_rules : [];
    const counts = getSelectedCountsByCategory();
    const list   = [];
    const seen   = new Set();

    rules.forEach(r => {
        const cat = String(r.category).toUpperCase();
        seen.add(cat);
        const picked = counts[cat] || 0;
        const quota  = Number(r.display_quota || 0);
        list.push({
            category: cat,
            sort_order: Number(r.sort_order || 1),
            quota,
            picked,
            shortage: Math.max(0, quota - picked),
            fulfilled: quota > 0 ? picked >= quota : picked > 0,
            hasRule: true,
        });
    });

    Object.keys(counts).forEach(cat => {
        if (seen.has(cat)) return;
        list.push({
            category: cat,
            sort_order: list.length + 1,
            quota: 0,
            picked: counts[cat],
            shortage: 0,
            fulfilled: true,
            hasRule: false,
        });
    });

    return list;
}

function onComposerCatFilterChange() {
    const val = document.getElementById('tc-bank-cat').value;
    if (val !== 'ALL') {
        composerState.activeRightCat = val;
    }
    rebuildComposerChapterOptions();
    rebuildComposerSubChapterOptions();
    renderComposerAll();
}

function selectComposerCategoryFocus(cat) {
    composerState.activeRightCat = cat;
    const bankCatSel = document.getElementById('tc-bank-cat');
    if (bankCatSel) {
        setSelectValue(bankCatSel, (cat === 'ALL' || !DEFAULT_CATEGORIES.includes(cat)) ? 'ALL' : cat, false);
    }
    rebuildComposerChapterOptions();
    rebuildComposerSubChapterOptions();
    renderComposerAll();
}

function renderComposerAll() {
    renderComposerQuotaStrip();
    renderComposerSelectedTabs();
    renderComposerBankList();
    renderComposerSelectedList();
    renderComposerFooter();
}

function renderComposerQuotaStrip() {
    const wrap = document.getElementById('tc-quota-strip');
    if (!wrap) return;

    const metaList = getComposerCategoryMetaList();
    if (metaList.length === 0) {
        wrap.innerHTML = `<span class="text-muted" style="font-size:12px;">Belum ada aturan kategori. Anda tetap dapat memilih soal dari semua kategori.</span>`;
        return;
    }

    wrap.innerHTML = metaList.map(m => {
        const isAct  = composerState.activeRightCat === m.category;
        const status = m.fulfilled ? 'is-ok' : 'is-short';
        const icon   = m.fulfilled ? '✅' : `⚠️ -${m.shortage}`;
        return `
            <button type="button" class="tc-q-pill ${isAct ? 'is-active' : ''}"
                onclick="selectComposerCategoryFocus('${m.category}')">
                <span>#${m.sort_order}</span>
                <span class="badge-cat cat-${m.category.toLowerCase()}">${m.category}</span>
                <span class="tc-qp-stat ${status}">${m.picked} / ${m.quota}</span>
                <small>${icon}</small>
            </button>
        `;
    }).join('');
}

function renderComposerSelectedTabs() {
    const wrap = document.getElementById('tc-selected-cat-tabs');
    if (!wrap) return;

    const metaList = getComposerCategoryMetaList();
    const total    = composerState.selectedIds.length;

    let html = `
        <button type="button" class="tc-sel-tab ${composerState.activeRightCat === 'ALL' ? 'is-active' : ''}"
            onclick="setRightCategoryTab('ALL')">
            Semua (${total})
        </button>
    `;

    metaList.forEach(m => {
        html += `
            <button type="button" class="tc-sel-tab ${composerState.activeRightCat === m.category ? 'is-active' : ''}"
                onclick="setRightCategoryTab('${m.category}')">
                ${m.category} (${m.picked})
            </button>
        `;
    });

    wrap.innerHTML = html;
}

function setRightCategoryTab(cat) {
    composerState.activeRightCat = cat;
    renderComposerSelectedTabs();
    renderComposerQuotaStrip();
    renderComposerSelectedList();
}

function getFilteredBankQuestions() {
    const qText      = (document.getElementById('tc-bank-search')?.value || '').trim().toLowerCase();
    const cat        = document.getElementById('tc-bank-cat')?.value || 'ALL';
    const chapter    = document.getElementById('tc-bank-chapter')?.value || 'ALL';
    const subChapter = document.getElementById('tc-bank-subchapter')?.value || 'ALL';
    const usage      = document.getElementById('tc-bank-usage')?.value || 'not_in_this';
    const pickedSet  = new Set(composerState.selectedIds);

    return BANK_POOL.filter(q => {
        if (cat !== 'ALL' && q.category !== cat) return false;
        if (chapter !== 'ALL' && q.chapter !== chapter) return false;
        if (subChapter !== 'ALL' && q.sub_chapter !== subChapter) return false;

        if (usage === 'not_in_this' && pickedSet.has(q.id)) return false;
        if (usage === 'unused_all' && (q.is_used_anywhere || pickedSet.has(q.id))) return false;

        if (qText !== '') {
            const hay = `#${q.id} ${q.category} ${q.chapter} ${q.sub_chapter} ${q.question_text}`.toLowerCase();
            if (!hay.includes(qText)) return false;
        }
        return true;
    });
}

function renderComposerBankList() {
    const listEl    = document.getElementById('tc-bank-list');
    const counterEl = document.getElementById('tc-bank-counter');
    const autoBtn   = document.getElementById('tc-btn-autofill');
    if (!listEl) return;

    const filtered  = getFilteredBankQuestions();
    const pickedSet = new Set(composerState.selectedIds);

    if (counterEl) {
        counterEl.textContent = `${filtered.length} soal cocok (total bank: ${BANK_POOL.length})`;
    }

    if (autoBtn) {
        const activeCat  = document.getElementById('tc-bank-cat')?.value || 'ALL';
        const metaList   = getComposerCategoryMetaList();
        const targetMeta = activeCat !== 'ALL'
            ? metaList.find(m => m.category === activeCat)
            : metaList.find(m => m.shortage > 0);

        if (targetMeta && targetMeta.shortage > 0) {
            autoBtn.disabled = false;
            autoBtn.textContent = `✨ Auto-Tarik ${targetMeta.shortage} Soal ${targetMeta.category}`;
        } else {
            autoBtn.disabled = true;
            autoBtn.textContent = '✅ Kuota Kategori Terpenuhi';
        }
    }

    if (filtered.length === 0) {
        listEl.innerHTML = `
            <div class="to-q-empty">
                <p>Tidak ada soal di Bank Soal yang sesuai filter saat ini.</p>
                <small class="text-muted">Coba ubah filter Sub-Bab ke <strong>Semua Sub-Bab</strong> atau Status Pemakaian ke <strong>Semua Soal di Bank</strong>.</small>
            </div>
        `;
        return;
    }

    const slice = filtered.slice(0, 120);
    listEl.innerHTML = slice.map(q => {
        const isPicked   = pickedSet.has(q.id);
        const catSlug    = q.category.toLowerCase();
        const usedBadges = q.used_tryout_codes.length > 0
            ? `<span class="to-shared-pill">Dipakai: ${escapeHtml(q.used_tryout_codes.slice(0, 3).join(', '))}${q.used_tryout_codes.length > 3 ? ' +' + (q.used_tryout_codes.length - 3) : ''}</span>`
            : `<span class="to-unique-pill">📦 Bank Umum</span>`;

        return `
            <div class="tc-q-row ${isPicked ? 'is-picked' : ''}">
                <div class="tc-qr-main">
                    <div class="tc-qr-meta">
                        <span class="to-q-id">#${q.id}</span>
                        <span class="badge-cat cat-${catSlug}">${escapeHtml(q.category)}</span>
                        <span class="tc-qr-chap">${escapeHtml(q.chapter)} › <b>${escapeHtml(q.sub_chapter)}</b></span>
                        ${q.key_labels ? `<span class="to-q-key">🔑 ${escapeHtml(q.key_labels)}</span>` : ''}
                    </div>
                    <div class="tc-qr-text js-math-render">${escapeHtml(truncateText(q.question_text, 165))}</div>
                    <div class="tc-qr-sub">
                        <span>⏱️ ${q.ideal_time_seconds}s</span>
                        ${q.question_image ? '<span>🖼️ Gambar</span>' : ''}
                        ${usedBadges}
                    </div>
                </div>
                <div class="tc-qr-actions">
                    <button type="button" class="${isPicked ? 'tc-btn-added' : 'tc-btn-add'}"
                        onclick="toggleQuestionInComposer(${q.id})">
                        ${isPicked ? '✓ Terpilih' : '+ Pilih'}
                    </button>
                    <button type="button" class="btn-xs btn-outline-soft"
                        onclick="openQuestionPreviewModal(${q.id})">
                        👁️ Detail
                    </button>
                </div>
            </div>
        `;
    }).join('') + (filtered.length > 120
        ? `<div class="to-q-empty"><small class="text-muted">Menampilkan 120 dari ${filtered.length} soal. Gunakan filter Bab/Sub-Bab untuk mempersempit hasil.</small></div>`
        : '');

    applyMathFormatting(listEl);
}

function renderComposerSelectedList() {
    const listEl    = document.getElementById('tc-selected-list');
    const counterEl = document.getElementById('tc-selected-counter');
    if (!listEl) return;

    const activeCat = composerState.activeRightCat;
    const allItems  = composerState.selectedIds
        .map(id => BANK_BY_ID.get(id))
        .filter(Boolean);

    const visibleItems = activeCat === 'ALL'
        ? allItems
        : allItems.filter(q => q.category === activeCat);

    if (counterEl) {
        counterEl.textContent = `${allItems.length} total soal terpasang (${visibleItems.length} ditampilkan)`;
    }

    if (visibleItems.length === 0) {
        listEl.innerHTML = `
            <div class="to-q-empty">
                <p>Belum ada soal terpilih${activeCat !== 'ALL' ? ` untuk kategori <strong>${escapeHtml(activeCat)}</strong>` : ''}.</p>
                <small class="text-muted">Klik <strong>+ Pilih</strong> pada panel Bank Soal di sebelah kiri atau klik <strong>✨ Auto-Tarik</strong>.</small>
            </div>
        `;
        return;
    }

    listEl.innerHTML = visibleItems.map((q, idx) => {
        const catSlug = q.category.toLowerCase();
        return `
            <div class="tc-q-row is-picked">
                <div class="tc-qr-main">
                    <div class="tc-qr-meta">
                        <span class="to-q-num">#${idx + 1}</span>
                        <span class="to-q-id">ID ${q.id}</span>
                        <span class="badge-cat cat-${catSlug}">${escapeHtml(q.category)}</span>
                        <span class="tc-qr-chap">${escapeHtml(q.sub_chapter)}</span>
                    </div>
                    <div class="tc-qr-text js-math-render">${escapeHtml(truncateText(q.question_text, 130))}</div>
                </div>
                <div class="tc-qr-actions">
                    <div class="tc-order-btns">
                        <button type="button" class="tc-ord-btn" title="Naikkan urutan"
                            ${idx === 0 ? 'disabled' : ''}
                            onclick="moveSelectedQuestion(${q.id}, -1)">↑</button>
                        <button type="button" class="tc-ord-btn" title="Turunkan urutan"
                            ${idx === visibleItems.length - 1 ? 'disabled' : ''}
                            onclick="moveSelectedQuestion(${q.id}, 1)">↓</button>
                    </div>
                    <button type="button" class="btn-xs btn-detach"
                        onclick="toggleQuestionInComposer(${q.id})">
                        ✕ Lepas
                    </button>
                </div>
            </div>
        `;
    }).join('');

    applyMathFormatting(listEl);
}

function renderComposerFooter() {
    const summaryEl = document.getElementById('tc-foot-summary');
    if (!summaryEl) return;

    const metaList   = getComposerCategoryMetaList();
    const totalSel   = composerState.selectedIds.length;
    const totalQuota = metaList.reduce((acc, m) => acc + m.quota, 0);
    const totalShort = metaList.reduce((acc, m) => acc + m.shortage, 0);

    if (totalShort > 0) {
        summaryEl.innerHTML = `Total Terpilih: <strong>${totalSel}</strong> soal • Kuota Tampil: <strong>${totalQuota}</strong> • <span class="text-amber">⚠️ Masih kurang ${totalShort} soal</span>`;
    } else if (totalSel > 0) {
        summaryEl.innerHTML = `Total Terpilih: <strong>${totalSel}</strong> soal • Kuota Tampil: <strong>${totalQuota}</strong> • <span class="text-emerald">✅ Seluruh kuota kategori terpenuhi</span>`;
    } else {
        summaryEl.innerHTML = `Belum ada soal dipilih. Pilih soal dari panel kiri lalu klik Simpan.`;
    }
}

function toggleQuestionInComposer(questionId) {
    const id  = Number(questionId);
    const idx = composerState.selectedIds.indexOf(id);
    if (idx >= 0) {
        composerState.selectedIds.splice(idx, 1);
    } else {
        composerState.selectedIds.push(id);
    }
    renderComposerAll();
}

function moveSelectedQuestion(questionId, delta) {
    const id        = Number(questionId);
    const activeCat = composerState.activeRightCat;

    const matchingIndices = [];
    composerState.selectedIds.forEach((qid, globalIdx) => {
        const q = BANK_BY_ID.get(qid);
        if (!q) return;
        if (activeCat === 'ALL' || q.category === activeCat) {
            matchingIndices.push(globalIdx);
        }
    });

    const posInVisible = matchingIndices.findIndex(gIdx => composerState.selectedIds[gIdx] === id);
    const targetPos    = posInVisible + delta;
    if (posInVisible < 0 || targetPos < 0 || targetPos >= matchingIndices.length) return;

    const fromGlobal = matchingIndices[posInVisible];
    const toGlobal   = matchingIndices[targetPos];

    const temp = composerState.selectedIds[fromGlobal];
    composerState.selectedIds[fromGlobal] = composerState.selectedIds[toGlobal];
    composerState.selectedIds[toGlobal]   = temp;

    renderComposerSelectedList();
}

function selectAllFilteredBankQuestions() {
    const filtered  = getFilteredBankQuestions();
    const pickedSet = new Set(composerState.selectedIds);
    filtered.forEach(q => {
        if (!pickedSet.has(q.id)) {
            composerState.selectedIds.push(q.id);
            pickedSet.add(q.id);
        }
    });
    renderComposerAll();
}

function autoFillShortageForActiveCat() {
    const activeCat  = document.getElementById('tc-bank-cat')?.value || 'ALL';
    const metaList   = getComposerCategoryMetaList();
    const targetMeta = activeCat !== 'ALL'
        ? metaList.find(m => m.category === activeCat)
        : metaList.find(m => m.shortage > 0);

    if (!targetMeta || targetMeta.shortage <= 0) return;

    const pickedSet  = new Set(composerState.selectedIds);
    const chapter    = document.getElementById('tc-bank-chapter')?.value || 'ALL';
    const subChapter = document.getElementById('tc-bank-subchapter')?.value || 'ALL';

    const candidates = BANK_POOL.filter(q => {
        if (q.category !== targetMeta.category) return false;
        if (chapter !== 'ALL' && q.chapter !== chapter) return false;
        if (subChapter !== 'ALL' && q.sub_chapter !== subChapter) return false;
        return !pickedSet.has(q.id);
    }).sort((a, b) => Number(a.is_used_anywhere) - Number(b.is_used_anywhere));

    const toAdd = candidates.slice(0, targetMeta.shortage);
    toAdd.forEach(q => composerState.selectedIds.push(q.id));

    composerState.activeRightCat = targetMeta.category;
    renderComposerAll();
}

function clearSelectedForActiveCategory() {
    const activeCat = composerState.activeRightCat;
    if (activeCat === 'ALL') {
        composerState.selectedIds = [];
    } else {
        composerState.selectedIds = composerState.selectedIds.filter(id => {
            const q = BANK_BY_ID.get(id);
            return q && q.category !== activeCat;
        });
    }
    renderComposerAll();
}

/* ==========================================================================
   BAGIAN F: MODAL PRATINJAU DETAIL SOAL (DENGAN MATH FORMATTER)
   ========================================================================== */
function openQuestionPreviewModal(questionId) {
    const q = BANK_BY_ID.get(Number(questionId));
    if (!q) return;

    document.getElementById('tc-prev-title').textContent = `👁️ Pratinjau Soal #${q.id} (${q.category})`;
    document.getElementById('tc-prev-meta').textContent  = `${q.chapter} › ${q.sub_chapter} • Waktu Ideal ${q.ideal_time_seconds} detik`;

    const optsHtml = (q.options || []).map(op => {
        const isKey = q.max_weight > 0 && Number(op.score_weight) === Number(q.max_weight);
        return `
            <div class="tc-prev-opt ${isKey ? 'is-key' : ''}">
                <div>
                    <strong>${escapeHtml(op.label)}.</strong>
                    <span class="js-math-render">${escapeHtml(op.text)}</span>
                    ${op.image ? `<div><img src="${escapeHtml(op.image)}" alt="Opsi ${escapeHtml(op.label)}" class="tc-prev-img"></div>` : ''}
                </div>
                <strong>${op.score_weight} pt</strong>
            </div>
        `;
    }).join('');

    const bodyEl = document.getElementById('tc-prev-body');
    bodyEl.innerHTML = `
        <div class="tc-prev-qbox">
            <div class="js-math-render">${escapeHtml(q.question_text).replace(/\n/g, '<br>')}</div>
            ${q.question_image ? `<img src="${escapeHtml(q.question_image)}" alt="Gambar Soal" class="tc-prev-img">` : ''}
        </div>

        <div class="tc-prev-opts">${optsHtml || '<small class="text-muted">Belum ada opsi jawaban.</small>'}</div>

        <div class="tc-prev-disc">
            <strong>💡 Pembahasan:</strong>
            <div class="js-math-render mt-4">${q.discussion_text ? escapeHtml(q.discussion_text).replace(/\n/g, '<br>') : '<em>Belum ada pembahasan tertulis.</em>'}</div>
            ${q.discussion_image ? `<img src="${escapeHtml(q.discussion_image)}" alt="Gambar Pembahasan" class="tc-prev-img">` : ''}
        </div>
    `;

    applyMathFormatting(bodyEl);

    const modal = document.getElementById('tc-preview-modal');
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
}

function closeQuestionPreviewModal() {
    const modal = document.getElementById('tc-preview-modal');
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
}
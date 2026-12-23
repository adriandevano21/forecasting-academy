/* ==========================================================================
   TRYOUT STUDIO & COMPOSER JAVASCRIPT - FORECASTING ACADEMY
   Lokasi: public/assets-dashboard/admin/js/features/tryouts.js
   ========================================================================== */

const TRYOUTS_MAP = window.__TRYOUTS_COMPOSER_MAP__ || {};
const BANK_POOL   = Array.isArray(window.__BANK_QUESTIONS_POOL__) ? window.__BANK_QUESTIONS_POOL__ : [];
const BANK_BY_ID  = new Map(BANK_POOL.map(q => [Number(q.id), q]));

const DEFAULT_CATEGORIES = ['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'];

// State Tryout Composer (Split-Screen)
const composerState = {
    tryoutId: null,
    tryout: null,
    selectedIds: [],        // Array<number> urutan soal terpilih
    activeRightCat: 'ALL',  // Filter tab di panel kanan
};

document.addEventListener('DOMContentLoaded', () => {
    // 1. Format seluruh rumus & pecahan matematika di halaman utama
    applyMathFormatting(document.getElementById('to-cards-container') || document.body);

    // 2. Bind live search tryout
    const searchInput = document.getElementById('to-live-search');
    if (searchInput) {
        searchInput.addEventListener('input', applyTryoutFilters);
    }

    // 3. Auto-open modal jika ada query parameter (?create=1, ?edit=ID, ?compose=ID)
    const params = new URLSearchParams(window.location.search);
    if (params.get('create') === '1') {
        openTryoutModal();
    }
    if (params.get('edit')) {
        openTryoutModalById(Number(params.get('edit')));
    }
    if (params.get('compose')) {
        openTryoutComposer(Number(params.get('compose')), params.get('category') || null);
    }

    // 4. Scroll halus ke tryout yang baru difokuskan (setelah simpan/lepas soal)
    if (params.get('focus_tryout')) {
        const card = document.getElementById(`tryout-card-${params.get('focus_tryout')}`);
        if (card) {
            setTimeout(() => card.scrollIntoView({ behavior: 'smooth', block: 'start' }), 120);
        }
    }

    // 5. Submit form composer
    const syncForm = document.getElementById('tc-sync-form');
    if (syncForm) {
        syncForm.addEventListener('submit', () => {
            document.getElementById('tc-question-ids-json').value = JSON.stringify(composerState.selectedIds);
            const focusCat = composerState.activeRightCat !== 'ALL'
                ? composerState.activeRightCat
                : (document.getElementById('tc-bank-cat')?.value !== 'ALL' ? document.getElementById('tc-bank-cat').value : '');
            document.getElementById('tc-focus-category-input').value = focusCat;
        });
    }

    // 6. Tutup modal Composer / Preview saat tekan ESC atau klik backdrop
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (document.getElementById('tc-preview-modal')?.classList.contains('is-open')) {
            closeQuestionPreviewModal();
        } else if (document.getElementById('tc-composer-modal')?.classList.contains('is-open')) {
            closeTryoutComposer();
        }
    });

    ['tc-composer-modal', 'tc-preview-modal'].forEach(modalId => {
        const el = document.getElementById(modalId);
        el?.addEventListener('click', (e) => {
            if (e.target === el) {
                if (modalId === 'tc-preview-modal') closeQuestionPreviewModal();
                else closeTryoutComposer();
            }
        });
    });
});

/* ==========================================================================
   HELPER: INTEGRASI MATH-FORMATTER.JS (AMAN & IDEMPOTEN)
   ========================================================================== */
function applyMathFormatting(rootEl) {
    if (!rootEl) return;

    const targets = rootEl.matches?.('.js-math-render')
        ? [rootEl]
        : Array.from(rootEl.querySelectorAll('.js-math-render'));

    if (targets.length === 0) return;

    // 1. Jika math-formatter.js menyediakan API berbasis container/global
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

    // 2. Deteksi nama fungsi global umum dari math-formatter.js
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

/* ==========================================================================
   BAGIAN A: KONTROL ACCORDION TRYOUT, TAB KATEGORI & FILTER HALAMAN UTAMA
   ========================================================================== */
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
    const readyVal = document.getElementById('to-filter-readiness')?.value || 'ALL';

    const cards = Array.from(document.querySelectorAll('.to-group-card'));
    let visibleCount = 0;

    cards.forEach(card => {
        const matchProg  = progId === 'ALL' || String(card.dataset.programId) === String(progId);
        const matchReady = readyVal === 'ALL' || card.dataset.readiness === readyVal;

        let matchText = true;
        if (q !== '') {
            const hay  = card.dataset.search || '';
            const body = card.textContent.toLowerCase();
            matchText  = hay.includes(q) || body.includes(q);
        }

        const show = matchProg && matchReady && matchText;
        card.style.display = show ? '' : 'none';
        if (show) visibleCount++;
    });

    const counter = document.getElementById('to-search-count');
    if (counter) {
        counter.textContent = (q !== '' || progId !== 'ALL' || readyVal !== 'ALL')
            ? `${visibleCount} dari ${cards.length} Tryout`
            : '';
    }

    const emptyBox = document.getElementById('to-filter-empty');
    if (emptyBox) {
        emptyBox.style.display = (cards.length > 0 && visibleCount === 0) ? 'block' : 'none';
    }
}

function resetTryoutFilters() {
    const searchEl = document.getElementById('to-live-search');
    const progEl   = document.getElementById('to-filter-program');
    const readyEl  = document.getElementById('to-filter-readiness');
    if (searchEl) searchEl.value = '';
    if (progEl) progEl.value = 'ALL';
    if (readyEl) readyEl.value = 'ALL';
    applyTryoutFilters();
}

/* ==========================================================================
   BAGIAN B: LEPAS 1 SOAL SECARA CEPAT DARI KATEGORI TRYOUT
   ========================================================================== */
function confirmDetachQuestion(tryoutId, questionId, category, tryoutCode) {
    const submitDetach = () => {
        const form = document.getElementById('detach-question-form');
        if (!form) return;
        form.action = window.__DETACH_URL_TEMPLATE__
            .replace('__TID__', encodeURIComponent(tryoutId))
            .replace('__QID__', encodeURIComponent(questionId));
        document.getElementById('detach-focus-category').value = category || '';
        form.submit();
    };

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'warning',
            title: `Lepas Soal #${questionId}?`,
            html: `Soal ini akan dilepas dari kategori <strong>${escapeHtml(category)}</strong> pada Tryout <strong>${escapeHtml(tryoutCode)}</strong>.<br><small>Soal tidak dihapus dan tetap aman di Bank Soal.</small>`,
            showCancelButton: true,
            confirmButtonText: 'Ya, Lepas Soal',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        }).then(res => {
            if (res.isConfirmed) submitDetach();
        });
    } else if (confirm(`Lepas soal #${questionId} dari ${tryoutCode} (${category})?`)) {
        submitDetach();
    }
}

/* ==========================================================================
   BAGIAN C: MODAL TAMBAH / EDIT METADATA TRYOUT & ATURAN KUOTA KATEGORI
   ========================================================================== */
function openTryoutModalById(tryoutId) {
    const data = TRYOUTS_MAP[tryoutId] || null;
    openTryoutModal(data);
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
            <select name="rule_category[]" class="adm-input" onchange="recalcTryoutTotals()">
                ${DEFAULT_CATEGORIES.map(c => `<option value="${c}" ${c === cat ? 'selected' : ''}>${c}</option>`).join('')}
            </select>
        </td>
        <td><input type="number" name="rule_pool[]" class="adm-input rule-pool-input" value="${pool}" min="0" readonly></td>
        <td><input type="number" name="rule_quota[]" class="adm-input rule-quota-input" value="${quota}" min="1" oninput="recalcTryoutTotals()" required></td>
        <td><input type="number" name="rule_pg[]" class="adm-input" value="${pg}" min="0" required></td>
        <td>
            <select name="rule_random[]" class="adm-input">
                <option value="1" ${rand ? 'selected' : ''}>🎲 Acak</option>
                <option value="0" ${!rand ? 'selected' : ''}>🔒 Urut</option>
            </select>
        </td>
        <td><button type="button" class="btn-xs btn-danger" onclick="this.closest('tr').remove(); recalcTryoutTotals();">✕</button></td>
    `;
    tbody.appendChild(tr);
    recalcTryoutTotals();
}

function applyRulePreset(presetKey) {
    const tbody = document.getElementById('category-rules-tbody');
    if (!tbody) return;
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
    };

    const rows = presets[presetKey] || presets.skd_mini;
    rows.forEach(r => addCategoryRuleRow(r));

    const durEl = document.getElementById('to_dur');
    if (durEl) {
        if (presetKey === 'skd_full') durEl.value = 100;
        if (presetKey === 'skd_mini') durEl.value = 45;
        if (presetKey === 'mtk_stis') durEl.value = 90;
    }
}

function recalcTryoutTotals() {
    let totalPool = 0;
    let totalQuota = 0;
    document.querySelectorAll('.rule-pool-input').forEach(i => totalPool += parseInt(i.value || '0', 10));
    document.querySelectorAll('.rule-quota-input').forEach(i => totalQuota += parseInt(i.value || '0', 10));

    const poolEl  = document.getElementById('to_pool_total');
    const quotaEl = document.getElementById('to_total');
    if (poolEl) poolEl.value = totalPool;
    if (quotaEl) quotaEl.value = totalQuota;
}

function openTryoutModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-tryout',
        title: data ? `⚙️ Edit Pengaturan & Aturan Kategori: ${data.code}` : '➕ Buat Master Paket Tryout Baru',
        width: 'min(980px, 95vw)',
        confirmText: '💾 Simpan Paket & Aturan',
        didOpen: () => {
            document.getElementById('to_id').value       = data ? data.id : '';
            document.getElementById('to_code').value     = data ? data.code : '';
            document.getElementById('to_prog').value     = data ? data.program_id : (document.getElementById('to_prog')?.options[0]?.value || 1);
            document.getElementById('to_title').value    = data ? data.title : '';
            document.getElementById('to_type').value     = data ? data.type : 'full_skd';
            document.getElementById('to_dur').value      = data ? data.duration_minutes : 100;
            document.getElementById('to_inst').value     = data ? (data.instruction || '') : '';
            document.getElementById('to_active').checked = data ? Boolean(data.is_active) : true;
            document.getElementById('to_rand_cat').checked = data ? Boolean(data.is_randomized_per_category ?? true) : true;

            const tbody = document.getElementById('category-rules-tbody');
            tbody.innerHTML = '';
            if (data && Array.isArray(data.category_rules) && data.category_rules.length > 0) {
                data.category_rules.forEach(r => addCategoryRuleRow(r));
            } else {
                applyRulePreset('skd_mini');
            }
            recalcTryoutTotals();
        }
    });
}

/* ==========================================================================
   BAGIAN D: TRYOUT COMPOSER (SPLIT-SCREEN PENYUSUN SOAL DARI BANK SOAL)
   ========================================================================== */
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

    // Set header & form action
    document.getElementById('tc-tryout-code').textContent = tryout.code;
    document.getElementById('tc-tryout-meta').textContent = `${tryout.program_name} • ${tryout.duration_minutes} Menit`;
    document.getElementById('tc-modal-title').textContent = `🧩 Susun Soal: ${tryout.title}`;
    document.getElementById('tc-sync-form').action        = tryout.sync_url;

    // Reset filter kiri sesuai kategori yang diklik
    document.getElementById('tc-bank-search').value  = '';
    document.getElementById('tc-bank-chapter').value = 'ALL';
    document.getElementById('tc-bank-usage').value   = 'not_in_this';
    document.getElementById('tc-bank-cat').value     = DEFAULT_CATEGORIES.includes(targetCat) ? targetCat : 'ALL';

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
    renderComposerAll();
}

function selectComposerCategoryFocus(cat) {
    composerState.activeRightCat = cat;
    const bankCatSel = document.getElementById('tc-bank-cat');
    if (bankCatSel) {
        bankCatSel.value = (cat === 'ALL' || !DEFAULT_CATEGORIES.includes(cat)) ? 'ALL' : cat;
    }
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
        wrap.innerHTML = `<span class="text-muted" style="font-size:12px;">Belum ada aturan kategori pada tryout ini. Anda tetap dapat memilih soal dari semua kategori.</span>`;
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
    const qText   = (document.getElementById('tc-bank-search')?.value || '').trim().toLowerCase();
    const cat     = document.getElementById('tc-bank-cat')?.value || 'ALL';
    const chapter = document.getElementById('tc-bank-chapter')?.value || 'ALL';
    const usage   = document.getElementById('tc-bank-usage')?.value || 'not_in_this';
    const pickedSet = new Set(composerState.selectedIds);

    return BANK_POOL.filter(q => {
        if (cat !== 'ALL' && q.category !== cat) return false;
        if (chapter !== 'ALL' && q.chapter !== chapter) return false;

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

    // Update tombol Auto-Tarik Kekurangan Kuota
    if (autoBtn) {
        const activeCat = document.getElementById('tc-bank-cat')?.value || 'ALL';
        const metaList  = getComposerCategoryMetaList();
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
                <small class="text-muted">Coba ubah filter "Status Pemakaian" ke <strong>Semua Soal di Bank</strong> atau ubah kategori.</small>
            </div>
        `;
        return;
    }

    // Batasi render awal hingga 120 kartu agar tetap super responsif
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
                        <span class="tc-qr-chap">${escapeHtml(q.chapter)} › ${escapeHtml(q.sub_chapter)}</span>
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
        ? `<div class="to-q-empty"><small class="text-muted">Menampilkan 120 dari ${filtered.length} soal. Gunakan pencarian atau filter Bab untuk mempersempit hasil.</small></div>`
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
                <small class="text-muted">Klik tombol <strong>+ Pilih</strong> pada panel Bank Soal di sebelah kiri atau gunakan <strong>✨ Auto-Tarik</strong>.</small>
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

    const metaList = getComposerCategoryMetaList();
    const totalSel = composerState.selectedIds.length;
    const totalQuota = metaList.reduce((acc, m) => acc + m.quota, 0);
    const totalShort = metaList.reduce((acc, m) => acc + m.shortage, 0);

    if (totalShort > 0) {
        summaryEl.innerHTML = `Total Terpilih: <strong>${totalSel}</strong> soal • Kuota Tampil: <strong>${totalQuota}</strong> • <span class="text-amber">⚠️ Masih kurang ${totalShort} soal untuk memenuhi seluruh kuota</span>`;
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

    // Ambil indeks soal yang tampil pada konteks kanan saat ini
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
    const activeCat = document.getElementById('tc-bank-cat')?.value || 'ALL';
    const metaList  = getComposerCategoryMetaList();
    const targetMeta = activeCat !== 'ALL'
        ? metaList.find(m => m.category === activeCat)
        : metaList.find(m => m.shortage > 0);

    if (!targetMeta || targetMeta.shortage <= 0) return;

    const pickedSet = new Set(composerState.selectedIds);
    const chapter   = document.getElementById('tc-bank-chapter')?.value || 'ALL';

    // Prioritaskan soal Bank Umum (belum dipakai tryout lain), lalu sisanya yang belum masuk tryout ini
    const candidates = BANK_POOL.filter(q => {
        if (q.category !== targetMeta.category) return false;
        if (chapter !== 'ALL' && q.chapter !== chapter) return false;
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
   BAGIAN E: MODAL PRATINJAU DETAIL SOAL (DENGAN MATH FORMATTER)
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
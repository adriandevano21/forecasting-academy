/* ==========================================================================
   MANAJEMEN MATERI (TABS, SEARCH BUTTON, SELECT2, TABLE SORTING, DURASI H:M:S)
   ========================================================================== */

const matState = {
    activeTab: 'all',
    searchQuery: '',
    category: 'all',
    mentor: 'all',
    preview: 'all',
    sortKey: 'id',
    sortType: 'number',
    sortDir: 'asc' // 'asc' | 'desc'
};

document.addEventListener('DOMContentLoaded', () => {
    initMaterialToolbarSelect2();
    initMaterialTabs();
    initMaterialSearch();
    initMaterialTableSorting();
    applyMaterialView();
});

/* --------------------------------------------------------------------------
   1. INISIALISASI SELECT2 PADA FILTER TOOLBAR
   -------------------------------------------------------------------------- */
function initMaterialToolbarSelect2() {
    if (typeof window.jQuery === 'undefined' || !window.jQuery.fn.select2) {
        bindPlainFilterEvents();
        return;
    }

    const $ = window.jQuery;
    const $filters = $('.mat-select2-filter');

    $filters.each(function () {
        const $el = $(this);
        $el.select2({
            width: '100%',
            placeholder: $el.data('placeholder') || 'Pilih...',
            language: {
                noResults: () => 'Data tidak ditemukan',
                searching: () => 'Mencari...'
            }
        });
    });

    $('#mat-filter-category').on('change', function () {
        matState.category = String($(this).val() || 'all').toLowerCase();
        applyMaterialView();
    });

    $('#mat-filter-mentor').on('change', function () {
        matState.mentor = String($(this).val() || 'all').toLowerCase();
        applyMaterialView();
    });

    $('#mat-filter-preview').on('change', function () {
        matState.preview = String($(this).val() || 'all');
        applyMaterialView();
    });
}

function bindPlainFilterEvents() {
    document.getElementById('mat-filter-category')?.addEventListener('change', (e) => {
        matState.category = String(e.target.value || 'all').toLowerCase();
        applyMaterialView();
    });
    document.getElementById('mat-filter-mentor')?.addEventListener('change', (e) => {
        matState.mentor = String(e.target.value || 'all').toLowerCase();
        applyMaterialView();
    });
    document.getElementById('mat-filter-preview')?.addEventListener('change', (e) => {
        matState.preview = String(e.target.value || 'all');
        applyMaterialView();
    });
}

/* --------------------------------------------------------------------------
   2. TAB PEMISAH (SEMUA / VIDEO / MODUL PDF / RANGKUMAN)
   -------------------------------------------------------------------------- */
function initMaterialTabs() {
    const tabButtons = document.querySelectorAll('.mat-tab-btn[data-mat-tab]');
    tabButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            matState.activeTab = btn.dataset.matTab || 'all';
            tabButtons.forEach((b) => {
                const isActive = b === btn;
                b.classList.toggle('is-active', isActive);
                b.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            applyMaterialView();
        });
    });
}

/* --------------------------------------------------------------------------
   3. PENCARIAN DENGAN TOMBOL CARI & ENTER
   -------------------------------------------------------------------------- */
function initMaterialSearch() {
    const form = document.getElementById('mat-search-form');
    const input = document.getElementById('mat-search-input');
    const btnSearch = document.getElementById('mat-search-btn');
    const btnClear = document.getElementById('mat-search-clear');

    const runSearch = () => {
        matState.searchQuery = (input?.value || '').trim().toLowerCase();
        if (btnClear) {
            btnClear.style.display = matState.searchQuery ? 'inline-flex' : 'none';
        }
        applyMaterialView();
    };

    form?.addEventListener('submit', (e) => {
        e.preventDefault();
        runSearch();
    });

    btnSearch?.addEventListener('click', (e) => {
        e.preventDefault();
        runSearch();
    });

    input?.addEventListener('input', () => {
        const val = (input.value || '').trim();
        if (btnClear) btnClear.style.display = val ? 'inline-flex' : 'none';
        // Jika pengguna mengosongkan input, otomatis tampilkan kembali semua data
        if (val === '' && matState.searchQuery !== '') {
            runSearch();
        }
    });

    btnClear?.addEventListener('click', () => {
        if (input) {
            input.value = '';
            input.focus();
        }
        runSearch();
    });
}

/* --------------------------------------------------------------------------
   4. SORTING KOLOM TABEL (ASC / DESC)
   -------------------------------------------------------------------------- */
function initMaterialTableSorting() {
    const headers = document.querySelectorAll('#materials-table th.mat-th-sort');

    headers.forEach((th) => {
        const trigger = th.querySelector('.mat-sort-trigger');
        if (!trigger) return;

        trigger.addEventListener('click', () => {
            const key = th.dataset.sortKey;
            const type = th.dataset.sortType || 'string';

            if (matState.sortKey === key) {
                matState.sortDir = matState.sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                matState.sortKey = key;
                matState.sortType = type;
                matState.sortDir = 'asc';
            }

            updateSortHeaderIcons();
            sortMaterialRows();
        });
    });

    updateSortHeaderIcons();
}

function updateSortHeaderIcons() {
    const headers = document.querySelectorAll('#materials-table th.mat-th-sort');
    headers.forEach((th) => {
        const isCurrent = th.dataset.sortKey === matState.sortKey;
        const iconEl = th.querySelector('.mat-sort-icon');

        th.classList.toggle('is-sorted', isCurrent);
        th.setAttribute('aria-sort', isCurrent ? (matState.sortDir === 'asc' ? 'ascending' : 'descending') : 'none');

        if (iconEl) {
            iconEl.textContent = isCurrent ? (matState.sortDir === 'asc' ? '↑' : '↓') : '↕';
        }
    });
}

function getRowSortValue(row, key, type) {
    let raw = '';
    if (key === 'category') {
        raw = row.dataset.categorySort || row.dataset.category || '';
    } else {
        raw = row.dataset[key] || '';
    }

    if (type === 'number') {
        return Number(raw) || 0;
    }
    return String(raw).toLowerCase();
}

function sortMaterialRows() {
    const tbody = document.getElementById('materials-tbody');
    if (!tbody) return;

    const rows = Array.from(tbody.querySelectorAll('tr.mat-row'));
    const emptyRow = document.getElementById('mat-empty-row');
    const dirFactor = matState.sortDir === 'asc' ? 1 : -1;

    rows.sort((a, b) => {
        const valA = getRowSortValue(a, matState.sortKey, matState.sortType);
        const valB = getRowSortValue(b, matState.sortKey, matState.sortType);

        if (matState.sortType === 'number') {
            if (valA !== valB) return (valA - valB) * dirFactor;
        } else {
            const cmp = valA.localeCompare(valB, 'id', { numeric: true, sensitivity: 'base' });
            if (cmp !== 0) return cmp * dirFactor;
        }

        // Tie-breaker berdasarkan ID
        return (Number(a.dataset.id) - Number(b.dataset.id)) * dirFactor;
    });

    rows.forEach((row) => tbody.appendChild(row));
    if (emptyRow) tbody.appendChild(emptyRow);
}

/* --------------------------------------------------------------------------
   5. PENERAPAN FILTER GABUNGAN (TAB + SEARCH + SELECT2 + COUNTER)
   -------------------------------------------------------------------------- */
function applyMaterialView() {
    const rows = Array.from(document.querySelectorAll('#materials-tbody tr.mat-row'));
    const emptyRow = document.getElementById('mat-empty-row');
    const counterEl = document.getElementById('mat-visible-counter');

    const totalAll = rows.length;
    let visibleCount = 0;

    // Hitung jumlah per tab sesuai filter aktif (search, kategori, mentor, preview)
    const tabCounts = { all: 0, video: 0, pdf: 0, text: 0 };

    rows.forEach((row) => {
        const rowType = row.dataset.type || 'video';
        const rowCat = row.dataset.category || '';
        const rowMentor = row.dataset.mentor || '';
        const rowPreview = row.dataset.preview || '0';
        const rowSearch = row.dataset.search || '';

        const matchSearch = !matState.searchQuery || rowSearch.includes(matState.searchQuery);
        const matchCat = matState.category === 'all' || rowCat === matState.category;
        const matchMentor = matState.mentor === 'all' || rowMentor === matState.mentor;
        const matchPreview = matState.preview === 'all' || rowPreview === matState.preview;

        const passCommonFilters = matchSearch && matchCat && matchMentor && matchPreview;

        if (passCommonFilters) {
            tabCounts.all++;
            if (Object.prototype.hasOwnProperty.call(tabCounts, rowType)) {
                tabCounts[rowType]++;
            }
        }

        const matchTab = matState.activeTab === 'all' || rowType === matState.activeTab;
        const shouldShow = passCommonFilters && matchTab;

        row.style.display = shouldShow ? '' : 'none';
        if (shouldShow) visibleCount++;
    });

    // Update badge angka pada masing-masing tab
    Object.entries(tabCounts).forEach(([tabKey, cnt]) => {
        const badge = document.querySelector(`.mat-tab-count[data-tab-count="${tabKey}"]`);
        if (badge) badge.textContent = cnt;
    });

    if (emptyRow) {
        emptyRow.style.display = visibleCount === 0 ? '' : 'none';
    }

    if (counterEl) {
        counterEl.innerHTML = `Menampilkan <strong>${visibleCount}</strong> dari <strong>${totalAll}</strong> materi`;
    }

    sortMaterialRows();
}

function resetMaterialFilters() {
    matState.activeTab = 'all';
    matState.searchQuery = '';
    matState.category = 'all';
    matState.mentor = 'all';
    matState.preview = 'all';
    matState.sortKey = 'id';
    matState.sortType = 'number';
    matState.sortDir = 'asc';

    // Reset input pencarian
    const searchInput = document.getElementById('mat-search-input');
    const clearBtn = document.getElementById('mat-search-clear');
    if (searchInput) searchInput.value = '';
    if (clearBtn) clearBtn.style.display = 'none';

    // Reset tab aktif
    document.querySelectorAll('.mat-tab-btn[data-mat-tab]').forEach((btn) => {
        const isAll = btn.dataset.matTab === 'all';
        btn.classList.toggle('is-active', isAll);
        btn.setAttribute('aria-selected', isAll ? 'true' : 'false');
    });

    // Reset dropdown Select2
    if (typeof window.jQuery !== 'undefined' && window.jQuery.fn.select2) {
        window.jQuery('#mat-filter-category').val('all').trigger('change.select2');
        window.jQuery('#mat-filter-mentor').val('all').trigger('change.select2');
        window.jQuery('#mat-filter-preview').val('all').trigger('change.select2');
    } else {
        ['mat-filter-category', 'mat-filter-mentor', 'mat-filter-preview'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.value = 'all';
        });
    }

    updateSortHeaderIcons();
    applyMaterialView();
}

/* --------------------------------------------------------------------------
   6. MODAL TAMBAH / EDIT MATERI (SELECT2 + DURASI JAM/MENIT/DETIK)
   -------------------------------------------------------------------------- */
function openMaterialModalById(id) {
    const map = window.__MATERIALS_MAP__ || {};
    const data = map[id] || map[String(id)] || null;
    openMaterialModal(data);
}

function openMaterialModal(data = null) {
    openSwalFormModal({
        templateId: 'tpl-modal-material',
        title: data ? `✏️ Edit Materi: ${data.title}` : '➕ Tambah Video Materi / Modul Baru',
        width: 'min(740px, 95vw)',
        confirmText: '💾 Simpan Materi',
        didOpen: (popup) => {
            const root = popup || document.querySelector('.swal2-popup') || document;
            const byId = (id) => root.querySelector(`#${id}`) || document.getElementById(id);

            const idEl      = byId('mat_id');
            const topicSel  = byId('mat_topic');
            const instSel   = byId('mat_inst');
            const catEl     = byId('mat_category');
            const chapEl    = byId('mat_chapter');
            const subChapEl = byId('mat_sub_chapter');
            const titleEl   = byId('mat_title');
            const typeSel   = byId('mat_type');
            const urlEl     = byId('mat_url');
            const urlTestEl = byId('mat_url_test');
            const freeEl    = byId('mat_free');

            if (idEl) idEl.value = data ? data.id : '';
            if (instSel) instSel.value = data ? (data.instructor_id || '') : '';
            if (titleEl) titleEl.value = data ? data.title : '';
            if (typeSel) typeSel.value = data ? (data.type || 'video') : (matState.activeTab !== 'all' ? matState.activeTab : 'video');
            if (urlEl) urlEl.value = data ? data.content_url : '';
            if (freeEl) freeEl.checked = data ? Boolean(Number(data.is_free_preview)) : false;

            const syncTopicFields = () => {
                if (!topicSel) return;
                if (typeof window.syncTopicMetadata === 'function') {
                    window.syncTopicMetadata(topicSel, 'mat_category', 'mat_chapter', 'mat_sub_chapter');
                } else {
                    const opt = topicSel.options[topicSel.selectedIndex];
                    if (opt) {
                        if (catEl) catEl.value = opt.dataset.category || 'TIU';
                        if (chapEl) chapEl.value = opt.dataset.chapter || '';
                        if (subChapEl) subChapEl.value = opt.dataset.subchapter || '';
                    }
                }
            };

            if (data && topicSel) {
                topicSel.value = String(data.topic_id || '');
                if (catEl) catEl.value = data.category || 'TIU';
                if (chapEl) chapEl.value = data.chapter || '';
                if (subChapEl) subChapEl.value = data.sub_chapter || '';
            } else if (topicSel && topicSel.options.length > 0) {
                topicSel.selectedIndex = 0;
                syncTopicFields();
            }

            // Inisialisasi Durasi (Jam, Menit, Detik -> hidden mat_dur)
            const initialDuration = data ? Math.max(0, Number(data.duration || 0)) : 900;
            initModalDurationControls(root, initialDuration);

            // Live tombol tes tautan URL
            const syncUrlPreview = () => {
                if (!urlEl || !urlTestEl) return;
                const v = (urlEl.value || '').trim();
                const isValid = /^https?:\/\/.+/i.test(v);
                urlTestEl.style.display = isValid ? 'inline' : 'none';
                urlTestEl.href = isValid ? v : '#';
            };
            syncUrlPreview();
            urlEl?.addEventListener('input', syncUrlPreview);

            // Inisialisasi Select2 di dalam SweetAlert2 Modal
            initModalSelect2(root, topicSel, instSel, typeSel, syncTopicFields);
        }
    });
}

function initModalDurationControls(root, initialSeconds) {
    const byId = (id) => root.querySelector(`#${id}`) || document.getElementById(id);

    const hiddenDur = byId('mat_dur');
    const hInput    = byId('mat_dur_h');
    const mInput    = byId('mat_dur_m');
    const sInput    = byId('mat_dur_s');
    const previewEl = byId('mat_dur_preview');
    const formEl    = byId('mat-modal-form');

    const pad2 = (n) => String(Math.max(0, Math.floor(n))).padStart(2, '0');

    const setFromSeconds = (totalSec) => {
        const clean = Math.max(0, Math.floor(Number(totalSec) || 0));
        const h = Math.floor(clean / 3600);
        const m = Math.floor((clean % 3600) / 60);
        const s = clean % 60;

        if (hInput) hInput.value = h;
        if (mInput) mInput.value = m;
        if (sInput) sInput.value = s;
        if (hiddenDur) hiddenDur.value = clean;
        if (previewEl) {
            previewEl.textContent = `${pad2(h)}:${pad2(m)}:${pad2(s)} (${clean} dtk)`;
        }
    };

    const syncToHidden = (normalizeInputs = false) => {
        const h = Math.max(0, parseInt(hInput?.value || '0', 10) || 0);
        const m = Math.max(0, parseInt(mInput?.value || '0', 10) || 0);
        const s = Math.max(0, parseInt(sInput?.value || '0', 10) || 0);
        const total = (h * 3600) + (m * 60) + s;

        if (hiddenDur) hiddenDur.value = total;

        const normH = Math.floor(total / 3600);
        const normM = Math.floor((total % 3600) / 60);
        const normS = total % 60;

        if (normalizeInputs) {
            if (hInput) hInput.value = normH;
            if (mInput) mInput.value = normM;
            if (sInput) sInput.value = normS;
        }

        if (previewEl) {
            previewEl.textContent = `${pad2(normH)}:${pad2(normM)}:${pad2(normS)} (${total} dtk)`;
        }
    };

    setFromSeconds(initialSeconds);

    [hInput, mInput, sInput].forEach((inp) => {
        if (!inp) return;
        inp.addEventListener('input', () => syncToHidden(false));
        inp.addEventListener('change', () => syncToHidden(true));
        inp.addEventListener('blur', () => syncToHidden(true));
    });

    root.querySelectorAll('.mat-preset-btn[data-preset-sec]').forEach((btn) => {
        btn.addEventListener('click', () => {
            setFromSeconds(Number(btn.dataset.presetSec || 0));
        });
    });

    formEl?.addEventListener('submit', () => syncToHidden(true));
}

function initModalSelect2(root, topicSel, instSel, typeSel, syncTopicFields) {
    if (typeof window.jQuery === 'undefined' || !window.jQuery.fn.select2) {
        topicSel?.addEventListener('change', syncTopicFields);
        return;
    }

    const $ = window.jQuery;
    const $popup = $(root);

    const escapeHtml = (str) => String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

    // 1. Select2 untuk Sub-Bab (Topic) dengan tampilan Kategori + Sub-Bab + Bab
    if (topicSel) {
        const $topic = $(topicSel);
        if ($topic.hasClass('select2-hidden-accessible')) $topic.select2('destroy');

        $topic.select2({
            dropdownParent: $popup,
            width: '100%',
            placeholder: 'Cari sub-bab, bab, atau kategori...',
            language: {
                noResults: () => 'Sub-bab tidak ditemukan'
            },
            templateResult: (state) => {
                if (!state.id || !state.element) return state.text;
                const el = state.element;
                const cat = el.dataset.category || '';
                const chap = el.dataset.chapter || '';
                const sub = el.dataset.subchapter || state.text;

                return $(`
                    <div class="mat-s2-topic-opt">
                        <div class="mat-s2-topic-top">
                            ${cat ? `<span class="mat-s2-cat-pill">${escapeHtml(cat)}</span>` : ''}
                            <span class="mat-s2-topic-name">${escapeHtml(sub)}</span>
                        </div>
                        ${chap ? `<div class="mat-s2-topic-chapter">Bab: ${escapeHtml(chap)}</div>` : ''}
                    </div>
                `);
            },
            templateSelection: (state) => {
                if (!state.id || !state.element) return state.text;
                const el = state.element;
                const cat = el.dataset.category || '';
                const sub = el.dataset.subchapter || state.text;
                return cat ? `[${cat}] ${sub}` : sub;
            }
        });

        $topic.on('change', syncTopicFields);
    }

    // 2. Select2 untuk Mentor Pengajar
    if (instSel) {
        const $inst = $(instSel);
        if ($inst.hasClass('select2-hidden-accessible')) $inst.select2('destroy');

        $inst.select2({
            dropdownParent: $popup,
            width: '100%',
            placeholder: 'Cari nama mentor...',
            language: {
                noResults: () => 'Mentor tidak ditemukan'
            }
        });
    }

    // 3. Select2 untuk Tipe Konten
    if (typeSel) {
        const $type = $(typeSel);
        if ($type.hasClass('select2-hidden-accessible')) $type.select2('destroy');

        $type.select2({
            dropdownParent: $popup,
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }
}
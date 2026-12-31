/* ==========================================================================
   KURIKULUM INTERAKTIF — AJAX CRUD, SELECT2 & MULTI-ROW BULK BUILDER
   Lokasi: public/assets-dashboard/admin/js/features/curriculum.js
   ========================================================================== */

(function () {
    'use strict';

    const cfg = window.__CURRICULUM_CONFIG__ || {};
    const ROUTES = cfg.routes || {};
    const CSRF = cfg.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';

    const state = {
        activeTab: 'programs',
        topicView: 'grouped', // 'grouped' | 'table'
        bulkEntity: 'topics', // 'programs' | 'subjects' | 'topics'
        bulkRowSeq: 0,
        data: {
            programs: [],
            subjects: [],
            topics: [],
            categories: ['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'],
            chapters: [],
            stats: {}
        },
        selected: {
            programs: new Set(),
            subjects: new Set(),
            topics: new Set()
        },
        openChapters: new Set()
    };

    // =========================================================================
    // 1. UTILITAS DASAR (ESCAPE, TOAST, FETCH AJAX, SELECT2 HELPER)
    // =========================================================================
    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function catClass(code) {
        const clean = String(code || 'tiu').toLowerCase().replace(/[^a-z0-9]/g, '');
        return `cat-${clean || 'tiu'}`;
    }

    function setSyncState(loading) {
        const badge = document.getElementById('cur-sync-indicator');
        if (!badge) return;
        badge.classList.toggle('is-loading', Boolean(loading));
        badge.innerHTML = loading
            ? '<span class="cur-live-dot"></span><span>Menyinkronkan...</span>'
            : '<span class="cur-live-dot"></span><span>AJAX Aktif</span>';
    }

    function showToast(message, type = 'success') {
        const stack = document.getElementById('cur-toast-stack');
        if (!stack) return;
        const icon = type === 'success' ? '✅' : (type === 'error' ? '❌' : '⚠️');
        const el = document.createElement('div');
        el.className = `cur-toast is-${type}`;
        el.innerHTML = `<span>${icon}</span><span>${esc(message)}</span>`;
        stack.appendChild(el);
        setTimeout(() => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(8px)';
            el.style.transition = 'all 0.2s ease';
            setTimeout(() => el.remove(), 220);
        }, 3600);
    }

    async function confirmAction(title, text) {
        if (typeof window.Swal !== 'undefined') {
            const res = await window.Swal.fire({
                title,
                text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#e11d48',
                cancelButtonColor: '#64748b',
                reverseButtons: true
            });
            return Boolean(res.isConfirmed);
        }
        return window.confirm(`${title}\n${text}`);
    }

    async function apiFetch(url, options = {}) {
        const headers = Object.assign(
            {
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            options.headers || {}
        );

        const res = await fetch(url, Object.assign({}, options, { headers }));
        let json = null;
        try {
            json = await res.json();
        } catch (e) {
            json = null;
        }

        if (!res.ok || (json && json.success === false)) {
            let errMsg = json?.message || `Terjadi kesalahan server (HTTP ${res.status}).`;
            if (json?.errors && typeof json.errors === 'object') {
                const firstKey = Object.keys(json.errors)[0];
                if (firstKey && Array.isArray(json.errors[firstKey])) {
                    errMsg = json.errors[firstKey][0];
                }
            }
            throw new Error(errMsg);
        }

        return json || { success: true };
    }

    function hasSelect2() {
        return typeof window.jQuery !== 'undefined' && typeof window.jQuery.fn.select2 === 'function';
    }

    function initSelect2(selectorOrEl, opts = {}) {
        if (!hasSelect2()) return;
        const $el = window.jQuery(selectorOrEl);
        if (!$el.length) return;
        if ($el.hasClass('select2-hidden-accessible')) {
            $el.select2('destroy');
        }
        $el.select2(Object.assign({
            width: '100%',
            language: {
                noResults: () => 'Tidak ditemukan — ketik untuk mencari'
            }
        }, opts));
    }

    function populateSelectOptions(selectEl, items, selectedValue = '', includeAllLabel = null) {
        if (!selectEl) return;
        let html = '';
        if (includeAllLabel !== null) {
            html += `<option value="all">${esc(includeAllLabel)}</option>`;
        }
        items.forEach(item => {
            const val = String(item.value ?? '');
            const isSel = String(selectedValue ?? '') === val ? ' selected' : '';
            const extra = item.data ? Object.entries(item.data).map(([k, v]) => ` data-${k}="${esc(v)}"`).join('') : '';
            html += `<option value="${esc(val)}"${extra}${isSel}>${esc(item.label)}</option>`;
        });
        selectEl.innerHTML = html;
    }

    // =========================================================================
    // 2. SINKRONISASI STATE & RENDER SELURUH KOMPONEN
    // =========================================================================
    function applyPayload(payload, preserveSelection = false) {
        if (!payload) return;
        state.data = {
            programs: Array.isArray(payload.programs) ? payload.programs : [],
            subjects: Array.isArray(payload.subjects) ? payload.subjects : [],
            topics: Array.isArray(payload.topics) ? payload.topics : [],
            categories: Array.isArray(payload.categories) && payload.categories.length
                ? payload.categories
                : ['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'],
            chapters: Array.isArray(payload.chapters) ? payload.chapters : [],
            stats: payload.stats || {}
        };

        if (!preserveSelection) {
            state.selected.programs.clear();
            state.selected.subjects.clear();
            state.selected.topics.clear();
        } else {
            const validProg = new Set(state.data.programs.map(p => Number(p.id)));
            const validSubj = new Set(state.data.subjects.map(s => Number(s.id)));
            const validTop  = new Set(state.data.topics.map(t => Number(t.id)));
            state.selected.programs = new Set([...state.selected.programs].filter(id => validProg.has(id)));
            state.selected.subjects = new Set([...state.selected.subjects].filter(id => validSubj.has(id)));
            state.selected.topics   = new Set([...state.selected.topics].filter(id => validTop.has(id)));
        }

        renderStats();
        refreshFilterDropdowns();
        renderPrograms();
        renderSubjects();
        renderTopics();
    }

    async function refreshFromServer(silent = false) {
        setSyncState(true);
        try {
            const res = await apiFetch(ROUTES.data, { method: 'GET' });
            applyPayload(res.data, true);
            if (!silent) showToast('Data kurikulum berhasil disinkronkan!', 'success');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            setSyncState(false);
        }
    }

    function renderStats() {
        const s = state.data.stats || {};
        const setTxt = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = val;
        };

        setTxt('stat-total-programs', s.total_programs ?? state.data.programs.length);
        setTxt('stat-home-programs', `${s.homepage_programs ?? 0} tampil di beranda`);
        setTxt('stat-total-subjects', s.total_subjects ?? state.data.subjects.length);
        setTxt('stat-disp-subjects', `${s.displayed_subjects ?? 0} mata uji aktif`);
        setTxt('stat-total-topics', s.total_topics ?? state.data.topics.length);
        setTxt('stat-total-chapters', `Tersebar di ${s.total_chapters ?? 0} bab`);
        setTxt('stat-total-questions', `${s.total_questions ?? 0} Soal`);
        setTxt('stat-total-materials', `& ${s.total_materials ?? 0} materi terhubung`);

        setTxt('tab-count-programs', s.total_programs ?? state.data.programs.length);
        setTxt('tab-count-subjects', s.total_subjects ?? state.data.subjects.length);
        setTxt('tab-count-topics', s.total_topics ?? state.data.topics.length);
    }

    function refreshFilterDropdowns() {
        const progOpts = state.data.programs.map(p => ({ value: p.id, label: p.name }));
        const catOpts  = state.data.categories.map(c => ({ value: c, label: c }));
        const subjOpts = state.data.subjects.map(s => ({
            value: s.id,
            label: `[${s.code}] ${s.name}${s.program_name ? ` — ${s.program_name}` : ''}`
        }));
        const chapOpts = state.data.chapters.map(c => ({ value: c, label: c }));

        const updateFilterSelect = (id, opts, allLabel) => {
            const el = document.getElementById(id);
            if (!el) return;
            const prev = el.value || 'all';
            populateSelectOptions(el, opts, prev, allLabel);
            if (![...el.options].some(o => o.value === prev)) {
                el.value = 'all';
            }
            initSelect2(el, { minimumResultsForSearch: opts.length > 6 ? 0 : 8 });
        };

        initSelect2('#filter-prog-home', { minimumResultsForSearch: Infinity });
        updateFilterSelect('filter-subj-program', progOpts, 'Semua Program');
        updateFilterSelect('filter-subj-code', catOpts, 'Semua Kode');
        updateFilterSelect('filter-topic-subject', subjOpts, 'Semua Mata Uji');
        updateFilterSelect('filter-topic-category', catOpts, 'Semua Kategori');
        updateFilterSelect('filter-topic-chapter', chapOpts, 'Semua Bab');
    }

    // =========================================================================
    // 3. TAB & DRILL-DOWN NAVIGASI
    // =========================================================================
    window.switchCurriculumTab = function (tabName) {
        state.activeTab = tabName;
        document.querySelectorAll('.cur-tab-btn').forEach(btn => {
            const active = btn.dataset.curTab === tabName;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        document.querySelectorAll('.cur-pane').forEach(pane => {
            pane.classList.toggle('is-active', pane.id === `cur-pane-${tabName}`);
        });
    };

    window.drillToSubjects = function (programId) {
        window.switchCurriculumTab('subjects');
        const el = document.getElementById('filter-subj-program');
        if (el) {
            el.value = String(programId);
            if (hasSelect2()) window.jQuery(el).trigger('change');
            else renderSubjects();
        }
    };

    window.drillToTopics = function (subjectId) {
        window.switchCurriculumTab('topics');
        const el = document.getElementById('filter-topic-subject');
        if (el) {
            el.value = String(subjectId);
            if (hasSelect2()) window.jQuery(el).trigger('change');
            else renderTopics();
        }
    };

    // =========================================================================
    // 4. RENDER TABEL PROGRAM, MATA UJI, & BAB/SUB-BAB
    // =========================================================================
    function getFilteredPrograms() {
        const kw = (document.getElementById('filter-prog-search')?.value || '').trim().toLowerCase();
        const home = document.getElementById('filter-prog-home')?.value || 'all';

        return state.data.programs.filter(p => {
            const matchHome = home === 'all' || String(p.show_on_homepage ? 1 : 0) === home;
            const hay = `${p.name} ${p.badge_text || ''} ${p.description || ''} ${p.custom_stat_label || ''}`.toLowerCase();
            return matchHome && (!kw || hay.includes(kw));
        });
    }

    function renderPrograms() {
        const tbody = document.getElementById('tbody-programs');
        if (!tbody) return;
        const rows = getFilteredPrograms();

        if (!rows.length) {
            tbody.innerHTML = `
                <tr class="cur-empty-row">
                    <td colspan="7">
                        <div class="cur-empty-box">
                            <div class="cur-empty-ic">🎓</div>
                            <h4>Belum ada data Program yang cocok</h4>
                            <p>Ubah filter pencarian atau tambahkan Program baru.</p>
                        </div>
                    </td>
                </tr>`;
        } else {
            tbody.innerHTML = rows.map(pr => {
                const checked = state.selected.programs.has(pr.id);
                return `
                    <tr class="${checked ? 'is-selected' : ''}">
                        <td class="col-chk" data-label="Pilih">
                            <input type="checkbox" class="cur-chk" ${checked ? 'checked' : ''}
                                onchange="toggleRowSelection('programs', ${pr.id}, this.checked)">
                        </td>
                        <td class="col-sort" data-label="Urutan">
                            <span class="cur-sort-pill">#${pr.sort_order}</span>
                        </td>
                        <td class="cur-td-stack" data-label="Program">
                            <div class="cur-title-cell">
                                <strong>${esc(pr.name)}</strong>
                                ${pr.badge_text ? `<span class="cur-badge cur-badge-indigo" style="margin-top:4px">${esc(pr.badge_text)}</span>` : ''}
                            </div>
                        </td>
                        <td class="cur-td-stack" data-label="Deskripsi">
                            <span>${pr.description ? esc(pr.description) : '<span class="cur-sub-text">—</span>'}</span>
                            ${pr.custom_stat_label ? `<span class="cur-badge cur-badge-blue" style="margin-top:4px">📊 ${esc(pr.custom_stat_label)}</span>` : ''}
                        </td>
                        <td data-label="Relasi">
                            <div class="cur-rel-chips">
                                <button type="button" class="cur-link-chip" onclick="drillToSubjects(${pr.id})" title="Lihat Mata Uji pada program ini">
                                    📘 ${pr.subjects_count} Mapel
                                </button>
                                <span class="cur-badge cur-badge-slate">📝 ${pr.tryouts_count} TO</span>
                            </div>
                        </td>
                        <td data-label="Beranda">
                            <button type="button" class="cur-toggle-btn ${pr.show_on_homepage ? 'is-on' : 'is-off'}"
                                onclick="ajaxToggleStatus('programs', ${pr.id}, 'show_on_homepage', this)">
                                <span class="cur-toggle-dot"></span>
                                <span>${pr.show_on_homepage ? 'Tampil' : 'Sembunyi'}</span>
                            </button>
                        </td>
                        <td class="col-act" data-label="Aksi">
                            <div class="cur-row-actions">
                                <button type="button" class="cur-icon-btn is-edit" onclick="openProgramModal(${pr.id})">✏️ Edit</button>
                                <button type="button" class="cur-icon-btn is-del" onclick="ajaxDeleteItem('programs', ${pr.id}, '${esc(pr.name)}')">Hapus</button>
                            </div>
                        </td>
                    </tr>`;
            }).join('');
        }

        const foot = document.getElementById('foot-info-programs');
        if (foot) foot.textContent = `Menampilkan ${rows.length} dari ${state.data.programs.length} program utama`;
        updateBulkBar('programs', rows);
    }

    function getFilteredSubjects() {
        const kw   = (document.getElementById('filter-subj-search')?.value || '').trim().toLowerCase();
        const prog = document.getElementById('filter-subj-program')?.value || 'all';
        const code = document.getElementById('filter-subj-code')?.value || 'all';

        return state.data.subjects.filter(s => {
            const matchProg = prog === 'all' || String(s.program_id) === prog;
            const matchCode = code === 'all' || String(s.code).toUpperCase() === code.toUpperCase();
            const hay = `${s.code} ${s.name} ${s.program_name || ''}`.toLowerCase();
            return matchProg && matchCode && (!kw || hay.includes(kw));
        });
    }

    function renderSubjects() {
        const tbody = document.getElementById('tbody-subjects');
        if (!tbody) return;
        const rows = getFilteredSubjects();

        if (!rows.length) {
            tbody.innerHTML = `
                <tr class="cur-empty-row">
                    <td colspan="7">
                        <div class="cur-empty-box">
                            <div class="cur-empty-ic">📚</div>
                            <h4>Belum ada Mata Uji yang cocok</h4>
                            <p>Sesuaikan filter atau klik "+ Tambah Mata Uji" / "Tambah Multi-Row".</p>
                        </div>
                    </td>
                </tr>`;
        } else {
            tbody.innerHTML = rows.map(sb => {
                const checked = state.selected.subjects.has(sb.id);
                return `
                    <tr class="${checked ? 'is-selected' : ''}">
                        <td class="col-chk" data-label="Pilih">
                            <input type="checkbox" class="cur-chk" ${checked ? 'checked' : ''}
                                onchange="toggleRowSelection('subjects', ${sb.id}, this.checked)">
                        </td>
                        <td class="cur-td-stack" data-label="Mata Uji">
                            <div class="cur-title-cell">
                                <span class="cur-cat-badge ${catClass(sb.code)}">${esc(sb.code)}</span>
                                <strong style="margin-top:4px">${esc(sb.name)}</strong>
                            </div>
                        </td>
                        <td data-label="Program">
                            <span class="cur-badge cur-badge-slate">${esc(sb.program_name || 'Tanpa Program')}</span>
                        </td>
                        <td data-label="Passing Grade">
                            <span class="cur-pg-pill">PG ${sb.passing_grade}</span>
                        </td>
                        <td data-label="Sub-Bab">
                            <button type="button" class="cur-link-chip" onclick="drillToTopics(${sb.id})" title="Lihat daftar Bab & Sub-Bab">
                                🗂️ ${sb.topics_count} Sub-Bab
                            </button>
                        </td>
                        <td data-label="Status">
                            <button type="button" class="cur-toggle-btn ${sb.is_displayed ? 'is-on' : 'is-off'}"
                                onclick="ajaxToggleStatus('subjects', ${sb.id}, 'is_displayed', this)">
                                <span class="cur-toggle-dot"></span>
                                <span>${sb.is_displayed ? 'Aktif' : 'Sembunyi'}</span>
                            </button>
                        </td>
                        <td class="col-act" data-label="Aksi">
                            <div class="cur-row-actions">
                                <button type="button" class="cur-icon-btn is-edit" onclick="openSubjectModal(${sb.id})">✏️ Edit</button>
                                <button type="button" class="cur-icon-btn is-del" onclick="ajaxDeleteItem('subjects', ${sb.id}, '${esc(sb.name)}')">Hapus</button>
                            </div>
                        </td>
                    </tr>`;
            }).join('');
        }

        const foot = document.getElementById('foot-info-subjects');
        if (foot) foot.textContent = `Menampilkan ${rows.length} dari ${state.data.subjects.length} mata uji`;
        updateBulkBar('subjects', rows);
    }

    function getFilteredTopics() {
        const kw   = (document.getElementById('filter-topic-search')?.value || '').trim().toLowerCase();
        const subj = document.getElementById('filter-topic-subject')?.value || 'all';
        const cat  = document.getElementById('filter-topic-category')?.value || 'all';
        const chap = document.getElementById('filter-topic-chapter')?.value || 'all';

        return state.data.topics.filter(t => {
            const matchSubj = subj === 'all' || String(t.subject_id) === subj;
            const matchCat  = cat === 'all' || String(t.category).toUpperCase() === cat.toUpperCase();
            const matchChap = chap === 'all' || t.chapter === chap;
            const hay = `${t.category} ${t.chapter} ${t.name} ${t.description || ''} ${t.subject_name || ''}`.toLowerCase();
            return matchSubj && matchCat && matchChap && (!kw || hay.includes(kw));
        });
    }

    function renderTopics() {
        const rows = getFilteredTopics();
        const groupedWrap = document.getElementById('topics-grouped-container');
        const tableWrap   = document.getElementById('topics-table-container');
        const tbody       = document.getElementById('tbody-topics');

        if (groupedWrap && tableWrap) {
            groupedWrap.hidden = state.topicView !== 'grouped';
            tableWrap.hidden   = state.topicView !== 'table';
        }

        // 1. Render Mode Kelompok Per Bab
        if (groupedWrap) {
            if (!rows.length) {
                groupedWrap.innerHTML = `
                    <div class="cur-empty-box">
                        <div class="cur-empty-ic">🗂️</div>
                        <h4>Belum ada Bab &amp; Sub-Bab yang cocok</h4>
                        <p>Ubah filter pencarian atau gunakan "Tambah Multi-Row" untuk input cepat.</p>
                    </div>`;
            } else {
                const groupsMap = new Map();
                rows.forEach(tp => {
                    const key = `${tp.category}|||${tp.subject_id}|||${tp.chapter}`;
                    if (!groupsMap.has(key)) {
                        groupsMap.set(key, {
                            key,
                            category: tp.category,
                            subject_id: tp.subject_id,
                            subject_name: tp.subject_name || 'Mata Uji',
                            program_name: tp.program_name || '',
                            chapter: tp.chapter,
                            items: []
                        });
                    }
                    groupsMap.get(key).items.push(tp);
                });

                const groups = [...groupsMap.values()];
                groupedWrap.innerHTML = groups.map((g, idx) => {
                    const isOpen = state.openChapters.size === 0 ? idx < 4 : state.openChapters.has(g.key);
                    const totalQ = g.items.reduce((acc, it) => acc + (it.questions_count || 0), 0);
                    const totalM = g.items.reduce((acc, it) => acc + (it.materials_count || 0), 0);

                    return `
                        <article class="cur-chapter-card ${isOpen ? 'is-open' : ''}" data-chapter-key="${esc(g.key)}">
                            <div class="cur-chapter-head" onclick="toggleChapterGroup(this)">
                                <div class="cur-chapter-head-left">
                                    <span class="cur-chapter-caret">▾</span>
                                    <div class="cur-chapter-meta">
                                        <div class="cur-chapter-title-row">
                                            <span class="cur-cat-badge ${catClass(g.category)}">${esc(g.category)}</span>
                                            <h4>${esc(g.chapter)}</h4>
                                            <span class="cur-badge cur-badge-blue">${g.items.length} Sub-Bab</span>
                                        </div>
                                        <div class="cur-chapter-sub">
                                            ${esc(g.subject_name)}${g.program_name ? ` • ${esc(g.program_name)}` : ''} • ${totalQ} Soal • ${totalM} Materi
                                        </div>
                                    </div>
                                </div>
                                <div class="cur-chapter-head-right" onclick="event.stopPropagation()">
                                    <button type="button" class="cur-btn cur-btn-soft-indigo cur-btn-xs"
                                        onclick="openBulkTopicsForChapter(${g.subject_id}, '${esc(g.category)}', '${esc(g.chapter)}')"
                                        title="Tambah banyak sub-bab langsung ke bab ini">
                                        + Sub-Bab ke Bab Ini
                                    </button>
                                </div>
                            </div>
                            <div class="cur-chapter-body">
                                ${g.items.map(tp => {
                                    const checked = state.selected.topics.has(tp.id);
                                    return `
                                        <div class="cur-subtopic-item ${checked ? 'is-selected' : ''}">
                                            <div class="cur-st-top">
                                                <input type="checkbox" class="cur-chk" ${checked ? 'checked' : ''}
                                                    onchange="toggleRowSelection('topics', ${tp.id}, this.checked)">
                                                <div class="cur-st-info">
                                                    <strong>${esc(tp.name)}</strong>
                                                    ${tp.description ? `<p>${esc(tp.description)}</p>` : '<p>Tanpa deskripsi tambahan</p>'}
                                                </div>
                                            </div>
                                            <div class="cur-st-foot">
                                                <div class="cur-rel-chips">
                                                    <span class="cur-badge cur-badge-slate">📝 ${tp.questions_count} Soal</span>
                                                    <span class="cur-badge cur-badge-emerald">🎬 ${tp.materials_count} Materi</span>
                                                </div>
                                                <div class="cur-row-actions">
                                                    <button type="button" class="cur-icon-btn is-edit" onclick="openTopicModal(${tp.id})">✏️</button>
                                                    <button type="button" class="cur-icon-btn is-del" onclick="ajaxDeleteItem('topics', ${tp.id}, '${esc(tp.name)}')">🗑️</button>
                                                </div>
                                            </div>
                                        </div>`;
                                }).join('')}
                            </div>
                        </article>`;
                }).join('');
            }
        }

        // 2. Render Mode Tabel Datar
        if (tbody) {
            if (!rows.length) {
                tbody.innerHTML = `
                    <tr class="cur-empty-row">
                        <td colspan="6">
                            <div class="cur-empty-box">
                                <div class="cur-empty-ic">📋</div>
                                <h4>Tidak ada Sub-Bab yang cocok</h4>
                                <p>Silakan ubah kata kunci pencarian atau filter.</p>
                            </div>
                        </td>
                    </tr>`;
            } else {
                tbody.innerHTML = rows.map(tp => {
                    const checked = state.selected.topics.has(tp.id);
                    return `
                        <tr class="${checked ? 'is-selected' : ''}">
                            <td class="col-chk" data-label="Pilih">
                                <input type="checkbox" class="cur-chk" ${checked ? 'checked' : ''}
                                    onchange="toggleRowSelection('topics', ${tp.id}, this.checked)">
                            </td>
                            <td class="cur-td-stack" data-label="Kategori">
                                <span class="cur-cat-badge ${catClass(tp.category)}">${esc(tp.category)}</span>
                                <span class="cur-sub-text">${esc(tp.subject_name || '—')}</span>
                            </td>
                            <td data-label="Bab"><strong>${esc(tp.chapter)}</strong></td>
                            <td class="cur-td-stack" data-label="Sub-Bab">
                                <div class="cur-title-cell">
                                    <strong>${esc(tp.name)}</strong>
                                    ${tp.description ? `<span class="cur-sub-text">${esc(tp.description)}</span>` : ''}
                                </div>
                            </td>
                            <td data-label="Konten">
                                <div class="cur-rel-chips">
                                    <span class="cur-badge cur-badge-slate">${tp.questions_count} Soal</span>
                                    <span class="cur-badge cur-badge-emerald">${tp.materials_count} Materi</span>
                                </div>
                            </td>
                            <td class="col-act" data-label="Aksi">
                                <div class="cur-row-actions">
                                    <button type="button" class="cur-icon-btn is-edit" onclick="openTopicModal(${tp.id})">✏️ Edit</button>
                                    <button type="button" class="cur-icon-btn is-del" onclick="ajaxDeleteItem('topics', ${tp.id}, '${esc(tp.name)}')">Hapus</button>
                                </div>
                            </td>
                        </tr>`;
                }).join('');
            }
        }

        const foot = document.getElementById('foot-info-topics');
        if (foot) foot.textContent = `Menampilkan ${rows.length} dari ${state.data.topics.length} sub-bab`;
        updateBulkBar('topics', rows);
    }

    window.toggleChapterGroup = function (headEl) {
        const card = headEl.closest('.cur-chapter-card');
        if (!card) return;
        const key = card.dataset.chapterKey;
        const willOpen = !card.classList.contains('is-open');
        card.classList.toggle('is-open', willOpen);

        // Simpan state open chapter agar tidak tertutup ulang saat AJAX refresh
        document.querySelectorAll('.cur-chapter-card').forEach(c => {
            const k = c.dataset.chapterKey;
            if (c.classList.contains('is-open')) state.openChapters.add(k);
            else state.openChapters.delete(k);
        });
        if (!willOpen) state.openChapters.delete(key);
    };

    // =========================================================================
    // 5. CHECKBOX SELECTION & BULK DELETE
    // =========================================================================
    window.toggleRowSelection = function (entity, id, checked) {
        if (checked) state.selected[entity].add(Number(id));
        else state.selected[entity].delete(Number(id));

        if (entity === 'programs') renderPrograms();
        else if (entity === 'subjects') renderSubjects();
        else renderTopics();
    };

    window.toggleSelectAll = function (entity, checked) {
        const rows = entity === 'programs'
            ? getFilteredPrograms()
            : (entity === 'subjects' ? getFilteredSubjects() : getFilteredTopics());

        rows.forEach(r => {
            if (checked) state.selected[entity].add(Number(r.id));
            else state.selected[entity].delete(Number(r.id));
        });

        if (entity === 'programs') renderPrograms();
        else if (entity === 'subjects') renderSubjects();
        else renderTopics();
    };

    window.clearSelection = function (entity) {
        state.selected[entity].clear();
        if (entity === 'programs') renderPrograms();
        else if (entity === 'subjects') renderSubjects();
        else renderTopics();
    };

    function updateBulkBar(entity, visibleRows) {
        const bar = document.getElementById(`bulk-bar-${entity}`);
        const cnt = document.getElementById(`bulk-count-${entity}`);
        const chkAll = document.getElementById(`chk-all-${entity}`);
        const selectedCount = state.selected[entity].size;

        if (bar) bar.hidden = selectedCount === 0;
        if (cnt) cnt.textContent = selectedCount;
        if (chkAll) {
            const allChecked = visibleRows.length > 0 && visibleRows.every(r => state.selected[entity].has(r.id));
            chkAll.checked = allChecked;
        }
    }

    window.bulkDeleteItems = async function (entity) {
        const ids = [...state.selected[entity]];
        if (!ids.length) return;

        const labelMap = { programs: 'Program', subjects: 'Mata Uji', topics: 'Sub-Bab' };
        const ok = await confirmAction(
            `Hapus ${ids.length} ${labelMap[entity]} terpilih?`,
            'Data yang masih terikat relasi aktif akan otomatis dilindungi sistem.'
        );
        if (!ok) return;

        setSyncState(true);
        try {
            const res = await apiFetch(ROUTES.bulkDelete, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ table: entity, ids })
            });
            state.selected[entity].clear();
            applyPayload(res.data, true);
            showToast(res.message || 'Data terpilih berhasil dihapus!', 'success');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            setSyncState(false);
        }
    };

    // =========================================================================
    // 6. AJAX TOGGLE & SINGLE DELETE
    // =========================================================================
    window.ajaxToggleStatus = async function (table, id, column, btnEl) {
        if (btnEl) btnEl.disabled = true;
        setSyncState(true);
        try {
            const url = ROUTES.toggleTemplate
                .replace('__TABLE__', table)
                .replace('/0/', `/${id}/`)
                .replace('__COL__', column);

            const res = await apiFetch(url, { method: 'POST' });
            applyPayload(res.data, true);
            showToast(res.message || 'Status berhasil diperbarui!', 'success');
        } catch (err) {
            showToast(err.message, 'error');
            if (btnEl) btnEl.disabled = false;
        } finally {
            setSyncState(false);
        }
    };

    window.ajaxDeleteItem = async function (table, id, itemName = '') {
        const ok = await confirmAction(
            'Hapus Data Kurikulum?',
            `Anda akan menghapus "${itemName}". Tindakan ini tidak dapat dibatalkan.`
        );
        if (!ok) return;

        setSyncState(true);
        try {
            const url = ROUTES.deleteTemplate
                .replace('__TABLE__', table)
                .replace(/\/0$/, `/${id}`);

            const res = await apiFetch(url, { method: 'DELETE' });
            state.selected[table].delete(Number(id));
            applyPayload(res.data, true);
            showToast(res.message || 'Data berhasil dihapus!', 'success');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            setSyncState(false);
        }
    };

    // =========================================================================
    // 7. MODAL HELPERS & SINGLE INSERT/UPDATE (AJAX + SELECT2)
    // =========================================================================
    function openCurModal(id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.add('is-open');
        el.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    }

    window.closeCurModal = function (id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('is-open');
        el.setAttribute('aria-hidden', 'true');
        if (!document.querySelector('.cur-modal-backdrop.is-open')) {
            document.body.style.overflow = '';
        }
    };

    window.openProgramModal = function (idOrObj = null) {
        const data = typeof idOrObj === 'number'
            ? state.data.programs.find(p => p.id === idOrObj)
            : idOrObj;

        const nextSort = state.data.programs.reduce((m, p) => Math.max(m, p.sort_order || 0), 0) + 1;

        document.getElementById('modal-program-title').textContent = data
            ? `Edit Program: ${data.name}`
            : 'Tambah Program Utama Baru';
        document.getElementById('prog_id').value = data ? data.id : '';
        document.getElementById('prog_name').value = data ? data.name : '';
        document.getElementById('prog_badge').value = data ? (data.badge_text || '') : '';
        document.getElementById('prog_stat').value = data ? (data.custom_stat_label || '') : '';
        document.getElementById('prog_sort').value = data ? data.sort_order : nextSort;
        document.getElementById('prog_desc').value = data ? (data.description || '') : '';
        document.getElementById('prog_home').checked = data ? Boolean(data.show_on_homepage) : true;

        openCurModal('modal-program');
        setTimeout(() => document.getElementById('prog_name')?.focus(), 80);
    };

    window.openSubjectModal = function (idOrObj = null) {
        if (!state.data.programs.length) {
            showToast('Tambahkan minimal satu Program Utama terlebih dahulu.', 'warn');
            return;
        }

        const data = typeof idOrObj === 'number'
            ? state.data.subjects.find(s => s.id === idOrObj)
            : idOrObj;

        const modalEl = document.getElementById('modal-subject');
        const progSel = document.getElementById('subj_prog');
        const codeSel = document.getElementById('subj_code');

        const progOpts = state.data.programs.map(p => ({ value: p.id, label: p.name }));
        const catList  = [...new Set([...state.data.categories, ...(data?.code ? [data.code] : [])])];
        const catOpts  = catList.map(c => ({ value: c, label: c }));

        const defaultProg = data ? data.program_id : state.data.programs[0].id;
        const defaultCode = data ? data.code : 'TIU';

        populateSelectOptions(progSel, progOpts, defaultProg);
        populateSelectOptions(codeSel, catOpts, defaultCode);

        document.getElementById('modal-subject-title').textContent = data
            ? `Edit Mata Uji: ${data.name}`
            : 'Tambah Mata Uji Baru';
        document.getElementById('subj_id').value = data ? data.id : '';
        document.getElementById('subj_name').value = data ? data.name : '';
        document.getElementById('subj_pg').value = data ? data.passing_grade : 65;
        document.getElementById('subj_disp').checked = data ? Boolean(data.is_displayed) : true;

        openCurModal('modal-subject');
        initSelect2(progSel, { dropdownParent: window.jQuery(modalEl) });
        initSelect2(codeSel, { dropdownParent: window.jQuery(modalEl), tags: true });
    };

    window.openTopicModal = function (idOrObj = null) {
        if (!state.data.subjects.length) {
            showToast('Tambahkan minimal satu Mata Uji terlebih dahulu.', 'warn');
            return;
        }

        const data = typeof idOrObj === 'number'
            ? state.data.topics.find(t => t.id === idOrObj)
            : idOrObj;

        const modalEl = document.getElementById('modal-topic');
        const subjSel = document.getElementById('top_subj');
        const catSel  = document.getElementById('top_cat');
        const chapSel = document.getElementById('top_chapter');

        const subjOpts = state.data.subjects.map(s => ({
            value: s.id,
            label: `[${s.code}] ${s.name}`,
            data: { code: s.code }
        }));

        const catList  = [...new Set([...state.data.categories, ...(data?.category ? [data.category] : [])])];
        const catOpts  = catList.map(c => ({ value: c, label: c }));

        const chapList = [...new Set([...state.data.chapters, ...(data?.chapter ? [data.chapter] : [])])];
        const chapOpts = chapList.map(c => ({ value: c, label: c }));

        const defaultSubj = data ? data.subject_id : state.data.subjects[0].id;
        const matchedSubj = state.data.subjects.find(s => s.id === Number(defaultSubj));
        const defaultCat  = data ? data.category : (matchedSubj?.code || 'TIU');
        const defaultChap = data ? data.chapter : (chapList[0] || '');

        populateSelectOptions(subjSel, subjOpts, defaultSubj);
        populateSelectOptions(catSel, catOpts, defaultCat);
        populateSelectOptions(chapSel, chapOpts, defaultChap);

        document.getElementById('modal-topic-title').textContent = data
            ? `Edit Sub-Bab: ${data.name}`
            : 'Tambah Bab & Sub-Bab Baru';
        document.getElementById('top_id').value = data ? data.id : '';
        document.getElementById('top_name').value = data ? data.name : '';
        document.getElementById('top_desc').value = data ? (data.description || '') : '';

        openCurModal('modal-topic');

        if (hasSelect2()) {
            const $parent = window.jQuery(modalEl);
            initSelect2(subjSel, { dropdownParent: $parent });
            initSelect2(catSel, { dropdownParent: $parent, tags: true });
            initSelect2(chapSel, {
                dropdownParent: $parent,
                tags: true,
                placeholder: 'Pilih atau ketik nama Bab baru...'
            });

            // Auto-sinkron kategori saat Mata Uji berubah
            window.jQuery(subjSel).off('change.curSync').on('change.curSync', function () {
                const chosen = state.data.subjects.find(s => String(s.id) === String(this.value));
                if (chosen?.code) {
                    const $cat = window.jQuery(catSel);
                    if ($cat.find(`option[value="${chosen.code}"]`).length === 0) {
                        $cat.append(new Option(chosen.code, chosen.code, true, true));
                    }
                    $cat.val(chosen.code).trigger('change');
                }
            });
        }
    };

    window.submitSingleForm = async function (event, entity) {
        event.preventDefault();
        const form = event.target;
        const submitBtn = form.querySelector('button[type="submit"]');
        const origText = submitBtn ? submitBtn.innerHTML : '';

        const routeMap = {
            programs: ROUTES.saveProgram,
            subjects: ROUTES.saveSubject,
            topics: ROUTES.saveTopic
        };
        const modalMap = {
            programs: 'modal-program',
            subjects: 'modal-subject',
            topics: 'modal-topic'
        };

        const fd = new FormData(form);
        // Pastikan checkbox bernilai 0 jika tidak dicentang
        if (entity === 'programs' && !document.getElementById('prog_home').checked) {
            fd.set('show_on_homepage', '0');
        }
        if (entity === 'subjects' && !document.getElementById('subj_disp').checked) {
            fd.set('is_displayed', '0');
        }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '⏳ Menyimpan...';
        }
        setSyncState(true);

        try {
            const res = await apiFetch(routeMap[entity], {
                method: 'POST',
                body: fd
            });
            applyPayload(res.data, true);
            window.closeCurModal(modalMap[entity]);
            showToast(res.message || 'Data berhasil disimpan!', 'success');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            setSyncState(false);
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origText;
            }
        }
    };

    // =========================================================================
    // 8. MULTI-ROW BULK INSERT BUILDER (PROGRAMS / SUBJECTS / TOPICS)
    // =========================================================================
    window.openBulkModal = function (entity = 'topics', preset = null) {
        if (entity === 'subjects' && !state.data.programs.length) {
            showToast('Tambahkan minimal satu Program Utama terlebih dahulu.', 'warn');
            entity = 'programs';
        }
        if (entity === 'topics' && !state.data.subjects.length) {
            showToast('Tambahkan minimal satu Mata Uji terlebih dahulu.', 'warn');
            entity = state.data.programs.length ? 'subjects' : 'programs';
        }

        state.bulkEntity = entity;
        state.bulkRowSeq = 0;

        document.querySelectorAll('#bulk-entity-switch .cur-bes-btn').forEach(btn => {
            btn.classList.toggle('is-active', btn.dataset.bulkType === entity);
        });

        const titleMap = {
            programs: 'Tambah Beberapa Program Utama Sekaligus',
            subjects: 'Tambah Beberapa Mata Uji Sekaligus',
            topics: 'Tambah Beberapa Bab & Sub-Bab Sekaligus'
        };
        document.getElementById('bulk-modal-title').textContent = titleMap[entity];

        togglePasteBox(false);
        renderBulkDefaults(entity, preset);

        const container = document.getElementById('bulk-rows-container');
        container.innerHTML = '';

        // Buat 3 baris awal siap diisi
        for (let i = 0; i < 3; i++) {
            window.addBulkRow();
        }

        openCurModal('modal-bulk-builder');
        initBulkDefaultSelect2();
        updateBulkCounter();
    };

    window.openBulkTopicsForChapter = function (subjectId, category, chapter) {
        window.openBulkModal('topics', { subject_id: subjectId, category, chapter });
    };

    function renderBulkDefaults(entity, preset = null) {
        const box = document.getElementById('bulk-defaults-box');
        const pasteHint = document.getElementById('bulk-paste-hint');
        const pasteInput = document.getElementById('bulk-paste-input');

        if (entity === 'programs') {
            box.innerHTML = '';
            pasteHint.textContent = 'Format per baris: Nama Program | Badge (opsional) | Label Statistik (opsional) | Deskripsi (opsional).';
            pasteInput.placeholder = "SKD CPNS 2026 | Favorit | 110 Soal • 100 Menit | Persiapan lengkap CPNS\nSKD Kedinasan 2026 | Prioritas | 110 Soal | Fokus STIS, IPDN, STAN";
            return;
        }

        if (entity === 'subjects') {
            const progOpts = state.data.programs.map(p =>
                `<option value="${p.id}" ${preset?.program_id == p.id ? 'selected' : ''}>${esc(p.name)}</option>`
            ).join('');

            box.innerHTML = `
                <div class="cur-bulk-def-head">
                    <strong>⚙️ Pengaturan Default Mata Uji</strong>
                    <small>Baris baru otomatis memakai Program default ini (tetap bisa diubah per baris).</small>
                </div>
                <div class="cur-form-grid-2">
                    <div class="cur-field">
                        <label class="cur-label" for="bulk_default_program">Program Default</label>
                        <select id="bulk_default_program" class="cur-input">${progOpts}</select>
                    </div>
                    <div class="cur-field">
                        <label class="cur-label" for="bulk_default_pg">Passing Grade Default</label>
                        <input type="number" id="bulk_default_pg" class="cur-input" value="65" min="0">
                    </div>
                </div>`;

            pasteHint.textContent = 'Format per baris: Kode | Nama Mata Uji | Passing Grade (atau cukup Nama Mata Uji saja).';
            pasteInput.placeholder = "TWK | Tes Wawasan Kebangsaan | 65\nTIU | Tes Intelegensia Umum | 80\nTKP | Tes Karakteristik Pribadi | 166";
            return;
        }

        // entity === 'topics'
        const defaultSubjId = preset?.subject_id || state.data.subjects[0]?.id || '';
        const matchedSubj = state.data.subjects.find(s => String(s.id) === String(defaultSubjId));
        const defaultCat  = preset?.category || matchedSubj?.code || 'TIU';
        const defaultChap = preset?.chapter || '';

        const subjOpts = state.data.subjects.map(s =>
            `<option value="${s.id}" data-code="${esc(s.code)}" ${String(s.id) === String(defaultSubjId) ? 'selected' : ''}>[${esc(s.code)}] ${esc(s.name)}</option>`
        ).join('');

        const catList = [...new Set([...state.data.categories, defaultCat])];
        const catOpts = catList.map(c =>
            `<option value="${esc(c)}" ${c === defaultCat ? 'selected' : ''}>${esc(c)}</option>`
        ).join('');

        const chapList = [...new Set([...(defaultChap ? [defaultChap] : []), ...state.data.chapters])];
        const chapOpts = `<option value="">-- Isi Bab per baris / Ketik Bab Default --</option>` + chapList.map(c =>
            `<option value="${esc(c)}" ${c === defaultChap ? 'selected' : ''}>${esc(c)}</option>`
        ).join('');

        box.innerHTML = `
            <div class="cur-bulk-def-head">
                <strong>⚙️ Target Mata Uji &amp; Bab Default</strong>
                <small>Sangat cepat untuk memasukkan banyak Sub-Bab dalam 1 Bab yang sama sekaligus.</small>
            </div>
            <div class="cur-form-grid-3">
                <div class="cur-field">
                    <label class="cur-label" for="bulk_default_subject">Mata Uji <span class="req">*</span></label>
                    <select id="bulk_default_subject" class="cur-input">${subjOpts}</select>
                </div>
                <div class="cur-field">
                    <label class="cur-label" for="bulk_default_category">Kategori <span class="req">*</span></label>
                    <select id="bulk_default_category" class="cur-input">${catOpts}</select>
                </div>
                <div class="cur-field">
                    <label class="cur-label" for="bulk_default_chapter">Bab Default (Opsional)</label>
                    <select id="bulk_default_chapter" class="cur-input">${chapOpts}</select>
                </div>
            </div>`;

        pasteHint.textContent = 'Tempel 1 Sub-Bab per baris (pakai Bab Default), ATAU format: Nama Bab | Nama Sub-Bab | Deskripsi (Tab / Pipe "|").';
        pasteInput.placeholder = "Silogisme Kategoris\nPenalaran Analitis\nDeret Angka & Huruf\n(Atau: Kemampuan Verbal | Analogi Kata | Padanan hubungan kata)";
    }

    function initBulkDefaultSelect2() {
        if (!hasSelect2()) return;
        const $modal = window.jQuery('#modal-bulk-builder');

        if (state.bulkEntity === 'subjects') {
            initSelect2('#bulk_default_program', { dropdownParent: $modal });
        } else if (state.bulkEntity === 'topics') {
            initSelect2('#bulk_default_subject', { dropdownParent: $modal });
            initSelect2('#bulk_default_category', { dropdownParent: $modal, tags: true });
            initSelect2('#bulk_default_chapter', {
                dropdownParent: $modal,
                tags: true,
                allowClear: true,
                placeholder: 'Pilih / ketik Bab default...'
            });

            window.jQuery('#bulk_default_subject').off('change.bulkSync').on('change.bulkSync', function () {
                const chosen = state.data.subjects.find(s => String(s.id) === String(this.value));
                if (chosen?.code) {
                    const $cat = window.jQuery('#bulk_default_category');
                    if ($cat.find(`option[value="${chosen.code}"]`).length === 0) {
                        $cat.append(new Option(chosen.code, chosen.code, true, true));
                    }
                    $cat.val(chosen.code).trigger('change');
                }
            });
        }
    }

    window.addBulkRow = function (prefill = {}) {
        const container = document.getElementById('bulk-rows-container');
        if (!container) return;

        state.bulkRowSeq++;
        const rowId = `bulk-row-${state.bulkRowSeq}`;
        const rowNum = container.querySelectorAll('.cur-bulk-row').length + 1;
        const row = document.createElement('div');
        row.id = rowId;
        row.className = `cur-bulk-row is-${state.bulkEntity}`;

        if (state.bulkEntity === 'programs') {
            const baseSort = state.data.programs.reduce((m, p) => Math.max(m, p.sort_order || 0), 0);
            const sortVal = prefill.sort_order || (baseSort + rowNum);
            row.innerHTML = `
                <div class="cur-row-num">#${rowNum}</div>
                <div>
                    <label class="cur-mini-lbl">Nama Program *</label>
                    <input type="text" class="cur-input js-b-name" value="${esc(prefill.name || '')}" placeholder="Nama program..." oninput="updateBulkCounter()">
                </div>
                <div>
                    <label class="cur-mini-lbl">Badge</label>
                    <input type="text" class="cur-input js-b-badge" value="${esc(prefill.badge_text || '')}" placeholder="Favorit / Baru">
                </div>
                <div>
                    <label class="cur-mini-lbl">Label Statistik</label>
                    <input type="text" class="cur-input js-b-stat" value="${esc(prefill.custom_stat_label || '')}" placeholder="110 Soal • 100m">
                </div>
                <div>
                    <label class="cur-mini-lbl">Urutan</label>
                    <input type="number" class="cur-input js-b-sort" value="${sortVal}" min="1">
                </div>
                <div>
                    <label class="cur-mini-lbl">Deskripsi</label>
                    <input type="text" class="cur-input js-b-desc" value="${esc(prefill.description || '')}" placeholder="Deskripsi singkat...">
                </div>
                <div class="cur-row-chk-wrap">
                    <label class="cur-mini-lbl">Beranda</label>
                    <input type="checkbox" class="cur-chk js-b-home" ${prefill.show_on_homepage === false ? '' : 'checked'}>
                </div>
                <button type="button" class="cur-row-del-btn" onclick="removeBulkRow('${rowId}')" title="Hapus baris">&times;</button>
            `;
        } else if (state.bulkEntity === 'subjects') {
            const defProg = prefill.program_id || document.getElementById('bulk_default_program')?.value || state.data.programs[0]?.id || '';
            const defPg   = prefill.passing_grade ?? (document.getElementById('bulk_default_pg')?.value || 65);
            const defCode = prefill.code || 'TIU';

            const progOpts = state.data.programs.map(p =>
                `<option value="${p.id}" ${String(p.id) === String(defProg) ? 'selected' : ''}>${esc(p.name)}</option>`
            ).join('');
            const catList = [...new Set([...state.data.categories, defCode])];
            const catOpts = catList.map(c =>
                `<option value="${esc(c)}" ${c === defCode ? 'selected' : ''}>${esc(c)}</option>`
            ).join('');

            row.innerHTML = `
                <div class="cur-row-num">#${rowNum}</div>
                <div>
                    <label class="cur-mini-lbl">Program *</label>
                    <select class="cur-input js-b-prog">${progOpts}</select>
                </div>
                <div>
                    <label class="cur-mini-lbl">Kode *</label>
                    <select class="cur-input js-b-code">${catOpts}</select>
                </div>
                <div>
                    <label class="cur-mini-lbl">Nama Mata Uji *</label>
                    <input type="text" class="cur-input js-b-name" value="${esc(prefill.name || '')}" placeholder="Contoh: Tes Intelegensia Umum" oninput="updateBulkCounter()">
                </div>
                <div>
                    <label class="cur-mini-lbl">PG *</label>
                    <input type="number" class="cur-input js-b-pg" value="${esc(defPg)}" min="0">
                </div>
                <div class="cur-row-chk-wrap">
                    <label class="cur-mini-lbl">Tampil</label>
                    <input type="checkbox" class="cur-chk js-b-disp" ${prefill.is_displayed === false ? '' : 'checked'}>
                </div>
                <button type="button" class="cur-row-del-btn" onclick="removeBulkRow('${rowId}')" title="Hapus baris">&times;</button>
            `;
        } else {
            // topics
            row.innerHTML = `
                <div class="cur-row-num">#${rowNum}</div>
                <div>
                    <label class="cur-mini-lbl">Nama Bab (kosongkan = pakai Bab Default)</label>
                    <input type="text" class="cur-input js-b-chapter" list="cur-chapters-datalist"
                        value="${esc(prefill.chapter || '')}" placeholder="Ikut Bab Default / ketik Bab...">
                </div>
                <div>
                    <label class="cur-mini-lbl">Nama Sub-Bab *</label>
                    <input type="text" class="cur-input js-b-name" value="${esc(prefill.name || '')}"
                        placeholder="Contoh: Silogisme & Logika Deduktif" oninput="updateBulkCounter()">
                </div>
                <div>
                    <label class="cur-mini-lbl">Deskripsi Singkat (Opsional)</label>
                    <input type="text" class="cur-input js-b-desc" value="${esc(prefill.description || '')}"
                        placeholder="Catatan ringkas sub-bab...">
                </div>
                <button type="button" class="cur-row-del-btn" onclick="removeBulkRow('${rowId}')" title="Hapus baris">&times;</button>
            `;
        }

        container.appendChild(row);
        ensureChaptersDatalist();

        // Aktifkan Select2 pada dropdown baris Mata Uji
        if (state.bulkEntity === 'subjects' && hasSelect2()) {
            const $modal = window.jQuery('#modal-bulk-builder');
            initSelect2(row.querySelector('.js-b-prog'), { dropdownParent: $modal });
            initSelect2(row.querySelector('.js-b-code'), { dropdownParent: $modal, tags: true });
        }

        renumberBulkRows();
        updateBulkCounter();
    };

    function ensureChaptersDatalist() {
        let dl = document.getElementById('cur-chapters-datalist');
        if (!dl) {
            dl = document.createElement('datalist');
            dl.id = 'cur-chapters-datalist';
            document.body.appendChild(dl);
        }
        dl.innerHTML = state.data.chapters.map(c => `<option value="${esc(c)}"></option>`).join('');
    }

    window.addMultipleBulkRows = function (count = 5) {
        for (let i = 0; i < count; i++) {
            window.addBulkRow();
        }
    };

    window.removeBulkRow = function (rowId) {
        const el = document.getElementById(rowId);
        if (el) el.remove();
        const container = document.getElementById('bulk-rows-container');
        if (container && container.querySelectorAll('.cur-bulk-row').length === 0) {
            window.addBulkRow();
        }
        renumberBulkRows();
        updateBulkCounter();
    };

    window.resetBulkRows = function () {
        const container = document.getElementById('bulk-rows-container');
        if (!container) return;
        container.innerHTML = '';
        for (let i = 0; i < 3; i++) window.addBulkRow();
        updateBulkCounter();
    };

    function renumberBulkRows() {
        document.querySelectorAll('#bulk-rows-container .cur-bulk-row').forEach((row, idx) => {
            const numEl = row.querySelector('.cur-row-num');
            if (numEl) numEl.textContent = `#${idx + 1}`;
        });
    }

    window.updateBulkCounter = function () {
        const rows = [...document.querySelectorAll('#bulk-rows-container .cur-bulk-row')];
        const filled = rows.filter(r => (r.querySelector('.js-b-name')?.value || '').trim() !== '').length;
        const counter = document.getElementById('bulk-rows-counter');
        const submitBtn = document.getElementById('btn-submit-bulk');
        if (counter) counter.textContent = `${filled} dari ${rows.length} baris siap disimpan`;
        if (submitBtn) submitBtn.textContent = filled > 0 ? `🚀 Simpan ${filled} Baris Sekaligus` : '🚀 Simpan Semua Baris';
    };

    window.togglePasteBox = function (forceState = null) {
        const box = document.getElementById('bulk-paste-box');
        if (!box) return;
        const show = forceState !== null ? Boolean(forceState) : box.hidden;
        box.hidden = !show;
        if (show) document.getElementById('bulk-paste-input')?.focus();
    };

    window.parseQuickPaste = function () {
        const raw = (document.getElementById('bulk-paste-input')?.value || '').trim();
        if (!raw) {
            showToast('Tempel minimal satu baris teks terlebih dahulu.', 'warn');
            return;
        }

        const lines = raw.split(/\r?\n/).map(l => l.trim()).filter(Boolean);
        if (!lines.length) return;

        const container = document.getElementById('bulk-rows-container');
        // Hapus baris kosong awal agar langsung rapi
        const existingFilled = [...container.querySelectorAll('.cur-bulk-row')]
            .some(r => (r.querySelector('.js-b-name')?.value || '').trim() !== '');
        if (!existingFilled) {
            container.innerHTML = '';
        }

        lines.forEach(line => {
            const parts = line.includes('\t')
                ? line.split('\t').map(p => p.trim())
                : line.split('|').map(p => p.trim());

            if (state.bulkEntity === 'programs') {
                window.addBulkRow({
                    name: parts[0] || '',
                    badge_text: parts[1] || '',
                    custom_stat_label: parts[2] || '',
                    description: parts[3] || ''
                });
            } else if (state.bulkEntity === 'subjects') {
                if (parts.length >= 2) {
                    window.addBulkRow({
                        code: (parts[0] || 'TIU').toUpperCase(),
                        name: parts[1] || '',
                        passing_grade: parts[2] && !isNaN(Number(parts[2])) ? Number(parts[2]) : undefined
                    });
                } else {
                    window.addBulkRow({ name: parts[0] || '' });
                }
            } else {
                // topics
                if (parts.length >= 2) {
                    window.addBulkRow({
                        chapter: parts[0] || '',
                        name: parts[1] || '',
                        description: parts[2] || ''
                    });
                } else {
                    window.addBulkRow({ name: parts[0] || '' });
                }
            }
        });

        document.getElementById('bulk-paste-input').value = '';
        togglePasteBox(false);
        showToast(`${lines.length} baris berhasil ditambahkan ke form multi-row!`, 'success');
    };

    window.submitBulkRows = async function () {
        const rowEls = [...document.querySelectorAll('#bulk-rows-container .cur-bulk-row')];
        const payloadRows = [];
        let extraBody = {};
        let endpoint = '';

        if (state.bulkEntity === 'programs') {
            endpoint = ROUTES.bulkPrograms;
            rowEls.forEach(r => {
                const name = (r.querySelector('.js-b-name')?.value || '').trim();
                if (!name) return;
                payloadRows.push({
                    name,
                    badge_text: (r.querySelector('.js-b-badge')?.value || '').trim(),
                    custom_stat_label: (r.querySelector('.js-b-stat')?.value || '').trim(),
                    sort_order: Number(r.querySelector('.js-b-sort')?.value || 1),
                    description: (r.querySelector('.js-b-desc')?.value || '').trim(),
                    show_on_homepage: Boolean(r.querySelector('.js-b-home')?.checked)
                });
            });
        } else if (state.bulkEntity === 'subjects') {
            endpoint = ROUTES.bulkSubjects;
            extraBody.default_program_id = document.getElementById('bulk_default_program')?.value || '';
            rowEls.forEach(r => {
                const name = (r.querySelector('.js-b-name')?.value || '').trim();
                if (!name) return;
                payloadRows.push({
                    program_id: Number(r.querySelector('.js-b-prog')?.value || extraBody.default_program_id),
                    code: (r.querySelector('.js-b-code')?.value || 'TIU').trim().toUpperCase(),
                    name,
                    passing_grade: Number(r.querySelector('.js-b-pg')?.value || 65),
                    is_displayed: Boolean(r.querySelector('.js-b-disp')?.checked)
                });
            });
        } else {
            endpoint = ROUTES.bulkTopics;
            const defSubj = document.getElementById('bulk_default_subject')?.value || '';
            const defCat  = document.getElementById('bulk_default_category')?.value || '';
            const defChap = (document.getElementById('bulk_default_chapter')?.value || '').trim();

            if (!defSubj) {
                showToast('Pilih Mata Uji target terlebih dahulu.', 'warn');
                return;
            }

            extraBody = {
                default_subject_id: Number(defSubj),
                default_category: defCat,
                default_chapter: defChap
            };

            for (let i = 0; i < rowEls.length; i++) {
                const r = rowEls[i];
                const name = (r.querySelector('.js-b-name')?.value || '').trim();
                if (!name) continue;
                const chapter = (r.querySelector('.js-b-chapter')?.value || '').trim() || defChap;
                if (!chapter) {
                    showToast(`Baris #${i + 1} ("${name}") belum memiliki Nama Bab. Isi Bab Default atau kolom Bab baris tersebut.`, 'warn');
                    r.querySelector('.js-b-chapter')?.focus();
                    return;
                }
                payloadRows.push({
                    chapter,
                    name,
                    description: (r.querySelector('.js-b-desc')?.value || '').trim()
                });
            }
        }

        if (!payloadRows.length) {
            showToast('Isi minimal satu baris data sebelum menyimpan.', 'warn');
            return;
        }

        const btn = document.getElementById('btn-submit-bulk');
        const origTxt = btn ? btn.textContent : '';
        if (btn) {
            btn.disabled = true;
            btn.textContent = `⏳ Menyimpan ${payloadRows.length} baris...`;
        }
        setSyncState(true);

        try {
            const res = await apiFetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(Object.assign({ rows: payloadRows }, extraBody))
            });

            applyPayload(res.data, true);
            window.closeCurModal('modal-bulk-builder');
            window.switchCurriculumTab(state.bulkEntity);
            showToast(res.message || `Berhasil menyimpan ${payloadRows.length} baris sekaligus!`, 'success');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            setSyncState(false);
            if (btn) {
                btn.disabled = false;
                btn.textContent = origTxt;
            }
        }
    };

    // =========================================================================
    // 9. INISIALISASI EVENT LISTENERS
    // =========================================================================
    function bindEvents() {
        // Tab switcher
        document.querySelectorAll('.cur-tab-btn').forEach(btn => {
            btn.addEventListener('click', () => window.switchCurriculumTab(btn.dataset.curTab));
        });

        // View switcher pada tab Bab & Sub-Bab (Per Bab vs Tabel)
        document.querySelectorAll('.cur-vs-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                state.topicView = btn.dataset.topicView || 'grouped';
                document.querySelectorAll('.cur-vs-btn').forEach(b => {
                    b.classList.toggle('is-active', b === btn);
                });
                renderTopics();
            });
        });

        // Tombol sinkron ulang AJAX
        document.getElementById('btn-cur-refresh')?.addEventListener('click', () => refreshFromServer(false));

        // Filter search inputs
        document.getElementById('filter-prog-search')?.addEventListener('input', renderPrograms);
        document.getElementById('filter-subj-search')?.addEventListener('input', renderSubjects);
        document.getElementById('filter-topic-search')?.addEventListener('input', renderTopics);

        // Select2 filter change events (gunakan jQuery agar event Select2 selalu tertangkap)
        const bindSelectChange = (id, handler) => {
            const el = document.getElementById(id);
            if (!el) return;
            if (hasSelect2()) {
                window.jQuery(el).on('change', handler);
            } else {
                el.addEventListener('change', handler);
            }
        };

        bindSelectChange('filter-prog-home', renderPrograms);
        bindSelectChange('filter-subj-program', renderSubjects);
        bindSelectChange('filter-subj-code', renderSubjects);
        bindSelectChange('filter-topic-subject', renderTopics);
        bindSelectChange('filter-topic-category', renderTopics);
        bindSelectChange('filter-topic-chapter', renderTopics);

        // Tombol Reset Filter
        document.getElementById('btn-reset-prog-filter')?.addEventListener('click', () => {
            document.getElementById('filter-prog-search').value = '';
            document.getElementById('filter-prog-home').value = 'all';
            if (hasSelect2()) window.jQuery('#filter-prog-home').trigger('change');
            else renderPrograms();
        });

        document.getElementById('btn-reset-subj-filter')?.addEventListener('click', () => {
            document.getElementById('filter-subj-search').value = '';
            document.getElementById('filter-subj-program').value = 'all';
            document.getElementById('filter-subj-code').value = 'all';
            if (hasSelect2()) {
                window.jQuery('#filter-subj-program').trigger('change.select2');
                window.jQuery('#filter-subj-code').trigger('change.select2');
            }
            renderSubjects();
        });

        document.getElementById('btn-reset-topic-filter')?.addEventListener('click', () => {
            document.getElementById('filter-topic-search').value = '';
            ['filter-topic-subject', 'filter-topic-category', 'filter-topic-chapter'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = 'all';
                if (hasSelect2()) window.jQuery(`#${id}`).trigger('change.select2');
            });
            renderTopics();
        });

        // Tutup modal saat klik backdrop atau tekan Escape
        document.querySelectorAll('.cur-modal-backdrop').forEach(backdrop => {
            backdrop.addEventListener('click', e => {
                if (e.target === backdrop) {
                    window.closeCurModal(backdrop.id);
                }
            });
        });

        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') {
                const openModals = document.querySelectorAll('.cur-modal-backdrop.is-open');
                if (openModals.length) {
                    window.closeCurModal(openModals[openModals.length - 1].id);
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (cfg.initialData) {
            applyPayload(cfg.initialData, false);
        } else {
            refreshFromServer(true);
        }
        bindEvents();
    });
})();
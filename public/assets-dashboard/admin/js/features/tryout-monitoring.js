/* ==========================================================================
   MONITORING HASIL TRYOUT & PERINGKAT (FULL SELECT2) - FORECASTING ACADEMY
   Lokasi: public/assets-dashboard/admin/js/features/tryout-monitoring.js
   ========================================================================== */
(() => {
    const cfg = window.__TM_CONFIG__ || {};
    let activeTab = document.querySelector('.tm-tab-btn.active')?.dataset.tmTab || 'leaderboard';
    let select2LoaderPromise = null;

    const TM_S2_LANG = {
        noResults: () => 'Data tidak ditemukan',
        searching: () => 'Mencari...',
    };

    // State sorting tabel Semua Percobaan
    const attemptsSortState = {
        key: 'finished',
        dir: 'desc',
    };

    // State sorting & filter Rincian Jawaban per Butir Soal di Modal XL
    const modalQState = {
        questions: [],
        sortKey: 'number',
        sortDir: 'asc',
        catFilter: 'ALL',
        statusFilter: 'ALL',
        keyword: '',
    };

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // -------------------------------------------------------------------------
    // 0. ENGINE SELECT2 (AUTO-CHECK & SAFE FALLBACK LOADER + CUSTOM TEMPLATES)
    // -------------------------------------------------------------------------
    function hasSelect2() {
        return Boolean(
            typeof window.jQuery !== 'undefined' &&
            window.jQuery.fn &&
            typeof window.jQuery.fn.select2 === 'function'
        );
    }

    function loadScriptOnce(src) {
        return new Promise((resolve, reject) => {
            const existing = document.querySelector(`script[src="${src}"]`);
            if (existing) {
                if (existing.dataset.loaded === '1') {
                    resolve();
                } else {
                    existing.addEventListener('load', () => resolve(), { once: true });
                    existing.addEventListener('error', () => reject(new Error(`Gagal memuat ${src}`)), { once: true });
                }
                return;
            }
            const s = document.createElement('script');
            s.src = src;
            s.onload = () => {
                s.dataset.loaded = '1';
                resolve();
            };
            s.onerror = () => reject(new Error(`Gagal memuat ${src}`));
            document.head.appendChild(s);
        });
    }

    async function ensureSelect2Ready() {
        if (hasSelect2()) return true;
        if (!select2LoaderPromise) {
            select2LoaderPromise = (async () => {
                if (typeof window.jQuery === 'undefined') {
                    await loadScriptOnce('https://code.jquery.com/jquery-3.7.1.min.js');
                }
                if (!hasSelect2()) {
                    await loadScriptOnce('https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js');
                }
                return hasSelect2();
            })().catch(() => false);
        }
        return select2LoaderPromise;
    }

    function destroySelect2In(rootEl) {
        if (!hasSelect2() || !rootEl) return;
        const $ = window.jQuery;
        rootEl.querySelectorAll('select.select2-hidden-accessible').forEach(sel => {
            try {
                $(sel).select2('destroy');
            } catch (_) {}
        });
    }

    /**
     * Matcher khusus Dropdown Paket & Tryout agar pencarian mencocokkan
     * nama paket (<optgroup>), kode TO, maupun judul TO.
     */
    function matchPackageAndTryout(params, data) {
        const term = (params.term || '').trim().toLowerCase();
        if (!term) return data;

        if (Array.isArray(data.children)) {
            const groupText = String(data.text || '').toLowerCase();
            if (groupText.includes(term)) {
                return data;
            }
            const matchedChildren = [];
            data.children.forEach(child => {
                const childText = String(child.text || '').toLowerCase();
                const childPkg = String(child.element?.dataset?.package || '').toLowerCase();
                if (childText.includes(term) || childPkg.includes(term)) {
                    matchedChildren.push(child);
                }
            });
            if (matchedChildren.length > 0) {
                return Object.assign({}, data, { children: matchedChildren });
            }
            return null;
        }

        const text = String(data.text || '').toLowerCase();
        const pkg = String(data.element?.dataset?.package || '').toLowerCase();
        return (text.includes(term) || pkg.includes(term)) ? data : null;
    }

    function formatTryoutHeroOption(state) {
        if (!state.id || !state.element) return state.text;
        const el = state.element;
        const code = el.dataset.code || '';
        const title = el.dataset.title || state.text;
        const users = el.dataset.users ?? '0';
        const attempts = el.dataset.attempts ?? '0';
        const passRate = Number(el.dataset.passRate ?? 0);
        const pgCls = passRate >= 60 ? 'is-good' : (passRate > 0 ? 'is-mid' : '');

        const node = document.createElement('div');
        node.className = 'tm-s2-to-opt';
        node.innerHTML = `
            <div class="tm-s2-to-main">
                <div class="tm-s2-to-top">
                    ${code ? `<span class="tm-s2-to-code">${esc(code)}</span>` : ''}
                    <span class="tm-s2-to-title">${esc(title)}</span>
                </div>
                <div class="tm-s2-to-sub">👥 ${esc(users)} peserta • 📝 ${esc(attempts)} sesi</div>
            </div>
            <span class="tm-s2-to-pg ${pgCls}">${esc(passRate)}% PG</span>
        `;
        return node;
    }

    function formatTryoutHeroSelection(state) {
        if (!state.id || !state.element) return state.text;
        const el = state.element;
        const code = el.dataset.code || '';
        const title = el.dataset.title || state.text;
        const pkg = el.dataset.package || '';

        const node = document.createElement('span');
        node.className = 'tm-s2-to-selected';
        node.innerHTML = `
            ${code ? `<span class="tm-s2-to-code">${esc(code)}</span>` : ''}
            <span class="tm-s2-to-sel-title">${esc(title)}${pkg ? ` · ${esc(pkg)}` : ''}</span>
        `;
        return node;
    }

    function navigateToSelectedTryout(rawUrl) {
        if (!rawUrl) return;
        try {
            const url = new URL(rawUrl, window.location.origin);
            url.searchParams.set('tab', activeTab);
            window.location.href = url.toString();
        } catch (_) {
            window.location.href = rawUrl;
        }
    }

    function initPageSelect2() {
        const tryoutSel = document.getElementById('tm-tryout-select');
        const statusSel = document.getElementById('tm-status-filter');
        const sortSel = document.getElementById('tm-attempts-sort-select');

        if (!hasSelect2()) {
            // Fallback native bila CDN tidak terjangkau
            tryoutSel?.addEventListener('change', () => navigateToSelectedTryout(tryoutSel.value));
            statusSel?.addEventListener('change', applyLiveFilters);
            sortSel?.addEventListener('change', () => {
                const [key, dir] = (sortSel.value || 'finished:desc').split(':');
                if (key && dir) sortAttemptsTable(key, dir);
            });
            return;
        }

        const $ = window.jQuery;

        // 1. Select2 Dropdown Pilihan Paket & Tryout (Paling Atas)
        if (tryoutSel) {
            const $tryout = $(tryoutSel);
            if ($tryout.hasClass('select2-hidden-accessible')) {
                $tryout.select2('destroy');
            }
            $tryout.select2({
                width: '100%',
                placeholder: tryoutSel.dataset.placeholder || 'Cari paket atau Tryout...',
                minimumResultsForSearch: 0,
                dropdownCssClass: 'tm-s2-dropdown',
                language: TM_S2_LANG,
                matcher: matchPackageAndTryout,
                templateResult: formatTryoutHeroOption,
                templateSelection: formatTryoutHeroSelection,
            }).off('change.tmTryout').on('change.tmTryout', function () {
                navigateToSelectedTryout($(this).val());
            });
        }

        // 2. Select2 Filter Status (Leaderboard & Semua Percobaan)
        if (statusSel) {
            const $status = $(statusSel);
            if ($status.hasClass('select2-hidden-accessible')) {
                $status.select2('destroy');
            }
            $status.select2({
                width: '100%',
                placeholder: statusSel.dataset.placeholder || 'Filter Status',
                minimumResultsForSearch: 0,
                dropdownCssClass: 'tm-s2-dropdown',
                language: TM_S2_LANG,
            }).off('change.tmStatus').on('change.tmStatus', applyLiveFilters);
        }

        // 3. Select2 Urutkan Semua Percobaan
        initAttemptsSortSelect2();
    }

    function initAttemptsSortSelect2() {
        const sortSel = document.getElementById('tm-attempts-sort-select');
        if (!sortSel || !hasSelect2()) return;

        const $ = window.jQuery;
        const $sort = $(sortSel);
        if ($sort.hasClass('select2-hidden-accessible')) {
            $sort.select2('destroy');
        }
        $sort.select2({
            width: '100%',
            placeholder: sortSel.dataset.placeholder || 'Urutkan Percobaan',
            minimumResultsForSearch: 0,
            dropdownCssClass: 'tm-s2-dropdown',
            language: TM_S2_LANG,
        }).off('change.tmAttemptSort').on('change.tmAttemptSort', function () {
            const [key, dir] = String($(this).val() || 'finished:desc').split(':');
            if (key && dir) {
                sortAttemptsTable(key, dir);
            }
        });
    }

    function setSelectValueWithSelect2(selectEl, value) {
        if (!selectEl) return;
        selectEl.value = value;
        if (hasSelect2() && window.jQuery(selectEl).hasClass('select2-hidden-accessible')) {
            window.jQuery(selectEl).val(value).trigger('change.select2');
        }
    }

    // -------------------------------------------------------------------------
    // 1. TAB SWITCHER (LEADERBOARD VS SEMUA PERCOBAAN)
    // -------------------------------------------------------------------------
    function switchMonitorTab(tabName) {
        activeTab = tabName;
        document.querySelectorAll('.tm-tab-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.tmTab === tabName);
        });
        document.querySelectorAll('.tm-pane').forEach(pane => {
            pane.classList.toggle('active', pane.id === `tm-pane-${tabName}`);
        });

        // Sinkronkan query string ?tab=... tanpa reload agar tetap konsisten saat refresh
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabName);
            window.history.replaceState({}, '', url.toString());
        } catch (_) {}

        // Pastikan lebar Select2 di tab Semua Percobaan terhitung presisi saat tab dibuka
        if (tabName === 'attempts') {
            initAttemptsSortSelect2();
        }

        applyLiveFilters();
    }

    // -------------------------------------------------------------------------
    // 2. FILTER LIVE (PENCARIAN NAMA/EMAIL + STATUS PG)
    // -------------------------------------------------------------------------
    function applyLiveFilters() {
        const kw = (document.getElementById('tm-search-input')?.value || '').trim().toLowerCase();
        const statusVal = document.getElementById('tm-status-filter')?.value || 'all';

        const activePane = document.getElementById(`tm-pane-${activeTab}`);
        if (!activePane) return;

        activePane.querySelectorAll('.tm-filter-row').forEach(row => {
            const hay = (row.dataset.search || '').toLowerCase();
            const st = row.dataset.status || '';
            const matchKw = !kw || hay.includes(kw);
            const matchSt = statusVal === 'all' || st === statusVal;
            row.style.display = (matchKw && matchSt) ? '' : 'none';
        });

        syncAttemptBulkBar();
    }

    // -------------------------------------------------------------------------
    // 3. SORTING TABEL SEMUA PERCOBAAN (KLIK HEADER TH & SELECT2 URUTKAN)
    // -------------------------------------------------------------------------
    function sortAttemptsTable(key, dir) {
        const tbody = document.querySelector('#tm-attempts-table tbody');
        if (!tbody) return;

        attemptsSortState.key = key;
        attemptsSortState.dir = dir;

        const rows = Array.from(tbody.querySelectorAll('tr.tm-attempt-row'));
        const isText = key === 'user';
        const attrName = `sort${key.charAt(0).toUpperCase()}${key.slice(1)}`;

        rows.sort((a, b) => {
            const rawA = a.dataset[attrName] ?? '';
            const rawB = b.dataset[attrName] ?? '';
            let cmp = 0;

            if (isText) {
                cmp = String(rawA).localeCompare(String(rawB), 'id', { sensitivity: 'base' });
            } else {
                cmp = (Number(rawA) || 0) - (Number(rawB) || 0);
            }

            if (cmp === 0) {
                cmp = (Number(a.dataset.sortStarted) || 0) - (Number(b.dataset.sortStarted) || 0);
            }

            return dir === 'asc' ? cmp : -cmp;
        });

        const frag = document.createDocumentFragment();
        rows.forEach(r => frag.appendChild(r));
        tbody.appendChild(frag);

        // Update indikator panah pada header tabel
        document.querySelectorAll('#tm-attempts-table thead th.tm-sortable').forEach(th => {
            const arrow = th.querySelector('.tm-sort-arrow');
            const isMatch = th.dataset.sortKey === key;
            th.classList.toggle('is-sorted', isMatch);
            if (arrow) {
                arrow.textContent = isMatch ? (dir === 'asc' ? '▲' : '▼') : '⇅';
            }
        });

        // Sinkronkan tampilan Select2 dropdown urutkan jika kombinasinya tersedia
        const sortSelect = document.getElementById('tm-attempts-sort-select');
        if (sortSelect) {
            const targetVal = `${key}:${dir}`;
            const hasOption = Array.from(sortSelect.options).some(o => o.value === targetVal);
            if (hasOption) {
                setSelectValueWithSelect2(sortSelect, targetVal);
            }
        }

        syncAttemptBulkBar();
    }

    function bindAttemptsHeaderSorting() {
        document.querySelectorAll('#tm-attempts-table thead th.tm-sortable').forEach(th => {
            th.addEventListener('click', () => {
                const key = th.dataset.sortKey;
                if (!key) return;
                let nextDir = 'desc';
                if (attemptsSortState.key === key) {
                    nextDir = attemptsSortState.dir === 'asc' ? 'desc' : 'asc';
                } else {
                    nextDir = (key === 'user' || key === 'attempt') ? 'asc' : 'desc';
                }
                sortAttemptsTable(key, nextDir);
            });
        });
    }

    // -------------------------------------------------------------------------
    // 4. BULK SELECT & DELETE PERCOBAAN (KHUSUS ADMIN)
    // -------------------------------------------------------------------------
    function getVisibleAttemptCheckboxes() {
        const list = [];
        document.querySelectorAll('#tm-attempts-table tbody tr.tm-filter-row').forEach(tr => {
            if (tr.style.display !== 'none') {
                const chk = tr.querySelector('.tm-attempt-chk');
                if (chk) list.push(chk);
            }
        });
        return list;
    }

    function toggleAllAttemptChecks(checked) {
        getVisibleAttemptCheckboxes().forEach(chk => {
            chk.checked = checked;
        });
        syncAttemptBulkBar();
    }

    function syncAttemptBulkBar() {
        const checked = Array.from(document.querySelectorAll('.tm-attempt-chk:checked'));
        const visible = getVisibleAttemptCheckboxes();
        const counterEl = document.getElementById('tm-bulk-counter');
        const btnDel = document.getElementById('tm-btn-bulk-delete');
        const masterChk = document.getElementById('tm-check-all');

        if (counterEl) {
            counterEl.textContent = `${checked.length} percobaan dipilih`;
        }
        if (btnDel) {
            btnDel.disabled = checked.length === 0;
        }
        if (masterChk && visible.length > 0) {
            const visibleChecked = visible.filter(c => c.checked).length;
            masterChk.checked = visibleChecked === visible.length;
            masterChk.indeterminate = visibleChecked > 0 && visibleChecked < visible.length;
        }
    }

    function confirmDeleteSingleAttempt(info) {
        if (!cfg.isAdmin || !info?.url) return;

        const runSubmit = () => {
            const form = document.getElementById('tm-single-delete-form');
            if (!form) return;
            form.action = info.url;
            form.submit();
        };

        if (typeof Swal === 'undefined') {
            if (confirm(`Hapus Percobaan #${info.attempt_number} milik ${info.user_name} (Skor: ${info.total_score})?`)) {
                runSubmit();
            }
            return;
        }

        Swal.fire({
            icon: 'warning',
            title: 'Hapus Percobaan Tryout?',
            html: `
                <div style="text-align:left; font-size:13px; line-height:1.55;">
                    <div style="background:#fff1f2; border:1px solid #fecdd3; border-radius:10px; padding:10px 12px; margin-bottom:10px;">
                        <div><strong>Peserta:</strong> ${esc(info.user_name)}</div>
                        <div><strong>Tryout:</strong> [${esc(info.tryout_code)}] • Percobaan #${esc(info.attempt_number)} (ID #${esc(info.id)})</div>
                        <div><strong>Skor Tercatat:</strong> ${esc(info.total_score)} Poin</div>
                    </div>
                    <p style="margin:0; color:#475569;">
                        Seluruh jawaban pada sesi ini akan dihapus permanen, peringkat paket akan dihitung ulang, dan peserta dapat mengulang tryout secara bersih.
                    </p>
                </div>
            `,
            showCancelButton: true,
            reverseButtons: true,
            confirmButtonText: '🗑️ Ya, Hapus Permanen',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#e11d48',
            cancelButtonColor: '#64748b',
        }).then(res => {
            if (res.isConfirmed) {
                closeAttemptDetailModal();
                runSubmit();
            }
        });
    }

    function confirmBulkDeleteAttempts() {
        if (!cfg.isAdmin) return;
        const ids = Array.from(document.querySelectorAll('.tm-attempt-chk:checked')).map(c => c.value);
        if (ids.length === 0) return;

        const runBulkSubmit = () => {
            const container = document.getElementById('tm-bulk-hidden-inputs');
            const form = document.getElementById('tm-bulk-delete-form');
            if (!container || !form) return;
            container.innerHTML = ids
                .map(id => `<input type="hidden" name="attempt_ids[]" value="${esc(id)}">`)
                .join('');
            form.submit();
        };

        if (typeof Swal === 'undefined') {
            if (confirm(`Hapus permanen ${ids.length} percobaan tryout terpilih?`)) {
                runBulkSubmit();
            }
            return;
        }

        Swal.fire({
            icon: 'warning',
            title: `Hapus ${ids.length} Percobaan Terpilih?`,
            html: `
                <p style="font-size:13px; color:#475569; line-height:1.55; margin:0;">
                    Sebanyak <strong>${ids.length} sesi percobaan tryout</strong> beserta detail jawabannya akan dihapus permanen.
                    Peringkat dan peta diagnostik peserta terkait akan disinkronkan ulang secara otomatis.
                </p>
            `,
            showCancelButton: true,
            reverseButtons: true,
            confirmButtonText: `🗑️ Hapus ${ids.length} Percobaan`,
            cancelButtonText: 'Batal',
            confirmButtonColor: '#e11d48',
            cancelButtonColor: '#64748b',
        }).then(res => {
            if (res.isConfirmed) runBulkSubmit();
        });
    }

    // -------------------------------------------------------------------------
    // 5. MODAL DETAIL RAPOR PERCOBAAN PESERTA (XL+ & FULL SELECT2)
    // -------------------------------------------------------------------------
    async function openAttemptDetailModal(attemptId) {
        const modal = document.getElementById('tm-detail-modal');
        const titleEl = document.getElementById('tm-md-title');
        const kickerEl = document.getElementById('tm-md-kicker');
        const bodyEl = document.getElementById('tm-md-body');
        const footEl = document.getElementById('tm-md-foot');
        if (!modal || !bodyEl) return;

        destroySelect2In(modal);

        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';

        kickerEl.textContent = `SESI PERCOBAAN #${attemptId}`;
        titleEl.textContent = 'Memuat Rapor Hasil Tryout...';
        bodyEl.innerHTML = `
            <div class="tm-modal-loader">
                <div class="tm-spinner"></div>
                <p>Mengambil rincian skor, waktu kategori, peta sub-bab &amp; butir soal lengkap...</p>
            </div>
        `;
        footEl.innerHTML = `<button type="button" class="tm-btn-soft" onclick="closeAttemptDetailModal()">Tutup</button>`;

        const url = (cfg.detailUrlTemplate || '').replace('__ATTEMPT_ID__', encodeURIComponent(attemptId));
        try {
            const [resp] = await Promise.all([
                fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                }),
                ensureSelect2Ready(),
            ]);

            const data = await resp.json();
            if (!resp.ok) {
                throw new Error(data.message || `Gagal memuat detail (HTTP ${resp.status})`);
            }

            renderAttemptDetailContent(data);
        } catch (err) {
            titleEl.textContent = 'Gagal Memuat Detail';
            bodyEl.innerHTML = `
                <div class="tm-empty-box">
                    <div class="tm-eb-ico">⚠️</div>
                    <h4>Tidak Dapat Membuka Detail Percobaan</h4>
                    <p>${esc(err.message || 'Terjadi kesalahan koneksi ke server.')}</p>
                </div>
            `;
        }
    }

    function renderAttemptDetailContent(data) {
        const att = data.attempt;
        const cnt = data.counts || {};
        const cats = Array.isArray(data.categories) ? data.categories : [];
        const topics = Array.isArray(data.topics) ? data.topics : [];
        const questions = Array.isArray(data.questions) ? data.questions : [];

        // Reset state tabel soal modal
        modalQState.questions = questions;
        modalQState.sortKey = 'number';
        modalQState.sortDir = 'asc';
        modalQState.catFilter = 'ALL';
        modalQState.statusFilter = 'ALL';
        modalQState.keyword = '';

        document.getElementById('tm-md-kicker').textContent =
            `[${att.tryout_code}] ${att.tryout_title} • Percobaan #${att.attempt_number || '-'} • ID Sesi #${att.id}`;
        document.getElementById('tm-md-title').textContent = `${att.user_name} (${att.user_email})`;

        const heroStateClass = !att.is_finished ? '' : (att.is_passed ? 'is-pass' : 'is-fail');
        const statusBadge = !att.is_finished
            ? `<span class="tm-status-badge st-ongoing">⏳ Sedang Ujian</span>`
            : (att.is_passed
                ? `<span class="tm-status-badge st-pass">✅ Lulus Passing Grade</span>`
                : `<span class="tm-status-badge st-fail">⚠️ Belum Lulus Passing Grade</span>`);

        // 1. HERO SKOR UTAMA (TENGAH & PALING ATAS)
        const heroHtml = `
            <div class="tm-md-hero-card ${heroStateClass}">
                <div class="tm-md-hero-top">
                    <span class="tm-attempt-pill pill-tier-${(((Number(att.attempt_number || 1) - 1) % 5) + 1)}">
                        Percobaan #${esc(att.attempt_number || 1)}
                    </span>
                    ${statusBadge}
                </div>
                <div class="tm-md-hero-label">SKOR TOTAL PESERTA</div>
                <div class="tm-md-hero-score-wrap">
                    <span class="tm-md-hero-score">${esc(att.total_score)}</span>
                    ${Number(att.max_possible_score) > 0
                        ? `<span class="tm-md-hero-max">/ ${esc(att.max_possible_score)} Poin</span>`
                        : `<span class="tm-md-hero-max">Poin</span>`}
                </div>
                <div class="tm-md-hero-schedule">
                    🟢 Mulai: <strong>${esc(att.started_at)}</strong> &nbsp;•&nbsp;
                    🏁 Selesai: <strong>${esc(att.finished_at)}</strong>
                </div>

                <div class="tm-md-hero-metrics">
                    <div class="tm-md-stat">
                        <small>Akurasi Penuh</small>
                        <strong style="color:#059669;">${esc(att.accuracy_pct)}%</strong>
                    </div>
                    <div class="tm-md-stat">
                        <small>Durasi Total</small>
                        <strong>${esc(att.duration_label)}</strong>
                    </div>
                    <div class="tm-md-stat">
                        <small>Kecepatan Rata-rata</small>
                        <strong style="color:#6d28d9;">${esc(att.avg_speed_sec)} dtk/soal</strong>
                    </div>
                    <div class="tm-md-stat">
                        <small>Total Butir Soal</small>
                        <strong style="color:#2563eb;">${esc(cnt.total || 0)} Soal</strong>
                    </div>
                </div>

                <div class="tm-md-counts-row">
                    <span class="tm-pill pill-emerald-soft">✅ Benar: <b>${esc(cnt.correct || 0)}</b></span>
                    <span class="tm-pill pill-amber-soft">🟡 Parsial: <b>${esc(cnt.partial || 0)}</b></span>
                    <span class="tm-pill pill-rose-soft">❌ Salah: <b>${esc(cnt.wrong || 0)}</b></span>
                    <span class="tm-pill" style="background:#f1f5f9; color:#475569; border:1px solid #cbd5e1;">⬜ Kosong: <b>${esc(cnt.empty || 0)}</b></span>
                    <span class="tm-pill" style="background:#fff7ed; color:#9a3412; border:1px solid #fed7aa;">⏱️ Overtime: <b>${esc(cnt.overtime || 0)}</b></span>
                </div>
            </div>
        `;

        // 2. SKOR PER KATEGORI VS PASSING GRADE (+ TOTAL WAKTU & RATA-RATA PER SOAL)
        const categoriesHtml = cats.length > 0
            ? `<div class="tm-md-cats">${cats.map(c => `
                <div class="tm-md-cat-card">
                    <div class="tm-cb-head">
                        <span class="tm-cat-badge cat-${esc(c.category.toLowerCase())}">${esc(c.category)}</span>
                        <span class="tm-mini-cat ${c.is_passed ? 'mc-pass' : 'mc-fail'}">
                            ${c.is_passed ? '✅ Lulus' : '⚠️ Belum'} (PG ${esc(c.passing_grade)})
                        </span>
                    </div>
                    <div class="tm-md-cat-score-line">
                        <div>
                            <strong>${esc(c.score)}</strong>
                            <small>/ ${esc(c.max_score)} poin</small>
                        </div>
                        <small>Benar: <b>${esc(c.correct_count)}/${esc(c.total_questions)}</b></small>
                    </div>
                    <div class="tm-cb-bar">
                        <div class="tm-cb-fill" style="width:${esc(c.pct)}%; background:${c.is_passed ? '#10b981' : '#f43f5e'};"></div>
                    </div>
                    <div class="tm-md-cat-time-box">
                        <div class="tm-md-cat-time-cell">
                            <small>⏱️ Total Waktu Kategori</small>
                            <strong>${esc(c.total_time_label || '0d')}</strong>
                        </div>
                        <div class="tm-md-cat-time-cell">
                            <small>⚡ Rata-rata / Soal</small>
                            <strong style="color:#1d4ed8;">${esc(c.avg_time_per_question ?? 0)} dtk/soal</strong>
                        </div>
                    </div>
                </div>
            `).join('')}</div>`
            : `<p style="font-size:12.6px; color:#64748b; margin:0;">Belum ada jawaban yang terekam pada sesi ini.</p>`;

        // 3. PETA KOMPETENSI SUB-BAB (URUT DARI TERLEMAH)
        const topicsHtml = topics.length > 0
            ? `<div class="tm-md-topics">${topics.map(t => {
                const cls = t.status === 'Unggul' ? 'tp-unggul' : (t.status === 'Cukup' ? 'tp-cukup' : 'tp-lemah');
                return `
                    <div class="tm-md-topic-item ${cls}">
                        <div style="min-width:0;">
                            <strong style="display:block; color:#0f172a;">${esc(t.sub_chapter)}</strong>
                            <small style="color:#64748b;">${esc(t.category)} • ${esc(t.chapter)} • ⏱️ ${esc(t.avg_time)}d/soal</small>
                        </div>
                        <div style="text-align:right; flex-shrink:0;">
                            <strong style="display:block; font-size:13.4px;">${esc(t.accuracy)}%</strong>
                            <small style="color:#64748b;">${esc(t.correct)}/${esc(t.total)} • ${esc(t.status)}</small>
                        </div>
                    </div>
                `;
            }).join('')}</div>`
            : `<p style="font-size:12.6px; color:#64748b; margin:0;">Data pemetaan sub-bab belum tersedia.</p>`;

        // 4. RINCIAN JAWABAN PER BUTIR SOAL (SORTABLE SELECT2 + SOAL PENUH TIDAK TERPOTONG)
        const uniqueCats = Array.from(new Set(questions.map(q => q.category))).filter(Boolean);
        const qSectionHtml = questions.length > 0
            ? `
                <div class="tm-md-section">
                    <div class="tm-md-sec-head">
                        <h4 class="tm-md-sec-title">
                            📝 Rincian Jawaban per Butir Soal
                            <span style="font-weight:700; color:#64748b;" id="tm-md-q-count-label">(${questions.length} Soal)</span>
                        </h4>
                        <div class="tm-md-q-toolbar">
                            <input type="text" id="tm-md-q-search" class="tm-input tm-md-q-search"
                                placeholder="🔍 Cari teks soal atau sub-bab..." autocomplete="off">

                            <div class="tm-s2-modal-wrap">
                                <select id="tm-md-q-cat-filter" class="tm-input js-tm-select2-modal"
                                    data-placeholder="Filter Kategori">
                                    <option value="ALL">Semua Kategori</option>
                                    ${uniqueCats.map(c => `<option value="${esc(c)}">${esc(c)}</option>`).join('')}
                                </select>
                            </div>

                            <div class="tm-s2-modal-wrap">
                                <select id="tm-md-q-status-filter" class="tm-input js-tm-select2-modal"
                                    data-placeholder="Filter Status">
                                    <option value="ALL">Semua Status</option>
                                    <option value="correct">✅ Benar</option>
                                    <option value="partial">🟡 Parsial</option>
                                    <option value="wrong">❌ Salah</option>
                                    <option value="empty">⬜ Kosong</option>
                                    <option value="overtime">⏱️ Overtime</option>
                                </select>
                            </div>

                            <div class="tm-s2-modal-wrap is-sort">
                                <select id="tm-md-q-sort-select" class="tm-input js-tm-select2-modal"
                                    data-placeholder="Urutkan Soal">
                                    <option value="number:asc">No. Soal (1 → Akhir)</option>
                                    <option value="number:desc">No. Soal (Akhir → 1)</option>
                                    <option value="time:desc">Durasi Terlama → Tercepat</option>
                                    <option value="time:asc">Durasi Tercepat → Terlama</option>
                                    <option value="score:desc">Poin Tertinggi → Terendah</option>
                                    <option value="score:asc">Poin Terendah → Tertinggi</option>
                                    <option value="status:asc">Status (Salah/Kosong Dulu)</option>
                                    <option value="status:desc">Status (Benar Dulu)</option>
                                    <option value="category:asc">Kategori (A → Z)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="tm-md-qtable-wrap">
                        <table class="tm-md-qtable" id="tm-md-qtable">
                            <thead>
                                <tr>
                                    <th class="tm-q-sortable is-sorted" data-q-sort="number" style="width:74px;">
                                        No <span class="tm-sort-arrow">▲</span>
                                    </th>
                                    <th class="tm-q-sortable" data-q-sort="category">
                                        Kategori, Sub-Bab &amp; Isi Soal Lengkap <span class="tm-sort-arrow">⇅</span>
                                    </th>
                                    <th style="width:110px;">Jawab / Kunci</th>
                                    <th class="tm-q-sortable" data-q-sort="score" style="width:88px;">
                                        Poin <span class="tm-sort-arrow">⇅</span>
                                    </th>
                                    <th class="tm-q-sortable" data-q-sort="time" style="width:110px;">
                                        Durasi <span class="tm-sort-arrow">⇅</span>
                                    </th>
                                    <th class="tm-q-sortable" data-q-sort="status" style="width:105px;">
                                        Status <span class="tm-sort-arrow">⇅</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody id="tm-md-qtable-tbody"></tbody>
                        </table>
                    </div>
                </div>
            `
            : '';

        document.getElementById('tm-md-body').innerHTML = `
            ${heroHtml}

            <div class="tm-md-section">
                <div class="tm-md-sec-head">
                    <h4 class="tm-md-sec-title">📊 Skor per Kategori vs Passing Grade &amp; Audit Waktu Kategori</h4>
                </div>
                ${categoriesHtml}
            </div>

            <div class="tm-md-section">
                <div class="tm-md-sec-head">
                    <h4 class="tm-md-sec-title">🎯 Peta Kompetensi Sub-Bab (Urut dari Terlemah)</h4>
                </div>
                ${topicsHtml}
            </div>

            ${qSectionHtml}
        `;

        if (questions.length > 0) {
            bindModalQuestionControls();
            renderModalQuestionRows();
        }

        const footEl = document.getElementById('tm-md-foot');
        let footHtml = `<small style="font-size:12px; color:#64748b;">Evaluasi rapor hasil peserta secara real-time</small><div style="display:flex; gap:8px;">`;
        if (att.can_delete && att.delete_url) {
            const payloadStr = JSON.stringify({
                id: att.id,
                user_name: att.user_name,
                attempt_number: att.attempt_number || 1,
                total_score: att.total_score,
                tryout_code: att.tryout_code,
                url: att.delete_url,
            }).replace(/'/g, '&#39;');
            footHtml += `<button type="button" class="tm-btn-danger-sm" onclick='confirmDeleteSingleAttempt(${payloadStr})'>🗑️ Hapus Percobaan Ini</button>`;
        }
        footHtml += `<button type="button" class="tm-btn-soft" onclick="closeAttemptDetailModal()">Tutup</button></div>`;
        footEl.innerHTML = footHtml;
    }

    function bindModalQuestionControls() {
        const modal = document.getElementById('tm-detail-modal');
        const searchEl = document.getElementById('tm-md-q-search');
        const catEl = document.getElementById('tm-md-q-cat-filter');
        const statusEl = document.getElementById('tm-md-q-status-filter');
        const sortEl = document.getElementById('tm-md-q-sort-select');

        searchEl?.addEventListener('input', () => {
            modalQState.keyword = (searchEl.value || '').trim().toLowerCase();
            renderModalQuestionRows();
        });

        const handleCatChange = () => {
            modalQState.catFilter = catEl?.value || 'ALL';
            renderModalQuestionRows();
        };

        const handleStatusChange = () => {
            modalQState.statusFilter = statusEl?.value || 'ALL';
            renderModalQuestionRows();
        };

        const handleSortChange = () => {
            const [key, dir] = String(sortEl?.value || 'number:asc').split(':');
            if (key && dir) {
                modalQState.sortKey = key;
                modalQState.sortDir = dir;
                updateModalQuestionSortHeaders();
                renderModalQuestionRows();
            }
        };

        // Inisialisasi Select2 pada seluruh dropdown di dalam Modal XL
        if (hasSelect2() && modal) {
            const $ = window.jQuery;
            const $parent = $(modal);

            [catEl, statusEl, sortEl].forEach(sel => {
                if (!sel) return;
                const $sel = $(sel);
                if ($sel.hasClass('select2-hidden-accessible')) {
                    $sel.select2('destroy');
                }
                $sel.select2({
                    dropdownParent: $parent,
                    width: '100%',
                    placeholder: sel.dataset.placeholder || 'Pilih...',
                    minimumResultsForSearch: 0,
                    dropdownCssClass: 'tm-s2-dropdown-modal',
                    language: TM_S2_LANG,
                });
            });

            if (catEl) $(catEl).off('change.tmMdCat').on('change.tmMdCat', handleCatChange);
            if (statusEl) $(statusEl).off('change.tmMdSt').on('change.tmMdSt', handleStatusChange);
            if (sortEl) $(sortEl).off('change.tmMdSort').on('change.tmMdSort', handleSortChange);
        } else {
            catEl?.addEventListener('change', handleCatChange);
            statusEl?.addEventListener('change', handleStatusChange);
            sortEl?.addEventListener('change', handleSortChange);
        }

        document.querySelectorAll('#tm-md-qtable thead th.tm-q-sortable').forEach(th => {
            th.addEventListener('click', () => {
                const key = th.dataset.qSort;
                if (!key) return;
                if (modalQState.sortKey === key) {
                    modalQState.sortDir = modalQState.sortDir === 'asc' ? 'desc' : 'asc';
                } else {
                    modalQState.sortKey = key;
                    modalQState.sortDir = (key === 'number' || key === 'category') ? 'asc' : 'desc';
                }
                if (sortEl) {
                    const targetVal = `${modalQState.sortKey}:${modalQState.sortDir}`;
                    if (Array.from(sortEl.options).some(o => o.value === targetVal)) {
                        setSelectValueWithSelect2(sortEl, targetVal);
                    }
                }
                updateModalQuestionSortHeaders();
                renderModalQuestionRows();
            });
        });
    }

    function updateModalQuestionSortHeaders() {
        document.querySelectorAll('#tm-md-qtable thead th.tm-q-sortable').forEach(th => {
            const arrow = th.querySelector('.tm-sort-arrow');
            const isMatch = th.dataset.qSort === modalQState.sortKey;
            th.classList.toggle('is-sorted', isMatch);
            if (arrow) {
                arrow.textContent = isMatch ? (modalQState.sortDir === 'asc' ? '▲' : '▼') : '⇅';
            }
        });
    }

    function renderModalQuestionRows() {
        const tbody = document.getElementById('tm-md-qtable-tbody');
        const countLabel = document.getElementById('tm-md-q-count-label');
        if (!tbody) return;

        const filtered = modalQState.questions.filter(q => {
            if (modalQState.catFilter !== 'ALL' && q.category !== modalQState.catFilter) {
                return false;
            }
            if (modalQState.statusFilter === 'overtime') {
                if (!q.is_overtime) return false;
            } else if (modalQState.statusFilter !== 'ALL' && q.status !== modalQState.statusFilter) {
                return false;
            }
            if (modalQState.keyword) {
                const hay = `#${q.number} ${q.category} ${q.chapter} ${q.sub_chapter} ${q.question_text}`.toLowerCase();
                if (!hay.includes(modalQState.keyword)) return false;
            }
            return true;
        });

        const key = modalQState.sortKey;
        const dir = modalQState.sortDir;

        filtered.sort((a, b) => {
            let cmp = 0;
            if (key === 'number') {
                cmp = (Number(a.number) || 0) - (Number(b.number) || 0);
            } else if (key === 'category') {
                cmp = String(a.category || '').localeCompare(String(b.category || ''), 'id');
                if (cmp === 0) cmp = (Number(a.number) || 0) - (Number(b.number) || 0);
            } else if (key === 'score') {
                cmp = (Number(a.score_earned) || 0) - (Number(b.score_earned) || 0);
            } else if (key === 'time') {
                cmp = (Number(a.time_spent) || 0) - (Number(b.time_spent) || 0);
            } else if (key === 'status') {
                cmp = (Number(a.status_order) || 0) - (Number(b.status_order) || 0);
            }

            if (cmp === 0) {
                cmp = (Number(a.number) || 0) - (Number(b.number) || 0);
            }
            return dir === 'asc' ? cmp : -cmp;
        });

        if (countLabel) {
            countLabel.textContent = filtered.length === modalQState.questions.length
                ? `(${filtered.length} Soal)`
                : `(Menampilkan ${filtered.length} dari ${modalQState.questions.length} Soal)`;
        }

        if (filtered.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="6" style="text-align:center; padding:26px; color:#64748b;">
                        Tidak ada butir soal yang cocok dengan filter atau pencarian.
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = filtered.map(q => {
            const stLabel = q.status === 'correct' ? '✅ Benar'
                : (q.status === 'partial' ? '🟡 Parsial' : (q.status === 'wrong' ? '❌ Salah' : '⬜ Kosong'));

            const imgHtml = q.question_image
                ? `<div class="tm-q-img-wrap">
                        <a href="${esc(q.question_image)}" target="_blank" rel="noopener noreferrer" title="Klik untuk perbesar gambar">
                            <img src="${esc(q.question_image)}" alt="Gambar Soal #${esc(q.number)}" loading="lazy" referrerpolicy="no-referrer">
                        </a>
                   </div>`
                : '';

            const ansDetailHtml = (q.selected_text || q.correct_text)
                ? `<div class="tm-q-ans-detail">
                        ${q.selected_label !== '-'
                            ? `<div class="tm-q-ans-line ans-user"><strong>Jawaban Peserta (${esc(q.selected_label)}):</strong> ${esc(q.selected_text)}</div>`
                            : `<div class="tm-q-ans-line ans-user"><strong>Jawaban Peserta:</strong> Tidak dijawab</div>`}
                        ${q.correct_label !== '-'
                            ? `<div class="tm-q-ans-line ans-key"><strong>Kunci Terbaik (${esc(q.correct_label)}):</strong> ${esc(q.correct_text)}</div>`
                            : ''}
                   </div>`
                : '';

            return `
                <tr>
                    <td>
                        <strong style="font-size:13.5px; color:#0f172a;">#${esc(q.number)}</strong>
                        ${q.is_doubtful ? `<div style="font-size:10.5px; color:#d97706; font-weight:800; margin-top:3px;">⚑ Ragu</div>` : ''}
                    </td>
                    <td class="tm-q-cell-full">
                        <div class="tm-q-meta-line">
                            <span class="tm-cat-badge cat-${esc(q.category.toLowerCase())}">${esc(q.category)}</span>
                            <span class="tm-q-subchap">${esc(q.sub_chapter)}</span>
                            <span class="tm-q-chap">• ${esc(q.chapter)}</span>
                        </div>
                        <div class="tm-q-full-text js-math-render">${esc(q.question_text || '(Teks soal kosong)')}</div>
                        ${imgHtml}
                        ${ansDetailHtml}
                    </td>
                    <td style="white-space:nowrap;">
                        <strong style="font-size:13.5px; color:#1d4ed8;">${esc(q.selected_label)}</strong>
                        <span style="color:#94a3b8;">/</span>
                        <strong style="color:#059669;">${esc(q.correct_label)}</strong>
                    </td>
                    <td style="white-space:nowrap;">
                        <strong style="font-size:13.5px;">${esc(q.score_earned)}</strong><span style="color:#64748b;">/${esc(q.max_weight)}</span>
                    </td>
                    <td style="white-space:nowrap; color:${q.is_overtime ? '#e11d48' : '#334155'}; font-weight:${q.is_overtime ? '800' : '700'};">
                        ${esc(q.time_spent)} dtk ${q.is_overtime ? '⚠️' : ''}
                        <div style="font-size:10.6px; color:#64748b; font-weight:600;">Ideal ${esc(q.ideal_time)}d</div>
                    </td>
                    <td><span class="tm-qst ${esc(q.status)}">${stLabel}</span></td>
                </tr>
            `;
        }).join('');

        // Jika formatter matematika tersedia di halaman, format otomatis teks soal
        if (window.MathFormatter && typeof window.MathFormatter.renderAll === 'function') {
            window.MathFormatter.renderAll(tbody);
        }
    }

    function closeAttemptDetailModal() {
        const modal = document.getElementById('tm-detail-modal');
        if (!modal) return;
        destroySelect2In(modal);
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    // -------------------------------------------------------------------------
    // 6. EVENT LISTENERS
    // -------------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', async () => {
        await ensureSelect2Ready();
        initPageSelect2();

        document.querySelectorAll('.tm-tab-btn').forEach(btn => {
            btn.addEventListener('click', () => switchMonitorTab(btn.dataset.tmTab));
        });

        document.getElementById('tm-search-input')?.addEventListener('input', applyLiveFilters);

        bindAttemptsHeaderSorting();

        // Integrasi pencarian cepat dari topbar frame-admin (jika ada)
        const globalSearch = document.getElementById('fa-quick-search');
        if (globalSearch) {
            globalSearch.addEventListener('input', () => {
                const localInput = document.getElementById('tm-search-input');
                if (localInput) {
                    localInput.value = globalSearch.value;
                    applyLiveFilters();
                }
            });
        }

        // Tutup modal saat klik overlay atau tekan Escape
        const modal = document.getElementById('tm-detail-modal');
        modal?.addEventListener('click', e => {
            if (e.target === modal) closeAttemptDetailModal();
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') closeAttemptDetailModal();
        });

        syncAttemptBulkBar();
    });

    // Ekspos fungsi global untuk atribut onclick di Blade
    window.toggleAllAttemptChecks = toggleAllAttemptChecks;
    window.syncAttemptBulkBar = syncAttemptBulkBar;
    window.confirmDeleteSingleAttempt = confirmDeleteSingleAttempt;
    window.confirmBulkDeleteAttempts = confirmBulkDeleteAttempts;
    window.openAttemptDetailModal = openAttemptDetailModal;
    window.closeAttemptDetailModal = closeAttemptDetailModal;
})();
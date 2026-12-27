/* ==========================================================================
   INTERAKSI HALAMAN PAKETKU
   Fitur: Select2 Filter + Tab Kelas + Popup Hero Skor Tertinggi + Protected Viewer
   Lokasi: public/assets-dashboard/js/pages/paketku.js
   ========================================================================== */

(function () {
    'use strict';

    // ----------------------------------------------------------------------
    // 0. PRIVATE PROTECTED MEDIA VAULT
    // ----------------------------------------------------------------------
    let MEDIA_VAULT = {};
    let WM_IDENTITY = 'Peserta';

    (function hydrateProtectedVault() {
        try {
            if (typeof window.__PK_MEDIA_BLOB__ === 'string' && window.__PK_MEDIA_BLOB__.length > 0) {
                const binary = atob(window.__PK_MEDIA_BLOB__);
                const bytes = Uint8Array.from(binary, (c) => c.charCodeAt(0));
                const jsonStr = new TextDecoder('utf-8').decode(bytes);
                MEDIA_VAULT = JSON.parse(jsonStr) || {};
            }
            if (typeof window.__PK_WM_TEXT__ === 'string' && window.__PK_WM_TEXT__.trim()) {
                WM_IDENTITY = window.__PK_WM_TEXT__.trim();
            }
        } catch (err) {
            MEDIA_VAULT = {};
        } finally {
            try {
                delete window.__PK_MEDIA_BLOB__;
                delete window.__PK_WM_TEXT__;
            } catch (_) {
                window.__PK_MEDIA_BLOB__ = null;
                window.__PK_WM_TEXT__ = null;
            }
        }
    })();

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function syncToggleAllButtonState() {
        const btn = document.getElementById('pk-toggle-all-btn');
        const lbl = document.getElementById('pk-toggle-all-label');
        if (!btn || !lbl) return;

        const visibleCards = Array.from(document.querySelectorAll('.pk-pkg-card'))
            .filter((c) => c.style.display !== 'none');

        const allOpen = visibleCards.length > 0 && visibleCards.every((c) => c.classList.contains('is-open'));
        btn.dataset.expanded = allOpen ? 'true' : 'false';
        lbl.textContent = allOpen ? 'Lipat Semua' : 'Buka Semua';
    }

    // ----------------------------------------------------------------------
    // 1. ACCORDION PAKET, TAB INTERNAL & KELOMPOK TANGGAL KELAS
    // ----------------------------------------------------------------------
    window.togglePaketCard = function (pkgId) {
        const card = document.getElementById(`paket-card-${pkgId}`);
        if (card) {
            card.classList.toggle('is-open');
            syncToggleAllButtonState();
        }
    };

    window.toggleAllPaketCardsSmart = function () {
        const btn = document.getElementById('pk-toggle-all-btn');
        const shouldOpen = btn?.dataset.expanded !== 'true';

        document.querySelectorAll('.pk-pkg-card').forEach((card) => {
            if (card.style.display === 'none') return;
            card.classList.toggle('is-open', shouldOpen);
        });

        syncToggleAllButtonState();
    };

    window.toggleClassDateGroup = function (domId) {
        const group = document.getElementById(domId);
        if (group) group.classList.toggle('is-open');
    };

    window.switchPaketTab = function (pkgId, tabTarget, btnEl) {
        const card = document.getElementById(`paket-card-${pkgId}`);
        if (!card) return;

        card.querySelectorAll(`.pk-tab[data-pkg-id="${pkgId}"]`).forEach((tab) => {
            tab.classList.toggle('is-active', tab.dataset.tabTarget === tabTarget);
        });
        if (btnEl) btnEl.classList.add('is-active');

        card.querySelectorAll(`.pk-tab-panel[data-pkg-panel="${pkgId}"]`).forEach((panel) => {
            panel.classList.toggle('is-active', panel.dataset.tabPanel === tabTarget);
        });
    };

    // ----------------------------------------------------------------------
    // 2. PENCARIAN & FILTER TIPE PAKET
    // ----------------------------------------------------------------------
    window.applyPaketkuFilters = function () {
        const searchInput = document.getElementById('pk-live-search');
        const clearBtn = document.getElementById('pk-clear-search');
        const typeEl = document.getElementById('pk-filter-type');
        const emptyEl = document.getElementById('pk-filter-empty');

        const kw = (searchInput?.value || '').trim().toLowerCase();
        const selectedType = typeEl?.value || 'ALL';

        if (clearBtn) {
            clearBtn.style.display = kw ? 'inline-flex' : 'none';
        }

        const cards = document.querySelectorAll('.pk-pkg-card');
        let visiblePkgCount = 0;

        cards.forEach((card) => {
            const pkgId = card.dataset.pkgId;
            const pkgType = card.dataset.pkgType || '';
            const pkgSearch = card.dataset.search || '';
            const matchType = selectedType === 'ALL' || pkgType === selectedType;
            const matchPkgText = !kw || pkgSearch.includes(kw);

            let anyChildMatched = false;
            const panelsWithMatches = new Set();

            card.querySelectorAll('.pk-tab-panel').forEach((panel) => {
                const panelName = panel.dataset.tabPanel || '';

                if (panelName === 'kelas') {
                    panel.querySelectorAll('.pk-class-group').forEach((cg) => {
                        const dateSearch = cg.dataset.classDateSearch || '';
                        const matchDate = !kw || dateSearch.includes(kw);
                        let cgVisible = 0;

                        cg.querySelectorAll('.pk-media-card').forEach((mCard) => {
                            const show = !kw || matchDate || (mCard.dataset.mediaSearch || '').includes(kw);
                            mCard.style.display = show ? '' : 'none';
                            if (show) cgVisible++;
                        });

                        cg.querySelectorAll('.pk-to-card').forEach((toCard) => {
                            const show = !kw || matchDate || (toCard.dataset.toSearch || '').includes(kw);
                            toCard.style.display = show ? '' : 'none';
                            if (show) cgVisible++;
                        });

                        const showGroup = cgVisible > 0 || (kw && matchDate);
                        cg.style.display = showGroup ? '' : 'none';
                        if (showGroup) {
                            anyChildMatched = true;
                            panelsWithMatches.add('kelas');
                            if (kw) cg.classList.add('is-open');
                        }
                    });
                } else {
                    panel.querySelectorAll('.pk-to-card').forEach((toCard) => {
                        const show = !kw || (toCard.dataset.toSearch || '').includes(kw) || matchPkgText;
                        toCard.style.display = show ? '' : 'none';
                        if (show) {
                            anyChildMatched = true;
                            panelsWithMatches.add(panelName);
                        }
                    });

                    panel.querySelectorAll('.pk-media-card').forEach((mCard) => {
                        const show = !kw || (mCard.dataset.mediaSearch || '').includes(kw) || matchPkgText;
                        mCard.style.display = show ? '' : 'none';
                        if (show) {
                            anyChildMatched = true;
                            panelsWithMatches.add(panelName);
                        }
                    });
                }
            });

            const showPkg = matchType && (matchPkgText || anyChildMatched);
            card.style.display = showPkg ? '' : 'none';

            if (showPkg) {
                visiblePkgCount++;
                if (kw) {
                    card.classList.add('is-open');
                    const activePanel = card.querySelector('.pk-tab-panel.is-active');
                    const activeName = activePanel?.dataset.tabPanel || '';
                    if (panelsWithMatches.size > 0 && !panelsWithMatches.has(activeName)) {
                        const firstMatchTab = Array.from(panelsWithMatches)[0];
                        const tabBtn = card.querySelector(`.pk-tab[data-tab-target="${firstMatchTab}"]`);
                        window.switchPaketTab(pkgId, firstMatchTab, tabBtn);
                    }
                }
            }
        });

        if (emptyEl) {
            emptyEl.style.display = cards.length > 0 && visiblePkgCount === 0 ? 'block' : 'none';
        }

        syncToggleAllButtonState();
    };

    window.resetPaketkuFilters = function () {
        const searchInput = document.getElementById('pk-live-search');
        const globalSearch = document.getElementById('fp-global-search');
        const typeEl = document.getElementById('pk-filter-type');

        if (searchInput) searchInput.value = '';
        if (globalSearch) globalSearch.value = '';

        if (window.jQuery && window.jQuery.fn.select2 && document.querySelector('.pk-select2')) {
            window.jQuery('.pk-select2').val('ALL').trigger('change.select2');
        } else if (typeEl) {
            typeEl.value = 'ALL';
        }

        window.applyPaketkuFilters();
    };

    // ----------------------------------------------------------------------
    // 3. MODAL 1: POPUP RINGKASAN (UCAPAN + SKOR TERTINGGI + PASSING GRADE)
    // ----------------------------------------------------------------------
    window.openTryoutAnalysisModal = function (tryoutId) {
        const map = window.__PAKETKU_TRYOUT_ANALYSIS__ || {};
        const data = map[tryoutId] || map[String(tryoutId)];
        if (!data) return;

        const modal = document.getElementById('pk-analysis-modal');
        const codeEl = document.getElementById('pk-modal-code');
        const metaEl = document.getElementById('pk-modal-meta');
        const titleEl = document.getElementById('pk-modal-title');
        const bodyEl = document.getElementById('pk-modal-body');
        const catLink = document.getElementById('pk-modal-cat-link');
        const fullLink = document.getElementById('pk-modal-full-link');

        if (!modal || !bodyEl) return;

        codeEl.textContent = data.code || 'TO';
        metaEl.textContent = `${data.duration_minutes}m · ${data.attempt_count}x Sesi`;
        titleEl.textContent = data.title || 'Analisis Tryout';

        if (catLink) catLink.href = data.cat_url || '#';
        if (fullLink) {
            fullLink.href = data.latest_analysis_url || '#';
            fullLink.style.display = data.latest_analysis_url ? 'inline-flex' : 'none';
        }

        bodyEl.innerHTML = buildAnalysisModalHtml(data);
        bodyEl.scrollTop = 0;

        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };

    window.closeTryoutAnalysisModal = function () {
        const modal = document.getElementById('pk-analysis-modal');
        if (!modal) return;
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };

    function buildAnalysisModalHtml(d) {
        const history = Array.isArray(d.attempt_history) ? d.attempt_history : [];
        const categories = Array.isArray(d.category_breakdown) ? d.category_breakdown : [];
        const topics = Array.isArray(d.topic_diagnostics) ? d.topic_diagnostics : [];

        const isPassed = Boolean(d.is_passed_any || d.latest_is_passed);

        const heroBadge = isPassed
            ? '🎉 Selamat! Kamu Lulus Passing Grade'
            : '💪 Tetap Semangat! Sedikit Lagi Tembus PG';

        const heroSub = isPassed
            ? 'Pencapaian luar biasa! Pertahankan ritme belajarmu agar skor semakin tinggi dan konsisten.'
            : 'Jangan menyerah — evaluasi sub-tes yang masih di bawah target, pelajari pembahasannya, dan coba lagi!';

        // 1. Hero Spotlight: Ucapan Selamat / Penyemangat + Skor Tertinggi
        const heroHtml = `
            <div class="pk-m-section">
                <div class="pk-m-hero ${isPassed ? 'is-pass' : 'is-fail'}">
                    <div class="pk-m-hero-inner">
                        <div class="pk-m-hero-msg">${heroBadge}</div>
                        <p class="pk-m-hero-sub">${heroSub}</p>

                        <div class="pk-m-hero-score-wrap">
                            <span class="pk-m-hero-score-lbl">Skor Tertinggi</span>
                            <div class="pk-m-hero-score-val">
                                <strong>${escapeHtml(d.best_score)}</strong>
                                <span>Poin</span>
                            </div>
                        </div>

                        <div class="pk-m-hero-stats">
                            <span class="pk-m-hchip">Skor Terakhir: <b>${escapeHtml(d.latest_score)}</b></span>
                            <span class="pk-m-hchip">Akurasi: <b>${escapeHtml(d.accuracy_pct)}%</b> (${escapeHtml(d.total_correct)}/${escapeHtml(d.total_answered)})</span>
                            <span class="pk-m-hchip">Tempo: <b>${escapeHtml(d.avg_time_seconds)}d</b>/soal</span>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // 2. Rincian Passing Grade (Tepat di bawah Skor Tertinggi)
        let catHtml = '';
        if (categories.length > 0) {
            const catRows = categories.map((cb) => {
                const slug = String(cb.category || '').toLowerCase();
                const gapTxt = cb.is_passed ? `Lulus +${cb.gap_pg}` : `Kurang ${Math.abs(Number(cb.gap_pg) || 0)}`;
                return `
                    <div class="pk-pg-row">
                        <div class="pk-pg-meta">
                            <div class="pk-pg-left">
                                <span class="pk-cat-pill cat-${escapeHtml(slug)}">${escapeHtml(cb.category)}</span>
                                <small>${escapeHtml(cb.correct_count)}/${escapeHtml(cb.total_count)} benar</small>
                            </div>
                            <div class="pk-pg-right">
                                <strong>${escapeHtml(cb.score_earned)}</strong>
                                <small>/ PG ${escapeHtml(cb.passing_grade)}</small>
                                <span class="pk-gap ${cb.is_passed ? 'is-ok' : 'is-fail'}">${escapeHtml(gapTxt)}</span>
                            </div>
                        </div>
                        <div class="pk-pg-track">
                            <div class="pk-pg-fill ${cb.is_passed ? 'is-ok' : 'is-fail'}" style="width: ${cb.pct}%"></div>
                            ${cb.pg_marker_pct > 0 && cb.pg_marker_pct < 100
                                ? `<span class="pk-pg-mark" style="left: ${cb.pg_marker_pct}%" title="Batas PG ${cb.passing_grade}"></span>`
                                : ''}
                        </div>
                    </div>
                `;
            }).join('');

            catHtml = `
                <div class="pk-m-section">
                    <h4 class="pk-m-title">
                        <span>🎯 Rincian Passing Grade</span>
                        <span class="pk-muted">Sesi terakhir</span>
                    </h4>
                    <div class="pk-pg-panel">${catRows}</div>
                </div>
            `;
        }

        // 3. Peta Sub-Topik
        let topicsHtml = '';
        if (topics.length > 0) {
            const topicItems = topics.map((t) => {
                const st = String(t.status_label || 'Cukup').toLowerCase();
                const catSlug = String(t.category || '').toLowerCase();
                const fillCls = st === 'unggul' ? 'is-ok' : (st === 'lemah' ? 'is-fail' : 'is-idle');
                const pillCls = st === 'unggul' ? 'st-pass' : (st === 'lemah' ? 'st-fail' : 'st-idle');

                return `
                    <div class="pk-m-topic st-${escapeHtml(st)}">
                        <div class="pk-mt-top">
                            <span class="pk-cat-pill cat-${escapeHtml(catSlug)}">${escapeHtml(t.category)}</span>
                            <span class="pk-verdict ${pillCls}">${escapeHtml(t.status_label)}</span>
                        </div>
                        <div class="pk-mt-name">${escapeHtml(t.topic_name)}</div>
                        <div class="pk-mt-meta">
                            <span><b>${escapeHtml(t.accuracy_pct)}%</b> (${escapeHtml(t.total_correct)}/${escapeHtml(t.total_answered)})</span>
                            <span>${escapeHtml(t.avg_time_sec)}d/soal</span>
                        </div>
                        <div class="pk-pg-track">
                            <div class="pk-pg-fill ${fillCls}" style="width: ${t.accuracy_pct}%"></div>
                        </div>
                    </div>
                `;
            }).join('');

            topicsHtml = `
                <div class="pk-m-section">
                    <h4 class="pk-m-title">
                        <span>🧭 Peta Sub-Topik</span>
                        <span class="pk-muted">${topics.length} topik</span>
                    </h4>
                    <div class="pk-m-topic-grid">${topicItems}</div>
                </div>
            `;
        }

        // 4. Riwayat Sesi
        let tableHtml = '';
        if (history.length > 0) {
            const rows = [...history].reverse().map((h) => `
                <tr>
                    <td><strong>#${escapeHtml(h.attempt_number)}</strong></td>
                    <td>${escapeHtml(h.finished_label)}</td>
                    <td><strong>${escapeHtml(h.total_score)}</strong></td>
                    <td>${escapeHtml(h.accuracy_pct)}%</td>
                    <td>${escapeHtml(h.avg_time_seconds)}d</td>
                    <td>
                        <span class="pk-verdict ${h.is_passed ? 'st-pass' : 'st-fail'}">
                            ${h.is_passed ? 'Lulus' : 'Belum'}
                        </span>
                    </td>
                    <td>
                        <a href="${escapeHtml(h.analysis_url)}" class="pk-btn pk-btn-ghost pk-btn-sm">Bahas</a>
                    </td>
                </tr>
            `).join('');

            tableHtml = `
                <div class="pk-m-section">
                    <h4 class="pk-m-title">🗓️ Riwayat Sesi</h4>
                    <div class="pk-m-table-wrap">
                        <table class="pk-m-table">
                            <thead>
                                <tr>
                                    <th>Sesi</th>
                                    <th>Tanggal</th>
                                    <th>Skor</th>
                                    <th>Akurasi</th>
                                    <th>Tempo</th>
                                    <th>PG</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>${rows}</tbody>
                        </table>
                    </div>
                </div>
            `;
        }

        return heroHtml + catHtml + topicsHtml + tableHtml;
    }

    // ----------------------------------------------------------------------
    // 4. MODAL 2: PROTECTED EMBEDDED VIDEO & PDF VIEWER + ANTI-CAPTURE
    // ----------------------------------------------------------------------
    let isViewerOpen = false;
    let wmTimer = null;
    let guardBound = false;

    function extractYoutubeId(url) {
        if (!url) return null;
        try {
            if (url.includes('youtube.com/watch')) {
                return new URL(url).searchParams.get('v');
            }
            if (url.includes('youtube.com/shorts/')) {
                return url.split('youtube.com/shorts/')[1].split(/[?#&/]/)[0];
            }
            if (url.includes('youtube.com/embed/')) {
                return url.split('youtube.com/embed/')[1].split(/[?#&/]/)[0];
            }
            if (url.includes('youtu.be/')) {
                return url.split('youtu.be/')[1].split(/[?#&/]/)[0];
            }
        } catch (_) {
            return null;
        }
        return null;
    }

    function extractDriveId(url) {
        if (!url || !url.includes('drive.google.com')) return null;
        const m1 = url.match(/\/file\/d\/([a-zA-Z0-9_-]+)/);
        if (m1) return m1[1];
        const m2 = url.match(/[?&]id=([a-zA-Z0-9_-]+)/);
        return m2 ? m2[1] : null;
    }

    function extractVimeoId(url) {
        if (!url || !url.includes('vimeo.com')) return null;
        const m = url.match(/vimeo\.com\/(?:video\/)?(\d+)/);
        return m ? m[1] : null;
    }

    function isDirectVideoFile(url) {
        return /\.(mp4|webm|ogg|mov|m3u8)(\?|#|$)/i.test(url || '');
    }

    function buildProtectedEmbedHtml(item) {
        const rawSrc = (item.src || '').trim();
        const streamSrc = (item.stream || '').trim();
        const isPdf = item.kind === 'pdf';

        const ytId = extractYoutubeId(rawSrc);
        if (ytId) {
            const embedUrl = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(ytId)}?rel=0&modestbranding=1&iv_load_policy=3&fs=0&playsinline=1&disablekb=0`;
            return `
                <iframe class="pk-embed-frame"
                    src="${embedUrl}"
                    allow="autoplay; encrypted-media"
                    referrerpolicy="strict-origin-when-cross-origin"
                    title="${escapeHtml(item.title)}"></iframe>
                <div class="pk-link-shield pk-shield-yt-top" oncontextmenu="return false;"></div>
                <div class="pk-link-shield pk-shield-yt-logo" oncontextmenu="return false;"></div>
            `;
        }

        const driveId = extractDriveId(rawSrc);
        if (driveId) {
            const driveUrl = `https://drive.google.com/file/d/${encodeURIComponent(driveId)}/preview`;
            return `
                <iframe class="pk-embed-frame"
                    src="${driveUrl}"
                    allow="autoplay"
                    sandbox="allow-scripts allow-same-origin"
                    referrerpolicy="no-referrer"
                    title="${escapeHtml(item.title)}"></iframe>
                <div class="pk-link-shield pk-shield-drive-popout" oncontextmenu="return false;"></div>
            `;
        }

        const vimeoId = extractVimeoId(rawSrc);
        if (vimeoId) {
            const vimeoUrl = `https://player.vimeo.com/video/${encodeURIComponent(vimeoId)}?title=0&byline=0&portrait=0&badge=0`;
            return `
                <iframe class="pk-embed-frame"
                    src="${vimeoUrl}"
                    allow="autoplay; encrypted-media"
                    referrerpolicy="no-referrer"
                    title="${escapeHtml(item.title)}"></iframe>
                <div class="pk-link-shield pk-shield-drive-popout" oncontextmenu="return false;"></div>
            `;
        }

        const isExternalHttp = /^https?:\/\//i.test(rawSrc);
        const resolvedUrl = (!isExternalHttp && streamSrc) ? streamSrc : (rawSrc || streamSrc);

        if (!resolvedUrl) {
            return `<div class="pk-embed-fallback">Konten materi belum tersedia saat ini.</div>`;
        }

        if (isPdf) {
            const pdfUrl = resolvedUrl.includes('#')
                ? resolvedUrl
                : `${resolvedUrl}#toolbar=0&navpanes=0&scrollbar=1&view=FitH`;
            return `
                <iframe class="pk-embed-frame"
                    src="${escapeHtml(pdfUrl)}"
                    referrerpolicy="no-referrer"
                    title="${escapeHtml(item.title)}"></iframe>
                <div class="pk-link-shield pk-shield-pdf-actions" oncontextmenu="return false;"></div>
            `;
        }

        if (isDirectVideoFile(resolvedUrl) || resolvedUrl === streamSrc) {
            return `
                <video class="pk-embed-video"
                    controls
                    controlsList="nodownload noplaybackrate noremoteplayback"
                    disablePictureInPicture
                    playsinline
                    oncontextmenu="return false;">
                    <source src="${escapeHtml(resolvedUrl)}">
                    Browser Anda tidak mendukung pemutar video HTML5.
                </video>
            `;
        }

        return `
            <iframe class="pk-embed-frame"
                src="${escapeHtml(resolvedUrl)}"
                referrerpolicy="no-referrer"
                title="${escapeHtml(item.title)}"></iframe>
            <div class="pk-link-shield pk-shield-drive-popout" oncontextmenu="return false;"></div>
        `;
    }

    function updateDynamicWatermark() {
        const floatEl = document.getElementById('pk-wm-float');
        const gridEl = document.getElementById('pk-wm-grid');
        const nowStr = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        const wmText = `${WM_IDENTITY} • ${nowStr}`;

        if (floatEl) {
            floatEl.textContent = wmText;
            const topPct = 12 + Math.floor(Math.random() * 68);
            const leftPct = 8 + Math.floor(Math.random() * 52);
            floatEl.style.top = `${topPct}%`;
            floatEl.style.left = `${leftPct}%`;
        }

        if (gridEl && gridEl.children.length === 0) {
            const cells = [];
            for (let i = 0; i < 9; i++) {
                cells.push(`<span>${escapeHtml(WM_IDENTITY)}</span>`);
            }
            gridEl.innerHTML = cells.join('');
        }
    }

    function engagePrivacyCurtain(title, msg) {
        if (!isViewerOpen) return;
        const stage = document.getElementById('pk-viewer-stage');
        const titleEl = document.getElementById('pk-curtain-title');
        const msgEl = document.getElementById('pk-curtain-msg');
        if (!stage) return;

        stage.querySelectorAll('video').forEach((v) => {
            try { v.pause(); } catch (_) {}
        });

        if (titleEl && title) titleEl.textContent = title;
        if (msgEl && msg) msgEl.textContent = msg;
        stage.classList.add('is-shielded');
    }

    window.dismissPrivacyCurtain = function () {
        const stage = document.getElementById('pk-viewer-stage');
        if (stage) stage.classList.remove('is-shielded');
    };

    function bindAntiCaptureGuards() {
        if (guardBound) return;
        guardBound = true;

        if (navigator.mediaDevices && typeof navigator.mediaDevices.getDisplayMedia === 'function') {
            const origDisplayMedia = navigator.mediaDevices.getDisplayMedia.bind(navigator.mediaDevices);
            navigator.mediaDevices.getDisplayMedia = function () {
                if (isViewerOpen) {
                    engagePrivacyCurtain(
                        'Rekam Layar Tidak Diizinkan',
                        'Aktivitas tangkapan layar terdeteksi. Materi disembunyikan untuk melindungi hak cipta.'
                    );
                    return Promise.reject(new DOMException('Screen capture blocked', 'NotAllowedError'));
                }
                return origDisplayMedia.apply(this, arguments);
            };
        }

        const onKeyGuard = (e) => {
            if (!isViewerOpen) return;
            const key = (e.key || '').toLowerCase();
            const ctrlOrMeta = e.ctrlKey || e.metaKey;

            const isPrintScreen = e.key === 'PrintScreen' || e.keyCode === 44;
            const isMacShot = e.metaKey && e.shiftKey && ['3', '4', '5', '6'].includes(key);
            const isWinSnip = (e.metaKey || e.ctrlKey) && e.shiftKey && key === 's';
            const isSaveOrPrint = ctrlOrMeta && ['s', 'p', 'u'].includes(key);
            const isDevTools = e.key === 'F12' || (ctrlOrMeta && e.shiftKey && ['i', 'j', 'c'].includes(key));

            if (isPrintScreen || isMacShot || isWinSnip || isSaveOrPrint || isDevTools) {
                e.preventDefault();
                e.stopPropagation();

                if (isPrintScreen && navigator.clipboard?.writeText) {
                    navigator.clipboard.writeText('').catch(() => {});
                }

                engagePrivacyCurtain(
                    'Screenshot & Unduhan Diblokir',
                    'Demi keamanan materi belajar, tindakan screenshot, cetak, atau pengunduhan tidak diperbolehkan.'
                );
            }
        };

        window.addEventListener('keydown', onKeyGuard, true);
        window.addEventListener('keyup', (e) => {
            if (!isViewerOpen) return;
            if (e.key === 'PrintScreen' || e.keyCode === 44) {
                if (navigator.clipboard?.writeText) {
                    navigator.clipboard.writeText('').catch(() => {});
                }
                engagePrivacyCurtain(
                    'Screenshot Terdeteksi',
                    'Pengambilan tangkapan layar tidak diizinkan pada halaman materi terproteksi.'
                );
            }
        }, true);

        document.addEventListener('visibilitychange', () => {
            if (isViewerOpen && document.hidden) {
                engagePrivacyCurtain(
                    'Proteksi Privasi Aktif',
                    'Layar disembunyikan otomatis saat Anda meninggalkan jendela materi.'
                );
            }
        });

        window.addEventListener('blur', () => {
            if (!isViewerOpen) return;
            setTimeout(() => {
                const activeEl = document.activeElement;
                const modal = document.getElementById('pk-media-modal');
                if (activeEl && activeEl.tagName === 'IFRAME' && modal?.contains(activeEl)) {
                    return;
                }
                engagePrivacyCurtain(
                    'Proteksi Layar Aktif',
                    'Fokus jendela berpindah. Klik tombol di bawah untuk melanjutkan tampilan materi.'
                );
            }, 120);
        });

        document.addEventListener('contextmenu', (e) => {
            if (isViewerOpen) e.preventDefault();
        }, true);

        document.addEventListener('dragstart', (e) => {
            if (isViewerOpen) e.preventDefault();
        }, true);
    }

    window.openProtectedMedia = function (mediaId) {
        const item = MEDIA_VAULT[mediaId] || MEDIA_VAULT[String(mediaId)];
        if (!item) return;

        const modal = document.getElementById('pk-media-modal');
        const mount = document.getElementById('pk-embed-mount');
        const stage = document.getElementById('pk-viewer-stage');
        const kindEl = document.getElementById('pk-viewer-kind');
        const catEl = document.getElementById('pk-viewer-cat');
        const titleEl = document.getElementById('pk-viewer-title');
        const subEl = document.getElementById('pk-viewer-sub');

        if (!modal || !mount) return;

        bindAntiCaptureGuards();

        const isPdf = item.kind === 'pdf';
        kindEl.textContent = isPdf ? 'MODUL PDF' : 'VIDEO';
        kindEl.classList.toggle('is-pdf', isPdf);
        catEl.textContent = item.category || 'UMUM';
        titleEl.textContent = item.title || 'Materi Belajar';

        const metaParts = [item.date_label, item.chapter, item.sub_chapter, item.instructor].filter(Boolean);
        subEl.textContent = metaParts.join(' · ') || 'Materi Belajar';

        stage?.classList.remove('is-shielded');
        mount.innerHTML = buildProtectedEmbedHtml(item);

        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        isViewerOpen = true;

        updateDynamicWatermark();
        clearInterval(wmTimer);
        wmTimer = setInterval(updateDynamicWatermark, 7000);
    };

    window.closeProtectedMedia = function () {
        const modal = document.getElementById('pk-media-modal');
        const mount = document.getElementById('pk-embed-mount');
        const stage = document.getElementById('pk-viewer-stage');
        if (!modal) return;

        if (document.fullscreenElement) {
            document.exitFullscreen?.().catch(() => {});
        }

        isViewerOpen = false;
        clearInterval(wmTimer);
        wmTimer = null;

        stage?.classList.remove('is-shielded');
        if (mount) mount.innerHTML = '';

        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    };

    window.toggleProtectedFullscreen = function () {
        const shell = document.getElementById('pk-viewer-shell');
        if (!shell) return;

        if (!document.fullscreenElement && !document.webkitFullscreenElement) {
            const req = shell.requestFullscreen || shell.webkitRequestFullscreen || shell.msRequestFullscreen;
            if (typeof req === 'function') {
                Promise.resolve(req.call(shell)).catch(() => {});
            }
        } else {
            const exit = document.exitFullscreen || document.webkitExitFullscreen || document.msExitFullscreen;
            if (typeof exit === 'function') {
                Promise.resolve(exit.call(document)).catch(() => {});
            }
        }
    };

    function syncFullscreenButtonLabel() {
        const lbl = document.getElementById('pk-fs-label');
        if (!lbl) return;
        const isFs = Boolean(document.fullscreenElement || document.webkitFullscreenElement);
        lbl.textContent = isFs ? 'Keluar Fullscreen' : 'Layar Penuh';
    }

    document.addEventListener('fullscreenchange', syncFullscreenButtonLabel);
    document.addEventListener('webkitfullscreenchange', syncFullscreenButtonLabel);

    // ----------------------------------------------------------------------
    // 5. INISIALISASI SELECT2 & EVENT LISTENERS
    // ----------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', () => {
        const localSearch = document.getElementById('pk-live-search');
        const clearBtn = document.getElementById('pk-clear-search');
        const globalSearch = document.getElementById('fp-global-search');
        const analysisModal = document.getElementById('pk-analysis-modal');
        const mediaModal = document.getElementById('pk-media-modal');

        if (window.jQuery && window.jQuery.fn.select2 && document.querySelector('.pk-select2')) {
            const $selects = window.jQuery('.pk-select2');
            $selects.select2({
                width: '100%',
                minimumResultsForSearch: Infinity
            });
            $selects.on('change', () => window.applyPaketkuFilters());
        } else {
            document.querySelectorAll('.pk-select2').forEach((el) => {
                el.addEventListener('change', window.applyPaketkuFilters);
            });
        }

        if (localSearch) {
            localSearch.addEventListener('input', () => {
                if (globalSearch && globalSearch.value !== localSearch.value) {
                    globalSearch.value = localSearch.value;
                }
                window.applyPaketkuFilters();
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                if (localSearch) localSearch.value = '';
                if (globalSearch) globalSearch.value = '';
                window.applyPaketkuFilters();
                localSearch?.focus();
            });
        }

        if (globalSearch) {
            globalSearch.addEventListener('input', () => {
                if (localSearch && localSearch.value !== globalSearch.value) {
                    localSearch.value = globalSearch.value;
                }
                window.applyPaketkuFilters();
            });
        }

        if (analysisModal) {
            analysisModal.addEventListener('click', (e) => {
                if (e.target === analysisModal) window.closeTryoutAnalysisModal();
            });
        }

        if (mediaModal) {
            mediaModal.addEventListener('click', (e) => {
                if (e.target === mediaModal) window.closeProtectedMedia();
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                if (mediaModal?.classList.contains('is-open') && !document.fullscreenElement) {
                    window.closeProtectedMedia();
                } else if (analysisModal?.classList.contains('is-open')) {
                    window.closeTryoutAnalysisModal();
                }
            }
        });

        syncToggleAllButtonState();
    });
})();
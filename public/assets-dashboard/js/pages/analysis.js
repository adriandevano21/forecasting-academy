/* ==========================================================================
   JS HALAMAN ANALISIS & PEMBAHASAN TRYOUT
   Lokasi: public/assets-dashboard/js/pages/analysis.js
   Engine: Body-Portaled Modals + Celebration Popup + Canvas Confetti +
           Collapsible Switcher + Protected Video (16:9) & PDF.js Module Viewer +
           Watermark + Sticky Nav + Dual Prev/Next Bar + Rich Discussion &
           Math Formatter + GDrive Image Loader + Tom Select + SweetAlert2
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {

    /* ======================================================================
       0. REFERENSI MODAL UTAMA & HELPER DASAR (DEKLARASI AWAL ANTI-TDZ)
       ====================================================================== */
    const workspaceEl   = document.getElementById('an-workspace');
    const resultModal   = document.getElementById('an-result-popup-modal');
    const mvModal       = document.getElementById('an-media-viewer-modal');
    const qLayout       = document.getElementById('an-q-layout');
    const qStage        = document.getElementById('an-q-stage');
    const qSidebar      = document.getElementById('an-q-sidebar');
    const qNavBackdrop  = document.getElementById('an-q-nav-backdrop');

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function decodeBase64Utf8(b64) {
        if (!b64) return '';
        try {
            const bin = atob(b64);
            const bytes = Uint8Array.from(bin, (c) => c.charCodeAt(0));
            return new TextDecoder().decode(bytes);
        } catch {
            try { return atob(b64); } catch { return ''; }
        }
    }

    /**
     * Pindahkan elemen modal fixed langsung ke <body> agar tidak terjebak
     * containing-block (transform/animation/overflow/z-index) dari frame-peserta.
     */
    function portalToBody(el) {
        if (el && el.parentElement !== document.body) {
            document.body.appendChild(el);
        }
    }

    /**
     * Sinkronisasi kunci scroll body terpusat agar tidak pernah tertinggal
     * dalam kondisi overflow: hidden.
     */
    function syncBodyScrollLock() {
        const anyOpen = Boolean(
            resultModal?.classList.contains('is-open') ||
            mvModal?.classList.contains('is-open') ||
            qSidebar?.classList.contains('is-mobile-open')
        );
        document.body.style.overflow = anyOpen ? 'hidden' : '';
    }

    function extractGoogleDriveFileId(rawUrl) {
        if (!rawUrl || typeof rawUrl !== 'string') return null;
        const url = rawUrl.trim();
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

    function buildImageCandidates(rawUrl) {
        if (!rawUrl) return [];
        const cleanUrl = String(rawUrl).trim();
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

    function loadImageWithFallback(imgEl, rawUrl, onAllFailed) {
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
            const prevErr = imgEl.parentElement?.querySelector(':scope > .an-img-error-note');
            if (prevErr) prevErr.remove();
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

    function showImageFallbackError(imgEl) {
        if (!imgEl || !imgEl.parentElement) return;
        if (imgEl.parentElement.querySelector(':scope > .an-img-error-note')) return;

        const errEl = document.createElement('div');
        errEl.className = 'an-img-error-note';
        errEl.style.cssText = 'margin-top:8px;padding:10px 14px;border-radius:10px;background:#FFFBEB;border:1px solid #FDE68A;color:#92400E;font-size:0.8rem;font-weight:600;text-align:center;';
        errEl.innerHTML = '⚠️ Gambar tidak dapat dimuat. Pastikan koneksi stabil & izin file Google Drive sudah diatur ke <strong>"Siapa saja yang memiliki link"</strong>.';
        imgEl.insertAdjacentElement('afterend', errEl);
    }

    function hydrateAnalysisImages(root = document) {
        const imgs = root.querySelectorAll('.an-q-card img, .an-zoomable-img');
        imgs.forEach((img) => {
            if (img.dataset.imgHydrated === '1') return;
            img.dataset.imgHydrated = '1';

            const rawSrc = (img.getAttribute('data-raw-src') || img.getAttribute('src') || '').trim();
            if (!rawSrc) return;

            img.dataset.rawSrc = rawSrc;
            const driveId = extractGoogleDriveFileId(rawSrc);

            if (img.complete && img.naturalWidth > 0) {
                img.referrerPolicy = 'no-referrer';
                img.dataset.imgFailed = '0';
                return;
            }

            if (driveId || (img.complete && img.naturalWidth === 0)) {
                loadImageWithFallback(img, rawSrc, () => showImageFallbackError(img));
            } else {
                img.referrerPolicy = 'no-referrer';
                img.addEventListener('error', () => {
                    img.dataset.imgFailed = '1';
                    img.style.display = 'none';
                    showImageFallbackError(img);
                }, { once: true });
            }
        });
    }

    function formatInlineMathHtml(rawText) {
        if (rawText === null || rawText === undefined) return '';

        let html = escHtml(rawText);
        const tokens = [];
        const protect = (match) => {
            const key = `__MF_AN_${tokens.length}__`;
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

        html = html.replace(/([a-zA-Z0-9)])\^(-?\d+)/g, '$1<sup class="mf-sup">$2</sup>');
        html = html.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
        html = html.replace(/__MF_AN_(\d+)__/g, (_, i) => tokens[Number(i)] || '');
        return html;
    }

    function formatMathHtml(rawText) {
        if (rawText === null || rawText === undefined) return '';
        return formatInlineMathHtml(rawText).replace(/\r\n|\r|\n/g, '<br>');
    }

    function formatKeyedInline(text) {
        const kvMatch = text.match(/^([A-Za-zÀ-ÿ0-9\s()\/&-]{2,38}):\s+(.+)$/);
        if (kvMatch && !/https?$/i.test(kvMatch[1])) {
            return `<strong class="an-d-key">${formatInlineMathHtml(kvMatch[1])}:</strong> ${formatInlineMathHtml(kvMatch[2])}`;
        }
        return formatInlineMathHtml(text);
    }

    function isMathEquationLine(line) {
        const t = line.trim();
        if (!t) return false;
        if (/^[=≈⇒→⇔]/.test(t)) return true;
        const hasMathOp = /[=+\-−×÷*/^√]/.test(t) && /\d/.test(t);
        if (!hasMathOp) return false;
        const proseWords = t.match(/[A-Za-zÀ-ÿ]{3,}/g) || [];
        return proseWords.length <= 2 && t.length <= 95;
    }

    function formatDiscussionHtml(rawText) {
        if (!rawText) return '';

        const normalized = String(rawText)
            .replace(/\r\n|\r/g, '\n')
            .replace(/([^\n])\s+(•\s+)/g, '$1\n$2');

        const lines = normalized.split('\n');
        const out = [];

        let listType = null;
        let listItems = [];

        function flushBlock() {
            if (!listType || listItems.length === 0) {
                listType = null;
                listItems = [];
                return;
            }
            if (listType === 'ul') {
                out.push(`<ul class="an-d-list">${listItems.join('')}</ul>`);
            } else if (listType === 'ol') {
                out.push(`<ol class="an-d-olist">${listItems.join('')}</ol>`);
            } else if (listType === 'opt') {
                out.push(`<div class="an-d-opt-list">${listItems.join('')}</div>`);
            } else if (listType === 'math') {
                out.push(`<div class="an-d-math-block">${listItems.join('')}</div>`);
            } else if (listType === 'kv') {
                out.push(`<div class="an-d-kv-group">${listItems.join('')}</div>`);
            }
            listType = null;
            listItems = [];
        }

        function pushToBlock(type, itemHtml) {
            if (listType !== type) {
                flushBlock();
                listType = type;
            }
            listItems.push(itemHtml);
        }

        lines.forEach((rawLine) => {
            const line = rawLine.trim();
            if (!line) {
                flushBlock();
                return;
            }

            const ansMatch = line.match(/^(?:[•\-*▪▸–—]\s*)?(jawaban(?:\s+benar)?|kunci(?:\s+jawaban)?)\s*:\s*(.+)$/i);
            if (ansMatch) {
                flushBlock();
                out.push(`
                    <div class="an-d-answer">
                        <span class="an-d-answer-lbl">${escHtml(ansMatch[1])}</span>
                        <span class="an-d-answer-val">${formatInlineMathHtml(ansMatch[2])}</span>
                    </div>
                `);
                return;
            }

            const calloutMatch = line.match(/^(?:[•\-*▪▸–—]\s*)?(tips(?:\s+cepat)?|trik(?:\s+cepat)?|rumus(?:\s+cepat)?|catatan|note|ingat|penting|kesimpulan)\s*:\s*(.+)$/i);
            if (calloutMatch) {
                flushBlock();
                const label = calloutMatch[1].trim();
                const body = calloutMatch[2].trim();
                const low = label.toLowerCase();

                let tone = 'is-note';
                let icon = '📌';
                if (low.startsWith('tip') || low.startsWith('trik') || low.startsWith('rumus')) {
                    tone = 'is-tip';
                    icon = '💡';
                } else if (low.startsWith('kesimpulan')) {
                    tone = 'is-conclusion';
                    icon = '✅';
                }

                const formattedBody = formatInlineMathHtml(body);
                const mathCls = formattedBody.includes('mf-frac') ? ' mf-has-math' : '';
                out.push(`
                    <div class="an-d-callout ${tone}">
                        <span class="an-d-callout-ic" aria-hidden="true">${icon}</span>
                        <div class="an-d-callout-body${mathCls}">
                            <span class="an-d-callout-title">${escHtml(label)}:</span>${formattedBody}
                        </div>
                    </div>
                `);
                return;
            }

            const kvMatch = line.match(/^(?:[•\-*▪▸–—]\s*)?(diketahui|ditanya(?:kan)?|rumus|konsep|aspek)\s*:\s*(.+)$/i);
            if (kvMatch) {
                const valHtml = formatInlineMathHtml(kvMatch[2].trim());
                const mathCls = valHtml.includes('mf-frac') ? ' mf-has-math' : '';
                pushToBlock('kv', `
                    <div class="an-d-kv-row">
                        <span class="an-d-kv-lbl">${escHtml(kvMatch[1].trim())}</span>
                        <span class="${mathCls.trim()}">${valHtml}</span>
                    </div>
                `);
                return;
            }

            const headingMatch = line.match(/^(?:[•\-*▪▸–—]\s*)?([A-Za-zÀ-ÿ0-9\s\/()&-]{2,48}):\s*$/);
            if (headingMatch && !/^[A-E]$/i.test(headingMatch[1].trim())) {
                flushBlock();
                out.push(`
                    <div class="an-d-heading">
                        <span class="an-d-heading-dot" aria-hidden="true"></span>
                        <span>${escHtml(headingMatch[1].trim())}</span>
                    </div>
                `);
                return;
            }

            const optMatch = line.match(/^(?:[•\-*▪▸–—]\s*)?(?:opsi\s+|pilihan\s+)?([A-E])[\.\)\:]\s+(.+)$/);
            if (optMatch) {
                const bodyHtml = formatInlineMathHtml(optMatch[2].trim());
                const mathCls = bodyHtml.includes('mf-frac') ? ' mf-has-math' : '';
                pushToBlock('opt', `
                    <div class="an-d-opt-item">
                        <span class="an-d-opt-badge">${escHtml(optMatch[1])}</span>
                        <div class="an-d-li-body${mathCls}">${bodyHtml}</div>
                    </div>
                `);
                return;
            }

            const numMatch = line.match(/^(\d{1,2})[\.\)]\s+(.+)$/);
            if (numMatch) {
                const bodyHtml = formatKeyedInline(numMatch[2].trim());
                const mathCls = bodyHtml.includes('mf-frac') ? ' mf-has-math' : '';
                pushToBlock('ol', `
                    <li>
                        <span class="an-d-num">${escHtml(numMatch[1])}</span>
                        <div class="an-d-li-body${mathCls}">${bodyHtml}</div>
                    </li>
                `);
                return;
            }

            const bulletMatch = line.match(/^[•\-*▪▸–—]\s+(.+)$/);
            if (bulletMatch) {
                const bodyHtml = formatKeyedInline(bulletMatch[1].trim());
                const mathCls = bodyHtml.includes('mf-frac') ? ' mf-has-math' : '';
                pushToBlock('ul', `<li class="${mathCls.trim()}">${bodyHtml}</li>`);
                return;
            }

            if (isMathEquationLine(line)) {
                const stepCls = /^[=≈⇒→⇔]/.test(line) ? ' is-step' : '';
                const eqHtml = formatInlineMathHtml(line);
                const mathCls = eqHtml.includes('mf-frac') ? ' mf-has-math' : '';
                pushToBlock('math', `<div class="an-d-math-line${stepCls}${mathCls}">${eqHtml}</div>`);
                return;
            }

            flushBlock();
            const paraHtml = formatKeyedInline(line);
            const mathCls = paraHtml.includes('mf-frac') ? ' mf-has-math' : '';
            out.push(`<p class="an-d-para${mathCls}">${paraHtml}</p>`);
        });

        flushBlock();
        return out.join('');
    }

    function renderMathElements(root = document) {
        root.querySelectorAll('.js-math-render').forEach((el) => {
            if (el.dataset.mathRendered === '1') return;
            const raw = el.getAttribute('data-raw-text') ?? el.textContent;
            el.dataset.rawCopy = raw.trim();

            const formatted = formatMathHtml(raw);
            el.innerHTML = formatted;
            if (formatted.includes('mf-frac')) {
                el.classList.add('mf-has-math');
            }
            el.dataset.mathRendered = '1';
        });
    }

    function renderDiscussionElements(root = document) {
        root.querySelectorAll('.js-discussion-render').forEach((el) => {
            if (el.dataset.discRendered === '1') return;
            const raw = el.getAttribute('data-raw-text') ?? el.textContent;
            el.dataset.rawCopy = raw.trim();
            el.innerHTML = formatDiscussionHtml(raw);
            el.dataset.discRendered = '1';
        });
    }

    window.formatMathHtml = window.formatMathHtml || formatMathHtml;
    window.renderMathElements = window.renderMathElements || renderMathElements;
    renderMathElements(document);
    renderDiscussionElements(document);
    hydrateAnalysisImages(document);

    /* ======================================================================
       0A. ENGINE ANIMASI KONFETI & COUNT-UP SKOR (KHUSUS LULUS & POPUP)
       ====================================================================== */
    const prefersReducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    function animateScoreCountUp(el, duration = 850) {
        if (!el) return;
        const target = parseInt(el.dataset.targetScore || el.textContent || '0', 10);
        if (Number.isNaN(target) || target <= 0 || prefersReducedMotion) {
            el.textContent = String(target || 0);
            return;
        }

        const startTime = performance.now();
        function step(now) {
            const progress = Math.min(1, (now - startTime) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            el.textContent = String(Math.round(target * eased));
            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                el.textContent = String(target);
            }
        }
        requestAnimationFrame(step);
    }

    function launchConfetti(canvasEl, { particleCount = 95, durationMs = 4200, bursts = 2 } = {}) {
        if (!canvasEl || prefersReducedMotion) return () => {};
        const ctx = canvasEl.getContext('2d');
        if (!ctx) return () => {};

        const colors = ['#10b981', '#34d399', '#f59e0b', '#facc15', '#38bdf8', '#2563eb', '#ec4899', '#a855f7'];
        let width = 0;
        let height = 0;
        let rafId = null;
        let stopped = false;
        const particles = [];

        function resizeCanvas() {
            const rect = canvasEl.getBoundingClientRect();
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            width = Math.max(1, rect.width || window.innerWidth);
            height = Math.max(1, rect.height || window.innerHeight);
            canvasEl.width = Math.round(width * dpr);
            canvasEl.height = Math.round(height * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        }

        function spawnBurst(count, fromTop = true) {
            for (let i = 0; i < count; i++) {
                const isSideCannon = !fromTop && i % 2 === 0;
                const x = fromTop
                    ? Math.random() * width
                    : (i % 4 === 0 ? width * 0.12 : width * 0.88);
                const y = fromTop ? -12 - Math.random() * 80 : height * 0.45;
                const vx = isSideCannon
                    ? (x < width / 2 ? 2.5 + Math.random() * 4.5 : -(2.5 + Math.random() * 4.5))
                    : (Math.random() - 0.5) * 4.2;
                const vy = fromTop
                    ? 1.8 + Math.random() * 3.4
                    : -(4.5 + Math.random() * 5.2);

                particles.push({
                    x,
                    y,
                    vx,
                    vy,
                    w: 6 + Math.random() * 6,
                    h: 4 + Math.random() * 5,
                    color: colors[Math.floor(Math.random() * colors.length)],
                    rot: Math.random() * Math.PI * 2,
                    vRot: (Math.random() - 0.5) * 0.18,
                    gravity: 0.08 + Math.random() * 0.04,
                    drag: 0.992,
                    opacity: 1,
                    shape: Math.random() > 0.35 ? 'rect' : 'circle'
                });
            }
        }

        resizeCanvas();
        spawnBurst(particleCount, true);

        const onResize = () => { if (!stopped) resizeCanvas(); };
        window.addEventListener('resize', onResize);

        const burstTimers = [];
        if (bursts > 1) {
            burstTimers.push(setTimeout(() => {
                if (!stopped) spawnBurst(Math.round(particleCount * 0.65), false);
            }, 650));
        }

        const startAt = performance.now();

        function tick(now) {
            if (stopped) return;
            const elapsed = now - startAt;
            ctx.clearRect(0, 0, width, height);

            const fadeFactor = elapsed > durationMs * 0.72
                ? Math.max(0, 1 - (elapsed - durationMs * 0.72) / (durationMs * 0.28))
                : 1;

            let alive = 0;
            for (const p of particles) {
                p.vx *= p.drag;
                p.vy += p.gravity;
                p.x += p.vx;
                p.y += p.vy;
                p.rot += p.vRot;

                if (p.y < height + 30 && fadeFactor > 0.02) {
                    alive++;
                    ctx.save();
                    ctx.globalAlpha = p.opacity * fadeFactor;
                    ctx.translate(p.x, p.y);
                    ctx.rotate(p.rot);
                    ctx.fillStyle = p.color;
                    if (p.shape === 'circle') {
                        ctx.beginPath();
                        ctx.arc(0, 0, p.w * 0.42, 0, Math.PI * 2);
                        ctx.fill();
                    } else {
                        ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
                    }
                    ctx.restore();
                }
            }

            if (alive > 0 && elapsed < durationMs + 400) {
                rafId = requestAnimationFrame(tick);
            } else {
                ctx.clearRect(0, 0, width, height);
                window.removeEventListener('resize', onResize);
            }
        }

        rafId = requestAnimationFrame(tick);

        return () => {
            stopped = true;
            window.removeEventListener('resize', onResize);
            burstTimers.forEach(clearTimeout);
            if (rafId) cancelAnimationFrame(rafId);
            ctx.clearRect(0, 0, width, height);
        };
    }

    /* ======================================================================
       0B. POPUP HASIL OTOMATIS (DI-PORTAL KE <body>) & ANIMASI CARD UTAMA
       ====================================================================== */
    const resultBackdrop    = document.getElementById('an-rp-backdrop');
    const btnClosePopup     = document.getElementById('btn-close-result-popup');
    const btnContinuePopup  = document.getElementById('btn-rp-continue');
    const btnOpenQFromPopup = document.getElementById('btn-rp-open-questions');
    const popupConfettiEl   = document.getElementById('an-popup-confetti');
    const heroSpotlightEl   = document.getElementById('an-hero-spotlight');
    const heroConfettiEl    = document.getElementById('an-hero-confetti');

    portalToBody(resultModal);
    portalToBody(mvModal);

    let stopPopupConfetti = null;
    let heroAnimatedOnce = false;

    function triggerHeroCelebration() {
        if (heroAnimatedOnce) return;
        heroAnimatedOnce = true;

        const heroScoreEl = heroSpotlightEl?.querySelector('.an-score-number');
        animateScoreCountUp(heroScoreEl, 850);

        if (heroSpotlightEl?.dataset.passed === '1' && heroConfettiEl) {
            launchConfetti(heroConfettiEl, { particleCount: 70, durationMs: 3800, bursts: 2 });
        }
    }

    function openResultPopup() {
        if (!resultModal) return;
        resultModal.classList.add('is-open');
        syncBodyScrollLock();

        const popupScoreEl = resultModal.querySelector('.an-rp-score-num');
        animateScoreCountUp(popupScoreEl, 900);

        if (resultModal.dataset.passed === '1' && popupConfettiEl) {
            stopPopupConfetti = launchConfetti(popupConfettiEl, {
                particleCount: 115,
                durationMs: 4600,
                bursts: 2
            });
        }
    }

    function closeResultPopup(goToQuestions = false) {
        if (!resultModal) return;
        resultModal.classList.remove('is-open');
        syncBodyScrollLock();

        if (typeof stopPopupConfetti === 'function') {
            stopPopupConfetti();
            stopPopupConfetti = null;
        }

        if (goToQuestions) {
            openAnalysisTab('panel-questions');
        } else {
            triggerHeroCelebration();
        }
    }

    btnClosePopup?.addEventListener('click', () => closeResultPopup(false));
    btnContinuePopup?.addEventListener('click', () => closeResultPopup(false));
    resultBackdrop?.addEventListener('click', () => closeResultPopup(false));
    btnOpenQFromPopup?.addEventListener('click', () => closeResultPopup(true));

    if (resultModal && resultModal.dataset.autoOpen === '1') {
        requestAnimationFrame(() => setTimeout(openResultPopup, 100));
    } else {
        triggerHeroCelebration();
    }

    /* ======================================================================
       0C. TOGGLE SHOW/HIDE PILIH TRYOUT & PILIH PERCOBAAN (DEFAULT: HIDE)
       ====================================================================== */
    const btnToggleSwitcher = document.getElementById('btn-toggle-switcher');
    const switcherCollapse  = document.getElementById('an-switcher-collapse');

    function setSwitcherVisible(open) {
        if (!btnToggleSwitcher || !switcherCollapse) return;
        const isOpen = Boolean(open);
        switcherCollapse.classList.toggle('is-open', isOpen);
        switcherCollapse.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        btnToggleSwitcher.classList.toggle('is-open', isOpen);
        btnToggleSwitcher.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

        const lbl = btnToggleSwitcher.querySelector('.js-switcher-toggle-label');
        if (lbl) {
            lbl.textContent = isOpen ? 'Sembunyikan Pilihan' : 'Pilih Tryout & Sesi';
        }
    }

    btnToggleSwitcher?.addEventListener('click', () => {
        const currentlyOpen = switcherCollapse?.classList.contains('is-open');
        setSwitcherVisible(!currentlyOpen);
    });

    /* ======================================================================
       0D. STICKY TOP OFFSET SYNC & DETEKSI STICKY BAR SOAL
       ====================================================================== */
    const qNavBar      = document.getElementById('an-q-nav-bar');
    const qNavSentinel = document.getElementById('an-q-nav-sentinel');

    function syncStickyOffset() {
        if (!workspaceEl) return;
        const fpHeader = document.querySelector('.fp-header');
        const headerH  = fpHeader ? Math.ceil(fpHeader.getBoundingClientRect().height) : 70;
        const topGap   = headerH + 10;
        workspaceEl.style.setProperty('--an-sticky-top', `${topGap}px`);
    }

    syncStickyOffset();
    window.addEventListener('resize', syncStickyOffset);

    if (qNavBar && qNavSentinel && 'IntersectionObserver' in window) {
        const stickyObserver = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    qNavBar.classList.toggle('is-stuck', !entry.isIntersecting && entry.boundingClientRect.top < 120);
                });
            },
            { threshold: 0, rootMargin: '-80px 0px 0px 0px' }
        );
        stickyObserver.observe(qNavSentinel);
    }

    /* ======================================================================
       0E. SWEETALERT2 ENGINE
       ====================================================================== */
    const SWAL_ICONS = {
        blue: `<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>`,
        emerald: `<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`,
        amber: `<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>`,
        indigo: `<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`
    };

    function buildSwalHeader(title, subtitle, tone = 'blue') {
        return `
            <div class="an-mh-wrap">
                <div class="an-mh-icon ic-${tone}">${SWAL_ICONS[tone] || SWAL_ICONS.blue}</div>
                <div>
                    <div class="an-mh-title">${escHtml(title)}</div>
                    ${subtitle ? `<div class="an-mh-sub">${escHtml(subtitle)}</div>` : ''}
                </div>
            </div>
        `;
    }

    function swalToast(message, type = 'success') {
        if (typeof Swal === 'undefined') return;
        const extraClass = type === 'error' ? 'toast-error' : (type === 'info' ? 'toast-info' : '');
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: type,
            title: message,
            backdrop: false,
            showConfirmButton: false,
            timer: 2300,
            timerProgressBar: true,
            customClass: { popup: `an-swal-toast ${extraClass}` },
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
        });
    }

    function swalLoading(title = 'Memuat data...', sub = 'Mohon tunggu sebentar') {
        if (typeof Swal === 'undefined') return;
        Swal.fire({
            html: `
                <div class="an-loader-inline">
                    <div class="an-spinner-ring"></div>
                    <div>
                        <strong style="display:block;font-size:0.84rem;color:#0f172a;">${escHtml(title)}</strong>
                        <small style="font-size:0.73rem;color:#64748b;">${escHtml(sub)}</small>
                    </div>
                </div>
            `,
            showConfirmButton: false,
            allowOutsideClick: false,
            allowEscapeKey: false,
            width: '340px',
            customClass: { popup: 'an-swal-loader' }
        });
    }

    function swalConfirm({
        title,
        subtitle = '',
        html = '',
        tone = 'blue',
        confirmText = 'Lanjutkan',
        cancelText = 'Batal',
        confirmBtnClass = 'an-swal-confirm',
        width = '460px'
    }) {
        if (typeof Swal === 'undefined') {
            return Promise.resolve({ isConfirmed: window.confirm(title) });
        }

        const variantClass = tone === 'emerald' ? 'variant-emerald'
            : (tone === 'amber' ? 'variant-amber' : (tone === 'indigo' ? 'variant-indigo' : ''));

        return Swal.fire({
            title: buildSwalHeader(title, subtitle, tone),
            html: html,
            width: width,
            showCloseButton: true,
            showCancelButton: true,
            reverseButtons: true,
            confirmButtonText: confirmText,
            cancelButtonText: cancelText,
            buttonsStyling: false,
            focusCancel: false,
            customClass: {
                popup: `an-swal-popup ${variantClass}`,
                title: 'an-swal-title',
                closeButton: 'an-swal-close',
                htmlContainer: 'an-swal-html',
                actions: 'an-swal-actions',
                confirmButton: `an-swal-btn ${confirmBtnClass}`,
                cancelButton: 'an-swal-btn an-swal-cancel'
            }
        });
    }

    function navigateWithLoader(url, title, sub) {
        swalLoading(title, sub);
        window.location.href = url;
    }

    /* ======================================================================
       1. TOM SELECT: SWITCHER TRYOUT & PERCOBAAN
       ====================================================================== */
    const tryoutSelectEl  = document.getElementById('tryout-select');
    const attemptSelectEl = document.getElementById('attempt-select');
    const switcherScript  = document.getElementById('an-switcher-data');

    let switcherData = null;
    if (switcherScript) {
        try {
            switcherData = JSON.parse(switcherScript.textContent || '{}');
        } catch (err) {
            console.error('Gagal mem-parse data switcher analisis:', err);
            switcherData = null;
        }
    }

    function handleTryoutChange(meta, value, onConfirm, onCancel) {
        const title  = meta.title || meta.text || 'Tryout Pilihan';
        const hasAtt = Boolean(meta.has_attempts);

        if (hasAtt) {
            swalConfirm({
                title: 'Buka Analisis Tryout Lain?',
                subtitle: 'Menampilkan hasil percobaan terbaru tryout pilihan Anda',
                tone: 'blue',
                confirmText: 'Buka Analisis',
                confirmBtnClass: 'an-swal-confirm',
                html: `
                    <div class="an-swal-card">
                        <div class="an-swal-card-head">
                            <strong>${escHtml(title)}</strong>
                            <span class="ts-pill ts-pill-blue">${escHtml(meta.type || 'CBT')}</span>
                        </div>
                        <div class="an-swal-kv-grid">
                            <div class="an-swal-kv">
                                <small>Total Sesi</small>
                                <strong>${Number(meta.attempts || 0)}x Pengerjaan</strong>
                            </div>
                            <div class="an-swal-kv">
                                <small>Skor Tertinggi</small>
                                <strong>${Number(meta.best_score || 0)} Poin</strong>
                            </div>
                        </div>
                    </div>
                `
            }).then((res) => {
                if (res.isConfirmed) {
                    if (typeof onConfirm === 'function') onConfirm();
                    navigateWithLoader(value, 'Membuka Analisis...', title);
                } else if (typeof onCancel === 'function') {
                    onCancel();
                }
            });
        } else {
            swalConfirm({
                title: 'Tryout Belum Dikerjakan',
                subtitle: 'Mulai simulasi untuk melihat hasil & analisisnya',
                tone: 'emerald',
                confirmText: 'Mulai Kerjakan',
                confirmBtnClass: 'an-swal-confirm-emerald',
                html: `
                    <div class="an-swal-card">
                        <div class="an-swal-card-head">
                            <strong>${escHtml(title)}</strong>
                            <span class="ts-pill ts-pill-slate">Belum Ada Riwayat</span>
                        </div>
                        <div class="an-swal-kv-grid">
                            <div class="an-swal-kv">
                                <small>Jumlah Soal</small>
                                <strong>${Number(meta.total_questions || 0) || '-'} Butir</strong>
                            </div>
                            <div class="an-swal-kv">
                                <small>Durasi</small>
                                <strong>${Number(meta.duration || 0) || '-'} Menit</strong>
                            </div>
                        </div>
                    </div>
                    <div class="an-swal-notice nt-amber">
                        <span>Timer belum berjalan sebelum Anda menekan tombol mulai di halaman ruang ujian.</span>
                    </div>
                `
            }).then((res) => {
                if (res.isConfirmed) {
                    navigateWithLoader(value, 'Menyiapkan Ruang Ujian...', title);
                } else if (typeof onCancel === 'function') {
                    onCancel();
                }
            });
        }
    }

    function confirmOpenAttempt({ url, num, score, passed, date, isBest, onConfirm, onCancel }) {
        swalConfirm({
            title: `Buka Percobaan #${num}?`,
            subtitle: 'Berpindah ke laporan hasil & pembahasan sesi tersebut',
            tone: 'indigo',
            confirmText: `Buka Sesi #${num}`,
            confirmBtnClass: 'an-swal-confirm',
            html: `
                <div class="an-swal-card">
                    <div class="an-swal-card-head">
                        <strong>Percobaan #${escHtml(num)} ${isBest ? '★ Terbaik' : ''}</strong>
                        <span class="ts-pill ${passed ? 'ts-pill-emerald' : 'ts-pill-rose'}">
                            ${passed ? 'Lulus PG' : 'Belum Lulus'}
                        </span>
                    </div>
                    <div class="an-swal-kv-grid">
                        <div class="an-swal-kv">
                            <small>Skor Total</small>
                            <strong>${escHtml(score)} Poin</strong>
                        </div>
                        <div class="an-swal-kv">
                            <small>Waktu Selesai</small>
                            <strong>${escHtml(date)}</strong>
                        </div>
                    </div>
                </div>
            `
        }).then((res) => {
            if (res.isConfirmed) {
                if (typeof onConfirm === 'function') onConfirm();
                navigateWithLoader(url, `Memuat Sesi #${num}...`, 'Menyiapkan hasil & pembahasan');
            } else if (typeof onCancel === 'function') {
                onCancel();
            }
        });
    }

    try {
        if (tryoutSelectEl && typeof TomSelect !== 'undefined' && switcherData?.tryout) {
            const tryoutCfg       = switcherData.tryout;
            const tryoutOptions   = Array.isArray(tryoutCfg.options) ? tryoutCfg.options : [];
            const tryoutOptgroups = Array.isArray(tryoutCfg.optgroups) ? tryoutCfg.optgroups : [];
            const tryoutMap       = new Map(tryoutOptions.map(o => [o.value, o]));

            tryoutSelectEl.innerHTML = '';

            let prevTryoutUrl     = tryoutCfg.selected || (tryoutOptions[0]?.value ?? '');
            let isRevertingTryout = false;

            new TomSelect(tryoutSelectEl, {
                dropdownParent: 'body',
                maxOptions: 200,
                allowEmptyOption: false,
                valueField: 'value',
                labelField: 'title',
                optgroupField: 'optgroup',
                optgroupValueField: 'value',
                optgroupLabelField: 'label',
                lockOptgroupOrder: true,
                sortField: [{ field: '$order' }],
                optgroups: tryoutOptgroups,
                options: tryoutOptions,
                items: prevTryoutUrl ? [prevTryoutUrl] : [],
                searchField: ['title', 'group', 'type', 'text'],
                render: {
                    optgroup_header: (data, escape) => `<div class="optgroup-header">${escape(data.label)}</div>`,
                    option: (data, escape) => {
                        const meta      = tryoutMap.get(data.value) || data;
                        const title     = meta.title || meta.text || '';
                        const hasAtt    = Boolean(meta.has_attempts);
                        const attempts  = Number(meta.attempts || 0);
                        const bestScore = Number(meta.best_score || 0);
                        const isCurr    = Boolean(meta.is_current);

                        const badges = hasAtt
                            ? `<span class="ts-pill ts-pill-blue">${attempts}x</span>
                               <span class="ts-pill ${meta.best_is_passed ? 'ts-pill-emerald' : 'ts-pill-amber'}">★ ${bestScore}</span>`
                            : `<span class="ts-pill ts-pill-slate">Belum</span>`;

                        return `
                            <div class="an-ts-opt-card">
                                <div class="an-ts-opt-main">
                                    <div class="an-ts-opt-title">
                                        <span>${escape(title)}</span>
                                        ${isCurr ? `<span class="ts-pill ts-pill-current">Aktif</span>` : ''}
                                    </div>
                                    <div class="an-ts-opt-sub">
                                        <span>${escape(meta.type || 'CBT')}</span>
                                        ${meta.total_questions > 0 ? `<span>· ${meta.total_questions} soal</span>` : ''}
                                        ${meta.duration > 0 ? `<span>· ${meta.duration}m</span>` : ''}
                                    </div>
                                </div>
                                <div class="an-ts-badges">${badges}</div>
                            </div>
                        `;
                    },
                    item: (data, escape) => {
                        const meta   = tryoutMap.get(data.value) || data;
                        const title  = meta.title || meta.text || '';
                        const hasAtt = Boolean(meta.has_attempts);
                        const pill   = hasAtt
                            ? `<span class="ts-pill ts-pill-blue">${Number(meta.attempts || 0)}x · ★ ${Number(meta.best_score || 0)}</span>`
                            : `<span class="ts-pill ts-pill-slate">Baru</span>`;

                        return `
                            <div class="an-ts-item-row">
                                <span class="an-ts-item-title">${escape(title)}</span>
                                ${pill}
                            </div>
                        `;
                    },
                    no_results: (data, escape) => `<div class="no-results">Tryout "<strong>${escape(data.input)}</strong>" tidak ditemukan.</div>`
                },
                onInitialize() {
                    this.wrapper.classList.add('an-ts-wrapper');
                    this.dropdown.classList.add('an-ts-dropdown');
                },
                onChange(value) {
                    if (isRevertingTryout || !value || value === prevTryoutUrl) return;
                    const meta = tryoutMap.get(value) || this.options[value] || {};
                    handleTryoutChange(
                        meta,
                        value,
                        () => { prevTryoutUrl = value; },
                        () => {
                            isRevertingTryout = true;
                            this.setValue(prevTryoutUrl, true);
                            isRevertingTryout = false;
                        }
                    );
                }
            });
        } else if (tryoutSelectEl) {
            let prevIdx = tryoutSelectEl.selectedIndex;
            const tryoutMap = new Map((switcherData?.tryout?.options || []).map(o => [o.value, o]));
            tryoutSelectEl.addEventListener('change', () => {
                const val  = tryoutSelectEl.value;
                const meta = tryoutMap.get(val) || { title: tryoutSelectEl.options[tryoutSelectEl.selectedIndex]?.text, has_attempts: true };
                handleTryoutChange(
                    meta,
                    val,
                    () => { prevIdx = tryoutSelectEl.selectedIndex; },
                    () => { tryoutSelectEl.selectedIndex = prevIdx; }
                );
            });
        }

        if (attemptSelectEl && typeof TomSelect !== 'undefined' && switcherData?.attempt) {
            const attemptCfg     = switcherData.attempt;
            const attemptOptions = Array.isArray(attemptCfg.options) ? attemptCfg.options : [];
            const attemptMap     = new Map(attemptOptions.map(o => [o.value, o]));

            attemptSelectEl.innerHTML = '';

            let prevAttemptUrl     = attemptCfg.selected || (attemptOptions[0]?.value ?? '');
            let isRevertingAttempt = false;

            new TomSelect(attemptSelectEl, {
                dropdownParent: 'body',
                maxOptions: 100,
                allowEmptyOption: false,
                valueField: 'value',
                labelField: 'text',
                sortField: [{ field: '$order' }],
                options: attemptOptions,
                items: prevAttemptUrl ? [prevAttemptUrl] : [],
                searchField: ['text', 'date', 'status_text'],
                render: {
                    option: (data, escape) => {
                        const meta     = attemptMap.get(data.value) || data;
                        const num      = Number(meta.attempt_number || 1);
                        const score    = Number(meta.score || 0);
                        const passed   = Boolean(meta.is_passed);
                        const isBest   = Boolean(meta.is_best);
                        const isLatest = Boolean(meta.is_latest);
                        const isCurr   = Boolean(meta.is_current);
                        const diff     = meta.score_diff;

                        let diffHtml = '';
                        if (diff !== null && diff !== undefined) {
                            const cls  = Number(diff) >= 0 ? 'c-emerald' : 'c-rose';
                            const sign = Number(diff) >= 0 ? '+' : '';
                            diffHtml   = `<span>· <strong class="${cls}">${sign}${diff}</strong></span>`;
                        }

                        return `
                            <div class="an-ts-opt-card">
                                <div class="an-ts-opt-main">
                                    <div class="an-ts-opt-title">
                                        <span>Percobaan #${num}</span>
                                        ${isCurr ? `<span class="ts-pill ts-pill-current">Dibuka</span>` : ''}
                                        ${isLatest ? `<span class="ts-pill ts-pill-blue">Terbaru</span>` : ''}
                                        ${isBest ? `<span class="ts-pill ts-pill-amber">★ Terbaik</span>` : ''}
                                    </div>
                                    <div class="an-ts-opt-sub">
                                        <span>${escape(meta.date || 'Selesai')}</span>
                                        ${diffHtml}
                                    </div>
                                </div>
                                <div class="an-ts-badges">
                                    <strong style="font-size:0.82rem;color:#0f172a;">${score}p</strong>
                                    <span class="ts-pill ${passed ? 'ts-pill-emerald' : 'ts-pill-rose'}">
                                        ${passed ? 'Lulus' : 'Belum'}
                                    </span>
                                </div>
                            </div>
                        `;
                    },
                    item: (data, escape) => {
                        const meta   = attemptMap.get(data.value) || data;
                        const num    = Number(meta.attempt_number || 1);
                        const score  = Number(meta.score || 0);
                        const passed = Boolean(meta.is_passed);

                        return `
                            <div class="an-ts-item-row">
                                <span class="an-ts-item-title">
                                    Sesi #${num} · ${score} Poin ${meta.is_best ? '★' : ''}
                                </span>
                                <span class="ts-pill ${passed ? 'ts-pill-emerald' : 'ts-pill-rose'}">
                                    ${passed ? 'Lulus' : 'Belum'}
                                </span>
                            </div>
                        `;
                    },
                    no_results: (data, escape) => `<div class="no-results">Sesi "<strong>${escape(data.input)}</strong>" tidak ditemukan.</div>`
                },
                onInitialize() {
                    this.wrapper.classList.add('an-ts-wrapper');
                    this.dropdown.classList.add('an-ts-dropdown');
                },
                onChange(value) {
                    if (isRevertingAttempt || !value || value === prevAttemptUrl) return;
                    const meta = attemptMap.get(value) || this.options[value] || {};
                    confirmOpenAttempt({
                        url: value,
                        num: meta.attempt_number || 1,
                        score: meta.score || 0,
                        passed: Boolean(meta.is_passed),
                        date: meta.date || 'Selesai',
                        isBest: Boolean(meta.is_best),
                        onConfirm: () => { prevAttemptUrl = value; },
                        onCancel: () => {
                            isRevertingAttempt = true;
                            this.setValue(prevAttemptUrl, true);
                            isRevertingAttempt = false;
                        }
                    });
                }
            });
        } else if (attemptSelectEl) {
            let prevIdx = attemptSelectEl.selectedIndex;
            const attemptMap = new Map((switcherData?.attempt?.options || []).map(o => [o.value, o]));
            attemptSelectEl.addEventListener('change', () => {
                const val  = attemptSelectEl.value;
                const meta = attemptMap.get(val) || {};
                confirmOpenAttempt({
                    url: val,
                    num: meta.attempt_number || 1,
                    score: meta.score || 0,
                    passed: Boolean(meta.is_passed),
                    date: meta.date || 'Selesai',
                    isBest: Boolean(meta.is_best),
                    onConfirm: () => { prevIdx = attemptSelectEl.selectedIndex; },
                    onCancel: () => { attemptSelectEl.selectedIndex = prevIdx; }
                });
            });
        }
    } catch (err) {
        console.error('TomSelect switcher init fallback:', err);
    }

    /* ======================================================================
       2. KONFIRMASI SWEETALERT2 (KERJAKAN ULANG & PINDAH SESI)
       ====================================================================== */
    document.querySelectorAll('.js-confirm-retake').forEach(link => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            const href     = link.getAttribute('href');
            const title    = link.dataset.tryoutTitle || 'Tryout Ini';
            const duration = link.dataset.duration || '-';
            const totalQ   = link.dataset.totalQ || '-';
            const count    = Number(link.dataset.attemptsCount || 0);

            swalConfirm({
                title: 'Kerjakan Ulang Tryout?',
                subtitle: 'Memulai sesi baru tanpa menghapus riwayat lama',
                tone: 'amber',
                confirmText: 'Lanjut ke Ruang Ujian',
                confirmBtnClass: 'an-swal-confirm-amber',
                html: `
                    <div class="an-swal-card">
                        <div class="an-swal-card-head">
                            <strong>${escHtml(title)}</strong>
                            <span class="ts-pill ts-pill-amber">Percobaan ke-${count + 1}</span>
                        </div>
                        <div class="an-swal-kv-grid">
                            <div class="an-swal-kv">
                                <small>Total Soal</small>
                                <strong>${escHtml(totalQ)} Butir</strong>
                            </div>
                            <div class="an-swal-kv">
                                <small>Durasi</small>
                                <strong>${escHtml(duration)} Menit</strong>
                            </div>
                        </div>
                    </div>
                    <div class="an-swal-notice nt-blue">
                        <span>Riwayat skor dan pembahasan percobaan sebelumnya tetap tersimpan aman.</span>
                    </div>
                `
            }).then((res) => {
                if (res.isConfirmed && href) {
                    navigateWithLoader(href, 'Membuka Ruang Ujian...', title);
                }
            });
        });
    });

    document.querySelectorAll('.js-confirm-attempt').forEach(link => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            const href = link.getAttribute('href');
            if (!href) return;

            confirmOpenAttempt({
                url: href,
                num: link.dataset.attemptNum || 1,
                score: link.dataset.attemptScore || 0,
                passed: link.dataset.attemptPassed === '1',
                date: link.dataset.attemptDate || 'Selesai',
                isBest: link.dataset.attemptBest === '1'
            });
        });
    });

    /* ======================================================================
       3. NAVIGASI 4 TAB ANALISIS
       ====================================================================== */
    const tabBtns   = document.querySelectorAll('[data-an-tab]');
    const tabPanels = document.querySelectorAll('.an-tab-panel');

    function openAnalysisTab(targetId) {
        tabBtns.forEach(btn => {
            const isAct = btn.dataset.anTab === targetId;
            btn.classList.toggle('active', isAct);
            btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
        });
        tabPanels.forEach(panel => panel.classList.toggle('active', panel.id === targetId));
        syncStickyOffset();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    tabBtns.forEach(btn => btn.addEventListener('click', () => openAnalysisTab(btn.dataset.anTab)));
    document.querySelectorAll('.js-switch-tab').forEach(btn => {
        btn.addEventListener('click', () => openAnalysisTab(btn.dataset.targetTab));
    });

    /* ======================================================================
       4. BEDAH SOAL (FILTER, MATRIX, DUAL PREV/NEXT, PROGRESS & MOBILE DRAWER)
       ====================================================================== */
    const slides       = Array.from(document.querySelectorAll('.an-q-card'));
    const matrixGroups = Array.from(document.querySelectorAll('#q-number-matrix .an-matrix-group'));
    const matrixBtns   = Array.from(document.querySelectorAll('#q-number-matrix .matrix-btn'));
    const matrixBtnMap = new Map();
    matrixBtns.forEach(btn => matrixBtnMap.set(parseInt(btn.dataset.gotoIndex, 10), btn));

    const catPills            = document.querySelectorAll('#q-category-filters .an-pill');
    const filterPills         = document.querySelectorAll('#q-status-filters .an-pill');
    const searchInput         = document.getElementById('q-search-input');
    const emptyBox            = document.getElementById('q-filter-empty');
    const btnResetFilter      = document.getElementById('btn-reset-q-filter');
    const prevBtns            = Array.from(document.querySelectorAll('.js-q-prev'));
    const nextBtns            = Array.from(document.querySelectorAll('.js-q-next'));
    const counterLabel        = document.getElementById('active-q-position');
    const counterBottomLabel  = document.getElementById('active-q-position-bottom');
    const progressFillEl      = document.getElementById('an-q-progress-fill');
    const bottomNavBarEl      = document.getElementById('an-q-bottom-bar');
    const sideVisibleCountEl  = document.getElementById('an-side-visible-count');

    const openNavBtns         = Array.from(document.querySelectorAll('.js-open-q-nav'));
    const btnToggleNav        = document.getElementById('btn-toggle-q-nav');
    const btnCloseNav         = document.getElementById('btn-close-q-nav');

    function setMobileQNavOpen(open) {
        if (!qSidebar) return;
        const isOpen = Boolean(open) && window.innerWidth <= 992;
        qSidebar.classList.toggle('is-mobile-open', isOpen);
        qNavBackdrop?.classList.toggle('is-open', isOpen);
        if (btnToggleNav) {
            btnToggleNav.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }
        syncBodyScrollLock();
    }

    function syncSidebarPortal() {
        if (!qSidebar || !qLayout) return;
        const isMobileDrawer = window.innerWidth <= 992;

        if (isMobileDrawer) {
            portalToBody(qNavBackdrop);
            portalToBody(qSidebar);
        } else {
            setMobileQNavOpen(false);
            if (qNavBackdrop && qNavBackdrop.parentElement !== qLayout) {
                qLayout.appendChild(qNavBackdrop);
            }
            if (qSidebar.parentElement !== qLayout) {
                qLayout.appendChild(qSidebar);
            }
        }
    }

    syncSidebarPortal();
    window.addEventListener('resize', syncSidebarPortal);

    openNavBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            setMobileQNavOpen(!qSidebar?.classList.contains('is-mobile-open'));
        });
    });
    btnCloseNav?.addEventListener('click', () => setMobileQNavOpen(false));
    qNavBackdrop?.addEventListener('click', () => setMobileQNavOpen(false));

    function scrollToQuestionTopIfNeeded(force = false) {
        if (!qStage) return;
        const stickyTop = parseInt(getComputedStyle(workspaceEl || document.documentElement).getPropertyValue('--an-sticky-top'), 10) || 80;
        const rectTop   = qStage.getBoundingClientRect().top;
        if (force || rectTop < stickyTop - 12) {
            const targetY = window.scrollY + rectTop - stickyTop;
            window.scrollTo({ top: Math.max(0, targetY), behavior: 'smooth' });
        }
    }

    let currentCategory = 'all';
    let currentFilter   = 'all';
    let visibleIndices  = slides.map((_, idx) => idx);
    let currentIndex    = 0;

    function renderActiveSlide(targetIdx, shouldScroll = false) {
        if (visibleIndices.length === 0) {
            slides.forEach(s => s.classList.remove('is-active'));
            matrixBtns.forEach(m => m.classList.remove('is-current'));
            if (emptyBox) emptyBox.style.display = 'block';
            if (bottomNavBarEl) bottomNavBarEl.style.display = 'none';
            if (counterLabel) counterLabel.textContent = '0 Soal Ditemukan';
            if (counterBottomLabel) counterBottomLabel.textContent = '0 / 0';
            if (sideVisibleCountEl) sideVisibleCountEl.textContent = '0 soal ditampilkan';
            if (progressFillEl) progressFillEl.style.width = '0%';
            prevBtns.forEach(b => { b.disabled = true; });
            nextBtns.forEach(b => { b.disabled = true; });
            return;
        }

        if (emptyBox) emptyBox.style.display = 'none';
        if (bottomNavBarEl) bottomNavBarEl.style.display = '';
        if (!visibleIndices.includes(targetIdx)) targetIdx = visibleIndices[0];
        currentIndex = targetIdx;

        slides.forEach((s, idx) => s.classList.toggle('is-active', idx === currentIndex));
        matrixBtns.forEach(m => {
            m.classList.toggle('is-current', parseInt(m.dataset.gotoIndex, 10) === currentIndex);
        });

        if (slides[currentIndex]) {
            hydrateAnalysisImages(slides[currentIndex]);
        }

        const pos        = visibleIndices.indexOf(currentIndex);
        const totalVis   = visibleIndices.length;
        const displayNum = slides[currentIndex]?.dataset.qNum || (currentIndex + 1);
        const pct        = totalVis > 0 ? Math.min(100, Math.max(0, ((pos + 1) / totalVis) * 100)) : 0;

        if (counterLabel) counterLabel.textContent = `Soal #${displayNum} (${pos + 1}/${totalVis})`;
        if (counterBottomLabel) counterBottomLabel.textContent = `${pos + 1} / ${totalVis}`;
        if (sideVisibleCountEl) sideVisibleCountEl.textContent = `${totalVis} soal ditampilkan`;
        if (progressFillEl) progressFillEl.style.width = `${pct.toFixed(2)}%`;

        const disablePrev = pos <= 0;
        const disableNext = pos >= totalVis - 1;
        prevBtns.forEach(b => { b.disabled = disablePrev; });
        nextBtns.forEach(b => { b.disabled = disableNext; });

        if (shouldScroll) {
            scrollToQuestionTopIfNeeded(false);
        }
    }

    function goPrevQuestion() {
        const pos = visibleIndices.indexOf(currentIndex);
        if (pos > 0) renderActiveSlide(visibleIndices[pos - 1], true);
    }

    function goNextQuestion() {
        const pos = visibleIndices.indexOf(currentIndex);
        if (pos >= 0 && pos < visibleIndices.length - 1) {
            renderActiveSlide(visibleIndices[pos + 1], true);
        }
    }

    function applyQuestionFilter(keepIndex = null) {
        const kw = (searchInput?.value || '').trim().toLowerCase();
        visibleIndices = [];

        slides.forEach((slide, idx) => {
            const cat     = slide.dataset.category || '';
            const st      = slide.dataset.status || '';
            const isOt    = slide.dataset.overtime === '1';
            const isDoubt = slide.dataset.doubtful === '1';
            const text    = slide.dataset.search || '';

            const matchCat = currentCategory === 'all' || cat === currentCategory;

            let matchFilter = true;
            if (currentFilter === 'overtime') matchFilter = isOt;
            else if (currentFilter === 'doubtful') matchFilter = isDoubt;
            else if (currentFilter !== 'all') matchFilter = st === currentFilter;

            const show = matchCat && matchFilter && (!kw || text.includes(kw));
            if (show) visibleIndices.push(idx);
            matrixBtnMap.get(idx)?.classList.toggle('is-hidden', !show);
        });

        matrixGroups.forEach(group => {
            const hasVisible = group.querySelector('.matrix-btn:not(.is-hidden)') !== null;
            group.classList.toggle('is-hidden', !hasVisible);
        });

        renderActiveSlide(keepIndex !== null ? keepIndex : visibleIndices[0], false);
    }

    function resetAllQuestionFilters() {
        currentCategory = 'all';
        currentFilter   = 'all';
        if (searchInput) searchInput.value = '';
        catPills.forEach(p => p.classList.toggle('active', p.dataset.qCat === 'all'));
        filterPills.forEach(p => p.classList.toggle('active', p.dataset.qFilter === 'all'));
    }

    catPills.forEach(pill => {
        pill.addEventListener('click', () => {
            catPills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            currentCategory = pill.dataset.qCat || 'all';
            applyQuestionFilter();
        });
    });

    filterPills.forEach(pill => {
        pill.addEventListener('click', () => {
            filterPills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            currentFilter = pill.dataset.qFilter || 'all';
            applyQuestionFilter();
        });
    });

    searchInput?.addEventListener('input', () => applyQuestionFilter());

    btnResetFilter?.addEventListener('click', () => {
        resetAllQuestionFilters();
        applyQuestionFilter(0);
        swalToast('Filter soal direset.', 'info');
    });

    matrixBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const idx = parseInt(btn.dataset.gotoIndex, 10);
            if (window.innerWidth <= 992) {
                setMobileQNavOpen(false);
            }
            renderActiveSlide(idx, true);
        });
    });

    prevBtns.forEach(btn => btn.addEventListener('click', goPrevQuestion));
    nextBtns.forEach(btn => btn.addEventListener('click', goNextQuestion));

    document.querySelectorAll('.js-open-filtered-questions').forEach(btn => {
        btn.addEventListener('click', () => {
            const f = btn.dataset.filter || 'all';
            resetAllQuestionFilters();
            currentFilter = f;
            filterPills.forEach(p => p.classList.toggle('active', p.dataset.qFilter === f));
            openAnalysisTab('panel-questions');
            applyQuestionFilter();
        });
    });

    document.querySelectorAll('.js-inspect-question').forEach(btn => {
        btn.addEventListener('click', () => {
            const idx = parseInt(btn.dataset.inspectIndex, 10);
            resetAllQuestionFilters();
            openAnalysisTab('panel-questions');
            applyQuestionFilter(idx);
        });
    });

    if (slides.length > 0) renderActiveSlide(0, false);

    /* ======================================================================
       5. FILTER PETA KOMPETENSI BAB (TAB 3)
       ====================================================================== */
    const compPills  = document.querySelectorAll('#comp-status-filters [data-comp-filter]');
    const compGroups = document.querySelectorAll('#comp-groups-wrap .an-comp-group');
    const compEmpty  = document.getElementById('comp-filter-empty');

    compPills.forEach(pill => {
        pill.addEventListener('click', () => {
            const st = pill.dataset.compFilter || 'all';
            compPills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');

            let totalShown = 0;
            compGroups.forEach(group => {
                const cards = group.querySelectorAll('.an-comp-card');
                let groupShown = 0;
                cards.forEach(card => {
                    const show = st === 'all' || card.dataset.compStatus === st;
                    card.classList.toggle('is-hidden', !show);
                    if (show) groupShown++;
                });
                group.classList.toggle('is-hidden', groupShown === 0);
                totalShown += groupShown;
            });

            if (compEmpty) compEmpty.style.display = totalShown === 0 ? 'block' : 'none';
        });
    });

    /* ======================================================================
       6. FILTER TABEL AUDIT WAKTU (TAB 4)
       ====================================================================== */
    const logCatPills    = document.querySelectorAll('#log-cat-filters [data-log-cat]');
    const logStatusPills = document.querySelectorAll('#log-status-filters [data-filter-log]');
    const logRows        = document.querySelectorAll('#question-log-table tbody tr');

    let activeLogCat  = 'all';
    let activeLogType = 'all';

    function applyLogTableFilter() {
        logRows.forEach(row => {
            const matchCat  = activeLogCat === 'all' || row.dataset.logCategory === activeLogCat;
            const matchType = activeLogType === 'all' || row.dataset.logType === activeLogType;
            row.style.display = (matchCat && matchType) ? '' : 'none';
        });
    }

    logCatPills.forEach(pill => {
        pill.addEventListener('click', () => {
            logCatPills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            activeLogCat = pill.dataset.logCat || 'all';
            applyLogTableFilter();
        });
    });

    logStatusPills.forEach(pill => {
        pill.addEventListener('click', () => {
            logStatusPills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            activeLogType = pill.dataset.filterLog || 'all';
            applyLogTableFilter();
        });
    });

    /* ======================================================================
       7. SALIN PEMBAHASAN (TEKS ASLI BERSIH TANPA ARTIFAK HTML)
       ====================================================================== */
    function extractCleanDiscussionText(container) {
        const directRich = container.querySelector(':scope > .js-discussion-render, :scope > .js-math-render');
        if (directRich && directRich.dataset.rawCopy) {
            return directRich.dataset.rawCopy;
        }
        const clone = container.cloneNode(true);
        clone.querySelectorAll('.js-discussion-render, .js-math-render').forEach(el => {
            if (el.dataset.rawCopy) el.textContent = el.dataset.rawCopy;
        });
        return (clone.innerText || clone.textContent || '').trim();
    }

    async function copyTextSafely(text) {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            return;
        }
        const tmp = document.createElement('textarea');
        tmp.value = text;
        tmp.style.position = 'fixed';
        tmp.style.opacity = '0';
        document.body.appendChild(tmp);
        tmp.select();
        const ok = document.execCommand('copy');
        document.body.removeChild(tmp);
        if (!ok) throw new Error('Copy failed');
    }

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.an-btn-copy');
        if (!btn) return;

        const target = document.getElementById(btn.dataset.copyTarget);
        if (!target) return;

        const labelEl   = btn.querySelector('span') || btn;
        const prevLabel = labelEl.textContent;

        try {
            await copyTextSafely(extractCleanDiscussionText(target));
            labelEl.textContent = '✓ Tersalin';
            swalToast('Pembahasan disalin ke clipboard.', 'success');
            setTimeout(() => { labelEl.textContent = prevLabel; }, 1600);
        } catch {
            swalToast('Gagal menyalin teks ke clipboard.', 'error');
        }
    });

    /* ======================================================================
       8. LIGHTBOX ZOOM GAMBAR (SWEETALERT2 + GDRIVE NO-REFERRER)
       ====================================================================== */
    document.addEventListener('click', (e) => {
        const img = e.target.closest('.an-zoomable-img');
        if (!img || img.dataset.imgFailed === '1') return;

        const title  = img.dataset.imgTitle || 'Pratinjau Gambar';
        const imgSrc = img.currentSrc || img.src || img.dataset.rawSrc || '';
        const rawSrc = img.dataset.rawSrc || imgSrc;
        if (typeof Swal === 'undefined' || !imgSrc) return;

        Swal.fire({
            title: buildSwalHeader(title, 'Ketuk di luar atau tombol × untuk menutup', 'blue'),
            html: `<div class="an-swal-img-stage"><img id="an-zoom-preview-img" src="${escHtml(imgSrc)}" alt="${escHtml(title)}" referrerpolicy="no-referrer"></div>`,
            width: 'min(760px, 94vw)',
            showCloseButton: true,
            showConfirmButton: false,
            customClass: {
                popup: 'an-swal-popup',
                title: 'an-swal-title',
                closeButton: 'an-swal-close',
                htmlContainer: 'an-swal-html'
            },
            didOpen: (popup) => {
                const zoomImg = popup.querySelector('#an-zoom-preview-img');
                if (zoomImg && extractGoogleDriveFileId(rawSrc)) {
                    zoomImg.addEventListener('error', () => {
                        loadImageWithFallback(zoomImg, rawSrc, () => showImageFallbackError(zoomImg));
                    }, { once: true });
                }
            }
        });
    });

    /* ======================================================================
       9. FILTER REKOMENDASI MATERI & PROTECTED MEDIA VIEWER (PORTAL KE <body>)
       Mode Video (.is-video-mode): 16:9 presisi anti-gepeng
       Mode Modul (.is-doc-mode): PDF.js Canvas / GDrive / Teks full-height
       ====================================================================== */
    const recMatFilters = document.querySelectorAll('#an-rec-mat-filters [data-mat-filter]');
    const recMatCards   = document.querySelectorAll('#an-rec-mat-grid .an-mat-card');

    recMatFilters.forEach((pill) => {
        pill.addEventListener('click', () => {
            const target = pill.dataset.matFilter || 'all';
            recMatFilters.forEach((p) => p.classList.remove('active'));
            pill.classList.add('active');

            recMatCards.forEach((card) => {
                const show = target === 'all' || card.dataset.matType === target;
                card.classList.toggle('is-hidden', !show);
            });
        });
    });

    const mvBackdrop    = document.getElementById('an-mv-backdrop');
    const mvDialog      = document.getElementById('an-mv-dialog');
    const mvStage       = document.getElementById('an-mv-stage');
    const mvLoader      = document.getElementById('an-mv-loader');
    const mvMediaSlot   = document.getElementById('an-mv-media-slot');
    const mvShields     = document.getElementById('an-mv-shields');
    const mvTitleEl     = document.getElementById('an-mv-title');
    const mvMetaEl      = document.getElementById('an-mv-meta');
    const mvBadgeEl     = document.getElementById('an-mv-badge');
    const mvWmGrid      = document.getElementById('an-wm-grid');
    const mvWmFloat     = document.getElementById('an-wm-floating');
    const mvCurtain     = document.getElementById('an-mv-curtain');
    const mvCurtainTit  = document.getElementById('an-mv-curtain-title');
    const mvCurtainMsg  = document.getElementById('an-mv-curtain-msg');
    const btnMvClose    = document.getElementById('btn-mv-close');
    const btnMvFs       = document.getElementById('btn-mv-fullscreen');
    const btnMvResume   = document.getElementById('btn-mv-resume');
    const btnMvMarkDone = document.getElementById('btn-mv-mark-done');

    const mvPdfTools    = document.getElementById('an-mv-pdf-tools');
    const btnPdfPrev    = document.getElementById('btn-pdf-prev');
    const btnPdfNext    = document.getElementById('btn-pdf-next');
    const btnPdfZoomOut = document.getElementById('btn-pdf-zoom-out');
    const btnPdfZoomIn  = document.getElementById('btn-pdf-zoom-in');
    const pdfPageInfoEl = document.getElementById('an-pdf-page-info');

    if (typeof window.pdfjsLib !== 'undefined') {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc =
            'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }

    let viewerConfig = {
        csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        watermark: { name: 'Peserta', email: '', uid: 'ID-00000' },
        brand: 'FORECASTING ACADEMY'
    };

    const viewerConfigScript = document.getElementById('an-viewer-config');
    if (viewerConfigScript) {
        try {
            const parsed = JSON.parse(viewerConfigScript.textContent || '{}');
            viewerConfig = {
                csrf: parsed.csrf || viewerConfig.csrf,
                watermark: Object.assign({}, viewerConfig.watermark, parsed.watermark || {}),
                brand: parsed.brand || viewerConfig.brand
            };
        } catch { /* gunakan default */ }
    }

    let mvIsOpen          = false;
    let mvWmTimer         = null;
    let mvCurrentMaterial = null;
    let mvPdfDoc          = null;
    let mvPdfPageNum      = 1;
    let mvPdfScale        = 1.25;
    let mvPdfRendering    = false;
    let mvPdfPendingPage  = null;
    let mvPdfCanvasEl     = null;

    function setMvDialogMode(isDoc) {
        if (!mvDialog) return;
        const docMode = Boolean(isDoc);
        mvDialog.classList.toggle('is-doc-mode', docMode);
        mvDialog.classList.toggle('is-video-mode', !docMode);
    }

    function setMvLoading(show) {
        if (mvLoader) mvLoader.style.display = show ? 'flex' : 'none';
    }

    function resetPdfState() {
        if (mvPdfDoc && typeof mvPdfDoc.destroy === 'function') {
            mvPdfDoc.destroy().catch(() => {});
        }
        mvPdfDoc         = null;
        mvPdfPageNum     = 1;
        mvPdfScale       = 1.25;
        mvPdfRendering   = false;
        mvPdfPendingPage = null;
        mvPdfCanvasEl    = null;
        if (mvPdfTools) mvPdfTools.style.display = 'none';
    }

    function updatePdfToolbar() {
        const total = mvPdfDoc ? mvPdfDoc.numPages : 1;
        if (pdfPageInfoEl) pdfPageInfoEl.textContent = `${mvPdfPageNum} / ${total}`;
        if (btnPdfPrev) btnPdfPrev.disabled = mvPdfPageNum <= 1;
        if (btnPdfNext) btnPdfNext.disabled = mvPdfPageNum >= total;
        if (btnPdfZoomOut) btnPdfZoomOut.disabled = mvPdfScale <= 0.65;
        if (btnPdfZoomIn) btnPdfZoomIn.disabled = mvPdfScale >= 2.45;
    }

    async function renderPdfPage(num) {
        if (!mvPdfDoc || !mvPdfCanvasEl) return;
        mvPdfRendering = true;
        setMvLoading(true);

        try {
            const page = await mvPdfDoc.getPage(num);
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const viewport = page.getViewport({ scale: mvPdfScale });
            const ctx = mvPdfCanvasEl.getContext('2d');

            mvPdfCanvasEl.width = Math.floor(viewport.width * dpr);
            mvPdfCanvasEl.height = Math.floor(viewport.height * dpr);
            mvPdfCanvasEl.style.width = `${Math.floor(viewport.width)}px`;

            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            await page.render({ canvasContext: ctx, viewport }).promise;

            updatePdfToolbar();

            if (mvCurrentMaterial && mvPdfPageNum >= mvPdfDoc.numPages && !mvCurrentMaterial.isCompleted) {
                saveMaterialProgress({ isCompleted: true, silent: true });
            }
        } catch (err) {
            console.error('Gagal merender halaman PDF:', err);
        } finally {
            mvPdfRendering = false;
            setMvLoading(false);
            if (mvPdfPendingPage !== null) {
                const nextNum = mvPdfPendingPage;
                mvPdfPendingPage = null;
                renderPdfPage(nextNum);
            }
        }
    }

    function queuePdfPage(num) {
        if (!mvPdfDoc) return;
        const clamped = Math.max(1, Math.min(mvPdfDoc.numPages, num));
        mvPdfPageNum = clamped;
        if (mvPdfRendering) {
            mvPdfPendingPage = clamped;
        } else {
            renderPdfPage(clamped);
        }
    }

    btnPdfPrev?.addEventListener('click', () => queuePdfPage(mvPdfPageNum - 1));
    btnPdfNext?.addEventListener('click', () => queuePdfPage(mvPdfPageNum + 1));
    btnPdfZoomOut?.addEventListener('click', () => {
        if (!mvPdfDoc) return;
        mvPdfScale = Math.max(0.65, Number((mvPdfScale - 0.2).toFixed(2)));
        queuePdfPage(mvPdfPageNum);
    });
    btnPdfZoomIn?.addEventListener('click', () => {
        if (!mvPdfDoc) return;
        mvPdfScale = Math.min(2.45, Number((mvPdfScale + 0.2).toFixed(2)));
        queuePdfPage(mvPdfPageNum);
    });

    async function loadPdfViaPdfJs(pdfStreamUrl) {
        if (typeof window.pdfjsLib === 'undefined') {
            const fallbackUrl = pdfStreamUrl.includes('#')
                ? pdfStreamUrl
                : `${pdfStreamUrl}#toolbar=0&navpanes=0&scrollbar=1&view=FitH`;
            mvMediaSlot.innerHTML = `<iframe src="${escHtml(fallbackUrl)}" referrerpolicy="no-referrer"></iframe>`;
            if (mvShields) mvShields.innerHTML = `<div class="an-shield-pdf-top"></div>`;
            setMvLoading(false);
            return;
        }

        try {
            setMvLoading(true);
            const loadingTask = window.pdfjsLib.getDocument({
                url: pdfStreamUrl,
                withCredentials: true
            });
            mvPdfDoc = await loadingTask.promise;

            mvMediaSlot.innerHTML = `<div class="an-mv-pdf-canvas-wrap"><canvas id="an-mv-pdf-canvas"></canvas></div>`;
            mvPdfCanvasEl = document.getElementById('an-mv-pdf-canvas');
            if (mvShields) mvShields.innerHTML = '';
            if (mvPdfTools) mvPdfTools.style.display = 'inline-flex';

            mvPdfPageNum = 1;
            mvPdfScale = window.innerWidth <= 680 ? 0.92 : 1.25;
            await renderPdfPage(mvPdfPageNum);
        } catch (err) {
            console.warn('PDF.js fallback ke iframe:', err);
            resetPdfState();
            const fallbackUrl = pdfStreamUrl.includes('#')
                ? pdfStreamUrl
                : `${pdfStreamUrl}#toolbar=0&navpanes=0&scrollbar=1&view=FitH`;
            mvMediaSlot.innerHTML = `<iframe src="${escHtml(fallbackUrl)}" referrerpolicy="no-referrer"></iframe>`;
            if (mvShields) mvShields.innerHTML = `<div class="an-shield-pdf-top"></div>`;
            setMvLoading(false);
        }
    }

    function renderViewerWatermark(wmOverride = null) {
        if (!mvWmGrid || !mvWmFloat) return;
        const wm = Object.assign({}, viewerConfig.watermark, wmOverride || {});
        const now = new Date();
        const stampTime = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        const identity = [wm.name, wm.email || wm.uid, viewerConfig.brand].filter(Boolean).join(' • ');

        mvWmGrid.innerHTML = '';
        for (let i = 0; i < 15; i++) {
            const stamp = document.createElement('div');
            stamp.className = 'an-wm-stamp';
            stamp.textContent = identity;
            mvWmGrid.appendChild(stamp);
        }

        mvWmFloat.textContent = `${wm.name || 'Peserta'} • ${wm.uid || ''} • ${stampTime}`;

        const moveFloat = () => {
            if (!mvIsOpen) return;
            const topPct  = 14 + Math.floor(Math.random() * 64);
            const leftPct = 8 + Math.floor(Math.random() * 52);
            mvWmFloat.style.top  = `${topPct}%`;
            mvWmFloat.style.left = `${leftPct}%`;
        };

        moveFloat();
        if (mvWmTimer) clearInterval(mvWmTimer);
        mvWmTimer = setInterval(moveFloat, 4800);
    }

    function lockViewerCurtain(title, message) {
        if (!mvIsOpen || !mvStage || !mvCurtain) return;
        mvStage.classList.add('is-locked');
        mvCurtain.classList.add('is-active');
        if (mvCurtainTit) mvCurtainTit.textContent = title;
        if (mvCurtainMsg) mvCurtainMsg.textContent = message;
        const activeVideo = mvMediaSlot?.querySelector('video');
        if (activeVideo && !activeVideo.paused) activeVideo.pause();
    }

    function unlockViewerCurtain() {
        mvStage?.classList.remove('is-locked');
        mvCurtain?.classList.remove('is-active');
    }

    function syncMaterialCardProgressUi(materialId, percent, isCompleted) {
        const barEl = document.querySelector(`[data-mat-prog-bar="${materialId}"]`);
        const txtEl = document.querySelector(`[data-mat-prog-text="${materialId}"]`);
        const card  = document.querySelector(`.an-mat-card[data-material-id="${materialId}"]`);

        if (barEl) {
            barEl.style.width = `${Math.min(100, Math.max(0, Number(percent || 0)))}%`;
            if (isCompleted) barEl.classList.add('fill-unggul');
        }
        if (txtEl) {
            txtEl.textContent = `${Math.min(100, Math.max(0, Number(percent || 0)))}%`;
        }
        if (isCompleted && card) {
            const badgesWrap = card.querySelector('.an-mat-badges');
            if (badgesWrap && !badgesWrap.querySelector('.an-mat-done-pill')) {
                const pill = document.createElement('span');
                pill.className = 'an-mat-done-pill';
                pill.textContent = '✓ Selesai';
                badgesWrap.prepend(pill);
            }
        }
    }

    function updateMarkDoneButton(isCompleted) {
        if (!btnMvMarkDone) return;
        const span = btnMvMarkDone.querySelector('span') || btnMvMarkDone;
        btnMvMarkDone.classList.toggle('is-done', Boolean(isCompleted));
        span.textContent = isCompleted ? '✓ Selesai' : 'Tandai Selesai';
    }

    async function saveMaterialProgress({ watchedSecond = 0, isCompleted = false, silent = true } = {}) {
        if (!mvCurrentMaterial || !mvCurrentMaterial.progressUrl) return;

        try {
            const res = await fetch(mvCurrentMaterial.progressUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': viewerConfig.csrf || '',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    watched_second: Math.max(0, Math.floor(watchedSecond || 0)),
                    is_completed: Boolean(isCompleted)
                })
            });

            if (!res.ok) return;
            const data = await res.json();
            if (data?.status === 'success') {
                mvCurrentMaterial.isCompleted = Boolean(data.is_completed);
                syncMaterialCardProgressUi(mvCurrentMaterial.id, data.progress_percent, data.is_completed);
                updateMarkDoneButton(data.is_completed);
                if (!silent && data.is_completed) {
                    swalToast('Materi ditandai selesai.', 'success');
                }
            }
        } catch { /* abaikan error jaringan background */ }
    }

    btnMvMarkDone?.addEventListener('click', () => {
        if (!mvCurrentMaterial) return;
        const elapsedSec = Math.max(
            mvCurrentMaterial.lastSavedSec || 0,
            Math.floor((Date.now() - (mvCurrentMaterial.openedAt || Date.now())) / 1000)
        );
        saveMaterialProgress({ watchedSecond: elapsedSec, isCompleted: true, silent: false });
    });

    function openModalShell({ title, category = 'MATERI', meta = '', isDoc = false, watermark = null }) {
        if (!mvModal || !mvDialog || !mvMediaSlot) return;

        resetPdfState();
        setMvDialogMode(isDoc);

        if (mvBadgeEl) {
            mvBadgeEl.textContent = category || (isDoc ? 'MODUL' : 'VIDEO');
            mvBadgeEl.className = `an-cat-pill cat-${String(category || '').toLowerCase().replace(/[^a-z0-9]/g, '')}`;
        }
        if (mvTitleEl) mvTitleEl.textContent = title || 'Materi Pembelajaran';
        if (mvMetaEl)  mvMetaEl.textContent  = meta || '';

        unlockViewerCurtain();
        mvIsOpen = true;
        mvModal.classList.add('is-open');
        mvModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('an-mv-open');
        syncBodyScrollLock();

        renderViewerWatermark(watermark);
    }

    function closeProtectedMaterialModal() {
        if (!mvModal) return;

        if (mvCurrentMaterial && !mvCurrentMaterial.isCompleted) {
            const vid = mvMediaSlot?.querySelector('video');
            const elapsedSec = vid
                ? Math.floor(vid.currentTime || 0)
                : Math.floor((Date.now() - (mvCurrentMaterial.openedAt || Date.now())) / 1000);
            if (elapsedSec >= 5) {
                saveMaterialProgress({ watchedSecond: elapsedSec, isCompleted: false, silent: true });
            }
        }

        mvIsOpen = false;
        mvCurrentMaterial = null;
        mvModal.classList.remove('is-open');
        mvModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('an-mv-open');
        syncBodyScrollLock();

        if (document.fullscreenElement === mvDialog) {
            document.exitFullscreen?.().catch(() => {});
        }
        if (mvWmTimer) {
            clearInterval(mvWmTimer);
            mvWmTimer = null;
        }

        resetPdfState();
        setMvLoading(false);
        if (btnMvMarkDone) btnMvMarkDone.style.display = 'none';
        if (mvMediaSlot) mvMediaSlot.innerHTML = '';
        if (mvShields) mvShields.innerHTML = '';
        unlockViewerCurtain();
    }

    function extractYoutubeId(url) {
        try {
            if (url.includes('youtube.com/watch')) return new URL(url).searchParams.get('v') || '';
            if (url.includes('youtube.com/shorts/')) return url.split('youtube.com/shorts/')[1].split(/[?#&/]/)[0] || '';
            if (url.includes('youtube.com/embed/')) return url.split('youtube.com/embed/')[1].split(/[?#&/]/)[0] || '';
            if (url.includes('youtu.be/')) return url.split('youtu.be/')[1].split(/[?#&/]/)[0] || '';
        } catch { /* ignore */ }
        return '';
    }

    // 9A. Event Delegation: Buka Materi Rekomendasi (Video & Modul) via Endpoint Terproteksi
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.js-open-protected-material');
        if (!btn) return;

        const accessUrl     = btn.dataset.accessUrl || '';
        const matId         = Number(btn.dataset.materialId || 0);
        const fallbackTitle = btn.dataset.materialTitle || 'Memuat Materi...';
        const fallbackType  = (btn.dataset.materialType || 'video').toLowerCase();

        if (!accessUrl) {
            swalToast('Tautan akses materi tidak tersedia.', 'error');
            return;
        }

        const isDocInitial = fallbackType === 'pdf' || fallbackType === 'text';
        if (mvMediaSlot) mvMediaSlot.innerHTML = '';
        if (mvShields) mvShields.innerHTML = '';
        if (btnMvMarkDone) btnMvMarkDone.style.display = 'none';

        openModalShell({
            title: fallbackTitle,
            category: isDocInitial ? 'MODUL' : 'VIDEO',
            meta: 'Memverifikasi akses materi...',
            isDoc: isDocInitial
        });
        setMvLoading(true);

        try {
            const response = await fetch(accessUrl, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            });

            const data = await response.json().catch(() => ({}));
            if (!response.ok || data.status !== 'success') {
                closeProtectedMaterialModal();
                swalToast(data.message || 'Gagal membuka materi. Pastikan akses paket aktif.', 'error');
                return;
            }

            if (!mvIsOpen) return;

            const mode  = String(data.mode || 'video_file').toLowerCase();
            const type  = String(data.type || fallbackType).toLowerCase();
            const isDoc = mode === 'pdf' || mode === 'text' || type === 'pdf' || type === 'text';

            setMvDialogMode(isDoc);

            if (mvBadgeEl) {
                const cat = data.category || data.subject || (isDoc ? 'MODUL' : 'VIDEO');
                mvBadgeEl.textContent = cat;
                mvBadgeEl.className = `an-cat-pill cat-${String(cat).toLowerCase().replace(/[^a-z0-9]/g, '')}`;
            }
            if (mvTitleEl) mvTitleEl.textContent = data.title || fallbackTitle;
            if (mvMetaEl) {
                mvMetaEl.textContent = [data.subject, data.topic, data.instructor].filter(Boolean).join(' · ');
            }
            if (data.watermark) {
                renderViewerWatermark(data.watermark);
            }

            mvCurrentMaterial = {
                id: Number(data.id || matId),
                progressUrl: data.progress_url || btn.dataset.progressUrl || '',
                isCompleted: Boolean(data.is_completed),
                openedAt: Date.now(),
                lastSavedSec: Number(data.last_watched_second || 0)
            };

            if (btnMvMarkDone && mvCurrentMaterial.progressUrl) {
                btnMvMarkDone.style.display = 'inline-flex';
                updateMarkDoneButton(mvCurrentMaterial.isCompleted);
            }

            if (!data.src) {
                mvMediaSlot.innerHTML = `<div class="an-mv-empty"><strong>Konten belum tersedia</strong><small>Sumber materi belum diunggah oleh mentor.</small></div>`;
                setMvLoading(false);
            } else if (mode === 'pdf') {
                await loadPdfViaPdfJs(data.src);
            } else if (mode === 'youtube') {
                const ytSrc = data.src.includes('autoplay=') ? data.src : `${data.src}&autoplay=1`;
                mvMediaSlot.innerHTML = `<iframe src="${escHtml(ytSrc)}" allow="autoplay; encrypted-media; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>`;
                if (mvShields) mvShields.innerHTML = `<div class="an-shield-yt-top"></div><div class="an-shield-yt-corner"></div>`;
                setMvLoading(false);
            } else if (mode === 'vimeo') {
                const vmSrc = data.src.includes('autoplay=') ? data.src : `${data.src}&autoplay=1`;
                mvMediaSlot.innerHTML = `<iframe src="${escHtml(vmSrc)}" allow="autoplay; fullscreen" allowfullscreen></iframe>`;
                if (mvShields) mvShields.innerHTML = '';
                setMvLoading(false);
            } else if (mode === 'gdrive') {
                mvMediaSlot.innerHTML = `<iframe src="${escHtml(data.src)}" allow="autoplay; fullscreen" allowfullscreen referrerpolicy="no-referrer"></iframe>`;
                if (mvShields) mvShields.innerHTML = `<div class="an-shield-gdrive-popout"></div>`;
                setMvLoading(false);
            } else if (mode === 'text') {
                mvMediaSlot.innerHTML = `<div class="an-mv-text-reader">${formatDiscussionHtml(data.src)}</div>`;
                if (mvShields) mvShields.innerHTML = '';
                setMvLoading(false);
            } else {
                mvMediaSlot.innerHTML = `<video id="an-mv-html5-video" controls autoplay playsinline controlsList="nodownload noplaybackrate" disablePictureInPicture oncontextmenu="return false;"><source src="${escHtml(data.src)}">Browser Anda tidak mendukung pemutar video.</video>`;
                if (mvShields) mvShields.innerHTML = '';
                setMvLoading(false);

                const videoEl = document.getElementById('an-mv-html5-video');
                if (videoEl) {
                    const resumeSec = Number(data.last_watched_second || 0);
                    videoEl.addEventListener('loadedmetadata', () => {
                        if (resumeSec > 3 && videoEl.duration && resumeSec < videoEl.duration - 5) {
                            videoEl.currentTime = resumeSec;
                        }
                    });

                    let lastPingAt = 0;
                    videoEl.addEventListener('timeupdate', () => {
                        const nowMs = Date.now();
                        if (nowMs - lastPingAt >= 15000) {
                            lastPingAt = nowMs;
                            const cur = Math.floor(videoEl.currentTime || 0);
                            if (mvCurrentMaterial) mvCurrentMaterial.lastSavedSec = cur;
                            saveMaterialProgress({ watchedSecond: cur, isCompleted: false, silent: true });
                        }
                    });

                    videoEl.addEventListener('pause', () => {
                        const cur = Math.floor(videoEl.currentTime || 0);
                        if (cur >= 3) saveMaterialProgress({ watchedSecond: cur, isCompleted: false, silent: true });
                    });

                    videoEl.addEventListener('ended', () => {
                        const cur = Math.floor(videoEl.duration || videoEl.currentTime || 0);
                        saveMaterialProgress({ watchedSecond: cur, isCompleted: true, silent: false });
                    });
                }
            }
        } catch (err) {
            console.error('Gagal memuat materi terproteksi:', err);
            closeProtectedMaterialModal();
            swalToast('Terjadi kesalahan koneksi saat memuat materi.', 'error');
        }
    });

    // 9B. Event Delegation: Buka Video Pembahasan Soal (Tab 2)
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.trigger-disc-video');
        if (!btn) return;

        const rawUrl = btn.dataset.videoPayload
            ? decodeBase64Utf8(btn.dataset.videoPayload).trim()
            : (btn.dataset.videoUrl || '').trim();
        const title    = btn.dataset.videoTitle || 'Video Pembahasan';
        const category = btn.dataset.videoCategory || 'PEMBAHASAN';

        mvCurrentMaterial = null;
        if (btnMvMarkDone) btnMvMarkDone.style.display = 'none';

        openModalShell({
            title,
            category,
            meta: 'Video pembahasan & penguatan konsep',
            isDoc: false
        });
        setMvLoading(false);

        if (!rawUrl) {
            mvMediaSlot.innerHTML = `<div class="an-mv-empty"><strong>Video belum tersedia</strong><small>Tautan video pembahasan untuk soal ini belum diatur.</small></div>`;
            if (mvShields) mvShields.innerHTML = '';
            return;
        }

        const ytId       = extractYoutubeId(rawUrl);
        const gDriveId   = extractGoogleDriveFileId(rawUrl);
        const vimeoMatch = rawUrl.match(/vimeo\.com\/(?:video\/)?(\d+)/i);

        if (ytId) {
            const embed = `https://www.youtube-nocookie.com/embed/${encodeURIComponent(ytId)}?autoplay=1&rel=0&modestbranding=1&iv_load_policy=3&playsinline=1`;
            mvMediaSlot.innerHTML = `<iframe src="${escHtml(embed)}" allow="autoplay; encrypted-media; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>`;
            if (mvShields) mvShields.innerHTML = `<div class="an-shield-yt-top"></div><div class="an-shield-yt-corner"></div>`;
        } else if (vimeoMatch && vimeoMatch[1]) {
            const embed = `https://player.vimeo.com/video/${encodeURIComponent(vimeoMatch[1])}?autoplay=1&dnt=1`;
            mvMediaSlot.innerHTML = `<iframe src="${escHtml(embed)}" allow="autoplay; fullscreen" allowfullscreen></iframe>`;
            if (mvShields) mvShields.innerHTML = '';
        } else if (gDriveId) {
            const embed = `https://drive.google.com/file/d/${gDriveId}/preview`;
            mvMediaSlot.innerHTML = `<iframe src="${escHtml(embed)}" allow="autoplay; fullscreen" allowfullscreen referrerpolicy="no-referrer"></iframe>`;
            if (mvShields) mvShields.innerHTML = `<div class="an-shield-gdrive-popout"></div>`;
        } else if (/\.(mp4|webm|ogg|m4v)(\?|$)/i.test(rawUrl)) {
            mvMediaSlot.innerHTML = `<video controls autoplay playsinline controlsList="nodownload noplaybackrate" disablePictureInPicture oncontextmenu="return false;"><source src="${escHtml(rawUrl)}"></video>`;
            if (mvShields) mvShields.innerHTML = '';
        } else {
            mvMediaSlot.innerHTML = `<iframe src="${escHtml(rawUrl)}" allow="autoplay; encrypted-media; fullscreen" allowfullscreen></iframe>`;
            if (mvShields) mvShields.innerHTML = `<div class="an-shield-gdrive-popout"></div>`;
        }
    });

    btnMvClose?.addEventListener('click', closeProtectedMaterialModal);
    mvBackdrop?.addEventListener('click', closeProtectedMaterialModal);
    btnMvResume?.addEventListener('click', unlockViewerCurtain);

    btnMvFs?.addEventListener('click', () => {
        if (!mvDialog) return;
        if (document.fullscreenElement === mvDialog) {
            document.exitFullscreen?.().catch(() => {});
        } else {
            mvDialog.requestFullscreen?.().catch(() => {
                swalToast('Mode layar penuh tidak didukung di browser ini.', 'info');
            });
        }
    });

    // Pembatasan Keamanan Saat Modal Penampil Materi Aktif
    mvModal?.addEventListener('contextmenu', (e) => e.preventDefault());
    mvModal?.addEventListener('copy', (e) => e.preventDefault());
    mvModal?.addEventListener('cut', (e) => e.preventDefault());
    mvModal?.addEventListener('dragstart', (e) => e.preventDefault());

    document.addEventListener('visibilitychange', () => {
        if (mvIsOpen && document.hidden) {
            lockViewerCurtain('Tampilan Dijeda Sementara', 'Materi dijeda otomatis saat Anda berpindah tab atau aplikasi.');
        }
    });

    window.addEventListener('blur', () => {
        if (!mvIsOpen || document.fullscreenElement) return;
        setTimeout(() => {
            const activeTag = document.activeElement?.tagName;
            if (mvIsOpen && activeTag !== 'IFRAME' && activeTag !== 'VIDEO') {
                lockViewerCurtain('Tampilan Dijeda Sementara', 'Fokus jendela berpindah. Klik tombol di bawah untuk melanjutkan.');
            }
        }, 80);
    });

    /* ======================================================================
       10. KEYBOARD SHORTCUT HANDLER TERPUSAT (VIEWER + POPUP + NAVIGASI SOAL)
       ====================================================================== */
    document.addEventListener('keydown', (e) => {
        // Prioritas 1: Saat Modal Materi Terproteksi Terbuka
        if (mvIsOpen) {
            if (e.key === 'Escape') {
                closeProtectedMaterialModal();
                return;
            }

            if (mvPdfDoc && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
                e.preventDefault();
                queuePdfPage(e.key === 'ArrowLeft' ? mvPdfPageNum - 1 : mvPdfPageNum + 1);
                return;
            }

            const keyLower = (e.key || '').toLowerCase();
            const isCtrlOrMeta = e.ctrlKey || e.metaKey;

            if (e.key === 'PrintScreen') {
                e.preventDefault();
                navigator.clipboard?.writeText?.('').catch(() => {});
                lockViewerCurtain('Tangkapan Layar Dibatasi', 'Demi melindungi hak cipta materi, tangkapan layar tidak diperkenankan.');
                return;
            }

            if (
                e.key === 'F12' ||
                (isCtrlOrMeta && ['s', 'p', 'u'].includes(keyLower)) ||
                (isCtrlOrMeta && e.shiftKey && ['i', 'j', 'c'].includes(keyLower))
            ) {
                e.preventDefault();
                e.stopPropagation();
                swalToast('Tindakan ini dinonaktifkan pada tampilan materi.', 'info');
            }
            return;
        }

        // Prioritas 2: Escape menutup Popup Hasil atau Mobile Drawer Peta Soal
        if (e.key === 'Escape') {
            if (resultModal?.classList.contains('is-open')) {
                closeResultPopup(false);
                return;
            }
            if (qSidebar?.classList.contains('is-mobile-open')) {
                setMobileQNavOpen(false);
                return;
            }
        }

        if (resultModal?.classList.contains('is-open')) return;
        if (typeof Swal !== 'undefined' && Swal.isVisible()) return;

        // Prioritas 3: Navigasi Soal (Tab Pembahasan)
        const qPanel = document.getElementById('panel-questions');
        if (!qPanel?.classList.contains('active')) return;
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;

        if (e.key === 'ArrowLeft') goPrevQuestion();
        else if (e.key === 'ArrowRight') goNextQuestion();
    }, true);
});
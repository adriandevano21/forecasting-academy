/**
 * MESIN UJIAN CAT (COMPUTER ASSISTED TEST) + ANTI-CHEAT + MATH FRACTION FORMATTER + GDRIVE IMAGE LOADER + LOADING INDICATOR
 * Lokasi: public/assets-dashboard/js/cat-exam.js
 */

let catState = {
    attemptId: null,
    questions: [],
    currentIndex: 0,
    remainingSeconds: 0,
    countdownInterval: null,
    questionTimerInterval: null,
    questionOpenedAt: null,
    currentQuestionLiveSeconds: 0,
    isExamRunning: false,
    isSubmittingFinish: false,
    isLoadingQuestion: false,
    pendingImagesCount: 0,
    questionRenderToken: 0,
    activeLoadingToastEl: null,
    violationCount: 0,
    devToolsInterval: null
};

/* ==========================================================================
   0. INISIALISASI PROTEKSI HALAMAN & EVENT CHECKBOX RAGU-RAGU
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    initSecurityGuards();
    renderDynamicWatermark();

    // Sinkronisasi langsung ketika peserta menekan tombol Ragu-ragu
    const chkDoubt = document.getElementById('chk-doubtful');
    if (chkDoubt) {
        chkDoubt.addEventListener('change', handleToggleDoubtful);
    }
});

function isTouchMobileDevice() {
    return /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)
        || (navigator.maxTouchPoints > 1 && window.innerWidth <= 1024);
}

function initSecurityGuards() {
    // 1. Blokir Klik Kanan, Seleksi Teks, Drag, Copy, Cut, Paste
    ['contextmenu', 'selectstart', 'dragstart'].forEach(evt => {
        document.addEventListener(evt, (e) => {
            e.preventDefault();
            return false;
        }, { capture: true });
    });

    ['copy', 'cut', 'paste'].forEach(evt => {
        document.addEventListener(evt, (e) => {
            e.preventDefault();
            if (e.clipboardData) {
                e.clipboardData.setData('text/plain', 'Konten ujian CAT Forecasting Academy dilindungi.');
            }
            showToast('🚫 Menyalin atau memotong teks ujian tidak diperbolehkan.', 'warn');
            return false;
        }, { capture: true });
    });

    // 2. Blokir Shortcut Inspect Element, View Source, Save, Print, & Screenshot
    document.addEventListener('keydown', (e) => {
        const key = (e.key || '').toLowerCase();
        const isCtrlOrCmd = e.ctrlKey || e.metaKey;

        if (e.key === 'F12' || e.keyCode === 123) {
            e.preventDefault();
            triggerSecurityLock('Inspect Element Diblokir', 'Akses Developer Tools (F12) tidak diperbolehkan selama membuka halaman ujian.');
            return false;
        }

        if (isCtrlOrCmd && e.shiftKey && ['i', 'j', 'c', 'k'].includes(key)) {
            e.preventDefault();
            triggerSecurityLock('Inspect Element Diblokir', 'Shortcut Developer Tools tidak diizinkan pada halaman ujian.');
            return false;
        }

        if (isCtrlOrCmd && ['u', 's', 'p', 'c', 'a', 'x'].includes(key)) {
            e.preventDefault();
            showToast('🛡️ Pintasan keyboard ini dinonaktifkan demi keamanan soal ujian.', 'warn');
            return false;
        }

        const isScreenshotCombo =
            e.key === 'PrintScreen' ||
            e.keyCode === 44 ||
            (e.metaKey && e.shiftKey && ['s', '3', '4', '5'].includes(key));

        if (isScreenshotCombo) {
            e.preventDefault();
            clearClipboardSafely();
            triggerSecurityLock(
                'Tangkapan Layar Terdeteksi',
                'Pengambilan screenshot dilarang selama ujian berlangsung. Aktivitas ini telah dicatat oleh sistem.'
            );
            return false;
        }
    }, { capture: true });

    document.addEventListener('keyup', (e) => {
        if (e.key === 'PrintScreen' || e.keyCode === 44) {
            clearClipboardSafely();
            triggerSecurityLock(
                'Tangkapan Layar Terdeteksi',
                'Tombol PrintScreen terdeteksi. Demi keamanan bank soal, layar disembunyikan sementara.'
            );
        }
    });

    // 3. Deteksi Pindah Tab / Minimize / Aplikasi Lain saat Ujian Sedang Berjalan
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && catState.isExamRunning && !catState.isSubmittingFinish) {
            triggerSecurityLock(
                'Anda Meninggalkan Layar Ujian',
                'Sistem mendeteksi perpindahan tab atau aplikasi. Harap tetap berada di halaman ujian hingga selesai.'
            );
        }
    });

    window.addEventListener('blur', () => {
        if (catState.isExamRunning && !catState.isSubmittingFinish) {
            document.body.classList.add('privacy-locked');
            triggerSecurityLock(
                'Fokus Layar Ujian Terputus',
                'Layar ujian otomatis dikaburkan saat jendela tidak aktif (membuka aplikasi lain / alat tangkapan layar).'
            );
        }
    });

    // 4. Deteksi Pembukaan DevTools (Khusus Desktop)
    if (!isTouchMobileDevice()) {
        catState.devToolsInterval = setInterval(() => {
            const widthDiff = window.outerWidth - window.innerWidth;
            const heightDiff = window.outerHeight - window.innerHeight;
            if (widthDiff > 170 || heightDiff > 170) {
                triggerSecurityLock(
                    'Developer Tools Terdeteksi',
                    'Harap tutup jendela Inspect Element / Developer Tools terlebih dahulu untuk melanjutkan ujian.'
                );
            }
        }, 1200);
    }

    // 5. Peringatan jika user mencoba menutup/refresh tab saat ujian aktif
    window.addEventListener('beforeunload', (e) => {
        if (catState.isExamRunning && !catState.isSubmittingFinish) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
}

function clearClipboardSafely() {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText('Screenshot & salin soal dinonaktifkan oleh Forecasting Academy.').catch(() => {});
    }
}

function triggerSecurityLock(title, message) {
    const curtain = document.getElementById('cat-privacy-curtain');
    if (!curtain) return;

    if (!curtain.classList.contains('active')) {
        catState.violationCount++;
    }

    document.body.classList.add('privacy-locked');
    document.getElementById('curtain-title').textContent = title;
    document.getElementById('curtain-msg').textContent = message;
    document.getElementById('curtain-violation-badge').textContent = `Peringatan Keamanan: ${catState.violationCount}x`;
    curtain.classList.add('active');
}

function dismissPrivacyCurtain() {
    if (!isTouchMobileDevice()) {
        const widthDiff = window.outerWidth - window.innerWidth;
        const heightDiff = window.outerHeight - window.innerHeight;
        if (widthDiff > 170 || heightDiff > 170) {
            showToast('⚠️ Tutup Inspect Element / DevTools terlebih dahulu.', 'warn');
            return;
        }
    }

    const curtain = document.getElementById('cat-privacy-curtain');
    if (curtain) curtain.classList.remove('active');
    document.body.classList.remove('privacy-locked');
}

function renderDynamicWatermark() {
    const layer = document.getElementById('cat-watermark-layer');
    if (!layer || !window.CAT_CONFIG) return;

    const label = `${window.CAT_CONFIG.participantName} • ID ${window.CAT_CONFIG.participantNo} • FORECASTING ACADEMY`;
    layer.innerHTML = '';

    for (let i = 0; i < 18; i++) {
        const div = document.createElement('div');
        div.className = 'wm-stamp';
        div.textContent = label;
        layer.appendChild(div);
    }
}

/* ==========================================================================
   HELPER: LOADING OVERLAY, TOAST, ESCAPE HTML, GDRIVE IMAGE & MATH FORMATTER
   ========================================================================== */
function showToast(message, type = 'info') {
    const container = document.getElementById('cat-toast-container');
    if (!container) return;

    const toast = document.createElement('div');
    toast.className = `cat-toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(-8px)';
        toast.style.transition = 'all 0.2s ease';
        setTimeout(() => toast.remove(), 220);
    }, 2800);
}

/**
 * Toast khusus status loading (single-instance agar tidak menumpuk).
 */
function showLoadingToast(message) {
    const container = document.getElementById('cat-toast-container');
    if (!container) return;

    if (catState.activeLoadingToastEl && container.contains(catState.activeLoadingToastEl)) {
        const txtEl = catState.activeLoadingToastEl.querySelector('.cat-toast-loading-txt');
        if (txtEl) txtEl.textContent = message;
        return;
    }

    const toast = document.createElement('div');
    toast.className = 'cat-toast loading';
    toast.innerHTML = `
        <span class="cat-spinner xs" aria-hidden="true"></span>
        <span class="cat-toast-loading-txt">${escapeHtml(message)}</span>
    `;
    container.appendChild(toast);
    catState.activeLoadingToastEl = toast;
}

function hideLoadingToast() {
    if (catState.activeLoadingToastEl) {
        catState.activeLoadingToastEl.remove();
        catState.activeLoadingToastEl = null;
    }
}

function showGlobalLoader(title, desc) {
    const loader = document.getElementById('cat-global-loader');
    const titleEl = document.getElementById('cat-global-loader-title');
    const descEl = document.getElementById('cat-global-loader-desc');

    if (titleEl && title) titleEl.textContent = title;
    if (descEl && desc) descEl.textContent = desc;
    if (loader) {
        loader.classList.add('active');
        loader.setAttribute('aria-hidden', 'false');
    }
}

function hideGlobalLoader() {
    const loader = document.getElementById('cat-global-loader');
    if (loader) {
        loader.classList.remove('active');
        loader.setAttribute('aria-hidden', 'true');
    }
}

function updateHeaderLoadStatus(visible, text = 'Memuat soal...') {
    const statusPill = document.getElementById('q-load-status');
    const statusTxt = document.getElementById('q-load-status-text');
    if (!statusPill) return;

    if (visible) {
        if (statusTxt) statusTxt.textContent = text;
        statusPill.style.display = 'inline-flex';
    } else {
        statusPill.style.display = 'none';
    }
}

function setQuestionLoadingState(isLoading, title = 'Memuat Soal...', subtitle = 'Menyinkronkan progres & menyiapkan butir soal') {
    catState.isLoadingQuestion = isLoading;

    const overlay = document.getElementById('cat-q-loading-overlay');
    const titleEl = document.getElementById('cat-q-loading-title');
    const subEl = document.getElementById('cat-q-loading-sub');

    if (isLoading) {
        if (titleEl) titleEl.textContent = title;
        if (subEl) subEl.textContent = subtitle;
        if (overlay) {
            overlay.classList.add('active');
            overlay.setAttribute('aria-hidden', 'false');
        }
        updateHeaderLoadStatus(true, title);
        showLoadingToast(title);
    } else {
        if (overlay) {
            overlay.classList.remove('active');
            overlay.setAttribute('aria-hidden', 'true');
        }
        hideLoadingToast();

        // Pertahankan status pill di header bila gambar pada soal baru masih dalam proses unduh
        if (catState.pendingImagesCount > 0) {
            updateHeaderLoadStatus(true, 'Memuat gambar soal...');
        } else {
            updateHeaderLoadStatus(false);
        }
    }

    // Nonaktifkan tombol navigasi sementara saat memuat soal agar tidak terjadi double-click
    ['btn-prev-q', 'btn-skip-next', 'btn-save-next', 'btn-side-prev', 'btn-side-next'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.disabled = isLoading;
    });

    if (!isLoading) {
        updateNavigationButtons();
    }
}

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

/**
 * Ekstrak File ID dari berbagai format URL Google Drive.
 */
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

/**
 * Menghasilkan daftar kandidat URL gambar (dengan fallback berlapis khusus Google Drive).
 */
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

/**
 * Memasang gambar ke elemen <img> dengan referrerpolicy="no-referrer",
 * status loading, dan auto-fallback.
 */
function loadImageWithFallback(imgEl, rawUrl, callbacksOrFail) {
    const candidates = buildImageCandidates(rawUrl);
    if (!imgEl || candidates.length === 0) return;

    const opts = typeof callbacksOrFail === 'function'
        ? { onAllFailed: callbacksOrFail }
        : (callbacksOrFail || {});

    const activeToken = catState.questionRenderToken;
    let attemptIdx = 0;

    imgEl.onload = null;
    imgEl.onerror = null;
    imgEl.referrerPolicy = 'no-referrer';
    imgEl.style.display = 'none';

    if (typeof opts.onStart === 'function') {
        opts.onStart();
    }

    imgEl.onload = () => {
        if (activeToken !== catState.questionRenderToken) return;
        imgEl.style.display = 'inline-block';
        if (typeof opts.onLoaded === 'function') opts.onLoaded();
    };

    imgEl.onerror = () => {
        if (activeToken !== catState.questionRenderToken) return;
        attemptIdx++;
        if (attemptIdx < candidates.length) {
            if (typeof opts.onFallback === 'function') {
                opts.onFallback(attemptIdx + 1, candidates.length);
            }
            imgEl.src = candidates[attemptIdx];
        } else {
            imgEl.onload = null;
            imgEl.onerror = null;
            imgEl.style.display = 'none';
            if (typeof opts.onAllFailed === 'function') opts.onAllFailed();
        }
    };

    imgEl.src = candidates[0];
}

/**
 * Merender pecahan biasa (3/4), pecahan campuran (1 1/2), dan pangkat (2^3)
 * menjadi tampilan matematis susun atas-bawah secara aman.
 */
function formatMathDisplay(rawText) {
    if (typeof window.formatMathHtml === 'function') {
        return window.formatMathHtml(rawText);
    }

    if (rawText === null || rawText === undefined) return '';

    let html = escapeHtml(rawText);
    const tokens = [];
    const protect = (match) => {
        const key = `__MF_T_${tokens.length}__`;
        tokens.push(match);
        return key;
    };

    // Lindungi URL & tanggal (dd/mm/yyyy)
    html = html.replace(/https?:\/\/[^\s<]+/gi, protect);
    html = html.replace(/\b\d{1,2}\/\d{1,2}\/\d{2,4}\b/g, protect);
    html = html.replace(/\b\d+\/\d+\/\d+\b/g, protect);

    // Pecahan campuran (misal: 1 1/2, 12 3/4)
    html = html.replace(
        /(^|[\s(+\-×÷=:,;])(\d{1,3})\s+(\d+)\/(\d+)(?=[\s)+\-×÷=.,;:!?]|$)/g,
        '$1<span class="mf-mixed"><span class="mf-whole">$2</span><span class="mf-frac"><span class="mf-num">$3</span><span class="mf-den">$4</span></span></span>'
    );

    // Pecahan biasa (misal: 3/4, 2/5)
    html = html.replace(
        /(^|[\s(+\-×÷=:,;])(\d+)\/(\d+)(?=[\s)+\-×÷=.,;:!?]|$)/g,
        '$1<span class="mf-frac"><span class="mf-num">$2</span><span class="mf-den">$3</span></span>'
    );

    // Pangkat angka sederhana (misal: 2^3, x^2)
    html = html.replace(/([a-zA-Z0-9)])\^(-?\d+)/g, '$1<sup class="mf-sup">$2</sup>');

    html = html.replace(/__MF_T_(\d+)__/g, (_, i) => tokens[Number(i)] || '');
    html = html.replace(/\r\n|\r|\n/g, '<br>');

    return html;
}

/* ==========================================================================
   1. MODAL KONFIRMASI MULAI UJIAN & MOBILE NAV DRAWER
   ========================================================================== */
function openConfirmStartModal() {
    const modal = document.getElementById('modal-confirm-start');
    const chk = document.getElementById('chk-ready');
    const btn = document.getElementById('btn-confirm-go');
    if (chk) chk.checked = false;
    if (btn) btn.disabled = true;
    if (modal) modal.classList.add('open');
}

function closeConfirmStartModal() {
    const modal = document.getElementById('modal-confirm-start');
    if (modal) modal.classList.remove('open');
}

function toggleStartButton() {
    const chk = document.getElementById('chk-ready');
    const btn = document.getElementById('btn-confirm-go');
    if (btn && chk) {
        btn.disabled = !chk.checked;
    }
}

function toggleMobileNav(open) {
    const nav = document.getElementById('cat-sidebar-nav');
    const backdrop = document.getElementById('cat-sidebar-backdrop');
    if (!nav || !backdrop) return;

    if (open) {
        nav.classList.add('drawer-open');
        backdrop.classList.add('open');
        document.body.style.overflow = 'hidden';
    } else {
        nav.classList.remove('drawer-open');
        backdrop.classList.remove('open');
        document.body.style.overflow = '';
    }
}

/* ==========================================================================
   2. INISIALISASI & MULAI UJIAN CAT (AJAX START + NOTIFIKASI LOAD)
   ========================================================================== */
async function launchCatEngine() {
    const btn = document.getElementById('btn-confirm-go');
    if (btn) {
        btn.disabled = true;
        btn.textContent = '⏳ Menyiapkan Soal CAT...';
    }

    showGlobalLoader(
        'Memuat Paket Soal CAT...',
        'Mohon tunggu, sistem sedang menyiapkan butir soal dan menyinkronkan waktu ujian Anda.'
    );
    showLoadingToast('Memuat paket soal CAT dari server...');

    try {
        const res = await fetch(window.CAT_CONFIG.startUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': window.CAT_CONFIG.csrfToken
            }
        });

        const data = await res.json();

        if (data.status === 'success') {
            catState.attemptId = data.attempt_id;
            catState.questions = data.questions || [];
            catState.remainingSeconds = data.remaining_seconds || (data.duration_minutes * 60);
            catState.currentIndex = 0;
            catState.isExamRunning = true;

            closeConfirmStartModal();
            document.getElementById('screen-briefing').style.display = 'none';
            document.getElementById('screen-cat-exam').style.display = 'flex';

            if (!isTouchMobileDevice() && document.documentElement.requestFullscreen) {
                document.documentElement.requestFullscreen().catch(() => {});
            }

            renderHeaderStats();
            renderQuestionGrid();
            loadQuestionByIndex(0);
            startMainCountdown();

            hideGlobalLoader();
            hideLoadingToast();
            showToast(`🚀 ${catState.questions.length} soal CAT berhasil dimuat! Selamat mengerjakan.`, 'success');
        } else {
            hideGlobalLoader();
            hideLoadingToast();
            showToast(data.message || 'Gagal memulai sesi ujian. Silakan muat ulang halaman.', 'warn');
        }
    } catch (err) {
        console.error(err);
        hideGlobalLoader();
        hideLoadingToast();
        showToast('Terjadi kesalahan koneksi saat memuat soal ujian.', 'warn');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = '🚀 Ya, Mulai Sekarang';
        }
    }
}

/* ==========================================================================
   3. RENDER HEADER STATISTIK, PROGRESS BAR, TOMBOL DINAMIS & GRID NOMOR
   ========================================================================== */
function areAllQuestionsAnswered() {
    const total = catState.questions.length;
    if (total === 0) return false;
    return catState.questions.every(q => q.selected_option_id !== null && q.selected_option_id !== undefined);
}

function renderHeaderStats() {
    const total = catState.questions.length;
    const answered = catState.questions.filter(q => q.selected_option_id !== null && q.selected_option_id !== undefined).length;
    const unanswered = total - answered;
    const pct = total > 0 ? Math.round((answered / total) * 100) : 0;

    const setTxt = (id, val) => {
        const el = document.getElementById(id);
        if (el) el.textContent = val;
    };

    setTxt('hdr-total-q', total);
    setTxt('hdr-answered-q', answered);
    setTxt('hdr-unanswered-q', unanswered);
    setTxt('q-total-badge', total);
    setTxt('mob-answered-q', answered);
    setTxt('mob-unanswered-q', unanswered);
    setTxt('mob-answered-badge', `${answered}/${total}`);
    setTxt('csn-progress-text', `${answered} dari ${total} Terjawab (${pct}%)`);

    const progressFill = document.getElementById('cat-progress-fill');
    if (progressFill) {
        progressFill.style.width = `${pct}%`;
    }

    updateNavigationButtons();
}

/**
 * Memperbarui tombol:
 * - Sebelumnya (nonaktif di soal #1)
 * - Ragu-ragu (status aktif/tidak)
 * - Selanjutnya -> otomatis berubah menjadi "Selesaikan Ujian" jika semua soal sudah terjawab
 */
function updateNavigationButtons() {
    const isFirst = catState.currentIndex <= 0;
    const isLast = catState.currentIndex >= catState.questions.length - 1;
    const allDone = areAllQuestionsAnswered();

    const prevBtn = document.getElementById('btn-prev-q');
    const sidePrev = document.getElementById('btn-side-prev');
    const sideNext = document.getElementById('btn-side-next');
    const nextBtn = document.getElementById('btn-save-next');
    const nextLbl = document.getElementById('btn-next-label');
    const nextIcon = document.getElementById('btn-next-icon');

    if (prevBtn) prevBtn.disabled = isFirst || catState.isLoadingQuestion;
    if (sidePrev) sidePrev.disabled = isFirst || catState.isLoadingQuestion;
    if (sideNext) sideNext.disabled = isLast || catState.isLoadingQuestion;

    if (nextBtn && nextLbl) {
        if (allDone) {
            nextBtn.classList.add('is-finish-ready');
            nextLbl.textContent = 'Selesaikan Ujian';
            if (nextIcon) {
                nextIcon.innerHTML = '<path d="M5 13l4 4L19 7" />';
            }
        } else {
            nextBtn.classList.remove('is-finish-ready');
            nextLbl.textContent = 'Selanjutnya';
            if (nextIcon) {
                nextIcon.innerHTML = '<path d="M5 12h14M12 5l7 7-7 7" />';
            }
        }
    }
}

function renderQuestionGrid() {
    const grid = document.getElementById('cat-number-grid');
    if (!grid) return;

    grid.innerHTML = '';

    catState.questions.forEach((q, idx) => {
        const tile = document.createElement('button');
        tile.type = 'button';
        tile.className = 'cat-num-tile';

        const hasAnswer = q.selected_option_id !== null && q.selected_option_id !== undefined;

        if (q.is_doubtful) {
            tile.classList.add('doubtful');
        } else if (hasAnswer) {
            tile.classList.add('answered');
        } else {
            tile.classList.add('unanswered');
        }

        if (idx === catState.currentIndex) {
            tile.classList.add('active-current');
        }

        const badgeText = q.selected_label ? q.selected_label : (q.is_doubtful ? '?' : '');

        tile.innerHTML = `
            <span class="tile-num">${q.number}</span>
            ${badgeText ? `<span class="tile-ans-badge">${escapeHtml(badgeText)}</span>` : ''}
        `;

        tile.addEventListener('click', () => {
            toggleMobileNav(false);
            if (idx !== catState.currentIndex) {
                navigateToQuestion(idx, {
                    syncCurrentTime: true,
                    loadingSub: 'Menyimpan durasi & membuka butir soal...'
                });
            }
        });

        grid.appendChild(tile);
    });
}

/* ==========================================================================
   4. NAVIGASI TERPUSAT DENGAN KETERANGAN LOAD & RENDER SOAL
   ========================================================================== */
async function navigateToQuestion(targetIndex, options = {}) {
    const {
        syncCurrentTime = true,
        loadingSub = 'Menyinkronkan progres & menyiapkan butir soal...'
    } = options;

    if (catState.isLoadingQuestion) return;
    if (targetIndex < 0 || targetIndex >= catState.questions.length) return;

    const targetQ = catState.questions[targetIndex];
    const targetNum = targetQ ? targetQ.number : (targetIndex + 1);

    setQuestionLoadingState(true, `Memuat Soal No. ${targetNum}...`, loadingSub);
    const startedAt = Date.now();

    try {
        if (syncCurrentTime) {
            await syncCurrentQuestionTimeOnly();
        }

        // Jeda visual singkat agar keterangan load terbaca jelas tanpa terasa lambat
        const elapsed = Date.now() - startedAt;
        if (elapsed < 150) {
            await new Promise(resolve => setTimeout(resolve, 150 - elapsed));
        }

        loadQuestionByIndex(targetIndex);
    } finally {
        setQuestionLoadingState(false);
    }
}

function loadQuestionByIndex(index) {
    if (index < 0 || index >= catState.questions.length) return;

    catState.questionRenderToken++;
    const renderToken = catState.questionRenderToken;
    catState.pendingImagesCount = 0;
    catState.currentIndex = index;
    const q = catState.questions[index];

    const qBody = document.getElementById('cat-question-body');
    if (qBody) {
        qBody.style.animation = 'none';
        void qBody.offsetWidth;
        qBody.style.animation = 'fadeQuestion 0.18s ease-out';
    }

    document.getElementById('q-number-badge').textContent = q.number;
    document.getElementById('q-category-badge').textContent = q.category || 'CAT';
    document.getElementById('q-topic-title').textContent = `${q.chapter} • ${q.sub_chapter}`;
    document.getElementById('q-ideal-time').textContent = q.ideal_time_seconds || 54;

    // Render teks soal dengan dukungan pecahan matematis atas-bawah
    const qTextEl = document.getElementById('q-text-content');
    const formattedQuestion = formatMathDisplay(q.question_text);
    qTextEl.innerHTML = formattedQuestion;
    qTextEl.classList.toggle('mf-has-math', formattedQuestion.includes('mf-frac'));

    // Render gambar soal dengan status loading & auto-fallback Google Drive
    const imgWrap = document.getElementById('q-image-wrap');
    const imgEl = document.getElementById('q-image-el');
    const imgErr = document.getElementById('q-image-error');
    const imgLoader = document.getElementById('q-image-loading');
    const imgLoaderTxt = document.getElementById('q-image-loading-text');

    const syncPendingImageStatus = () => {
        if (renderToken !== catState.questionRenderToken) return;
        if (catState.pendingImagesCount > 0) {
            if (!catState.isLoadingQuestion) {
                updateHeaderLoadStatus(true, 'Memuat gambar soal...');
            }
        } else if (!catState.isLoadingQuestion) {
            updateHeaderLoadStatus(false);
        }
    };

    if (q.question_image) {
        catState.pendingImagesCount++;
        if (imgErr) imgErr.style.display = 'none';
        imgWrap.style.display = 'block';

        loadImageWithFallback(imgEl, q.question_image, {
            onStart: () => {
                if (imgLoader) imgLoader.style.display = 'inline-flex';
                if (imgLoaderTxt) imgLoaderTxt.textContent = 'Memuat gambar soal...';
                syncPendingImageStatus();
            },
            onFallback: (attempt, total) => {
                if (imgLoaderTxt) {
                    imgLoaderTxt.textContent = `Memuat gambar soal (mencoba sumber ${attempt}/${total})...`;
                }
            },
            onLoaded: () => {
                if (imgLoader) imgLoader.style.display = 'none';
                catState.pendingImagesCount = Math.max(0, catState.pendingImagesCount - 1);
                syncPendingImageStatus();
            },
            onAllFailed: () => {
                if (imgLoader) imgLoader.style.display = 'none';
                if (imgErr) imgErr.style.display = 'block';
                catState.pendingImagesCount = Math.max(0, catState.pendingImagesCount - 1);
                syncPendingImageStatus();
            }
        });
    } else {
        if (imgEl) {
            imgEl.onload = null;
            imgEl.onerror = null;
            imgEl.removeAttribute('src');
        }
        if (imgLoader) imgLoader.style.display = 'none';
        if (imgErr) imgErr.style.display = 'none';
        imgWrap.style.display = 'none';
    }

    // Sinkronkan tombol Ragu-ragu
    const chkDoubt = document.getElementById('chk-doubtful');
    const lblDoubt = document.getElementById('lbl-doubtful');
    if (chkDoubt) chkDoubt.checked = !!q.is_doubtful;
    if (lblDoubt) lblDoubt.classList.toggle('is-checked', !!q.is_doubtful);

    // Render Pilihan Jawaban A-E (Klik opsi yang sudah terpilih = Hapus Jawaban)
    const optsContainer = document.getElementById('q-options-container');
    optsContainer.innerHTML = '';

    q.options.forEach(opt => {
        const isSelected = q.selected_option_id !== null && Number(q.selected_option_id) === Number(opt.id);
        const formattedOpt = formatMathDisplay(opt.text || '');

        const row = document.createElement('div');
        row.className = `cat-option-row ${isSelected ? 'selected' : ''}`;
        row.setAttribute('role', 'radio');
        row.setAttribute('tabindex', '0');
        row.setAttribute('aria-checked', isSelected ? 'true' : 'false');
        row.dataset.optionId = opt.id;
        row.dataset.optionLabel = opt.label;

        row.innerHTML = `
            <span class="opt-label-circle">${escapeHtml(opt.label)}</span>
            <div class="opt-content-body">
                <div class="${formattedOpt.includes('mf-frac') ? 'mf-has-math' : ''}">${formattedOpt}</div>
                <div class="opt-image-slot"></div>
                <span class="opt-selected-hint">✓ Terpilih • Klik ulang untuk hapus jawaban</span>
            </div>
        `;

        // Render gambar opsi jika ada (dengan indikator loading & auto-fallback)
        if (opt.image) {
            catState.pendingImagesCount++;
            const imgSlot = row.querySelector('.opt-image-slot');

            const optLoader = document.createElement('div');
            optLoader.className = 'cat-image-loading opt-image-loading';
            optLoader.innerHTML = `
                <span class="cat-spinner xs" aria-hidden="true"></span>
                <span class="opt-img-load-txt">Memuat gambar opsi ${escapeHtml(opt.label)}...</span>
            `;
            imgSlot.appendChild(optLoader);

            const optImg = document.createElement('img');
            optImg.alt = `Opsi ${opt.label}`;
            optImg.draggable = false;
            optImg.referrerPolicy = 'no-referrer';
            imgSlot.appendChild(optImg);

            loadImageWithFallback(optImg, opt.image, {
                onStart: () => {
                    syncPendingImageStatus();
                },
                onFallback: (attempt, total) => {
                    const txt = optLoader.querySelector('.opt-img-load-txt');
                    if (txt) txt.textContent = `Memuat gambar opsi ${opt.label} (${attempt}/${total})...`;
                },
                onLoaded: () => {
                    optLoader.remove();
                    catState.pendingImagesCount = Math.max(0, catState.pendingImagesCount - 1);
                    syncPendingImageStatus();
                },
                onAllFailed: () => {
                    optLoader.remove();
                    const errNote = document.createElement('div');
                    errNote.className = 'cat-image-error opt-image-error';
                    errNote.textContent = `⚠️ Gambar opsi ${opt.label} gagal dimuat.`;
                    imgSlot.appendChild(errNote);
                    catState.pendingImagesCount = Math.max(0, catState.pendingImagesCount - 1);
                    syncPendingImageStatus();
                }
            });
        }

        const handleOptionActivate = () => {
            if (catState.isLoadingQuestion) return;
            toggleOptionSelection(opt);
        };

        row.addEventListener('click', handleOptionActivate);
        row.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                handleOptionActivate();
            }
        });

        optsContainer.appendChild(row);
    });

    syncPendingImageStatus();
    startPerQuestionStopwatch(q.time_spent_seconds || 0, q.ideal_time_seconds || 54);
    updateNavigationButtons();
    renderQuestionGrid();

    if (window.innerWidth <= 960) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

/**
 * Pilih jawaban ATAU hapus jawaban jika peserta mengklik ulang opsi yang sudah dipilih.
 */
function toggleOptionSelection(opt) {
    const q = catState.questions[catState.currentIndex];
    if (!q) return;

    const alreadySelected = q.selected_option_id !== null && Number(q.selected_option_id) === Number(opt.id);

    if (alreadySelected) {
        q.selected_option_id = null;
        q.selected_label = null;

        syncOptionRowsUI(null);
        renderHeaderStats();
        renderQuestionGrid();

        sendAnswerPayload(q.question_id, null, 0, q.is_doubtful, 'clear');
        showToast(`Jawaban Soal No. ${q.number} dihapus.`, 'info');
    } else {
        q.selected_option_id = Number(opt.id);
        q.selected_label = opt.label;

        syncOptionRowsUI(Number(opt.id));
        renderHeaderStats();
        renderQuestionGrid();

        sendAnswerPayload(q.question_id, Number(opt.id), 0, q.is_doubtful, 'save');

        if (areAllQuestionsAnswered()) {
            showToast('✅ Semua soal telah terisi! Klik "Selesaikan Ujian" jika sudah yakin.', 'success');
        }
    }
}

function syncOptionRowsUI(selectedId) {
    document.querySelectorAll('#q-options-container .cat-option-row').forEach(el => {
        const isMatch = selectedId !== null && Number(el.dataset.optionId) === Number(selectedId);
        el.classList.toggle('selected', isMatch);
        el.setAttribute('aria-checked', isMatch ? 'true' : 'false');
    });
}

function handleToggleDoubtful() {
    const q = catState.questions[catState.currentIndex];
    const chkDoubt = document.getElementById('chk-doubtful');
    const lblDoubt = document.getElementById('lbl-doubtful');
    if (!q || !chkDoubt) return;

    q.is_doubtful = chkDoubt.checked;
    if (lblDoubt) lblDoubt.classList.toggle('is-checked', q.is_doubtful);

    renderQuestionGrid();
    sendAnswerPayload(q.question_id, q.selected_option_id, 0, q.is_doubtful, 'doubt');
}

/* ==========================================================================
   5. STOPWATCH PER BUTIR SOAL & TIMER HITUNG MUNDUR UTAMA
   ========================================================================== */
function startPerQuestionStopwatch(initialSeconds, idealSeconds) {
    if (catState.questionTimerInterval) {
        clearInterval(catState.questionTimerInterval);
    }

    catState.questionOpenedAt = Date.now();
    catState.currentQuestionLiveSeconds = initialSeconds;

    const spentEl = document.getElementById('q-current-spent');
    const pillEl = document.getElementById('q-stopwatch-pill');

    const updateSpentUI = (totalSec) => {
        if (spentEl) spentEl.textContent = `${totalSec}d`;
        if (pillEl) pillEl.classList.toggle('overtime', totalSec > idealSeconds);
    };

    updateSpentUI(initialSeconds);

    catState.questionTimerInterval = setInterval(() => {
        const delta = Math.round((Date.now() - catState.questionOpenedAt) / 1000);
        updateSpentUI(initialSeconds + delta);
    }, 1000);
}

function getDeltaSecondsOnCurrentQuestion() {
    if (!catState.questionOpenedAt) return 0;
    const delta = Math.max(1, Math.round((Date.now() - catState.questionOpenedAt) / 1000));
    catState.questionOpenedAt = Date.now();
    return delta;
}

function startMainCountdown() {
    if (catState.countdownInterval) {
        clearInterval(catState.countdownInterval);
    }

    const timerBox = document.getElementById('cat-countdown-box');

    const updateTimerDisplay = () => {
        const secs = Math.max(0, catState.remainingSeconds);
        const hrs = String(Math.floor(secs / 3600)).padStart(2, '0');
        const mins = String(Math.floor((secs % 3600) / 60)).padStart(2, '0');
        const s = String(secs % 60).padStart(2, '0');

        if (timerBox) {
            timerBox.textContent = `${hrs}:${mins}:${s}`;
            if (secs <= 300) {
                timerBox.classList.add('warning');
            }
        }
    };

    updateTimerDisplay();

    catState.countdownInterval = setInterval(() => {
        catState.remainingSeconds--;
        updateTimerDisplay();

        if (catState.remainingSeconds === 300) {
            showToast('⏳ Sisa waktu ujian tinggal 5 menit lagi!', 'warn');
        }

        if (catState.remainingSeconds <= 0) {
            clearInterval(catState.countdownInterval);
            showToast('⏰ Waktu habis! Menyimpan seluruh jawaban Anda...', 'warn');
            submitFinishExam();
        }
    }, 1000);
}

/* ==========================================================================
   6. AKSI NAVIGASI: SEBELUMNYA | RAGU-RAGU | LEWATKAN | SELANJUTNYA / SELESAIKAN
   ========================================================================== */
async function handleNextOrFinish() {
    if (catState.isLoadingQuestion) return;
    const q = catState.questions[catState.currentIndex];
    if (!q) return;

    const deltaSeconds = getDeltaSecondsOnCurrentQuestion();
    q.time_spent_seconds = (q.time_spent_seconds || 0) + deltaSeconds;

    // Jika seluruh soal sudah terisi, tombol berfungsi sebagai "Selesaikan Ujian"
    if (areAllQuestionsAnswered()) {
        showLoadingToast('Menyimpan jawaban terakhir...');
        await sendAnswerPayload(
            q.question_id,
            q.selected_option_id,
            deltaSeconds,
            q.is_doubtful,
            q.selected_option_id ? 'save' : 'skip'
        );
        hideLoadingToast();
        openFinishModal();
        return;
    }

    // Jika belum semua terisi, simpan progres soal saat ini lalu pindah ke soal berikutnya
    sendAnswerPayload(
        q.question_id,
        q.selected_option_id,
        deltaSeconds,
        q.is_doubtful,
        q.selected_option_id ? 'save' : 'skip'
    );

    moveToNextQuestion();
}

async function handleSkipQuestion() {
    if (catState.isLoadingQuestion) return;
    const q = catState.questions[catState.currentIndex];
    if (!q) return;

    const deltaSeconds = getDeltaSecondsOnCurrentQuestion();
    q.time_spent_seconds = (q.time_spent_seconds || 0) + deltaSeconds;

    sendAnswerPayload(q.question_id, q.selected_option_id, deltaSeconds, q.is_doubtful, 'skip');

    const nextIdx = catState.currentIndex < catState.questions.length - 1
        ? catState.currentIndex + 1
        : 0;

    navigateToQuestion(nextIdx, {
        syncCurrentTime: false,
        loadingSub: 'Melewati soal & membuka nomor berikutnya...'
    });
}

async function syncCurrentQuestionTimeOnly() {
    const q = catState.questions[catState.currentIndex];
    if (!q) return;
    const deltaSeconds = getDeltaSecondsOnCurrentQuestion();
    q.time_spent_seconds = (q.time_spent_seconds || 0) + deltaSeconds;
    await sendAnswerPayload(q.question_id, q.selected_option_id, deltaSeconds, q.is_doubtful, 'skip');
}

async function sendAnswerPayload(questionId, optionId, deltaSeconds, isDoubtful, actionType) {
    const url = window.CAT_CONFIG.answerUrlTemplate.replace(':attemptId', catState.attemptId);
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 5000);

    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': window.CAT_CONFIG.csrfToken
            },
            body: JSON.stringify({
                question_id: questionId,
                option_id: optionId,
                delta_seconds: deltaSeconds,
                is_doubtful: isDoubtful,
                action_type: actionType
            }),
            signal: controller.signal
        });

        if (!res.ok && typeof window.reportClientError === 'function') {
            window.reportClientError('tryout_cat', 'Gagal menyimpan jawaban soal via AJAX', res.status, {
                attempt_id: catState.attemptId,
                question_id: questionId,
                action_type: actionType
            });
        }
    } catch (e) {
        if (e.name === 'AbortError') {
            showToast('⚠️ Koneksi lambat, berpindah soal tetap dilanjutkan.', 'warn');
        } else {
            console.error('Gagal menyimpan jawaban:', e);
        }
    } finally {
        clearTimeout(timeoutId);
    }
}

function moveToNextQuestion() {
    if (catState.currentIndex < catState.questions.length - 1) {
        navigateToQuestion(catState.currentIndex + 1, {
            syncCurrentTime: false,
            loadingSub: 'Menyiapkan butir soal berikutnya...'
        });
        return;
    }

    // Jika berada di soal terakhir namun masih ada soal kosong, arahkan ke soal kosong pertama
    const firstUnansweredIdx = catState.questions.findIndex(
        item => item.selected_option_id === null || item.selected_option_id === undefined
    );

    if (firstUnansweredIdx !== -1) {
        const remain = catState.questions.filter(
            item => item.selected_option_id === null || item.selected_option_id === undefined
        ).length;
        showToast(`ℹ️ Masih ada ${remain} soal belum dijawab. Berpindah ke Soal No. ${catState.questions[firstUnansweredIdx].number}.`, 'info');
        navigateToQuestion(firstUnansweredIdx, {
            syncCurrentTime: false,
            loadingSub: 'Berpindah ke soal yang belum dijawab...'
        });
    } else {
        navigateToQuestion(0, {
            syncCurrentTime: false,
            loadingSub: 'Kembali ke Soal No. 1...'
        });
    }
}

function navigateRelative(step) {
    const target = catState.currentIndex + step;
    if (target >= 0 && target < catState.questions.length) {
        toggleMobileNav(false);
        navigateToQuestion(target, {
            syncCurrentTime: true,
            loadingSub: 'Menyimpan durasi & membuka butir soal...'
        });
    }
}

/* ==========================================================================
   7. SELESAI UJIAN & REDIRECT KE HASIL DIAGNOSTIC
   ========================================================================== */
function openFinishModal() {
    const total = catState.questions.length;
    const answered = catState.questions.filter(q => q.selected_option_id !== null && q.selected_option_id !== undefined).length;
    const unanswered = total - answered;
    const doubtful = catState.questions.filter(q => q.is_doubtful).length;

    document.getElementById('fin-total').textContent = `${total} Soal`;
    document.getElementById('fin-answered').textContent = `${answered} Soal`;
    document.getElementById('fin-unanswered').textContent = `${unanswered} Soal`;
    document.getElementById('fin-doubtful').textContent = `${doubtful} Soal`;

    document.getElementById('modal-finish-exam').classList.add('open');
}

function closeFinishModal() {
    document.getElementById('modal-finish-exam').classList.remove('open');
}

async function submitFinishExam() {
    if (catState.isSubmittingFinish) return;
    catState.isSubmittingFinish = true;
    catState.isExamRunning = false;

    if (catState.devToolsInterval) clearInterval(catState.devToolsInterval);
    if (catState.countdownInterval) clearInterval(catState.countdownInterval);
    if (catState.questionTimerInterval) clearInterval(catState.questionTimerInterval);

    const btn = document.getElementById('btn-confirm-finish');
    if (btn) {
        btn.disabled = true;
        btn.textContent = '⏳ Menghitung Skor & Diagnostic...';
    }

    closeFinishModal();
    showGlobalLoader(
        'Mengumpulkan Jawaban Ujian...',
        'Mohon jangan tutup halaman. Sistem sedang menghitung skor akhir dan analisis kompetensi Anda.'
    );
    showLoadingToast('Menyimpan hasil ujian & menghitung skor...');

    const currentQ = catState.questions[catState.currentIndex];
    const lastDelta = getDeltaSecondsOnCurrentQuestion();
    const url = window.CAT_CONFIG.finishUrlTemplate.replace(':attemptId', catState.attemptId);

    try {
        if (document.fullscreenElement && document.exitFullscreen) {
            document.exitFullscreen().catch(() => {});
        }

        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': window.CAT_CONFIG.csrfToken
            },
            body: JSON.stringify({
                last_question_id: currentQ ? currentQ.question_id : null,
                last_delta_seconds: lastDelta
            })
        });

        const data = await res.json();
        if (data.status === 'success') {
            window.location.href = data.redirect_url;
        } else {
            catState.isSubmittingFinish = false;
            hideGlobalLoader();
            hideLoadingToast();
            if (btn) {
                btn.disabled = false;
                btn.textContent = '✅ Ya, Kumpulkan Sekarang';
            }
            showToast(data.message || 'Gagal menyelesaikan ujian, coba lagi.', 'warn');
        }
    } catch (e) {
        console.error(e);
        hideGlobalLoader();
        hideLoadingToast();
        window.location.href = '/dashboard';
    }
}
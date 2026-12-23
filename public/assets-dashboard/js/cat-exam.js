/**
 * MESIN UJIAN CAT (COMPUTER ASSISTED TEST) + ANTI-CHEAT + MATH FRACTION FORMATTER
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
   HELPER: TOAST, ESCAPE HTML, & FORMATTER PECAHAN MATEMATIKA SUSUN ATAS-BAWAH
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
   2. INISIALISASI & MULAI UJIAN CAT (AJAX START)
   ========================================================================== */
async function launchCatEngine() {
    const btn = document.getElementById('btn-confirm-go');
    if (btn) {
        btn.disabled = true;
        btn.textContent = '⏳ Menyiapkan Soal CAT...';
    }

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
            showToast('🚀 Ujian CAT dimulai! Selamat mengerjakan.', 'success');
        } else {
            showToast(data.message || 'Gagal memulai sesi ujian. Silakan muat ulang halaman.', 'warn');
        }
    } catch (err) {
        console.error(err);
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

    if (prevBtn) prevBtn.disabled = isFirst;
    if (sidePrev) sidePrev.disabled = isFirst;
    if (sideNext) sideNext.disabled = isLast;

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
                syncCurrentQuestionTimeOnly().then(() => {
                    loadQuestionByIndex(idx);
                });
            }
        });

        grid.appendChild(tile);
    });
}

/* ==========================================================================
   4. TAMPILKAN SOAL & PILIHAN OPSI A-E (KLIK ULANG = HAPUS JAWABAN)
   ========================================================================== */
function loadQuestionByIndex(index) {
    if (index < 0 || index >= catState.questions.length) return;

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

    const imgWrap = document.getElementById('q-image-wrap');
    const imgEl = document.getElementById('q-image-el');
    if (q.question_image) {
        imgEl.src = q.question_image;
        imgWrap.style.display = 'block';
    } else {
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
                ${opt.image ? `<img src="${escapeHtml(opt.image)}" alt="Opsi ${escapeHtml(opt.label)}" draggable="false">` : ''}
                <span class="opt-selected-hint">✓ Terpilih • Klik ulang untuk hapus jawaban</span>
            </div>
        `;

        const handleOptionActivate = () => {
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

    startPerQuestionStopwatch(q.time_spent_seconds || 0, q.ideal_time_seconds || 54);
    updateNavigationButtons();
    renderQuestionGrid();

    if (window.innerWidth <= 960) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
}

/**
 * Pilih jawaban ATAU hapus jawaban jika peserta mengklik ulang opsi yang sudah dipilih.
 * Langsung tersinkron ke server & langsung mengubah tombol menjadi "Selesaikan Ujian"
 * apabila seluruh soal sudah terjawab.
 */
function toggleOptionSelection(opt) {
    const q = catState.questions[catState.currentIndex];
    if (!q) return;

    const alreadySelected = q.selected_option_id !== null && Number(q.selected_option_id) === Number(opt.id);

    if (alreadySelected) {
        // Hapus jawaban
        q.selected_option_id = null;
        q.selected_label = null;

        syncOptionRowsUI(null);
        renderHeaderStats();
        renderQuestionGrid();

        sendAnswerPayload(q.question_id, null, 0, q.is_doubtful, 'clear');
        showToast(`Jawaban Soal No. ${q.number} dihapus.`, 'info');
    } else {
        // Pilih & simpan jawaban secara langsung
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
    const q = catState.questions[catState.currentIndex];
    if (!q) return;

    const deltaSeconds = getDeltaSecondsOnCurrentQuestion();
    q.time_spent_seconds = (q.time_spent_seconds || 0) + deltaSeconds;

    // Jika seluruh soal sudah terisi, tombol berfungsi sebagai "Selesaikan Ujian"
    if (areAllQuestionsAnswered()) {
        await sendAnswerPayload(
            q.question_id,
            q.selected_option_id,
            deltaSeconds,
            q.is_doubtful,
            q.selected_option_id ? 'save' : 'skip'
        );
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
    const q = catState.questions[catState.currentIndex];
    if (!q) return;

    const deltaSeconds = getDeltaSecondsOnCurrentQuestion();
    q.time_spent_seconds = (q.time_spent_seconds || 0) + deltaSeconds;

    sendAnswerPayload(q.question_id, q.selected_option_id, deltaSeconds, q.is_doubtful, 'skip');

    // Lewatkan langsung geser ke nomor berikutnya secara berurutan
    const nextIdx = catState.currentIndex < catState.questions.length - 1
        ? catState.currentIndex + 1
        : 0;
    loadQuestionByIndex(nextIdx);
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
            })
        });

        if (!res.ok && typeof window.reportClientError === 'function') {
            window.reportClientError('tryout_cat', 'Gagal menyimpan jawaban soal via AJAX', res.status, {
                attempt_id: catState.attemptId,
                question_id: questionId,
                action_type: actionType
            });
        }
    } catch (e) {
        console.error('Gagal menyimpan jawaban:', e);
    }
}

function moveToNextQuestion() {
    if (catState.currentIndex < catState.questions.length - 1) {
        loadQuestionByIndex(catState.currentIndex + 1);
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
        loadQuestionByIndex(firstUnansweredIdx);
    } else {
        loadQuestionByIndex(0);
    }
}

function navigateRelative(step) {
    const target = catState.currentIndex + step;
    if (target >= 0 && target < catState.questions.length) {
        toggleMobileNav(false);
        syncCurrentQuestionTimeOnly().then(() => {
            loadQuestionByIndex(target);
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
            if (btn) {
                btn.disabled = false;
                btn.textContent = '✅ Ya, Kumpulkan Sekarang';
            }
            showToast(data.message || 'Gagal menyelesaikan ujian, coba lagi.', 'warn');
        }
    } catch (e) {
        console.error(e);
        window.location.href = '/dashboard';
    }
}
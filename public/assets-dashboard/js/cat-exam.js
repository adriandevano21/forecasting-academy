/**
 * MESIN UJIAN CAT (COMPUTER ASSISTED TEST) + ANTI-CHEAT PROTECTION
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
   0. INISIALISASI PROTEKSI HALAMAN (ANTI-COPY, ANTI-INSPECT, ANTI-SCREENSHOT)
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    initSecurityGuards();
    renderDynamicWatermark();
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

        // Blokir F12
        if (e.key === 'F12' || e.keyCode === 123) {
            e.preventDefault();
            triggerSecurityLock('Inspect Element Diblokir', 'Akses Developer Tools (F12) tidak diperbolehkan selama membuka halaman ujian.');
            return false;
        }

        // Blokir Ctrl+Shift+I / J / C / K (Inspect / Console / Elements)
        if (isCtrlOrCmd && e.shiftKey && ['i', 'j', 'c', 'k'].includes(key)) {
            e.preventDefault();
            triggerSecurityLock('Inspect Element Diblokir', 'Shortcut Developer Tools tidak diizinkan pada halaman ujian.');
            return false;
        }

        // Blokir Ctrl+U (View Source), Ctrl+S (Save), Ctrl+P (Print), Ctrl+C/A/X
        if (isCtrlOrCmd && ['u', 's', 'p', 'c', 'a', 'x'].includes(key)) {
            e.preventDefault();
            showToast('🛡️ Pintasan keyboard ini dinonaktifkan demi keamanan soal ujian.', 'warn');
            return false;
        }

        // Deteksi PrintScreen & Screenshot Shortcut (Win+Shift+S, Cmd+Shift+3/4/5)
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

    // Keyup khusus PrintScreen (beberapa OS hanya mengirim PrintScreen pada keyup)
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

    // 4. Deteksi Pembukaan DevTools (Khusus Desktop agar tidak mengganggu scroll address bar HP)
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

    // Hindari menggandakan hitungan jika tirai sudah terbuka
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
    // Jika di desktop dan DevTools masih terbuka, jangan izinkan menutup tirai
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
   HELPER: TOAST NOTIFIKASI & ESCAPE HTML (AMAN UNTUK SIMBOL MATEMATIKA < >)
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
    }, 3000);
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

            // Coba masuk mode Fullscreen secara halus di desktop jika didukung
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
   3. RENDER HEADER STATISTIK, PROGRESS BAR & GRID NAVIGASI 5 KOLOM
   ========================================================================== */
function renderHeaderStats() {
    const total = catState.questions.length;
    const answered = catState.questions.filter(q => q.selected_option_id !== null).length;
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
}

function renderQuestionGrid() {
    const grid = document.getElementById('cat-number-grid');
    if (!grid) return;

    grid.innerHTML = '';

    catState.questions.forEach((q, idx) => {
        const tile = document.createElement('button');
        tile.type = 'button';
        tile.className = 'cat-num-tile';

        if (q.is_doubtful) {
            tile.classList.add('doubtful');
        } else if (q.selected_option_id !== null) {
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
   4. TAMPILKAN SOAL & PILIHAN OPSI A-E (BAGIAN C)
   ========================================================================== */
function loadQuestionByIndex(index) {
    if (index < 0 || index >= catState.questions.length) return;

    catState.currentIndex = index;
    const q = catState.questions[index];

    // Animasi transisi halus antar soal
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
    document.getElementById('q-text-content').textContent = q.question_text;

    const imgWrap = document.getElementById('q-image-wrap');
    const imgEl = document.getElementById('q-image-el');
    if (q.question_image) {
        imgEl.src = q.question_image;
        imgWrap.style.display = 'block';
    } else {
        imgWrap.style.display = 'none';
    }

    const chkDoubt = document.getElementById('chk-doubtful');
    if (chkDoubt) chkDoubt.checked = !!q.is_doubtful;

    const optsContainer = document.getElementById('q-options-container');
    optsContainer.innerHTML = '';

    q.options.forEach(opt => {
        const row = document.createElement('label');
        const isSelected = Number(q.selected_option_id) === Number(opt.id);
        row.className = `cat-option-row ${isSelected ? 'selected' : ''}`;

        row.innerHTML = `
            <input type="radio" name="cat_option_radio" value="${opt.id}" data-label="${escapeHtml(opt.label)}" ${isSelected ? 'checked' : ''}>
            <span class="opt-label-circle">${escapeHtml(opt.label)}</span>
            <div class="opt-content-body">
                <span>${escapeHtml(opt.text || '')}</span>
                ${opt.image ? `<img src="${escapeHtml(opt.image)}" alt="Opsi ${escapeHtml(opt.label)}" draggable="false">` : ''}
            </div>
        `;

        const radio = row.querySelector('input[type="radio"]');
        radio.addEventListener('change', () => {
            document.querySelectorAll('.cat-option-row').forEach(el => el.classList.remove('selected'));
            row.classList.add('selected');
        });

        optsContainer.appendChild(row);
    });

    startPerQuestionStopwatch(q.time_spent_seconds || 0, q.ideal_time_seconds || 54);
    renderQuestionGrid();

    // Gulir halus ke atas soal saat pindah di HP
    if (window.innerWidth <= 960) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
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
   6. AKSI TOMBOL "SIMPAN & LANJUTKAN" & "LEWATKAN"
   ========================================================================== */
async function handleSaveAndNext() {
    const q = catState.questions[catState.currentIndex];
    const checkedRadio = document.querySelector('input[name="cat_option_radio"]:checked');
    const chkDoubt = document.getElementById('chk-doubtful');

    if (!checkedRadio) {
        showToast('Pilih salah satu opsi jawaban (A–E) dulu, atau klik "Lewatkan".', 'info');
        return;
    }

    const selectedOptId = Number(checkedRadio.value);
    const selectedLabel = checkedRadio.getAttribute('data-label');
    const isDoubtful = chkDoubt ? chkDoubt.checked : false;
    const deltaSeconds = getDeltaSecondsOnCurrentQuestion();

    q.selected_option_id = selectedOptId;
    q.selected_label = selectedLabel;
    q.is_doubtful = isDoubtful;
    q.time_spent_seconds = (q.time_spent_seconds || 0) + deltaSeconds;

    renderHeaderStats();
    renderQuestionGrid();

    sendAnswerPayload(q.question_id, selectedOptId, deltaSeconds, isDoubtful, 'save');
    moveToNextQuestion();
}

async function handleSkipQuestion() {
    const q = catState.questions[catState.currentIndex];
    const chkDoubt = document.getElementById('chk-doubtful');
    const isDoubtful = chkDoubt ? chkDoubt.checked : false;
    const deltaSeconds = getDeltaSecondsOnCurrentQuestion();

    q.is_doubtful = isDoubtful;
    q.time_spent_seconds = (q.time_spent_seconds || 0) + deltaSeconds;

    renderHeaderStats();
    renderQuestionGrid();

    sendAnswerPayload(q.question_id, q.selected_option_id, deltaSeconds, isDoubtful, 'skip');
    moveToNextQuestion();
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
        await fetch(url, {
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
    } catch (e) {
        console.error('Gagal menyimpan jawaban:', e);
    }
}

function moveToNextQuestion() {
    if (catState.currentIndex < catState.questions.length - 1) {
        loadQuestionByIndex(catState.currentIndex + 1);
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
    const answered = catState.questions.filter(q => q.selected_option_id !== null).length;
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
            showToast(data.message || 'Gagal menyelesaikan ujian, coba lagi.', 'warn');
        }
    } catch (e) {
        console.error(e);
        window.location.href = '/dashboard';
    }
}
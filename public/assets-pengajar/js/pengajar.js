/* ==========================================================================
   FORECASTING ACADEMY — PORTAL PENGAJAR JS (SWEETALERT2 + SELECT2)
   Path: public/assets-pengajar/js/pengajar.js
   ========================================================================== */

$(document).ready(function () {
    // 1. Inisialisasi Select2 pada seluruh filter halaman
    initPageSelect2();

    // 2. Tampilkan Toast Flash Session (jika ada)
    if (window.PENGAJAR_CONFIG && window.PENGAJAR_CONFIG.flashSuccess) {
        showToast('success', window.PENGAJAR_CONFIG.flashSuccess);
    }
    if (window.PENGAJAR_CONFIG && window.PENGAJAR_CONFIG.flashError) {
        showToast('error', window.PENGAJAR_CONFIG.flashError);
    }

    // 3. Filter status lembar jawaban pada halaman detail-hasil
    $('#detail-status-filters .pg-pill').on('click', function () {
        $('#detail-status-filters .pg-pill').removeClass('active');
        $(this).addClass('active');

        const filter = $(this).data('filter');
        $('.pg-answer-card').each(function () {
            const $card = $(this);
            const status = $card.data('status');
            const overtime = String($card.data('overtime')) === '1';
            const doubtful = String($card.data('doubtful')) === '1';

            let visible = true;
            if (filter === 'wrong') visible = (status === 'wrong' || status === 'empty');
            else if (filter === 'correct') visible = (status === 'correct');
            else if (filter === 'overtime') visible = overtime;
            else if (filter === 'doubtful') visible = doubtful;

            $card.toggle(visible);
        });
    });
});

function initPageSelect2() {
    $('.pg-select2').each(function () {
        $(this).select2({
            width: '100%',
            placeholder: $(this).data('placeholder') || 'Pilih opsi...',
            allowClear: false
        });
    });
}

function showToast(icon, title) {
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: icon,
        title: title,
        showConfirmButton: false,
        timer: 3200,
        timerProgressBar: true
    });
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

/* ================= MOBILE SIDEBAR DRAWER ================= */
function toggleMobileSidebar(show) {
    const sidebar = document.getElementById('pg-sidebar');
    const overlay = document.getElementById('pg-sidebar-overlay');
    if (!sidebar || !overlay) return;

    if (show) {
        sidebar.classList.add('open');
        overlay.classList.add('show');
    } else {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
    }
}

function confirmLogoutPengajar() {
    Swal.fire({
        title: 'Keluar dari Portal Pengajar?',
        text: 'Anda akan mengakhiri sesi login saat ini.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Keluar',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            const form = document.getElementById('pg-logout-form');
            if (form) form.submit();
        }
    });
}

/* ==========================================================================
   QUICK PREVIEW HASIL TRYOUT SISWA (MODAL SWEETALERT2)
   ========================================================================== */
async function openQuickAttemptModal(attemptId) {
    Swal.fire({
        title: 'Memuat Analisis Siswa...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    try {
        const res = await fetch(`${window.PENGAJAR_CONFIG.apiAttemptDetailBase}/${attemptId}`, {
            headers: { 'Accept': 'application/json' }
        });
        const data = await res.json();

        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Gagal memuat data hasil siswa.');
        }

        const att = data.attempt;
        const m = data.metrics;
        const cats = data.category_breakdown || [];

        const catHtml = cats.length > 0
            ? cats.map(c => `
                <div style="border:1px solid #e2e8f0; border-radius:10px; padding:10px 12px; background:#f8fafc;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                        <span class="pg-cat-badge cat-${escapeHtml(c.category).toLowerCase()}">${escapeHtml(c.category)}</span>
                        <span class="pg-badge ${c.is_passed ? 'badge-emerald' : 'badge-rose'}">${c.is_passed ? 'Lulus PG' : 'Belum PG'}</span>
                    </div>
                    <div style="font-size:18px; font-weight:800; color:#0f172a;">
                        ${c.score_earned} <small style="font-size:11px; color:#64748b; font-weight:600;">/ ${c.max_score} (PG ${c.passing_grade})</small>
                    </div>
                    <div style="font-size:11.5px; color:#64748b; margin-top:2px;">
                        Benar: ${c.correct_count}/${c.total_questions} • Rata-rata ${c.avg_time} dtk/soal
                    </div>
                </div>
            `).join('')
            : '<p style="font-size:13px; color:#64748b;">Belum ada rincian jawaban kategori.</p>';

        const statusBadge = !att.finished_at
            ? '<span class="pg-badge badge-amber">Sedang Berlangsung</span>'
            : (att.is_passed
                ? '<span class="pg-badge badge-emerald">Lulus Passing Grade</span>'
                : '<span class="pg-badge badge-rose">Belum Lulus</span>');

        const html = `
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; padding:12px; border-radius:12px; background:#eff6ff; margin-bottom:14px;">
                <div>
                    <div style="font-size:15px; font-weight:800; color:#0f172a;">${escapeHtml(att.student_name)}</div>
                    <div style="font-size:12px; color:#475569;">${escapeHtml(att.tryout_title)}</div>
                    <div style="margin-top:6px;">${statusBadge}</div>
                </div>
                <div style="text-align:right;">
                    <div style="font-size:11px; font-weight:700; color:#2563eb;">SKOR TOTAL</div>
                    <div style="font-size:28px; font-weight:800; color:#1d4ed8; line-height:1.1;">${att.total_score}</div>
                    <div style="font-size:11.5px; color:#64748b;">Akurasi ${m.accuracy}% • ${m.total_time_minutes} mnt</div>
                </div>
            </div>

            <div class="pg-swal-grid-3" style="margin-bottom:14px;">
                <div style="background:#ecfdf5; padding:8px 10px; border-radius:8px; text-align:center;">
                    <div style="font-size:11px; color:#047857; font-weight:700;">Benar</div>
                    <strong style="font-size:18px; color:#059669;">${m.total_correct}</strong>
                </div>
                <div style="background:#fff1f2; padding:8px 10px; border-radius:8px; text-align:center;">
                    <div style="font-size:11px; color:#be123c; font-weight:700;">Salah / Kosong</div>
                    <strong style="font-size:18px; color:#e11d48;">${m.total_wrong + m.total_empty}</strong>
                </div>
                <div style="background:#fffbeb; padding:8px 10px; border-radius:8px; text-align:center;">
                    <div style="font-size:11px; color:#b45309; font-weight:700;">Overtime / Ragu</div>
                    <strong style="font-size:18px; color:#d97706;">${m.overtime_count} / ${m.doubtful_count}</strong>
                </div>
            </div>

            <div class="pg-swal-section-title">Rincian Skor per Kategori</div>
            <div class="pg-swal-grid-2">${catHtml}</div>
        `;

        Swal.fire({
            title: 'Ringkasan Hasil Tryout Siswa',
            html: html,
            width: window.innerWidth < 680 ? '95%' : '680px',
            customClass: { popup: 'pg-swal-modal' },
            showCancelButton: true,
            confirmButtonText: '<i class="fa-solid fa-magnifying-glass-chart"></i> Buka Analisis Penuh',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#2563eb',
            cancelButtonColor: '#64748b'
        }).then((resSwal) => {
            if (resSwal.isConfirmed && data.detail_url) {
                window.location.href = data.detail_url;
            }
        });
    } catch (err) {
        Swal.fire('Gagal', err.message, 'error');
    }
}

/* ==========================================================================
   PREVIEW DETAIL SOAL & KUNCI JAWABAN (MODAL SWEETALERT2)
   ========================================================================== */
async function openPreviewQuestionModal(questionId) {
    Swal.fire({
        title: 'Memuat Soal...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    try {
        const res = await fetch(`${window.PENGAJAR_CONFIG.apiQuestionDetailBase}/${questionId}`, {
            headers: { 'Accept': 'application/json' }
        });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Soal tidak ditemukan.');

        const q = data.question;
        const opts = data.options;
        let maxW = 0;
        ['A', 'B', 'C', 'D', 'E'].forEach(l => {
            if (opts[l] && opts[l].score_weight > maxW) maxW = opts[l].score_weight;
        });

        const optionsHtml = ['A', 'B', 'C', 'D', 'E'].map(lbl => {
            const o = opts[lbl] || { option_text: '-', score_weight: 0, option_image: '' };
            const isBest = maxW > 0 && o.score_weight === maxW;
            return `
                <div class="pg-opt-row ${isBest ? 'opt-best' : ''}" style="margin-bottom:6px;">
                    <span class="pg-opt-lbl">${lbl}</span>
                    <div class="pg-opt-body">
                        <div>${escapeHtml(o.option_text)}</div>
                        ${o.option_image ? `<img src="${escapeHtml(o.option_image)}" class="pg-opt-img">` : ''}
                    </div>
                    <span class="pg-badge ${isBest ? 'badge-emerald' : 'badge-slate'}">Bobot: ${o.score_weight}</span>
                </div>
            `;
        }).join('');

        const html = `
            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:10px;">
                <span class="pg-q-num">#${q.question_number || q.id}</span>
                <span class="pg-cat-badge cat-${escapeHtml(q.category).toLowerCase()}">${escapeHtml(q.category)}</span>
                <span class="pg-badge badge-soft-blue">${escapeHtml(q.chapter || 'Umum')} — ${escapeHtml(q.sub_chapter || q.topic_name || '')}</span>
                <span class="pg-time-badge"><i class="fa-regular fa-clock"></i> Ideal ${q.ideal_time_seconds} dtk</span>
            </div>

            <div style="font-size:14px; color:#0f172a; line-height:1.6; padding:12px; border-radius:10px; background:#f8fafc; border:1px solid #e2e8f0; margin-bottom:12px;">
                ${escapeHtml(q.question_text).replace(/\n/g, '<br>')}
                ${q.question_image ? `<div style="margin-top:10px;"><img src="${escapeHtml(q.question_image)}" style="max-width:100%; max-height:220px; border-radius:8px;"></div>` : ''}
            </div>

            <div class="pg-swal-section-title">Pilihan Jawaban (A – E)</div>
            ${optionsHtml}

            <div class="pg-discussion-box">
                <strong><i class="fa-solid fa-lightbulb"></i> Pembahasan</strong>
                <div>${q.discussion_text ? escapeHtml(q.discussion_text).replace(/\n/g, '<br>') : '<em>Belum ada teks pembahasan.</em>'}</div>
                ${q.discussion_image ? `<img src="${escapeHtml(q.discussion_image)}" style="max-width:100%; max-height:180px; border-radius:8px; margin-top:8px;">` : ''}
                ${q.discussion_video_url ? `<div style="margin-top:8px;"><a href="${escapeHtml(q.discussion_video_url)}" target="_blank" style="color:#2563eb; font-weight:700;"><i class="fa-brands fa-youtube"></i> Buka Video Pembahasan</a></div>` : ''}
            </div>
        `;

        Swal.fire({
            title: 'Preview Butir Soal',
            html: html,
            width: window.innerWidth < 700 ? '96%' : '740px',
            customClass: { popup: 'pg-swal-modal' },
            showCancelButton: true,
            confirmButtonText: '<i class="fa-solid fa-pen-to-square"></i> Edit Soal Ini',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#2563eb',
            cancelButtonColor: '#64748b'
        }).then((r) => {
            if (r.isConfirmed) {
                openEditQuestionModal(questionId);
            }
        });
    } catch (err) {
        Swal.fire('Gagal', err.message, 'error');
    }
}

/* ==========================================================================
   MODAL TAMBAH & EDIT SOAL TRYOUT (SWEETALERT2 + SELECT2 DI DALAM MODAL)
   ========================================================================== */
function openCreateQuestionModal() {
    const defaultData = {
        question: {
            id: '',
            tryout_id: '',
            topic_id: '',
            category: 'TIU',
            chapter: '',
            sub_chapter: '',
            question_number: (window.PENGAJAR_MASTER_DATA && window.PENGAJAR_MASTER_DATA.nextQuestionNumber) || 1,
            question_text: '',
            question_image: '',
            ideal_time_seconds: 54,
            discussion_text: '',
            discussion_image: '',
            discussion_video_url: ''
        },
        options: {
            A: { option_text: '', option_image: '', score_weight: 0 },
            B: { option_text: '', option_image: '', score_weight: 0 },
            C: { option_text: '', option_image: '', score_weight: 5 },
            D: { option_text: '', option_image: '', score_weight: 0 },
            E: { option_text: '', option_image: '', score_weight: 0 }
        }
    };
    showQuestionEditorSwal(defaultData, false);
}

async function openEditQuestionModal(questionId) {
    Swal.fire({
        title: 'Mengambil Data Soal...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    try {
        const res = await fetch(`${window.PENGAJAR_CONFIG.apiQuestionDetailBase}/${questionId}`, {
            headers: { 'Accept': 'application/json' }
        });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Gagal memuat soal.');

        showQuestionEditorSwal(data, true);
    } catch (err) {
        Swal.fire('Gagal', err.message, 'error');
    }
}

function showQuestionEditorSwal(data, isEdit) {
    const q = data.question;
    const opts = data.options || {};
    const master = window.PENGAJAR_MASTER_DATA || { tryouts: [], topics: [] };

    const tryoutOptions = `<option value="">-- Bank Soal Umum (Tanpa Tryout Spesifik) --</option>` +
        master.tryouts.map(t =>
            `<option value="${t.id}" ${String(q.tryout_id) === String(t.id) ? 'selected' : ''}>[${escapeHtml(t.code)}] ${escapeHtml(t.title)}</option>`
        ).join('');

    const topicOptions = `<option value="">-- Pilih Sub-Bab / Topik --</option>` +
        master.topics.map(tp =>
            `<option value="${tp.id}" data-cat="${escapeHtml(tp.category)}" data-chap="${escapeHtml(tp.chapter)}" data-sub="${escapeHtml(tp.name)}" ${String(q.topic_id) === String(tp.id) ? 'selected' : ''}>
                [${escapeHtml(tp.category)}] ${escapeHtml(tp.chapter)} — ${escapeHtml(tp.name)}
            </option>`
        ).join('');

    const categoryOptions = ['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'].map(c =>
        `<option value="${c}" ${String(q.category).toUpperCase() === c ? 'selected' : ''}>${c}</option>`
    ).join('');

    const optionFieldsHtml = ['A', 'B', 'C', 'D', 'E'].map(lbl => {
        const o = opts[lbl] || { option_text: '', option_image: '', score_weight: 0 };
        return `
            <div class="pg-swal-opt-box">
                <div class="pg-swal-opt-head">
                    <strong style="font-size:13px; color:#0f172a;">Opsi ${lbl}</strong>
                    <div style="display:flex; align-items:center; gap:6px;">
                        <label style="font-size:11.5px; font-weight:700; color:#475569;">Bobot Skor (0-5):</label>
                        <input type="number" id="swal_weight_${lbl}" min="0" max="5" value="${o.score_weight ?? 0}"
                               class="pg-input" style="width:72px; height:32px; text-align:center; font-weight:800;">
                    </div>
                </div>
                <div class="pg-swal-grid-2">
                    <div>
                        <input type="text" id="swal_opt_text_${lbl}" class="pg-input"
                               placeholder="Teks jawaban opsi ${lbl}..." value="${escapeHtml(o.option_text)}">
                    </div>
                    <div>
                        <input type="text" id="swal_opt_img_${lbl}" class="pg-input"
                               placeholder="URL Gambar opsi ${lbl} (opsional)" value="${escapeHtml(o.option_image)}">
                    </div>
                </div>
            </div>
        `;
    }).join('');

    const formHtml = `
        <form id="pg-swal-question-form" onsubmit="return false;">
            <input type="hidden" id="swal_q_id" value="${escapeHtml(q.id)}">

            <div class="pg-swal-grid-2">
                <div class="pg-swal-field">
                    <label class="pg-label">Paket Tryout</label>
                    <select id="swal_tryout_id" class="pg-swal-select2">${tryoutOptions}</select>
                </div>
                <div class="pg-swal-field">
                    <label class="pg-label">Sub-Bab / Topik Kurikulum <span style="color:#e11d48">*</span></label>
                    <select id="swal_topic_id" class="pg-swal-select2">${topicOptions}</select>
                </div>
            </div>

            <div class="pg-swal-grid-3">
                <div class="pg-swal-field">
                    <label class="pg-label">Kategori</label>
                    <select id="swal_category" class="pg-swal-select2">${categoryOptions}</select>
                </div>
                <div class="pg-swal-field">
                    <label class="pg-label">Nomor Soal</label>
                    <input type="number" id="swal_q_number" class="pg-input" min="1" value="${q.question_number || 1}">
                </div>
                <div class="pg-swal-field">
                    <label class="pg-label">Waktu Ideal (Detik)</label>
                    <input type="number" id="swal_ideal_time" class="pg-input" min="5" max="600" value="${q.ideal_time_seconds || 54}">
                </div>
            </div>

            <div class="pg-swal-grid-2">
                <div class="pg-swal-field">
                    <label class="pg-label">Bab (Chapter)</label>
                    <input type="text" id="swal_chapter" class="pg-input" placeholder="Misal: Kemampuan Numerik" value="${escapeHtml(q.chapter)}">
                </div>
                <div class="pg-swal-field">
                    <label class="pg-label">Sub Bab (Sub-Chapter)</label>
                    <input type="text" id="swal_sub_chapter" class="pg-input" placeholder="Misal: Deret Angka" value="${escapeHtml(q.sub_chapter)}">
                </div>
            </div>

            <div class="pg-swal-field">
                <label class="pg-label">Teks Pertanyaan Soal <span style="color:#e11d48">*</span></label>
                <textarea id="swal_q_text" rows="4" class="pg-swal-textarea" placeholder="Tuliskan pertanyaan soal lengkap di sini...">${escapeHtml(q.question_text)}</textarea>
            </div>

            <div class="pg-swal-field">
                <label class="pg-label">URL Gambar Soal (Opsional)</label>
                <input type="text" id="swal_q_image" class="pg-input" placeholder="https://..." value="${escapeHtml(q.question_image)}">
            </div>

            <div class="pg-swal-section-title">Pilihan Jawaban (A – E) & Bobot Skor</div>
            ${optionFieldsHtml}

            <div class="pg-swal-section-title">Pembahasan & Referensi Belajar</div>
            <div class="pg-swal-field">
                <label class="pg-label">Teks Pembahasan Lengkap</label>
                <textarea id="swal_discussion_text" rows="3" class="pg-swal-textarea" placeholder="Jelaskan langkah penyelesaian soal...">${escapeHtml(q.discussion_text)}</textarea>
            </div>
            <div class="pg-swal-grid-2">
                <div class="pg-swal-field">
                    <label class="pg-label">URL Gambar Pembahasan (Opsional)</label>
                    <input type="text" id="swal_discussion_image" class="pg-input" placeholder="https://..." value="${escapeHtml(q.discussion_image)}">
                </div>
                <div class="pg-swal-field">
                    <label class="pg-label">URL Video Pembahasan (Opsional)</label>
                    <input type="text" id="swal_discussion_video" class="pg-input" placeholder="https://youtube.com/..." value="${escapeHtml(q.discussion_video_url)}">
                </div>
            </div>
        </form>
    `;

    Swal.fire({
        title: isEdit ? `Edit Soal #${q.question_number || q.id}` : 'Tambah Soal Tryout Baru',
        html: formHtml,
        width: window.innerWidth < 768 ? '97%' : '820px',
        customClass: { popup: 'pg-swal-modal' },
        showCancelButton: true,
        confirmButtonText: '<i class="fa-solid fa-floppy-disk"></i> Simpan Soal',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#2563eb',
        cancelButtonColor: '#64748b',
        focusConfirm: false,
        didOpen: () => {
            // Inisialisasi Select2 di dalam SweetAlert2 agar fitur search & dropdown bekerja mulus
            const $swalContainer = $('.swal2-container');
            $('.pg-swal-select2').select2({
                width: '100%',
                dropdownParent: $swalContainer
            });

            // Auto-sinkronisasi Kategori, Bab, Sub-Bab saat Topik berubah
            $('#swal_topic_id').on('change', function () {
                const $opt = $(this).find('option:selected');
                const cat = $opt.data('cat');
                const chap = $opt.data('chap');
                const sub = $opt.data('sub');

                if (cat) $('#swal_category').val(cat).trigger('change');
                if (chap) $('#swal_chapter').val(chap);
                if (sub) $('#swal_sub_chapter').val(sub);
            });
        },
        preConfirm: async () => {
            const topicId = $('#swal_topic_id').val();
            const qText = ($('#swal_q_text').val() || '').trim();

            if (!topicId) {
                Swal.showValidationMessage('Silakan pilih Sub-Bab / Topik kurikulum terlebih dahulu.');
                return false;
            }
            if (!qText) {
                Swal.showValidationMessage('Teks pertanyaan soal wajib diisi.');
                return false;
            }

            const payload = {
                id: $('#swal_q_id').val() || null,
                tryout_id: $('#swal_tryout_id').val() || null,
                topic_id: topicId,
                category: $('#swal_category').val(),
                chapter: $('#swal_chapter').val(),
                sub_chapter: $('#swal_sub_chapter').val(),
                question_number: $('#swal_q_number').val(),
                ideal_time_seconds: $('#swal_ideal_time').val(),
                question_text: qText,
                question_image: $('#swal_q_image').val(),
                discussion_text: $('#swal_discussion_text').val(),
                discussion_image: $('#swal_discussion_image').val(),
                discussion_video_url: $('#swal_discussion_video').val()
            };

            ['A', 'B', 'C', 'D', 'E'].forEach(lbl => {
                payload[`option_text_${lbl}`] = $(`#swal_opt_text_${lbl}`).val();
                payload[`option_image_${lbl}`] = $(`#swal_opt_img_${lbl}`).val();
                payload[`score_weight_${lbl}`] = $(`#swal_weight_${lbl}`).val();
            });

            try {
                const response = await fetch(window.PENGAJAR_CONFIG.saveQuestionUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': window.PENGAJAR_CONFIG.csrfToken
                    },
                    body: JSON.stringify(payload)
                });

                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Terjadi kesalahan saat menyimpan soal.');
                }
                return result;
            } catch (err) {
                Swal.showValidationMessage(err.message);
                return false;
            }
        }
    }).then((result) => {
        if (result.isConfirmed && result.value) {
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Disimpan!',
                text: result.value.message,
                confirmButtonColor: '#2563eb'
            }).then(() => {
                window.location.reload();
            });
        }
    });
}

/* ==========================================================================
   HAPUS SOAL (KONFIRMASI SWEETALERT2)
   ========================================================================== */
function confirmDeleteQuestion(questionId) {
    Swal.fire({
        title: 'Hapus Soal Ini?',
        text: 'Soal beserta 5 opsi jawabannya akan dihapus permanen dari bank soal.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: '<i class="fa-solid fa-trash"></i> Ya, Hapus',
        cancelButtonText: 'Batal',
        showLoaderOnConfirm: true,
        preConfirm: async () => {
            try {
                const res = await fetch(`${window.PENGAJAR_CONFIG.deleteQuestionBase}/${questionId}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': window.PENGAJAR_CONFIG.csrfToken
                    }
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal menghapus soal.');
                return data;
            } catch (err) {
                Swal.showValidationMessage(err.message);
                return false;
            }
        }
    }).then((res) => {
        if (res.isConfirmed) {
            Swal.fire({
                icon: 'success',
                title: 'Terhapus!',
                text: 'Soal telah dihapus dari bank soal.',
                confirmButtonColor: '#2563eb'
            }).then(() => window.location.reload());
        }
    });
}
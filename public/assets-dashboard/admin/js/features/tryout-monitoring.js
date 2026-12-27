/* ==========================================================================
   MONITORING HASIL TRYOUT & PERINGKAT - FORECASTING ACADEMY
   Lokasi: public/assets-dashboard/admin/js/features/tryout-monitoring.js
   ========================================================================== */
(() => {
    const cfg = window.__TM_CONFIG__ || {};
    let activeTab = document.querySelector('.tm-tab-btn.active')?.dataset.tmTab || 'leaderboard';

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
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
    // 3. BULK SELECT & DELETE PERCOBAAN (KHUSUS ADMIN)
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
    // 4. MODAL DETAIL RAPOR PERCOBAAN PESERTA (AJAX)
    // -------------------------------------------------------------------------
    async function openAttemptDetailModal(attemptId) {
        const modal = document.getElementById('tm-detail-modal');
        const titleEl = document.getElementById('tm-md-title');
        const kickerEl = document.getElementById('tm-md-kicker');
        const bodyEl = document.getElementById('tm-md-body');
        const footEl = document.getElementById('tm-md-foot');
        if (!modal || !bodyEl) return;

        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';

        kickerEl.textContent = `SESI PERCOBAAN #${attemptId}`;
        titleEl.textContent = 'Memuat Rapor Hasil Tryout...';
        bodyEl.innerHTML = `
            <div class="tm-modal-loader">
                <div class="tm-spinner"></div>
                <p>Mengambil rincian jawaban & peta sub-bab peserta...</p>
            </div>
        `;
        footEl.innerHTML = `<button type="button" class="tm-btn-soft" onclick="closeAttemptDetailModal()">Tutup</button>`;

        const url = (cfg.detailUrlTemplate || '').replace('__ATTEMPT_ID__', encodeURIComponent(attemptId));
        try {
            const resp = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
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

        document.getElementById('tm-md-kicker').textContent = `[${att.tryout_code}] ${att.tryout_title} • ID Sesi #${att.id}`;
        document.getElementById('tm-md-title').textContent = `${att.user_name} (${att.user_email})`;

        const statusBadge = !att.is_finished
            ? `<span class="tm-status-badge st-ongoing">⏳ Sedang Ujian</span>`
            : (att.is_passed
                ? `<span class="tm-status-badge st-pass">✅ Lulus Passing Grade</span>`
                : `<span class="tm-status-badge st-fail">⚠️ Belum Lulus PG</span>`);

        const categoriesHtml = cats.length > 0
            ? `<div class="tm-md-cats">${cats.map(c => `
                <div class="tm-md-cat-card">
                    <div class="tm-cb-head" style="margin-bottom:6px;">
                        <span class="tm-cat-badge cat-${esc(c.category.toLowerCase())}">${esc(c.category)}</span>
                        <span class="tm-mini-cat ${c.is_passed ? 'mc-pass' : 'mc-fail'}">
                            ${c.is_passed ? 'Lulus' : 'Belum'} (PG ${esc(c.passing_grade)})
                        </span>
                    </div>
                    <div style="font-size:20px; font-weight:900; color:#0f172a;">
                        ${esc(c.score)} <small style="font-size:11px; color:#64748b;">/ ${esc(c.max_score)}</small>
                    </div>
                    <div class="tm-cb-bar" style="margin:6px 0;">
                        <div class="tm-cb-fill" style="width:${esc(c.pct)}%; background:${c.is_passed ? '#10b981' : '#f43f5e'};"></div>
                    </div>
                    <small style="font-size:11px; color:#64748b;">Benar penuh: <b>${esc(c.correct_count)}/${esc(c.total_questions)}</b> soal</small>
                </div>
            `).join('')}</div>`
            : `<p style="font-size:12.5px; color:#64748b;">Belum ada jawaban yang terekam pada sesi ini.</p>`;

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
                            <strong style="display:block; font-size:13px;">${esc(t.accuracy)}%</strong>
                            <small style="color:#64748b;">${esc(t.correct)}/${esc(t.total)} • ${esc(t.status)}</small>
                        </div>
                    </div>
                `;
            }).join('')}</div>`
            : `<p style="font-size:12.5px; color:#64748b;">Data pemetaan sub-bab belum tersedia.</p>`;

        const qRowsHtml = questions.length > 0
            ? `
                <div class="tm-md-qtable-wrap">
                    <table class="tm-md-qtable">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Kategori & Sub-Bab</th>
                                <th>Jawab / Kunci</th>
                                <th>Poin</th>
                                <th>Durasi</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${questions.map(q => {
                                const stLabel = q.status === 'correct' ? 'Benar'
                                    : (q.status === 'partial' ? 'Parsial' : (q.status === 'wrong' ? 'Salah' : 'Kosong'));
                                return `
                                    <tr>
                                        <td><strong>#${esc(q.number)}</strong></td>
                                        <td>
                                            <span class="tm-cat-badge cat-${esc(q.category.toLowerCase())}">${esc(q.category)}</span>
                                            <strong>${esc(q.sub_chapter)}</strong>
                                            <div style="font-size:11px; color:#64748b; margin-top:2px;">${esc(q.snippet)}</div>
                                        </td>
                                        <td><strong>${esc(q.selected_label)}</strong> / ${esc(q.correct_label)}</td>
                                        <td><strong>${esc(q.score_earned)}</strong>/${esc(q.max_weight)}</td>
                                        <td style="color:${q.is_overtime ? '#e11d48' : '#334155'}; font-weight:${q.is_overtime ? '800' : '600'};">
                                            ${esc(q.time_spent)}d ${q.is_overtime ? '⚠️' : ''}
                                        </td>
                                        <td><span class="tm-qst ${esc(q.status)}">${stLabel}</span></td>
                                    </tr>
                                `;
                            }).join('')}
                        </tbody>
                    </table>
                </div>
            `
            : '';

        document.getElementById('tm-md-body').innerHTML = `
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:12px;">
                <div>${statusBadge}</div>
                <small style="font-size:12px; color:#64748b;">
                    Mulai: <strong>${esc(att.started_at)}</strong> • Selesai: <strong>${esc(att.finished_at)}</strong>
                </small>
            </div>

            <div class="tm-md-summary-grid">
                <div class="tm-md-stat">
                    <small>Skor Total</small>
                    <strong style="color:#2563eb;">${esc(att.total_score)} Poin</strong>
                </div>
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
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:6px; margin-bottom:10px; font-size:11.6px;">
                <span class="tm-pill pill-emerald-soft">✅ Benar: <b>${esc(cnt.correct || 0)}</b></span>
                <span class="tm-pill pill-amber-soft">🟡 Parsial: <b>${esc(cnt.partial || 0)}</b></span>
                <span class="tm-pill pill-rose-soft">❌ Salah: <b>${esc(cnt.wrong || 0)}</b></span>
                <span class="tm-pill" style="background:#f1f5f9; color:#475569;">⬜ Kosong: <b>${esc(cnt.empty || 0)}</b></span>
                <span class="tm-pill" style="background:#fff7ed; color:#9a3412;">⏱️ Overtime: <b>${esc(cnt.overtime || 0)}</b></span>
            </div>

            <h4 class="tm-md-sec-title">📊 Skor per Kategori vs Passing Grade</h4>
            ${categoriesHtml}

            <h4 class="tm-md-sec-title">🎯 Peta Kompetensi Sub-Bab (Urut dari Terlemah)</h4>
            ${topicsHtml}

            ${qRowsHtml ? `<h4 class="tm-md-sec-title">📝 Rincian Jawaban per Butir Soal (${questions.length} Soal)</h4>${qRowsHtml}` : ''}
        `;

        const footEl = document.getElementById('tm-md-foot');
        let footHtml = `<small style="font-size:11.8px; color:#64748b;">Evaluasi hasil peserta secara real-time</small><div style="display:flex; gap:8px;">`;
        if (att.can_delete && att.delete_url) {
            const payloadStr = JSON.stringify({
                id: att.id,
                user_name: att.user_name,
                attempt_number: '-',
                total_score: att.total_score,
                tryout_code: att.tryout_code,
                url: att.delete_url,
            }).replace(/'/g, '&#39;');
            footHtml += `<button type="button" class="tm-btn-danger-sm" onclick='confirmDeleteSingleAttempt(${payloadStr})'>🗑️ Hapus Percobaan Ini</button>`;
        }
        footHtml += `<button type="button" class="tm-btn-soft" onclick="closeAttemptDetailModal()">Tutup</button></div>`;
        footEl.innerHTML = footHtml;
    }

    function closeAttemptDetailModal() {
        const modal = document.getElementById('tm-detail-modal');
        if (!modal) return;
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    // -------------------------------------------------------------------------
    // 5. EVENT LISTENERS
    // -------------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.tm-tab-btn').forEach(btn => {
            btn.addEventListener('click', () => switchMonitorTab(btn.dataset.tmTab));
        });

        document.getElementById('tm-search-input')?.addEventListener('input', applyLiveFilters);
        document.getElementById('tm-status-filter')?.addEventListener('change', applyLiveFilters);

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
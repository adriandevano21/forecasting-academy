<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>CAT Ujian: {{ $tryout->title }} - Forecasting Academy</title>
    <link rel="icon" href="{{ asset('assets/Logo_FAC.png') }}" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/cat-exam.css') }}">
</head>

<body class="cat-protected-body" oncontextmenu="return false;">

    <!-- Pesan Khusus Anti-Print (Hanya tampil jika user memaksa Print / Save PDF) -->
    <div class="print-blocker-notice">
        <h2>🚫 Akses Cetak Diblokir</h2>
        <p>Dokumen soal ujian CAT Forecasting Academy dilindungi hak cipta dan tidak diperbolehkan untuk dicetak atau
            disimpan sebagai PDF.</p>
    </div>

    <!-- Container Toast Notifikasi Modern -->
    <div id="cat-toast-container" class="cat-toast-container" aria-live="polite"></div>

    <!-- Overlay Loading Global (Saat Memuat Paket Soal Awal & Mengumpulkan Ujian) -->
    <div id="cat-global-loader" class="cat-global-loader" role="status" aria-live="polite" aria-hidden="true">
        <div class="cat-loader-card">
            <div class="cat-spinner lg" aria-hidden="true"></div>
            <h3 id="cat-global-loader-title">Memuat Soal Ujian...</h3>
            <p id="cat-global-loader-desc">Mohon tunggu sebentar, sistem sedang menyiapkan paket soal CAT Anda.</p>
        </div>
    </div>

    <!-- Tirai Privasi Anti-Screenshot / Anti-Inspect / Pindah Tab -->
    <div id="cat-privacy-curtain" class="cat-privacy-curtain">
        <div class="curtain-card">
            <div class="curtain-icon">🛡️</div>
            <h2 id="curtain-title">Layar Ujian Dilindungi</h2>
            <p id="curtain-msg">
                Sistem mendeteksi upaya keluar dari halaman ujian, tangkapan layar, atau pembukaan alat pengembang
                (Inspect Element).
            </p>
            <div class="curtain-violation-badge" id="curtain-violation-badge">
                Peringatan Keamanan: 1x
            </div>
            <button type="button" id="btn-resume-curtain" class="btn-curtain-resume" onclick="dismissPrivacyCurtain()">
                Kembali ke Ruang Ujian
            </button>
        </div>
    </div>

    <!-- =====================================================================
         TAHAP 1: HALAMAN PENJELASAN / BRIEFING TRYOUT SEBELUM MULAI
         ===================================================================== -->
    <div id="screen-briefing" class="briefing-wrapper">
        <div class="briefing-container">
            <div class="briefing-topbar">
                <a href="{{ url('/dashboard') }}" class="btn-back-dash">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 12H5M12 19l-7-7 7-7" />
                    </svg>
                    <span>Kembali ke Dashboard</span>
                </a>
                <div class="brand-pill">
                    <span class="dot-live"></span>
                    <span>CAT SYSTEM • FORECASTING ACADEMY</span>
                </div>
            </div>

            <div class="briefing-card">
                <div class="bc-header">
                    <div class="bc-header-text">
                        <div class="bc-badges-row">
                            <span class="bc-badge">{{ $tryout->program_name ?? 'Program Kedinasan & SKD' }}</span>
                            <span class="bc-code-pill">Kode: {{ $tryout->code ?? 'TO-CAT' }}</span>
                        </div>
                        <h1 class="bc-title">{{ $tryout->title }}</h1>
                        <p class="bc-subtitle">Baca informasi paket dan mekanisme pengerjaan di bawah ini dengan seksama
                            sebelum memulai waktu hitung mundur.</p>
                    </div>
                    <div class="bc-emblem">
                        <img src="{{ asset('assets/Logo_FAC.png') }}" alt="Forecasting Academy" class="bc-logo-img"
                            draggable="false"
                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <div class="cat-badge-logo" style="display: none;">
                            <span>SISTEM</span>
                            <strong>CAT</strong>
                            <small>STANDARD</small>
                        </div>
                    </div>
                </div>

                <!-- Ringkasan Data Peserta & Spesifikasi Ujian -->
                <div class="bc-info-grid">
                    <div class="info-box">
                        <div class="ib-icon ib-slate">🪪</div>
                        <div>
                            <span class="ib-label">Nomor Peserta</span>
                            <strong class="ib-val">{{ 1000 + ($user->id ?? 1) }}</strong>
                        </div>
                    </div>
                    <div class="info-box">
                        <div class="ib-icon ib-indigo">👤</div>
                        <div>
                            <span class="ib-label">Nama Peserta</span>
                            <strong
                                class="ib-val text-truncate">{{ strtoupper($user->name ?? 'PESERTA UJIAN') }}</strong>
                        </div>
                    </div>
                    <div class="info-box highlight-blue">
                        <div class="ib-icon ib-blue">⏱️</div>
                        <div>
                            <span class="ib-label">Batas Waktu</span>
                            <strong class="ib-val">{{ $tryout->duration_minutes ?? 30 }} Menit</strong>
                        </div>
                    </div>
                    <div class="info-box highlight-cyan">
                        <div class="ib-icon ib-cyan">📝</div>
                        <div>
                            <span class="ib-label">Jumlah Soal</span>
                            <strong class="ib-val">{{ $tryout->total_questions ?? 40 }} Butir</strong>
                        </div>
                    </div>
                </div>

                <!-- Tabel Struktur Kategori & Passing Grade (Tanpa Kolom Pengacakan) -->
                @if ($rules->count() > 0)
                    <div class="bc-section">
                        <h3 class="sec-heading">📊 Komposisi Materi &amp; Ambang Batas (Passing Grade)</h3>
                        <div class="table-wrap">
                            <table class="briefing-table">
                                <thead>
                                    <tr>
                                        <th>Urutan</th>
                                        <th>Kategori</th>
                                        <th>Jumlah Soal</th>
                                        <th>Passing Grade</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($rules as $idx => $rule)
                                        <tr>
                                            <td><span class="order-pill">Bagian {{ $idx + 1 }}</span></td>
                                            <td><strong>{{ $rule->category }}</strong></td>
                                            <td><strong>{{ $rule->display_quota }} Soal</strong></td>
                                            <td><span class="pg-badge">{{ $rule->passing_grade }} Poin</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <!-- Petunjuk & Tata Tertib -->
                <div class="bc-section">
                    <h3 class="sec-heading">📌 Panduan &amp; Tata Tertib CAT</h3>
                    <div class="rules-grid">
                        <div class="rule-item">
                            <div class="ri-icon bg-emerald">1</div>
                            <div>
                                <h4>Pilih &amp; Hapus Jawaban</h4>
                                <p>Klik opsi <strong>A–E</strong> untuk menyimpan jawaban secara otomatis (<strong
                                        class="txt-green">Hijau</strong>). Klik ulang opsi yang sedang dipilih jika
                                    ingin <strong>menghapus jawaban</strong>.</p>
                            </div>
                        </div>
                        <div class="rule-item">
                            <div class="ri-icon bg-rose">2</div>
                            <div>
                                <h4>Navigasi Soal Lengkap</h4>
                                <p>Gunakan tombol <strong>Sebelumnya</strong>, <strong>Ragu-ragu</strong> (<strong
                                        class="txt-amber">Kuning</strong>), <strong>Lewatkan</strong>, dan
                                    <strong>Selanjutnya</strong> untuk berpindah antar soal dengan cepat.
                                </p>
                            </div>
                        </div>
                        <div class="rule-item">
                            <div class="ri-icon bg-blue">3</div>
                            <div>
                                <h4>Selesaikan Ujian &amp; Diagnostic</h4>
                                <p>Saat seluruh soal sudah terjawab, tombol <strong>Selanjutnya</strong> otomatis
                                    berubah menjadi <strong>Selesaikan Ujian</strong>. Kecepatan per soal direkam
                                    otomatis untuk pemetaan kompetensi.</p>
                            </div>
                        </div>
                        <div class="rule-item">
                            <div class="ri-icon bg-amber">4</div>
                            <div>
                                <h4>Mode Proteksi Ujian Aktif</h4>
                                <p>Halaman ini dilindungi fitur anti-salin, anti-inspect, dan deteksi pindah tab. Tetap
                                    fokus di layar ujian hingga waktu berakhir.</p>
                            </div>
                        </div>
                    </div>

                    @if (!empty($tryout->instruction))
                        <div class="custom-instruction-box">
                            <strong>💡 Catatan Khusus Paket Tryout:</strong>
                            <p>{{ $tryout->instruction }}</p>
                        </div>
                    @endif
                </div>

                <!-- Footer Action Briefing -->
                <div class="bc-footer">
                    <div class="status-ready-note">
                        @if ($activeAttempt)
                            <span class="status-dot warn"></span>
                            <span>Anda memiliki sesi ujian yang sedang berjalan. Klik tombol untuk melanjutkan sisa
                                waktu.</span>
                        @else
                            <span class="status-dot ok"></span>
                            <span>Pastikan koneksi internet stabil dan notifikasi perangkat tidak mengganggu.</span>
                        @endif
                    </div>
                    <button type="button" class="btn-start-tryout" onclick="openConfirmStartModal()">
                        <span>{{ $activeAttempt ? '▶️ Lanjutkan Ujian Sekarang' : '🚀 Mulai Kerjakan Tryout' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- =====================================================================
         TAHAP 2: POP-UP MODAL KONFIRMASI MULAI UJIAN
         ===================================================================== -->
    <div id="modal-confirm-start" class="cat-modal-overlay">
        <div class="cat-modal-box">
            <div class="cm-badge-icon blue">⏱️</div>
            <h2 class="cm-title">Siap Memulai Ujian CAT?</h2>
            <p class="cm-desc">
                Setelah Anda menekan konfirmasi, waktu hitung mundur selama
                <strong>{{ $tryout->duration_minutes ?? 30 }} menit</strong> untuk paket
                <strong>{{ $tryout->title }}</strong> akan langsung berjalan.
            </p>
            <div class="cm-summary">
                <div><span>Peserta</span> <strong>{{ strtoupper($user->name ?? 'PESERTA') }}
                        ({{ 1000 + ($user->id ?? 1) }})</strong></div>
                <div><span>Target Soal</span> <strong>{{ $tryout->total_questions ?? 40 }} Butir Soal</strong></div>
                <div><span>Durasi Ujian</span> <strong>{{ $tryout->duration_minutes ?? 30 }} Menit</strong></div>
            </div>
            <label class="cm-checkbox">
                <input type="checkbox" id="chk-ready" onchange="toggleStartButton()">
                <span>Saya telah membaca petunjuk, memahami aturan proteksi layar, dan siap mengerjakan dengan
                    jujur.</span>
            </label>
            <div class="cm-actions">
                <button type="button" class="btn-modal-cancel" onclick="closeConfirmStartModal()">Batal</button>
                <button type="button" id="btn-confirm-go" class="btn-modal-confirm" disabled
                    onclick="launchCatEngine()">
                    🚀 Ya, Mulai Sekarang
                </button>
            </div>
        </div>
    </div>

    <!-- =====================================================================
         TAHAP 3: HALAMAN UTAMA MESIN UJIAN CAT (MODERN & RESPONSIVE HP)
         ===================================================================== -->
    <div id="screen-cat-exam" class="cat-exam-wrapper" style="display: none;">

        <!-- Dynamic Watermark Anti-Screenshot -->
        <div id="cat-watermark-layer" class="cat-watermark-layer" aria-hidden="true"></div>

        <!-- BAGIAN A: HEADER BAR MODERN (GLASSMORPHIC STICKY) -->
        <header class="cat-header-bar">
            <div class="cat-header-inner">
                <!-- Kiri: Identitas & Judul Tryout -->
                <div class="cat-brand-left">
                    <div class="cat-brand-icon">
                        <img src="{{ asset('assets/Logo_FAC.png') }}" alt="FAC" draggable="false"
                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <span class="cat-brand-fallback" style="display: none;">CAT</span>
                    </div>
                    <div class="cat-system-title">
                        <span class="cst-main">{{ $tryout->title }}</span>
                        <div class="cst-meta">
                            <span id="hdr-participant-name">{{ strtoupper($user->name ?? 'PESERTA') }}</span>
                            <span class="meta-sep">•</span>
                            <span>No. <strong id="hdr-participant-no">{{ 1000 + ($user->id ?? 1) }}</strong></span>
                            <span class="meta-sep hide-sm">•</span>
                            <span class="hide-sm"><strong
                                    id="hdr-duration">{{ $tryout->duration_minutes ?? 30 }}</strong> Menit</span>
                        </div>
                    </div>
                </div>

                <!-- Tengah: Statistik Ringkas (Desktop & Tablet) -->
                <div class="cat-stat-pills">
                    <div class="stat-pill neutral">
                        <span class="sp-label">Total</span>
                        <strong class="sp-val" id="hdr-total-q">0</strong>
                    </div>
                    <div class="stat-pill green">
                        <span class="sp-label">Dijawab</span>
                        <strong class="sp-val" id="hdr-answered-q">0</strong>
                    </div>
                    <div class="stat-pill red">
                        <span class="sp-label">Belum</span>
                        <strong class="sp-val" id="hdr-unanswered-q">0</strong>
                    </div>
                </div>

                <!-- Kanan: Timer Digital & Tombol Selesai (Selalu Teks "Selesai", Tanpa Bendera di HP) -->
                <div class="cat-header-actions">
                    <div class="cat-digital-timer" id="cat-countdown-box" title="Sisa Waktu Ujian">
                        00:00:00
                    </div>
                    <button type="button" class="btn-finish-top" onclick="openFinishModal()">
                        <span class="btn-fin-text">Selesai</span>
                    </button>
                </div>
            </div>

            <!-- Baris Navigasi Cepat Khusus HP (Tampil di layar <= 960px) -->
            <div class="cat-mobile-subbar">
                <div class="cms-progress">
                    <span class="cms-pill green"><strong id="mob-answered-q">0</strong> Dijawab</span>
                    <span class="cms-pill red"><strong id="mob-unanswered-q">0</strong> Belum</span>
                </div>
                <button type="button" id="btn-open-mobile-nav" class="btn-mobile-grid-trigger"
                    onclick="toggleMobileNav(true)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.4">
                        <rect x="3" y="3" width="7" height="7" rx="1.5" />
                        <rect x="14" y="3" width="7" height="7" rx="1.5" />
                        <rect x="3" y="14" width="7" height="7" rx="1.5" />
                        <rect x="14" y="14" width="7" height="7" rx="1.5" />
                    </svg>
                    <span>Daftar Soal</span>
                    <strong id="mob-answered-badge">0/0</strong>
                </button>
            </div>

            <!-- Linear Progress Bar Pengerjaan -->
            <div class="cat-top-progress-track">
                <div id="cat-progress-fill" class="cat-top-progress-fill" style="width: 0%;"></div>
            </div>
        </header>

        <!-- AREA UTAMA: BAGIAN C (SOAL DI KIRI) & BAGIAN B (NAVIGASI DI KANAN / DRAWER HP) -->
        <main class="cat-main-layout">

            <!-- BAGIAN C: KARTU SOAL MODERN -->
            <section class="cat-question-area">
                <!-- Header Kartu Soal: Kategori, Topik, Nomor, Status Load & Stopwatch -->
                <div class="cat-q-card-header">
                    <div class="cqh-left">
                        <span class="q-num-pill">Soal <strong id="q-number-badge">1</strong> <small>/ <span
                                    id="q-total-badge">0</span></small></span>
                        <span class="ctb-category-badge" id="q-category-badge">TWK</span>
                        <span class="ctb-topic-title" id="q-topic-title">Memuat topik...</span>
                    </div>
                    <div class="cqh-right">
                        <span class="q-load-status" id="q-load-status" style="display: none;" aria-live="polite">
                            <span class="cat-spinner xs" aria-hidden="true"></span>
                            <span id="q-load-status-text">Memuat soal...</span>
                        </span>
                        <div class="question-stopwatch" id="q-stopwatch-pill" title="Durasi Anda pada soal ini">
                            <span>⏱️</span>
                            <strong id="q-current-spent">0d</strong>
                            <span class="sw-ideal">/ ideal <span id="q-ideal-time">54</span>d</span>
                        </div>
                    </div>
                </div>

                <!-- Wrapper Body Soal + Overlay Loading Per Soal -->
                <div class="cat-question-body-wrap">
                    <div id="cat-q-loading-overlay" class="cat-q-loading-overlay" role="status" aria-live="polite"
                        aria-hidden="true">
                        <div class="cat-q-loading-box">
                            <span class="cat-spinner md" aria-hidden="true"></span>
                            <div class="cat-q-loading-texts">
                                <strong id="cat-q-loading-title">Memuat Soal...</strong>
                                <small id="cat-q-loading-sub">Menyinkronkan progres &amp; menyiapkan butir soal</small>
                            </div>
                        </div>
                    </div>

                    <!-- Isi Butir Soal & Pilihan Jawaban A-E -->
                    <div class="cat-question-body" id="cat-question-body">
                        <div class="cat-question-text" id="q-text-content">
                            Memuat butir soal...
                        </div>

                        <div id="q-image-wrap" class="cat-question-image" style="display: none;">
                            <div id="q-image-loading" class="cat-image-loading" style="display: none;">
                                <span class="cat-spinner sm" aria-hidden="true"></span>
                                <span id="q-image-loading-text">Memuat gambar soal...</span>
                            </div>
                            <img id="q-image-el" src="" alt="Ilustrasi Soal" draggable="false"
                                referrerpolicy="no-referrer" loading="eager">
                            <div id="q-image-error" class="cat-image-error" style="display: none;">
                                ⚠️ Gambar tidak dapat dimuat. Pastikan koneksi internet stabil dan izin file Google
                                Drive
                                sudah diatur ke <strong>"Siapa saja yang memiliki link"</strong>.
                            </div>
                        </div>

                        <div class="cat-options-list" id="q-options-container" role="radiogroup"
                            aria-label="Pilihan Jawaban">
                            <!-- Di-render dinamis oleh JavaScript -->
                        </div>
                    </div>
                </div>

                <!-- Footer Navigasi 4 Tombol: SEBELUMNYA | RAGU-RAGU | LEWATKAN | SELANJUTNYA (→ SELESAIKAN UJIAN) -->
                <div class="cat-bottom-actions">
                    <button type="button" class="btn-cat-prev" id="btn-prev-q" onclick="navigateRelative(-1)">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M19 12H5M12 19l-7-7 7-7" />
                        </svg>
                        <span>Sebelumnya</span>
                    </button>

                    <label class="cat-doubt-toggle" id="lbl-doubtful">
                        <input type="checkbox" id="chk-doubtful">
                        <span class="doubt-check-box" aria-hidden="true"></span>
                        <span>Ragu-ragu</span>
                    </label>

                    <button type="button" class="btn-cat-skip" id="btn-skip-next" onclick="handleSkipQuestion()">
                        <span>Lewatkan</span>
                    </button>

                    <button type="button" class="btn-cat-save" id="btn-save-next" onclick="handleNextOrFinish()">
                        <span id="btn-next-label">Selanjutnya</span>
                        <svg id="btn-next-icon" width="15" height="15" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14M12 5l7 7-7 7" />
                        </svg>
                    </button>
                </div>
            </section>

            <!-- Backdrop Drawer Mobile -->
            <div id="cat-sidebar-backdrop" class="cat-sidebar-backdrop" onclick="toggleMobileNav(false)"></div>

            <!-- BAGIAN B: PANEL NAVIGASI GRID NOMOR SOAL -->
            <aside id="cat-sidebar-nav" class="cat-sidebar-nav">
                <div class="csn-card">
                    <div class="csn-mobile-handle"></div>
                    <div class="csn-head">
                        <div>
                            <span class="csn-title">Navigasi Nomor Soal</span>
                            <small id="csn-progress-text" class="csn-sub">0/0 Terjawab</small>
                        </div>
                        <button type="button" id="btn-close-mobile-nav" class="btn-close-drawer"
                            onclick="toggleMobileNav(false)" aria-label="Tutup Daftar Soal">
                            ✕
                        </button>
                    </div>

                    <!-- Grid 5 Kolom Kotak Nomor Soal -->
                    <div class="cat-number-grid" id="cat-number-grid">
                        <!-- Di-render dinamis oleh JavaScript -->
                    </div>

                    <!-- Tombol Panah Navigasi Kiri & Kanan -->
                    <div class="cat-arrow-controls">
                        <button type="button" class="btn-nav-pill" id="btn-side-prev"
                            onclick="navigateRelative(-1)">
                            ← Sebelumnya
                        </button>
                        <button type="button" class="btn-nav-pill" id="btn-side-next"
                            onclick="navigateRelative(1)">
                            Selanjutnya →
                        </button>
                    </div>

                    <!-- Keterangan Warna Legend -->
                    <div class="csn-legend">
                        <div class="leg-item"><span class="leg-box leg-green">1 A</span> Dijawab</div>
                        <div class="leg-item"><span class="leg-box leg-red">2</span> Belum</div>
                        <div class="leg-item"><span class="leg-box leg-amber">3 ?</span> Ragu</div>
                    </div>
                </div>
            </aside>

        </main>
    </div>

    <!-- =====================================================================
         POP-UP MODAL KONFIRMASI SELESAI UJIAN
         ===================================================================== -->
    <div id="modal-finish-exam" class="cat-modal-overlay">
        <div class="cat-modal-box">
            <div class="cm-badge-icon green">✓</div>
            <h2 class="cm-title">Akhiri &amp; Kumpulkan Ujian?</h2>
            <p class="cm-desc">
                Periksa kembali ringkasan jawaban Anda sebelum mengakhiri sesi CAT ini. Jawaban tidak dapat diubah
                setelah dikumpulkan.
            </p>
            <div class="cm-summary">
                <div><span>Total Butir Soal</span> <strong id="fin-total">0</strong></div>
                <div><span>Sudah Dijawab</span> <strong class="txt-green" id="fin-answered">0</strong></div>
                <div><span>Belum Dijawab</span> <strong class="txt-red" id="fin-unanswered">0</strong></div>
                <div><span>Ditandai Ragu-ragu</span> <strong class="txt-amber" id="fin-doubtful">0</strong></div>
            </div>
            <div class="cm-actions">
                <button type="button" class="btn-modal-cancel" onclick="closeFinishModal()">Kembali ke Soal</button>
                <button type="button" id="btn-confirm-finish" class="btn-modal-confirm"
                    onclick="submitFinishExam()">
                    ✅ Ya, Kumpulkan Sekarang
                </button>
            </div>
        </div>
    </div>

    <!-- Konfigurasi Endpoint & Identitas Watermark untuk JS -->
    <script>
        window.CAT_CONFIG = {
            tryoutId: {{ $tryout->id }},
            participantNo: "{{ 1000 + ($user->id ?? 1) }}",
            participantName: @json(strtoupper($user->name ?? 'PESERTA UJIAN')),
            startUrl: "{{ route('cat.start', $tryout->id) }}",
            answerUrlTemplate: "{{ url('/dashboard/tryout/attempt') }}/:attemptId/answer",
            finishUrlTemplate: "{{ url('/dashboard/tryout/attempt') }}/:attemptId/finish",
            csrfToken: "{{ csrf_token() }}"
        };
    </script>
    <script src="{{ asset('assets-dashboard/js/cat-exam.js') }}"></script>
</body>

</html>

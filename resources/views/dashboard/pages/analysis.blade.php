@extends('dashboard.layouts.frame-peserta')

@section('title', 'Analisis Tryout: ' . $attempt->tryout_title)
@section('breadcrumb', 'Analisis & Pembahasan')
@section('page_title', 'Analisis Hasil Tryout')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.min.css">
    @php
        $analysisCssRel = 'assets-dashboard/css/pages/analysis.css';
        $analysisCssPath = public_path($analysisCssRel);
        if (is_file($analysisCssPath)) {
            clearstatcache(true, $analysisCssPath);
            $analysisCssVer = '20261228-' . filemtime($analysisCssPath) . '-' . filesize($analysisCssPath);
        } else {
            $analysisCssVer = '20261228-' . time();
        }
    @endphp
    <link rel="stylesheet" href="{{ asset($analysisCssRel) }}?v={{ $analysisCssVer }}">
@endpush

@section('content')
    @php
        $isPassed = (bool) $attempt->is_passed;

        $totalTopicsCount = max(1, (int) $attemptTopics->count());
        $unggulPct = round(($attemptMetrics['unggul_count'] / $totalTopicsCount) * 100);
        $cukupPct = round(($attemptMetrics['cukup_count'] / $totalTopicsCount) * 100);
        $lemahPct = max(0, 100 - $unggulPct - $cukupPct);

        $finishedLabel = $attempt->finished_at
            ? \Carbon\Carbon::parse($attempt->finished_at)->format('d M Y, H:i')
            : 'Selesai';

        $backUrl = \Illuminate\Support\Facades\Route::has('dashboard.paketku')
            ? route('dashboard.paketku')
            : route('dashboard.diagnostic');

        $isPaceGood = ($attemptMetrics['avg_speed'] ?? 0) <= ($attemptMetrics['avg_ideal'] ?? 54);
        $priorityTopics = $attemptTopics->whereIn('status_label', ['Lemah', 'Cukup'])->take(3);
        $weakestSubtest = $categoryBreakdown->where('is_passed', false)->sortBy('pg_diff')->first();
        $weakestTopic = $attemptTopics->first(fn($t) => $t->status_label === 'Lemah');

        $statusVerdictText = $isPassed ? 'Lulus Passing Grade' : 'Belum Lulus Passing Grade';
        $greetingHeadline = $isPassed ? 'Selamat! Kamu Berhasil Lulus 🎉' : 'Tetap Semangat, Terus Berjuang! 💪';
        $greetingSubtext = $isPassed
            ? 'Hasil luar biasa! Semua ambang batas berhasil kamu lampaui. Pertahankan konsistensi belajarmu.'
            : 'Belum lulus bukan berarti gagal—evaluasi sub-tes yang kurang, bedah pembahasannya, dan raih skor lebih tinggi di sesi berikutnya!';

        $recVideoCount =
            (int) ($recommendedSummary['video_count'] ?? $recommendedMaterials->where('type', 'video')->count());
        $recModulCount =
            (int) ($recommendedSummary['modul_count'] ??
                $recommendedMaterials->whereIn('type', ['pdf', 'text'])->count());

        $wmUser = \Illuminate\Support\Facades\Auth::user();
        $viewerConfig = [
            'csrf' => csrf_token(),
            'watermark' => $viewerWatermark ?? [
                'name' => $wmUser->name ?? 'Peserta',
                'email' => $wmUser->email ?? '',
                'uid' => 'ID-' . str_pad((string) ($wmUser->id ?? 0), 5, '0', STR_PAD_LEFT),
            ],
            'brand' => strtoupper(
                trim(($settings['brand_name'] ?? 'FORECASTING') . ' ' . ($settings['brand_subname'] ?? 'ACADEMY')),
            ),
        ];

        $totalQCount = $questionLogs->count();
        $initialProgressPct = $totalQCount > 0 ? round((1 / $totalQCount) * 100, 2) : 0;
    @endphp

    <div class="an-workspace" id="an-workspace">

        {{-- ===================================================================
             TOP BAR: AKSI CEPAT + TOGGLE SWITCHER (DEFAULT HIDE) + 4 TAB UTAMA
             =================================================================== --}}
        <header class="an-control-shell">
            <div class="an-toolbar-top">
                <a href="{{ $backUrl }}" class="an-btn an-btn-secondary an-btn-back-main">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M19 12H5M12 19l-7-7 7-7" />
                    </svg>
                    <span>Kembali ke Paketku</span>
                </a>

                <div class="an-toolbar-actions">
                    {{-- Tombol Show/Hide Pilih Tryout & Pilih Percobaan (Default: Hide) --}}
                    <button type="button" class="an-btn an-btn-secondary an-switcher-toggle" id="btn-toggle-switcher"
                        aria-expanded="false" aria-controls="an-switcher-collapse">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 6h18M7 12h10M10 18h4" />
                        </svg>
                        <span class="js-switcher-toggle-label">Pilih Tryout &amp; Sesi</span>
                        <svg class="an-toggle-caret" width="14" height="14" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <path d="M6 9l6 6 6-6" />
                        </svg>
                    </button>

                    @if (
                        !$attemptHistorySummary['is_best'] &&
                            $attemptHistorySummary['best_attempt_id'] &&
                            $attemptHistorySummary['best_attempt_id'] != $attempt->id)
                        <a href="{{ route('dashboard.analysis', $attemptHistorySummary['best_attempt_id']) }}"
                            class="an-btn an-btn-amber js-confirm-attempt"
                            data-attempt-num="{{ $attemptHistorySummary['best_attempt_number'] }}"
                            data-attempt-score="{{ $attemptHistorySummary['best_score'] }}"
                            data-attempt-passed="{{ $attemptHistorySummary['best_attempt_passed'] ? '1' : '0' }}"
                            data-attempt-date="{{ $attemptHistorySummary['best_attempt_date'] }}" data-attempt-best="1">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path
                                    d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
                            </svg>
                            <span>Terbaik ({{ $attemptHistorySummary['best_score'] }})</span>
                        </a>
                    @endif

                    <a href="{{ route('cat.show', $attempt->tryout_id) }}"
                        class="an-btn an-btn-primary-soft js-confirm-retake"
                        data-tryout-title="{{ $attempt->tryout_title }}" data-duration="{{ $attempt->duration_minutes }}"
                        data-total-q="{{ $attempt->total_questions ?: $attemptMetrics['total_questions'] }}"
                        data-attempts-count="{{ $attemptHistorySummary['total_attempts'] }}">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 12a9 9 0 1 0 3-6.7L3 8" />
                            <path d="M3 3v5h5" />
                        </svg>
                        <span>Kerjakan Ulang</span>
                    </a>
                </div>
            </div>

            {{-- Switcher 2 Tingkat (Default TERSEMBUNYI / Collapsed) --}}
            <div class="an-switcher-collapse" id="an-switcher-collapse" aria-hidden="true">
                <div class="an-switcher-grid">
                    <div class="an-sw-field">
                        <label for="tryout-select" class="an-sw-label">
                            <span>Pilih Tryout</span>
                            <small>{{ $ownedTryoutsCount }} tersedia</small>
                        </label>
                        <select id="tryout-select" class="an-sw-select" data-current-tryout="{{ $attempt->tryout_id }}"
                            placeholder="Pilih tryout..." aria-label="Pilih Tryout yang Dimiliki">
                            @foreach ($ownedTryoutGroups as $group)
                                <optgroup label="{{ $group->group_name }}">
                                    @foreach ($group->tryouts as $to)
                                        @php
                                            $hasAttempts =
                                                (int) $to->attempts_count > 0 && !empty($to->latest_attempt_id);
                                            $targetUrl = $hasAttempts
                                                ? route('dashboard.analysis', $to->latest_attempt_id)
                                                : route('cat.show', $to->id);
                                        @endphp
                                        <option value="{{ $targetUrl }}" {{ $to->is_current ? 'selected' : '' }}>
                                            {{ $to->title }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>

                    <div class="an-sw-field">
                        <label for="attempt-select" class="an-sw-label">
                            <span>Pilih Percobaan</span>
                            <small>{{ $currentTryoutAttempts->count() }} sesi</small>
                        </label>
                        <select id="attempt-select" class="an-sw-select" placeholder="Pilih percobaan..."
                            aria-label="Pilih Percobaan Tryout">
                            @foreach ($currentTryoutAttempts as $attItem)
                                @php
                                    $formattedDate = $attItem->finished_at
                                        ? \Carbon\Carbon::parse($attItem->finished_at)->format('d M Y, H:i')
                                        : ($attItem->started_at
                                            ? \Carbon\Carbon::parse($attItem->started_at)->format('d M Y, H:i')
                                            : 'Selesai');
                                @endphp
                                <option value="{{ route('dashboard.analysis', $attItem->id) }}"
                                    {{ $attItem->id == $attempt->id ? 'selected' : '' }}>
                                    Percobaan #{{ $attItem->attempt_number }} — {{ $attItem->total_score }} Poin
                                    ({{ $formattedDate }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            {{-- Navigasi 4 Tab --}}
            <nav class="an-tabs-bar" id="analysis-top-navbar" role="tablist">
                <button type="button" class="an-tab-btn active" data-an-tab="panel-overview" role="tab"
                    aria-selected="true">
                    <span>Ringkasan</span>
                </button>
                <button type="button" class="an-tab-btn" data-an-tab="panel-questions" role="tab"
                    aria-selected="false">
                    <span>Pembahasan</span>
                    <span class="an-tab-count">{{ $totalQCount }}</span>
                </button>
                <button type="button" class="an-tab-btn" data-an-tab="panel-competency" role="tab"
                    aria-selected="false">
                    <span>Penguasaan Bab</span>
                    <span class="an-tab-count">{{ $attemptTopics->count() }}</span>
                </button>
                <button type="button" class="an-tab-btn" data-an-tab="panel-timelog" role="tab"
                    aria-selected="false">
                    <span>Audit Waktu</span>
                    @if ($attemptMetrics['overtime_count'] > 0)
                        <span class="an-tab-count is-warn">{{ $attemptMetrics['overtime_count'] }} OT</span>
                    @endif
                </button>
            </nav>
        </header>

        {{-- ===================================================================
             TAB 1: RINGKASAN HASIL
             =================================================================== --}}
        <section class="an-tab-panel active" id="panel-overview">

            {{-- 1. CARD UTAMA: SCORE TENGAH + UCAPAN + ANIMASI MERIAH (JIKA LULUS) + NILAI PER SUB-TES --}}
            <div class="an-hero-spotlight {{ $isPassed ? 'is-pass' : 'is-fail' }}" id="an-hero-spotlight"
                data-passed="{{ $isPassed ? '1' : '0' }}">

                @if ($isPassed)
                    <canvas class="an-hero-confetti-canvas" id="an-hero-confetti" aria-hidden="true"></canvas>
                    <div class="an-celebration-sparkles" aria-hidden="true">
                        <span class="an-spark sp-1">✦</span>
                        <span class="an-spark sp-2">★</span>
                        <span class="an-spark sp-3">✦</span>
                        <span class="an-spark sp-4">★</span>
                        <span class="an-spark sp-5">✦</span>
                        <span class="an-spark sp-6">★</span>
                    </div>
                @endif

                <div class="an-hero-center">
                    <div class="an-hero-status-row">
                        <span class="an-verdict-pill {{ $isPassed ? 'pass' : 'fail' }}">
                            {{ $isPassed ? '✓ ' : '✕ ' }}{{ $statusVerdictText }}
                        </span>
                    </div>

                    <h2 class="an-hero-greeting">{{ $greetingHeadline }}</h2>
                    <p class="an-hero-subgreeting">{{ $greetingSubtext }}</p>

                    <div class="an-hero-tryout-info">
                        <strong>{{ $attempt->tryout_title }}</strong>
                        <span class="an-hero-meta-sep">•</span>
                        <span>Sesi #{{ $attemptHistorySummary['current_number'] }}</span>
                        @if ($attemptHistorySummary['is_best'])
                            <span class="an-hero-meta-sep">•</span>
                            <span class="an-hero-best-tag">★ Skor Tertinggi</span>
                        @endif
                        <span class="an-hero-meta-sep">•</span>
                        <span>{{ $finishedLabel }}</span>
                    </div>

                    <div class="an-hero-score-stage">
                        <span class="an-hero-score-eyebrow">Skor Total</span>
                        <div class="an-score-figure">
                            <span class="an-score-number" data-target-score="{{ (int) $attempt->total_score }}">
                                {{ $attempt->total_score }}
                            </span>
                            <span class="an-score-unit">Poin</span>
                        </div>

                        @if (!is_null($attemptHistorySummary['score_diff']))
                            <span class="an-score-delta {{ $attemptHistorySummary['score_diff'] >= 0 ? 'up' : 'down' }}">
                                {{ $attemptHistorySummary['score_diff'] >= 0 ? '▲ +' : '▼ ' }}{{ $attemptHistorySummary['score_diff'] }}
                                poin dari sesi sebelumnya
                            </span>
                        @endif
                    </div>

                    <div class="an-hero-cta-row">
                        <button type="button" class="an-btn an-btn-hero-primary an-btn-lg js-switch-tab"
                            data-target-tab="panel-questions">
                            <span>Lihat Pembahasan</span>
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 12h14M12 5l7 7-7 7" />
                            </svg>
                        </button>

                        @if ($attemptMetrics['total_wrong'] > 0)
                            <button type="button" class="an-btn an-btn-hero-outline an-btn-lg js-open-filtered-questions"
                                data-filter="wrong">
                                <span>Bedah {{ $attemptMetrics['total_wrong'] }} Soal Salah</span>
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Nilai per Sub-Tes di Bagian Bawah Card Utama --}}
                <div class="an-hero-subtests">
                    <div class="an-hero-subtests-head">
                        <h3>Nilai per Sub-Tes</h3>
                        <p>Garis vertikal pada bar menunjukkan batas ambang kelulusan (Passing Grade)</p>
                    </div>

                    @if ($categoryBreakdown->count() > 0)
                        <div class="an-subtest-grid">
                            @foreach ($categoryBreakdown as $catItem)
                                @php
                                    $pgMarkerPct =
                                        $catItem->max_score > 0
                                            ? min(100, round(($catItem->passing_grade / $catItem->max_score) * 100))
                                            : 0;
                                @endphp
                                <article class="an-subtest-card {{ $catItem->is_passed ? 'is-pass' : 'is-fail' }}">
                                    <div class="an-st-top">
                                        <span class="an-cat-pill cat-{{ strtolower($catItem->category) }}">
                                            {{ $catItem->category }}
                                        </span>
                                        <span class="an-st-badge {{ $catItem->is_passed ? 'pass' : 'fail' }}">
                                            {{ $catItem->is_passed ? '✓ +' . $catItem->pg_diff : 'Kurang ' . abs($catItem->pg_diff) }}
                                        </span>
                                    </div>

                                    <div class="an-st-score-row">
                                        <strong>{{ $catItem->score_earned }}</strong>
                                        <span>/ PG {{ $catItem->passing_grade }}</span>
                                        <small>(Maks {{ $catItem->max_score }})</small>
                                    </div>

                                    <div class="an-thin-bar has-marker">
                                        <div class="an-thin-fill {{ $catItem->is_passed ? 'fill-pass' : 'fill-fail' }}"
                                            style="width: {{ $catItem->percentage }}%"></div>
                                        @if ($pgMarkerPct > 0 && $pgMarkerPct < 100)
                                            <span class="an-pg-marker" style="left: {{ $pgMarkerPct }}%"
                                                title="Batas PG: {{ $catItem->passing_grade }}"></span>
                                        @endif
                                    </div>

                                    <div class="an-st-meta">
                                        <span>Benar
                                            <strong>{{ $catItem->correct_count }}/{{ $catItem->total_questions }}</strong></span>
                                        <span>Tempo <strong>{{ $catItem->avg_time }}d</strong></span>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @else
                        <div class="an-subtest-empty">
                            <p class="an-muted-note">Belum ada rincian kategori untuk sesi ini.</p>
                        </div>
                    @endif
                </div>
            </div>

            {{-- 2. FOKUS PERBAIKAN --}}
            @if ($weakestSubtest || $weakestTopic)
                <div class="an-insight-strip">
                    <div class="an-is-left">
                        <span class="an-is-badge">Fokus Perbaikan</span>
                        <p>
                            @if ($weakestSubtest)
                                Sub-tes <strong>{{ $weakestSubtest->category }}</strong> masih kurang
                                <strong>{{ abs($weakestSubtest->pg_diff) }} poin</strong> dari Passing Grade.
                            @endif
                            @if ($weakestTopic)
                                Prioritaskan latihan pada bab <strong>{{ $weakestTopic->topic_name }}</strong>
                                (akurasi {{ number_format($weakestTopic->accuracy_percentage, 0) }}%).
                            @endif
                        </p>
                    </div>
                    <button type="button" class="an-btn an-btn-secondary an-btn-sm an-is-cta js-switch-tab"
                        data-target-tab="panel-competency">
                        <span>Lihat Peta Bab &rarr;</span>
                    </button>
                </div>
            @endif

            {{-- 3. BAGIAN PALING BAWAH: PENGUASAAN SUB-BAB & ANALISIS PERFORMA --}}
            <div class="an-bottom-grid">
                <div class="an-card">
                    <div class="an-card-top">
                        <div>
                            <h3 class="an-card-title">Penguasaan Sub-Bab</h3>
                            <p class="an-card-sub">{{ $attemptTopics->count() }} sub-bab terukur</p>
                        </div>
                        <button type="button" class="an-btn an-btn-secondary an-btn-sm js-switch-tab"
                            data-target-tab="panel-competency">
                            <span>Detail &rarr;</span>
                        </button>
                    </div>

                    @if ($attemptTopics->count() > 0)
                        <div class="an-stacked-bar" aria-label="Sebaran penguasaan bab">
                            @if ($attemptMetrics['unggul_count'] > 0)
                                <div class="sb-seg sb-emerald" style="width: {{ $unggulPct }}%"></div>
                            @endif
                            @if ($attemptMetrics['cukup_count'] > 0)
                                <div class="sb-seg sb-amber" style="width: {{ $cukupPct }}%"></div>
                            @endif
                            @if ($attemptMetrics['lemah_count'] > 0)
                                <div class="sb-seg sb-rose" style="width: {{ $lemahPct }}%"></div>
                            @endif
                        </div>

                        <div class="an-diag-legend-row">
                            <div class="an-dl-item">
                                <span class="dl-dot bg-emerald"></span>
                                <div>
                                    <strong>{{ $attemptMetrics['unggul_count'] }} Bab</strong>
                                    <small>Unggul (≥75%)</small>
                                </div>
                            </div>
                            <div class="an-dl-item">
                                <span class="dl-dot bg-amber"></span>
                                <div>
                                    <strong>{{ $attemptMetrics['cukup_count'] }} Bab</strong>
                                    <small>Cukup (50–74%)</small>
                                </div>
                            </div>
                            <div class="an-dl-item">
                                <span class="dl-dot bg-rose"></span>
                                <div>
                                    <strong>{{ $attemptMetrics['lemah_count'] }} Bab</strong>
                                    <small>Perlu Latihan</small>
                                </div>
                            </div>
                        </div>

                        @if ($priorityTopics->isNotEmpty())
                            <div class="an-priority-list">
                                <span class="an-pl-label">Prioritas Latihan</span>
                                @foreach ($priorityTopics as $pt)
                                    @php $ptCls = strtolower($pt->status_label); @endphp
                                    <div class="an-pl-item">
                                        <div class="an-pl-info">
                                            <span
                                                class="an-cat-pill cat-{{ strtolower($pt->category) }}">{{ $pt->category }}</span>
                                            <span class="an-pl-name">{{ $pt->topic_name }}</span>
                                        </div>
                                        <span
                                            class="an-st-pill pill-{{ $ptCls }}">{{ number_format($pt->accuracy_percentage, 0) }}%</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @else
                        <p class="an-muted-note">Belum ada pemetaan sub-bab pada sesi ini.</p>
                    @endif
                </div>

                <div class="an-card">
                    <div class="an-card-top">
                        <div>
                            <h3 class="an-card-title">Analisis Performa Pengerjaan</h3>
                            <p class="an-card-sub">Ketepatan jawaban, kecepatan, dan kestabilan tempo</p>
                        </div>
                        <button type="button" class="an-btn an-btn-secondary an-btn-sm js-switch-tab"
                            data-target-tab="panel-timelog">
                            <span>Audit Waktu &rarr;</span>
                        </button>
                    </div>

                    <div class="an-perf-stats-list">
                        <div class="an-stat-item">
                            <div class="an-stat-top">
                                <span class="an-stat-label">Akurasi Jawaban</span>
                                <strong class="an-stat-val">{{ $attemptMetrics['accuracy'] }}%</strong>
                            </div>
                            <div class="an-thin-bar">
                                <div class="an-thin-fill {{ $attemptMetrics['accuracy'] >= 75 ? 'fill-unggul' : ($attemptMetrics['accuracy'] >= 50 ? 'fill-cukup' : 'fill-lemah') }}"
                                    style="width: {{ min(100, max(0, (int) $attemptMetrics['accuracy'])) }}%"></div>
                            </div>
                            <span class="an-stat-sub">
                                <b class="c-emerald">{{ $attemptMetrics['total_correct'] }} Benar</b>
                                @if ($attemptMetrics['total_partial'] > 0)
                                    · <b class="c-amber">{{ $attemptMetrics['total_partial'] }} Parsial</b>
                                @endif
                                · <b class="c-rose">{{ $attemptMetrics['total_wrong'] }} Salah</b>
                                @if ($attemptMetrics['total_empty'] > 0)
                                    · {{ $attemptMetrics['total_empty'] }} Kosong
                                @endif
                            </span>
                        </div>

                        <div class="an-stat-item">
                            <div class="an-stat-top">
                                <span class="an-stat-label">Kecepatan</span>
                                <strong class="an-stat-val {{ $isPaceGood ? 'c-emerald' : 'c-amber' }}">
                                    {{ $attemptMetrics['avg_speed'] }} <small>dtk/soal</small>
                                </strong>
                            </div>
                            <span class="an-stat-sub">
                                Durasi terpakai <strong>{{ $attemptMetrics['total_time_minutes'] }}</strong> /
                                {{ $attempt->duration_minutes }} menit · Ideal
                                <strong>{{ $attemptMetrics['avg_ideal'] }}d</strong>/soal
                            </span>
                        </div>

                        <div class="an-stat-item">
                            <div class="an-stat-top">
                                <span class="an-stat-label">Evaluasi Tempo</span>
                                <strong
                                    class="an-stat-val {{ $attemptMetrics['overtime_count'] > 0 ? 'c-rose' : 'c-emerald' }}">
                                    {{ $attemptMetrics['overtime_count'] }} <small>Overtime</small>
                                </strong>
                            </div>
                            <span class="an-stat-sub">
                                {{ $attemptMetrics['doubtful_count'] }} ditandai ragu ·
                                @if ($attemptMetrics['overtime_count'] > 0)
                                    <button type="button" class="an-inline-link js-open-filtered-questions"
                                        data-filter="overtime">Lihat soal lama &rarr;</button>
                                @else
                                    Tempo pengerjaan stabil
                                @endif
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- ===================================================================
             TAB 2: PEMBAHASAN SOAL (REDESIGN MODERN, RESPONSIF HP & LAPTOP)
             =================================================================== --}}
        <section class="an-tab-panel" id="panel-questions">
            @if ($totalQCount > 0)
                <div class="an-q-layout" id="an-q-layout">
                    <div class="an-q-stage" id="an-q-stage">
                        <div class="an-q-nav-sentinel" id="an-q-nav-sentinel" aria-hidden="true"></div>

                        {{-- Sticky Navigation Bar + Visual Progress Track --}}
                        <div class="an-q-nav-bar" id="an-q-nav-bar">
                            <div class="an-q-nav-inner">
                                <button type="button" class="an-btn an-btn-secondary an-q-step-btn js-q-prev"
                                    id="btn-prev-q" aria-label="Soal sebelumnya">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                        stroke-linejoin="round" aria-hidden="true">
                                        <path d="M19 12H5M12 19l-7-7 7-7" />
                                    </svg>
                                    <span class="hide-xs">Sebelumnya</span>
                                </button>

                                <div class="an-q-counter">
                                    <strong id="active-q-position">Soal #1 (1/{{ $totalQCount }})</strong>
                                    <small class="kb-hint">Gunakan tombol ◀ ▶ di keyboard</small>
                                </div>

                                <div class="an-q-nav-right">
                                    <button type="button" class="an-btn an-btn-secondary an-mobile-nav-btn js-open-q-nav"
                                        id="btn-toggle-q-nav" aria-expanded="false" aria-controls="an-q-sidebar">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2.3" stroke-linecap="round"
                                            aria-hidden="true">
                                            <rect x="3" y="3" width="7" height="7" rx="1.5" />
                                            <rect x="14" y="3" width="7" height="7" rx="1.5" />
                                            <rect x="3" y="14" width="7" height="7" rx="1.5" />
                                            <rect x="14" y="14" width="7" height="7" rx="1.5" />
                                        </svg>
                                        <span class="hide-xxs">Peta</span>
                                    </button>

                                    <button type="button" class="an-btn an-btn-primary an-q-step-btn js-q-next"
                                        id="btn-next-q" aria-label="Soal selanjutnya">
                                        <span class="hide-xs">Selanjutnya</span>
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                            stroke-linejoin="round" aria-hidden="true">
                                            <path d="M5 12h14M12 5l7 7-7 7" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <div class="an-q-progress-track" aria-hidden="true">
                                <div class="an-q-progress-fill" id="an-q-progress-fill"
                                    style="width: {{ $initialProgressPct }}%"></div>
                            </div>
                        </div>

                        {{-- Deck Kartu Soal & Pembahasan --}}
                        <div id="question-stage-deck">
                            @foreach ($questionLogs as $idx => $qLog)
                                <article
                                    class="an-q-card is-status-{{ $qLog->answer_status }} {{ $idx === 0 ? 'is-active' : '' }}"
                                    id="q-slide-{{ $qLog->display_number }}" data-q-index="{{ $idx }}"
                                    data-q-num="{{ $qLog->display_number }}" data-category="{{ $qLog->category }}"
                                    data-status="{{ $qLog->answer_status }}"
                                    data-overtime="{{ $qLog->is_overtime ? '1' : '0' }}"
                                    data-doubtful="{{ $qLog->is_doubtful ? '1' : '0' }}"
                                    data-search="{{ strtolower($qLog->question_text . ' ' . $qLog->chapter . ' ' . $qLog->sub_chapter . ' ' . $qLog->category) }}">

                                    {{-- Header Kartu Soal --}}
                                    <div class="an-qc-head">
                                        <div class="an-qc-left">
                                            <span class="an-q-num-badge">
                                                <small>SOAL</small>
                                                <strong>#{{ $qLog->display_number }}</strong>
                                            </span>
                                            <div class="an-qc-identity">
                                                <div class="an-qc-tags">
                                                    <span
                                                        class="an-cat-pill cat-{{ strtolower($qLog->category) }}">{{ $qLog->category }}</span>
                                                    @if ($qLog->is_doubtful)
                                                        <span class="an-chip-meta is-purple">🚩 Ragu</span>
                                                    @endif
                                                </div>
                                                <div class="an-q-topic-line">
                                                    <span>{{ $qLog->chapter }}</span>
                                                    <span class="an-topic-sep">›</span>
                                                    <strong>{{ $qLog->sub_chapter }}</strong>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="an-qc-right">
                                            <span class="an-chip-meta {{ $qLog->is_overtime ? 'is-rose' : 'is-time' }}"
                                                title="Waktu pengerjaan dibanding waktu ideal">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none"
                                                    stroke="currentColor" stroke-width="2.3" stroke-linecap="round"
                                                    stroke-linejoin="round" aria-hidden="true">
                                                    <circle cx="12" cy="12" r="10" />
                                                    <polyline points="12 6 12 12 16 14" />
                                                </svg>
                                                <span>{{ $qLog->time_spent_seconds }}d /
                                                    {{ $qLog->ideal_time_seconds }}d</span>
                                            </span>
                                            <span class="an-res-pill res-{{ $qLog->answer_status }}">
                                                @if ($qLog->answer_status === 'correct')
                                                    ✓ Benar (+{{ $qLog->score_earned }})
                                                @elseif ($qLog->answer_status === 'partial')
                                                    ◐ Parsial (+{{ $qLog->score_earned }}/{{ $qLog->max_weight }})
                                                @elseif ($qLog->answer_status === 'empty')
                                                    ○ Kosong (0)
                                                @else
                                                    ✕ Salah ({{ $qLog->score_earned }})
                                                @endif
                                            </span>
                                        </div>
                                    </div>

                                    {{-- Isi Pertanyaan --}}
                                    <div class="an-qc-question">
                                        <div class="an-qc-section-lbl">Pertanyaan</div>
                                        <div class="an-qc-text js-math-render">{{ $qLog->question_text }}</div>

                                        @if (!empty($qLog->question_image))
                                            <div class="an-qc-img-wrap">
                                                <img src="{{ $qLog->question_image }}"
                                                    data-raw-src="{{ $qLog->question_image }}"
                                                    alt="Gambar Soal #{{ $qLog->display_number }}"
                                                    class="an-zoomable-img" referrerpolicy="no-referrer" loading="eager"
                                                    data-img-title="Gambar Soal #{{ $qLog->display_number }}">
                                                <span class="an-img-hint">🔍 Ketuk gambar untuk memperbesar</span>
                                            </div>
                                        @endif
                                    </div>

                                    {{-- Kartu Komparasi Jawaban (Pilihan Anda vs Kunci) --}}
                                    <div class="an-answer-compare">
                                        <div class="an-ac-box is-{{ $qLog->answer_status }}">
                                            <div class="an-ac-icon" aria-hidden="true">
                                                @if ($qLog->answer_status === 'correct')
                                                    ✓
                                                @elseif ($qLog->answer_status === 'partial')
                                                    ◐
                                                @elseif ($qLog->answer_status === 'empty')
                                                    —
                                                @else
                                                    ✕
                                                @endif
                                            </div>
                                            <div class="an-ac-info">
                                                <small>Jawaban Anda</small>
                                                <strong>
                                                    @if ($qLog->selected_option)
                                                        Opsi {{ $qLog->selected_option->option_label }}
                                                        <span
                                                            class="an-ac-pt">(+{{ $qLog->selected_option->score_weight }}
                                                            poin)</span>
                                                    @else
                                                        Tidak Dijawab <span class="an-ac-pt">(0 poin)</span>
                                                    @endif
                                                </strong>
                                            </div>
                                        </div>

                                        <div class="an-ac-box is-key">
                                            <div class="an-ac-icon" aria-hidden="true">★</div>
                                            <div class="an-ac-info">
                                                <small>Kunci Jawaban</small>
                                                <strong>
                                                    @if ($qLog->correct_option)
                                                        Opsi {{ $qLog->correct_option->option_label }}
                                                        <span
                                                            class="an-ac-pt">(+{{ $qLog->correct_option->score_weight }}
                                                            poin)</span>
                                                    @else
                                                        Belum tersedia
                                                    @endif
                                                </strong>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Daftar Opsi Jawaban A–E --}}
                                    <div class="an-opt-section">
                                        <div class="an-qc-section-lbl">Pilihan Jawaban</div>
                                        <div class="an-opt-list">
                                            @foreach ($qLog->options as $opt)
                                                @php
                                                    $isPicked = $qLog->selected_option_id == $opt->id;
                                                    $isKey =
                                                        $qLog->correct_option && $qLog->correct_option->id == $opt->id;
                                                    $isPartial = $opt->score_weight > 0 && !$isKey;

                                                    $rowTone = '';
                                                    if ($isKey && $isPicked) {
                                                        $rowTone = 'is-correct-picked';
                                                    } elseif ($isKey) {
                                                        $rowTone = 'is-key';
                                                    } elseif ($isPicked && $isPartial) {
                                                        $rowTone = 'is-partial-picked';
                                                    } elseif ($isPicked) {
                                                        $rowTone = 'is-wrong-picked';
                                                    }
                                                @endphp

                                                <div class="an-opt-row {{ $rowTone }}">
                                                    <div class="an-opt-key">{{ $opt->option_label }}</div>

                                                    <div class="an-opt-body">
                                                        <div class="an-opt-txt js-math-render">{{ $opt->option_text }}
                                                        </div>
                                                        @if (!empty($opt->option_image))
                                                            <div class="an-opt-img">
                                                                <img src="{{ $opt->option_image }}"
                                                                    data-raw-src="{{ $opt->option_image }}"
                                                                    alt="Opsi {{ $opt->option_label }}"
                                                                    class="an-zoomable-img" referrerpolicy="no-referrer"
                                                                    loading="lazy"
                                                                    data-img-title="Soal #{{ $qLog->display_number }} - Opsi {{ $opt->option_label }}">
                                                            </div>
                                                        @endif
                                                    </div>

                                                    <div class="an-opt-meta">
                                                        <span
                                                            class="an-opt-pt {{ $opt->score_weight >= $qLog->max_weight ? 'is-max' : ($opt->score_weight > 0 ? 'is-mid' : '') }}">
                                                            +{{ $opt->score_weight }}p
                                                        </span>
                                                        @if ($isPicked)
                                                            <span
                                                                class="an-opt-tag {{ $isKey ? 'tag-ok' : ($isPartial ? 'tag-mid' : 'tag-err') }}">
                                                                Pilihan Anda
                                                            </span>
                                                        @endif
                                                        @if ($isKey)
                                                            <span class="an-opt-tag tag-key">✓ Kunci</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    {{-- Box Pembahasan Premium --}}
                                    <div class="an-discussion-box">
                                        <div class="an-disc-head">
                                            <div class="an-disc-title-wrap">
                                                <span class="an-disc-icon" aria-hidden="true">💡</span>
                                                <div>
                                                    <h4>Pembahasan Soal #{{ $qLog->display_number }}</h4>
                                                    <small>{{ $qLog->chapter }} &rsaquo;
                                                        {{ $qLog->sub_chapter }}</small>
                                                </div>
                                            </div>
                                            <div class="an-disc-actions">
                                                @if (!empty($qLog->discussion_video_url))
                                                    <button type="button"
                                                        class="an-btn an-btn-primary an-btn-sm trigger-disc-video"
                                                        data-video-payload="{{ base64_encode($qLog->discussion_video_url) }}"
                                                        data-video-category="{{ $qLog->category }}"
                                                        data-video-title="Pembahasan Soal #{{ $qLog->display_number }} ({{ $qLog->sub_chapter }})">
                                                        <svg width="13" height="13" viewBox="0 0 24 24"
                                                            fill="currentColor" aria-hidden="true">
                                                            <path d="M8 5v14l11-7z" />
                                                        </svg>
                                                        <span>Video Pembahasan</span>
                                                    </button>
                                                @endif
                                                <button type="button"
                                                    class="an-btn an-btn-secondary an-btn-sm an-btn-copy"
                                                    data-copy-target="disc-content-{{ $qLog->display_number }}">
                                                    <svg width="13" height="13" viewBox="0 0 24 24"
                                                        fill="none" stroke="currentColor" stroke-width="2.2"
                                                        aria-hidden="true">
                                                        <rect x="9" y="9" width="13" height="13" rx="2" />
                                                        <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
                                                    </svg>
                                                    <span>Salin</span>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="an-disc-body" id="disc-content-{{ $qLog->display_number }}">
                                            @if (!empty($qLog->discussion_text))
                                                <div class="an-disc-rich js-discussion-render">
                                                    {{ $qLog->discussion_text }}</div>
                                            @else
                                                <div class="an-disc-rich">
                                                    <div class="an-d-answer">
                                                        <span class="an-d-answer-lbl">Kunci</span>
                                                        <span class="an-d-answer-val">Opsi
                                                            {{ $qLog->correct_option->option_label ?? '-' }}
                                                            (+{{ $qLog->max_weight }} Poin)
                                                        </span>
                                                    </div>
                                                    <p class="an-d-para">
                                                        Berdasarkan konsep <strong>{{ $qLog->chapter }}
                                                            ({{ $qLog->sub_chapter }})</strong>,
                                                        jawaban paling tepat adalah
                                                        <em
                                                            class="js-math-render">"{{ $qLog->correct_option->option_text ?? '-' }}"</em>.
                                                    </p>
                                                </div>
                                            @endif
                                        </div>

                                        @if (!empty($qLog->discussion_image))
                                            <div class="an-disc-img">
                                                <img src="{{ $qLog->discussion_image }}"
                                                    data-raw-src="{{ $qLog->discussion_image }}"
                                                    alt="Ilustrasi Pembahasan #{{ $qLog->display_number }}"
                                                    class="an-zoomable-img" referrerpolicy="no-referrer" loading="lazy"
                                                    data-img-title="Ilustrasi Pembahasan Soal #{{ $qLog->display_number }}">
                                                <span class="an-img-hint">🔍 Ketuk ilustrasi untuk memperbesar</span>
                                            </div>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>

                        {{-- Footer Navigasi Bawah Soal (Langsung Lanjut Tanpa Scroll ke Atas) --}}
                        <div class="an-q-bottom-bar" id="an-q-bottom-bar">
                            <button type="button" class="an-btn an-btn-secondary an-q-step-btn js-q-prev"
                                id="btn-prev-q-bottom">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                    stroke-linejoin="round" aria-hidden="true">
                                    <path d="M19 12H5M12 19l-7-7 7-7" />
                                </svg>
                                <span>Sebelumnya</span>
                            </button>

                            <div class="an-q-bottom-mid">
                                <span id="active-q-position-bottom">1 / {{ $totalQCount }}</span>
                                <button type="button"
                                    class="an-btn an-btn-secondary an-btn-sm an-mobile-nav-btn js-open-q-nav">
                                    <span>Peta Soal</span>
                                </button>
                            </div>

                            <button type="button" class="an-btn an-btn-primary an-q-step-btn js-q-next"
                                id="btn-next-q-bottom">
                                <span>Selanjutnya</span>
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                    stroke-linejoin="round" aria-hidden="true">
                                    <path d="M5 12h14M12 5l7 7-7 7" />
                                </svg>
                            </button>
                        </div>

                        <div class="an-card an-empty-state" id="q-filter-empty" style="display: none;">
                            <h4>Tidak ada soal yang sesuai</h4>
                            <p>Ubah filter atau kata kunci pencarian untuk menampilkan soal kembali.</p>
                            <button type="button" class="an-btn an-btn-secondary" id="btn-reset-q-filter">
                                <span>Reset Filter</span>
                            </button>
                        </div>
                    </div>

                    <div class="an-q-nav-backdrop" id="an-q-nav-backdrop" aria-hidden="true"></div>

                    <aside class="an-q-sidebar" id="an-q-sidebar">
                        <div class="an-card an-side-panel">
                            <div class="an-side-head">
                                <div>
                                    <h4 class="an-side-title">Peta Nomor Soal</h4>
                                    <small class="an-side-sub" id="an-side-visible-count">{{ $totalQCount }} soal
                                        ditampilkan</small>
                                </div>
                                <button type="button" class="an-side-close-mobile" id="btn-close-q-nav"
                                    aria-label="Tutup Peta Soal">&times;</button>
                            </div>

                            <div class="an-search-box">
                                <svg class="an-search-ic" width="14" height="14" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"
                                    stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="11" cy="11" r="8" />
                                    <path d="M21 21l-4.35-4.35" />
                                </svg>
                                <input type="text" id="q-search-input" class="an-search-input"
                                    placeholder="Cari soal, bab, atau topik...">
                            </div>

                            @if ($questionCategories->count() > 1)
                                <div class="an-filter-block">
                                    <span class="an-filter-lbl">Sub-Tes</span>
                                    <div class="an-pill-row" id="q-category-filters">
                                        <button type="button" class="an-pill active" data-q-cat="all">Semua</button>
                                        @foreach ($questionCategories as $catName)
                                            <button type="button" class="an-pill" data-q-cat="{{ $catName }}">
                                                {{ $catName }}
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div class="an-filter-block">
                                <span class="an-filter-lbl">Status</span>
                                <div class="an-pill-row" id="q-status-filters">
                                    <button type="button" class="an-pill active" data-q-filter="all">Semua</button>
                                    <button type="button" class="an-pill" data-q-filter="correct">Benar
                                        ({{ $attemptMetrics['total_correct'] }})</button>
                                    @if ($attemptMetrics['total_partial'] > 0)
                                        <button type="button" class="an-pill" data-q-filter="partial">Parsial
                                            ({{ $attemptMetrics['total_partial'] }})</button>
                                    @endif
                                    <button type="button" class="an-pill" data-q-filter="wrong">Salah
                                        ({{ $attemptMetrics['total_wrong'] }})</button>
                                    @if ($attemptMetrics['total_empty'] > 0)
                                        <button type="button" class="an-pill" data-q-filter="empty">Kosong
                                            ({{ $attemptMetrics['total_empty'] }})</button>
                                    @endif
                                    <button type="button" class="an-pill" data-q-filter="overtime">OT
                                        ({{ $attemptMetrics['overtime_count'] }})</button>
                                    @if ($attemptMetrics['doubtful_count'] > 0)
                                        <button type="button" class="an-pill" data-q-filter="doubtful">Ragu
                                            ({{ $attemptMetrics['doubtful_count'] }})</button>
                                    @endif
                                </div>
                            </div>

                            <div class="an-matrix-wrap" id="q-number-matrix">
                                @foreach ($questionGroupsByCategory as $catName => $catQuestions)
                                    <div class="an-matrix-group" data-matrix-cat="{{ $catName }}">
                                        <div class="an-mg-head">
                                            <span>{{ $catName }}</span>
                                            <small>{{ $catQuestions->count() }} soal</small>
                                        </div>
                                        <div class="an-num-grid">
                                            @foreach ($catQuestions as $qLog)
                                                <button type="button"
                                                    class="matrix-btn m-{{ $qLog->answer_status }} {{ $qLog->slide_index === 0 ? 'is-current' : '' }}"
                                                    data-goto-index="{{ $qLog->slide_index }}"
                                                    title="Soal #{{ $qLog->display_number }} ({{ $qLog->category }} - {{ $qLog->sub_chapter }})">
                                                    {{ $qLog->display_number }}
                                                    @if ($qLog->is_doubtful)
                                                        <i class="m-dot is-doubt"></i>
                                                    @elseif ($qLog->is_overtime)
                                                        <i class="m-dot is-ot"></i>
                                                    @endif
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="an-matrix-legend">
                                <span><b class="lg-dot bg-emerald"></b> Benar</span>
                                @if ($attemptMetrics['total_partial'] > 0)
                                    <span><b class="lg-dot bg-amber"></b> Parsial</span>
                                @endif
                                <span><b class="lg-dot bg-rose"></b> Salah</span>
                                <span><b class="lg-dot bg-slate"></b> Kosong</span>
                            </div>
                        </div>
                    </aside>
                </div>
            @else
                <div class="an-card an-empty-state">
                    <h4>Belum Ada Data Butir Soal</h4>
                    <p>Rincian jawaban per butir soal belum tercatat pada percobaan ini.</p>
                </div>
            @endif
        </section>

        {{-- ===================================================================
             TAB 3: PENGUASAAN BAB & REKOMENDASI VIDEO + MODUL PENGUATAN
             =================================================================== --}}
        <section class="an-tab-panel" id="panel-competency">
            <div class="an-card">
                <div class="an-card-top an-wrap-head">
                    <div>
                        <h3 class="an-card-title">Peta Penguasaan Sub-Bab</h3>
                        <p class="an-card-sub">Urut dari materi prioritas yang paling perlu ditingkatkan</p>
                    </div>

                    <div class="an-pill-row" id="comp-status-filters">
                        <button type="button" class="an-pill active" data-comp-filter="all">
                            Semua ({{ $attemptTopics->count() }})
                        </button>
                        <button type="button" class="an-pill" data-comp-filter="lemah">
                            Perlu Latihan ({{ $attemptMetrics['lemah_count'] }})
                        </button>
                        <button type="button" class="an-pill" data-comp-filter="cukup">
                            Cukup ({{ $attemptMetrics['cukup_count'] }})
                        </button>
                        <button type="button" class="an-pill" data-comp-filter="unggul">
                            Unggul ({{ $attemptMetrics['unggul_count'] }})
                        </button>
                    </div>
                </div>

                @if ($attemptTopicsByCategory->count() > 0)
                    <div class="an-comp-groups" id="comp-groups-wrap">
                        @foreach ($attemptTopicsByCategory as $catGroup)
                            <div class="an-comp-group" data-comp-group="{{ $catGroup->category }}">
                                <div class="an-cg-head">
                                    <div class="an-cg-title">
                                        <span class="an-cat-pill cat-{{ strtolower($catGroup->category) }}">
                                            {{ $catGroup->category }}
                                        </span>
                                        <h4>Sub-Tes {{ $catGroup->category }}</h4>
                                    </div>
                                    <span class="an-cg-meta">
                                        Rata-rata <strong>{{ $catGroup->avg_accuracy }}%</strong> ·
                                        {{ $catGroup->topics->count() }} Sub-Bab
                                    </span>
                                </div>

                                <div class="an-comp-grid">
                                    @foreach ($catGroup->topics as $diag)
                                        @php $stClass = strtolower($diag->status_label); @endphp
                                        <div class="an-comp-card tone-{{ $stClass }}"
                                            data-comp-status="{{ $stClass }}">
                                            <div class="an-cc-top">
                                                <small>{{ $diag->chapter ?? $diag->subject_name }}</small>
                                                <span
                                                    class="an-st-pill pill-{{ $stClass }}">{{ $diag->status_label }}</span>
                                            </div>
                                            <h4 class="an-cc-title">{{ $diag->topic_name }}</h4>

                                            <div class="an-thin-bar">
                                                <div class="an-thin-fill fill-{{ $stClass }}"
                                                    style="width: {{ $diag->accuracy_percentage }}%"></div>
                                            </div>

                                            <div class="an-cc-foot">
                                                <span><strong>{{ number_format($diag->accuracy_percentage, 0) }}%</strong>
                                                    ({{ $diag->total_correct }}/{{ $diag->total_answered }})
                                                </span>
                                                <span>{{ number_format($diag->avg_time_seconds, 0) }}d/soal</span>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="an-empty-state" id="comp-filter-empty" style="display: none;">
                        <h4>Tidak ada sub-bab dengan status tersebut</h4>
                        <p>Pilih filter <strong>Semua</strong> untuk melihat seluruh pemetaan kompetensi.</p>
                    </div>
                @else
                    <p class="an-muted-note">Belum ada rincian pemetaan topik pada sesi ini.</p>
                @endif
            </div>

            {{-- Rekomendasi Video & Modul Penguatan --}}
            @if ($recommendedMaterials->count() > 0)
                <div class="an-card an-rec-mat-card">
                    <div class="an-card-top an-wrap-head">
                        <div>
                            <h3 class="an-card-title">Rekomendasi Video &amp; Modul Penguatan</h3>
                            <p class="an-card-sub">Video pembelajaran &amp; modul bacaan dipilih otomatis untuk sub-bab
                                yang perlu ditingkatkan</p>
                        </div>

                        <div class="an-rec-head-actions">
                            @if ($recVideoCount > 0 && $recModulCount > 0)
                                <div class="an-pill-row" id="an-rec-mat-filters">
                                    <button type="button" class="an-pill active" data-mat-filter="all">
                                        Semua ({{ $recommendedMaterials->count() }})
                                    </button>
                                    <button type="button" class="an-pill" data-mat-filter="video">
                                        Video ({{ $recVideoCount }})
                                    </button>
                                    <button type="button" class="an-pill" data-mat-filter="modul">
                                        Modul ({{ $recModulCount }})
                                    </button>
                                </div>
                            @endif

                            <a href="{{ route('dashboard.materials') }}" class="an-btn an-btn-secondary an-btn-sm">
                                <span>Semua Materi &rarr;</span>
                            </a>
                        </div>
                    </div>

                    <div class="an-mat-grid" id="an-rec-mat-grid">
                        @foreach ($recommendedMaterials as $mat)
                            @php
                                $isVideo = $mat->type === 'video';
                                $filterGroup = $isVideo ? 'video' : 'modul';
                                $durLabel = $isVideo
                                    ? $mat->duration_minutes . ' menit'
                                    : ($mat->type === 'pdf'
                                        ? 'Modul PDF'
                                        : 'Rangkuman');
                            @endphp
                            <article class="an-mat-card is-type-{{ $mat->type }}"
                                data-mat-type="{{ $filterGroup }}" data-material-id="{{ $mat->id }}">
                                <div class="an-mat-top">
                                    <span class="an-cat-pill cat-{{ $mat->category_slug }}">{{ $mat->category }}</span>

                                    <div class="an-mat-badges">
                                        @if ($mat->is_completed)
                                            <span class="an-mat-done-pill">✓ Selesai</span>
                                        @endif
                                        <span class="an-mat-type-pill {{ $isVideo ? 'is-video' : 'is-modul' }}">
                                            @if ($isVideo)
                                                <svg width="12" height="12" viewBox="0 0 24 24"
                                                    fill="currentColor" aria-hidden="true">
                                                    <path d="M8 5v14l11-7z" />
                                                </svg>
                                            @else
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                                    stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                                                    stroke-linejoin="round" aria-hidden="true">
                                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                                    <polyline points="14 2 14 8 20 8" />
                                                    <line x1="16" y1="13" x2="8" y2="13" />
                                                    <line x1="16" y1="17" x2="8" y2="17" />
                                                </svg>
                                            @endif
                                            <span>{{ $durLabel }}</span>
                                        </span>
                                    </div>
                                </div>

                                <div class="an-mat-body">
                                    <h4 class="an-mat-title">{{ $mat->title }}</h4>
                                    <p class="an-mat-sub">{{ $mat->subject_name }} · {{ $mat->sub_chapter }}</p>

                                    <div class="an-mat-progress">
                                        <div class="an-thin-bar">
                                            <div class="an-thin-fill {{ $mat->is_completed ? 'fill-unggul' : 'fill-pass' }}"
                                                style="width: {{ (int) $mat->progress_percent }}%"
                                                data-mat-prog-bar="{{ $mat->id }}"></div>
                                        </div>
                                        <small
                                            data-mat-prog-text="{{ $mat->id }}">{{ (int) $mat->progress_percent }}%</small>
                                    </div>
                                </div>

                                <div class="an-mat-foot">
                                    <span
                                        class="an-mat-instructor">{{ $mat->instructor_name ?? 'Mentor Forecasting Academy' }}</span>

                                    <button type="button"
                                        class="an-btn {{ $isVideo ? 'an-btn-primary' : 'an-btn-primary-soft' }} an-btn-sm js-open-protected-material"
                                        data-material-id="{{ $mat->id }}"
                                        data-access-url="{{ $mat->access_url }}"
                                        data-progress-url="{{ $mat->progress_url }}"
                                        data-material-type="{{ $mat->type }}"
                                        data-material-title="{{ $mat->title }}">
                                        @if ($isVideo)
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"
                                                aria-hidden="true">
                                                <path d="M8 5v14l11-7z" />
                                            </svg>
                                            <span>Tonton Video</span>
                                        @else
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2.3" stroke-linecap="round"
                                                stroke-linejoin="round" aria-hidden="true">
                                                <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                                                <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                                            </svg>
                                            <span>Baca Modul</span>
                                        @endif
                                    </button>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>

        {{-- ===================================================================
             TAB 4: AUDIT WAKTU PENGERJAAN
             =================================================================== --}}
        <section class="an-tab-panel" id="panel-timelog">
            <div class="an-card">
                <div class="an-card-top an-wrap-head">
                    <div>
                        <h3 class="an-card-title">Audit Waktu per Butir Soal</h3>
                        <p class="an-card-sub">Ketuk <strong>Bedah</strong> untuk langsung membuka soal &amp; pembahasannya
                        </p>
                    </div>

                    <div class="an-log-filters">
                        @if ($questionCategories->count() > 1)
                            <div class="an-pill-row" id="log-cat-filters">
                                <button type="button" class="an-pill active" data-log-cat="all">Semua</button>
                                @foreach ($questionCategories as $catName)
                                    <button type="button" class="an-pill"
                                        data-log-cat="{{ $catName }}">{{ $catName }}</button>
                                @endforeach
                            </div>
                        @endif

                        <div class="an-pill-row" id="log-status-filters">
                            <button type="button" class="an-pill active" data-filter-log="all">Semua</button>
                            <button type="button" class="an-pill" data-filter-log="overtime">Overtime
                                ({{ $attemptMetrics['overtime_count'] }})</button>
                            <button type="button" class="an-pill" data-filter-log="ideal">Ideal
                                ({{ $totalQCount - $attemptMetrics['overtime_count'] }})</button>
                        </div>
                    </div>
                </div>

                <div class="an-time-summary-strip">
                    <div class="an-ts-chip">
                        <span>Total Durasi</span>
                        <strong>{{ $attemptMetrics['total_time_minutes'] }} / {{ $attempt->duration_minutes }}
                            mnt</strong>
                    </div>
                    <div class="an-ts-chip">
                        <span>Rata-rata</span>
                        <strong class="{{ $isPaceGood ? 'c-emerald' : 'c-amber' }}">{{ $attemptMetrics['avg_speed'] }}d
                            / ideal {{ $attemptMetrics['avg_ideal'] }}d</strong>
                    </div>
                    <div class="an-ts-chip">
                        <span>Soal Overtime</span>
                        <strong
                            class="{{ $attemptMetrics['overtime_count'] > 0 ? 'c-rose' : 'c-emerald' }}">{{ $attemptMetrics['overtime_count'] }}
                            soal</strong>
                    </div>
                </div>

                @if ($totalQCount > 0)
                    <div class="an-table-wrap">
                        <table class="an-table" id="question-log-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Sub-Tes &amp; Sub-Bab</th>
                                    <th>Cuplikan Soal</th>
                                    <th>Pilihan</th>
                                    <th>Kunci</th>
                                    <th>Waktu</th>
                                    <th>Tempo</th>
                                    <th>Hasil</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($questionLogs as $idx => $log)
                                    <tr data-log-type="{{ $log->is_overtime ? 'overtime' : 'ideal' }}"
                                        data-log-category="{{ $log->category }}">
                                        <td><strong>#{{ $log->display_number }}</strong></td>
                                        <td>
                                            <span
                                                class="an-cat-pill cat-{{ strtolower($log->category) }}">{{ $log->category }}</span>
                                            <div class="an-td-sub">{{ $log->sub_chapter }}</div>
                                        </td>
                                        <td class="an-td-clip js-math-render">
                                            {{ \Illuminate\Support\Str::limit($log->question_text, 56) }}
                                        </td>
                                        <td>
                                            @if ($log->selected_option)
                                                <strong>{{ $log->selected_option->option_label }}</strong>
                                                <small class="c-muted">({{ $log->score_earned }}p)</small>
                                            @else
                                                <span class="c-muted">-</span>
                                            @endif
                                        </td>
                                        <td>
                                            <strong
                                                class="c-emerald">{{ $log->correct_option->option_label ?? '-' }}</strong>
                                            <small class="c-muted">(+{{ $log->max_weight }}p)</small>
                                        </td>
                                        <td>
                                            <strong>{{ $log->time_spent_seconds }}d</strong>
                                            <div class="an-td-sub">Ideal {{ $log->ideal_time_seconds }}d ·
                                                {{ $log->visit_count }}x</div>
                                        </td>
                                        <td>
                                            <span
                                                class="an-st-pill {{ $log->is_overtime ? 'pill-lemah' : 'pill-unggul' }}">
                                                {{ $log->is_overtime ? '+' . ($log->time_spent_seconds - $log->ideal_time_seconds) . 'd OT' : 'Ideal' }}
                                            </span>
                                        </td>
                                        <td>
                                            <span
                                                class="an-st-pill {{ $log->is_answer_correct ? 'pill-unggul' : ($log->is_partial ? 'pill-cukup' : 'pill-lemah') }}">
                                                {{ $log->is_answer_correct ? 'Benar' : ($log->is_partial ? 'Parsial ' . $log->score_earned . 'p' : 'Salah') }}
                                            </span>
                                        </td>
                                        <td>
                                            <button type="button"
                                                class="an-btn an-btn-secondary an-btn-sm js-inspect-question"
                                                data-inspect-index="{{ $idx }}">
                                                <span>Bedah</span>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="an-muted-note">Detail log waktu per butir soal belum tersedia pada sesi ini.</p>
                @endif
            </div>
        </section>

    </div>

    {{-- ===================================================================
         POPUP OTOMATIS SAAT MEMBUKA HALAMAN (DI-PORTAL KE <body> OLEH JS)
         =================================================================== --}}
    <div class="an-result-modal" id="an-result-popup-modal" role="dialog" aria-modal="true"
        aria-labelledby="an-rp-title" data-auto-open="1" data-passed="{{ $isPassed ? '1' : '0' }}">
        <div class="an-rp-backdrop" id="an-rp-backdrop"></div>

        @if ($isPassed)
            <canvas class="an-rp-confetti-canvas" id="an-popup-confetti" aria-hidden="true"></canvas>
        @endif

        <div class="an-rp-dialog {{ $isPassed ? 'is-pass' : 'is-fail' }}">
            <button type="button" class="an-rp-close" id="btn-close-result-popup" aria-label="Tutup Popup">
                &times;
            </button>

            <div class="an-rp-hero">
                @if ($isPassed)
                    <div class="an-rp-sparkles" aria-hidden="true">
                        <span>✦</span><span>★</span><span>✦</span><span>★</span>
                    </div>
                @endif

                <div class="an-rp-emblem {{ $isPassed ? 'is-pass' : 'is-fail' }}" aria-hidden="true">
                    @if ($isPassed)
                        🏆
                    @else
                        🔥
                    @endif
                </div>

                <span class="an-verdict-pill {{ $isPassed ? 'pass' : 'fail' }}">
                    {{ $isPassed ? '✓ ' : '✕ ' }}{{ $statusVerdictText }}
                </span>

                <h2 class="an-rp-greeting" id="an-rp-title">{{ $greetingHeadline }}</h2>
                <p class="an-rp-sub">{{ $greetingSubtext }}</p>

                <div class="an-rp-score-box">
                    <span class="an-rp-score-lbl">Skor Total · {{ $attempt->tryout_title }}</span>
                    <div class="an-rp-score-val">
                        <strong class="an-rp-score-num"
                            data-target-score="{{ (int) $attempt->total_score }}">{{ $attempt->total_score }}</strong>
                        <span>Poin</span>
                    </div>
                    @if (!is_null($attemptHistorySummary['score_diff']))
                        <span class="an-score-delta {{ $attemptHistorySummary['score_diff'] >= 0 ? 'up' : 'down' }}">
                            {{ $attemptHistorySummary['score_diff'] >= 0 ? '▲ +' : '▼ ' }}{{ $attemptHistorySummary['score_diff'] }}
                            dari sesi sebelumnya
                        </span>
                    @endif
                </div>
            </div>

            <div class="an-rp-body">
                <div class="an-rp-section-head">
                    <h4>Nilai per Sub-Tes</h4>
                    <small>Sesi #{{ $attemptHistorySummary['current_number'] }} · {{ $finishedLabel }}</small>
                </div>

                @if ($categoryBreakdown->count() > 0)
                    <div class="an-rp-subtest-grid">
                        @foreach ($categoryBreakdown as $catItem)
                            @php
                                $pgMarkerPct =
                                    $catItem->max_score > 0
                                        ? min(100, round(($catItem->passing_grade / $catItem->max_score) * 100))
                                        : 0;
                            @endphp
                            <div class="an-rp-subtest-item {{ $catItem->is_passed ? 'is-pass' : 'is-fail' }}">
                                <div class="an-st-top">
                                    <span class="an-cat-pill cat-{{ strtolower($catItem->category) }}">
                                        {{ $catItem->category }}
                                    </span>
                                    <span class="an-st-badge {{ $catItem->is_passed ? 'pass' : 'fail' }}">
                                        {{ $catItem->is_passed ? '✓ +' . $catItem->pg_diff : 'Kurang ' . abs($catItem->pg_diff) }}
                                    </span>
                                </div>
                                <div class="an-st-score-row">
                                    <strong>{{ $catItem->score_earned }}</strong>
                                    <span>/ PG {{ $catItem->passing_grade }}</span>
                                    <small>(Maks {{ $catItem->max_score }})</small>
                                </div>
                                <div class="an-thin-bar has-marker">
                                    <div class="an-thin-fill {{ $catItem->is_passed ? 'fill-pass' : 'fill-fail' }}"
                                        style="width: {{ $catItem->percentage }}%"></div>
                                    @if ($pgMarkerPct > 0 && $pgMarkerPct < 100)
                                        <span class="an-pg-marker" style="left: {{ $pgMarkerPct }}%"
                                            title="Batas PG: {{ $catItem->passing_grade }}"></span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="an-muted-note">Belum ada rincian nilai per sub-tes untuk sesi ini.</p>
                @endif
            </div>

            <div class="an-rp-footer">
                <button type="button" class="an-btn an-btn-secondary" id="btn-rp-open-questions">
                    <span>Langsung ke Pembahasan</span>
                </button>
                <button type="button" class="an-btn an-btn-primary" id="btn-rp-continue">
                    <span>Lihat Analisis Lengkap</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ===================================================================
         MODAL PENAMPIL VIDEO & MODUL TERPROTEKSI (DI-PORTAL KE <body> OLEH JS)
         =================================================================== --}}
    <div class="an-mv-modal" id="an-media-viewer-modal" role="dialog" aria-modal="true" aria-labelledby="an-mv-title"
        aria-hidden="true">
        <div class="an-mv-backdrop" id="an-mv-backdrop"></div>

        <div class="an-mv-dialog is-video-mode" id="an-mv-dialog">
            <header class="an-mv-head">
                <div class="an-mv-head-left">
                    <span class="an-cat-pill" id="an-mv-badge">MATERI</span>
                    <div class="an-mv-titles">
                        <h3 id="an-mv-title">Memuat Materi...</h3>
                        <small id="an-mv-meta"></small>
                    </div>
                </div>

                <div class="an-mv-head-actions">
                    <div class="an-mv-pdf-tools" id="an-mv-pdf-tools" style="display: none;">
                        <button type="button" class="an-mv-icon-btn" id="btn-pdf-prev" title="Halaman Sebelumnya"
                            aria-label="Halaman Sebelumnya">‹</button>
                        <span class="an-mv-pdf-page" id="an-pdf-page-info">1 / 1</span>
                        <button type="button" class="an-mv-icon-btn" id="btn-pdf-next" title="Halaman Berikutnya"
                            aria-label="Halaman Berikutnya">›</button>
                        <button type="button" class="an-mv-icon-btn" id="btn-pdf-zoom-out" title="Perkecil"
                            aria-label="Perkecil">−</button>
                        <button type="button" class="an-mv-icon-btn" id="btn-pdf-zoom-in" title="Perbesar"
                            aria-label="Perbesar">+</button>
                    </div>

                    <button type="button" class="an-btn an-btn-sm an-mv-complete-btn" id="btn-mv-mark-done"
                        style="display: none;">
                        <span>Tandai Selesai</span>
                    </button>

                    <button type="button" class="an-mv-icon-btn" id="btn-mv-fullscreen" title="Layar Penuh"
                        aria-label="Layar Penuh">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="15 3 21 3 21 9" />
                            <polyline points="9 21 3 21 3 15" />
                            <line x1="21" y1="3" x2="14" y2="10" />
                            <line x1="3" y1="21" x2="10" y2="14" />
                        </svg>
                    </button>
                    <button type="button" class="an-mv-icon-btn is-close" id="btn-mv-close" title="Tutup"
                        aria-label="Tutup Penampil">&times;</button>
                </div>
            </header>

            <div class="an-mv-stage" id="an-mv-stage">
                <div class="an-mv-loader" id="an-mv-loader" style="display: none;">
                    <div class="an-spinner-ring"></div>
                    <span>Memuat materi...</span>
                </div>

                <div class="an-mv-media-slot" id="an-mv-media-slot"></div>
                <div class="an-mv-shields" id="an-mv-shields" aria-hidden="true"></div>

                <div class="an-wm-grid" id="an-wm-grid" aria-hidden="true"></div>
                <div class="an-wm-floating" id="an-wm-floating" aria-hidden="true"></div>

                <div class="an-mv-curtain" id="an-mv-curtain" aria-hidden="true">
                    <div class="an-mv-curtain-box">
                        <div class="an-mv-curtain-ic">🔒</div>
                        <h4 id="an-mv-curtain-title">Tampilan Dijeda Sementara</h4>
                        <p id="an-mv-curtain-msg">Konten dijeda otomatis saat berpindah jendela atau terdeteksi percobaan
                            tangkapan layar.</p>
                        <button type="button" class="an-btn an-btn-primary" id="btn-mv-resume">
                            <span>Lanjutkan Belajar</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script id="an-switcher-data" type="application/json">@json($switcherData)</script>
    <script id="an-viewer-config" type="application/json">@json($viewerConfig)</script>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    @php
        $analysisJsRel = 'assets-dashboard/js/pages/analysis.js';
        $analysisJsPath = public_path($analysisJsRel);
        if (is_file($analysisJsPath)) {
            clearstatcache(true, $analysisJsPath);
            $analysisJsVer = '20261228-' . filemtime($analysisJsPath) . '-' . filesize($analysisJsPath);
        } else {
            $analysisJsVer = '20261228-' . time();
        }
    @endphp
    <script src="{{ asset($analysisJsRel) }}?v={{ $analysisJsVer }}"></script>
@endpush

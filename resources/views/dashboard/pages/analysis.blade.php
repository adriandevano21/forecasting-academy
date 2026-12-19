@extends('dashboard.layouts.frame-peserta')

@section('title', 'Analisis Tryout: ' . $attempt->tryout_title)
@section('breadcrumb', 'Analisis & Pembahasan')
@section('page_title', 'Analisis Hasil Tryout')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.min.css">
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/analysis.css') }}">
@endpush

@section('content')
    @php
        $totalTopicsCount = max(1, (int) $attemptTopics->count());
        $unggulPct = round(($attemptMetrics['unggul_count'] / $totalTopicsCount) * 100);
        $cukupPct = round(($attemptMetrics['cukup_count'] / $totalTopicsCount) * 100);
        $lemahPct = max(0, 100 - $unggulPct - $cukupPct);
        $finishedLabel = $attempt->finished_at
            ? \Carbon\Carbon::parse($attempt->finished_at)->format('d M Y, H:i')
            : 'Selesai';
    @endphp

    <div class="an-workspace">

        <!-- ===================================================================
                 TOP UTILITY BAR: KEMBALI + SWITCHER TRYOUT & PERCOBAAN + AKSI
                 =================================================================== -->
        <header class="an-control-shell">
            <div class="an-toolbar-top">
                <a href="{{ route('dashboard.diagnostic') }}" class="an-back-link">
                    <span aria-hidden="true">&larr;</span>
                    <span>Daftar Hasil</span>
                </a>

                <div class="an-toolbar-actions">
                    @if (
                        !$attemptHistorySummary['is_best'] &&
                            $attemptHistorySummary['best_attempt_id'] &&
                            $attemptHistorySummary['best_attempt_id'] != $attempt->id)
                        <a href="{{ route('dashboard.analysis', $attemptHistorySummary['best_attempt_id']) }}"
                            class="an-btn-subtle js-confirm-attempt"
                            data-attempt-num="{{ $attemptHistorySummary['best_attempt_number'] }}"
                            data-attempt-score="{{ $attemptHistorySummary['best_score'] }}"
                            data-attempt-passed="{{ $attemptHistorySummary['best_attempt_passed'] ? '1' : '0' }}"
                            data-attempt-date="{{ $attemptHistorySummary['best_attempt_date'] }}" data-attempt-best="1">
                            ★ Skor Terbaik ({{ $attemptHistorySummary['best_score'] }})
                        </a>
                    @endif

                    <a href="{{ route('cat.show', $attempt->tryout_id) }}" class="an-btn-outline js-confirm-retake"
                        data-tryout-title="{{ $attempt->tryout_title }}" data-duration="{{ $attempt->duration_minutes }}"
                        data-total-q="{{ $attempt->total_questions ?: $attemptMetrics['total_questions'] }}"
                        data-attempts-count="{{ $attemptHistorySummary['total_attempts'] }}">
                        ↻ Kerjakan Ulang
                    </a>
                </div>
            </div>

            <!-- Switcher 2 Tingkat (Tom Select) -->
            <div class="an-switcher-grid">
                <div class="an-sw-field">
                    <label for="tryout-select" class="an-sw-label">
                        <span>Tryout Dimiliki</span>
                        <small>{{ $ownedTryoutsCount }} tersedia</small>
                    </label>
                    <select id="tryout-select" class="an-sw-select" data-current-tryout="{{ $attempt->tryout_id }}"
                        placeholder="Pilih tryout..." aria-label="Pilih Tryout yang Dimiliki">
                        @foreach ($ownedTryoutGroups as $group)
                            <optgroup label="{{ $group->group_name }}">
                                @foreach ($group->tryouts as $to)
                                    @php
                                        $hasAttempts = (int) $to->attempts_count > 0 && !empty($to->latest_attempt_id);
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
                        <span>Riwayat Percobaan</span>
                        <small>{{ $currentTryoutAttempts->count() }} percobaan</small>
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

            <!-- Segmented Tab Navigation -->
            <nav class="an-tabs-bar" id="analysis-top-navbar" role="tablist">
                <button type="button" class="an-tab-btn active" data-an-tab="panel-overview" role="tab">
                    <span>Ringkasan Hasil</span>
                </button>
                <button type="button" class="an-tab-btn" data-an-tab="panel-questions" role="tab">
                    <span>Bedah Soal</span>
                    <span class="an-tab-count">{{ $questionLogs->count() }}</span>
                </button>
                <button type="button" class="an-tab-btn" data-an-tab="panel-competency" role="tab">
                    <span>Peta Bab</span>
                    <span class="an-tab-count">{{ $attemptTopics->count() }}</span>
                </button>
                <button type="button" class="an-tab-btn" data-an-tab="panel-timelog" role="tab">
                    <span>Audit Waktu</span>
                    @if ($attemptMetrics['overtime_count'] > 0)
                        <span class="an-tab-count is-warn">{{ $attemptMetrics['overtime_count'] }} OT</span>
                    @endif
                </button>
            </nav>
        </header>

        <!-- ===================================================================
                 TAB 1: RINGKASAN HASIL (SCORE SPOTLIGHT & FOKUS UTAMA)
                 =================================================================== -->
        <section class="an-tab-panel active" id="panel-overview">

            <!-- 1. HERO SCORE SPOTLIGHT -->
            <div class="an-hero-result {{ $attempt->is_passed ? 'is-pass' : 'is-fail' }}">
                <div class="an-hero-main">
                    <div class="an-hero-eyebrow">
                        <span class="an-verdict-pill {{ $attempt->is_passed ? 'pass' : 'fail' }}">
                            {{ $attempt->is_passed ? '✓ Lulus Passing Grade' : '✕ Belum Lulus Passing Grade' }}
                        </span>
                        <span class="an-hero-meta">
                            Percobaan #{{ $attemptHistorySummary['current_number'] }}
                            @if ($attemptHistorySummary['is_best'])
                                · <strong>Skor Tertinggi</strong>
                            @endif
                            · {{ $finishedLabel }}
                        </span>
                    </div>

                    <h1 class="an-hero-title">{{ $attempt->tryout_title }}</h1>

                    <div class="an-score-stage">
                        <div class="an-score-figure">
                            <span class="an-score-number">{{ $attempt->total_score }}</span>
                            <span class="an-score-unit">Poin</span>
                        </div>

                        @if (!is_null($attemptHistorySummary['score_diff']))
                            <span class="an-score-delta {{ $attemptHistorySummary['score_diff'] >= 0 ? 'up' : 'down' }}">
                                {{ $attemptHistorySummary['score_diff'] >= 0 ? '▲ +' : '▼ ' }}{{ $attemptHistorySummary['score_diff'] }}
                                dari percobaan sebelumnya
                            </span>
                        @endif
                    </div>

                    <div class="an-hero-cta-row">
                        <button type="button" class="an-btn-primary js-switch-tab" data-target-tab="panel-questions">
                            Mulai Bedah Soal &amp; Pembahasan &rarr;
                        </button>
                        @if ($attemptMetrics['total_wrong'] > 0)
                            <button type="button" class="an-btn-soft-danger js-open-filtered-questions"
                                data-filter="wrong">
                                Pelajari {{ $attemptMetrics['total_wrong'] }} Soal Salah
                            </button>
                        @endif
                    </div>
                </div>

                <!-- 3 Metrik Pendukung yang Bersih & Terbaca Cepat -->
                <div class="an-hero-stats">
                    <div class="an-stat-item">
                        <span class="an-stat-label">Ketepatan Jawaban</span>
                        <strong class="an-stat-val">{{ $attemptMetrics['accuracy'] }}%</strong>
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
                        <span class="an-stat-label">Kecepatan Pengerjaan</span>
                        <strong class="an-stat-val">{{ $attemptMetrics['avg_speed'] }} <small>dtk/soal</small></strong>
                        <span class="an-stat-sub">
                            Aktual {{ $attemptMetrics['total_time_minutes'] }} dari {{ $attempt->duration_minutes }} menit
                        </span>
                    </div>

                    <div class="an-stat-item">
                        <span class="an-stat-label">Catatan Evaluasi</span>
                        <strong class="an-stat-val">
                            {{ $attemptMetrics['overtime_count'] }} <small>Overtime</small>
                        </strong>
                        <span class="an-stat-sub">
                            {{ $attemptMetrics['doubtful_count'] }} ditandai ragu ·
                            @if ($attemptMetrics['overtime_count'] > 0)
                                <button type="button" class="an-inline-link js-open-filtered-questions"
                                    data-filter="overtime">Lihat soal lama</button>
                            @else
                                Tempo pengerjaan stabil
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            <!-- 2. CAPAIAN PER SUB-TES (PASSING GRADE) -->
            <div class="an-section-block">
                <div class="an-section-head">
                    <div>
                        <h3 class="an-section-title">Capaian per Sub-Tes</h3>
                        <p class="an-section-sub">Perbandingan skor per kategori terhadap ambang batas kelulusan (Passing
                            Grade)</p>
                    </div>
                </div>

                @if ($categoryBreakdown->count() > 0)
                    <div class="an-subtest-grid">
                        @foreach ($categoryBreakdown as $catItem)
                            <article class="an-subtest-card {{ $catItem->is_passed ? 'is-pass' : 'is-fail' }}">
                                <div class="an-st-top">
                                    <span class="an-cat-pill cat-{{ strtolower($catItem->category) }}">
                                        {{ $catItem->category }}
                                    </span>
                                    <span class="an-st-badge {{ $catItem->is_passed ? 'pass' : 'fail' }}">
                                        {{ $catItem->is_passed ? '✓ Lulus' : 'Kurang ' . abs($catItem->pg_diff) }}
                                    </span>
                                </div>

                                <div class="an-st-score-row">
                                    <strong>{{ $catItem->score_earned }}</strong>
                                    <span>/ PG {{ $catItem->passing_grade }}</span>
                                </div>

                                <div class="an-thin-bar">
                                    <div class="an-thin-fill {{ $catItem->is_passed ? 'fill-pass' : 'fill-fail' }}"
                                        style="width: {{ $catItem->percentage }}%"></div>
                                </div>

                                <div class="an-st-meta">
                                    <span>Benar {{ $catItem->correct_count }}/{{ $catItem->total_questions }}</span>
                                    <span>{{ $catItem->avg_time }} dtk/soal</span>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="an-card">
                        <p class="an-muted-note">Belum ada rincian kategori untuk sesi ini.</p>
                    </div>
                @endif
            </div>

            <!-- 3. DUA KARTU RINGKAS: SEBARAN BAB & RIWAYAT PERCOBAAN -->
            <div class="an-bottom-grid">
                <!-- Penguasaan Bab -->
                <div class="an-card">
                    <div class="an-card-top">
                        <div>
                            <h3 class="an-card-title">Penguasaan Materi Bab</h3>
                            <p class="an-card-sub">Distribusi dari {{ $attemptTopics->count() }} sub-bab yang diujikan</p>
                        </div>
                        <button type="button" class="an-text-btn js-switch-tab" data-target-tab="panel-competency">
                            Detail Bab &rarr;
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
                                    <small>Perlu Diperbaiki</small>
                                </div>
                            </div>
                        </div>
                    @else
                        <p class="an-muted-note">Belum ada pemetaan sub-bab pada percobaan ini.</p>
                    @endif
                </div>

                <!-- Riwayat Percobaan Tryout Ini -->
                <div class="an-card">
                    <div class="an-card-top">
                        <div>
                            <h3 class="an-card-title">Riwayat Percobaan</h3>
                            <p class="an-card-sub">
                                Tertinggi <strong>{{ $attemptHistorySummary['best_score'] }}</strong> ·
                                Rata-rata <strong>{{ $attemptHistorySummary['avg_score'] }}</strong> poin
                            </p>
                        </div>
                    </div>

                    <div class="an-history-list">
                        @foreach ($currentTryoutAttempts as $hist)
                            @php
                                $isCurrentHist = (int) $hist->id === (int) $attempt->id;
                                $histDate = $hist->finished_at
                                    ? \Carbon\Carbon::parse($hist->finished_at)->format('d M Y, H:i')
                                    : ($hist->started_at
                                        ? \Carbon\Carbon::parse($hist->started_at)->format('d M Y, H:i')
                                        : 'Selesai');
                            @endphp
                            <a href="{{ route('dashboard.analysis', $hist->id) }}"
                                class="an-hist-row {{ $isCurrentHist ? 'is-active' : 'js-confirm-attempt' }}"
                                @if (!$isCurrentHist) data-attempt-num="{{ $hist->attempt_number }}"
                                    data-attempt-score="{{ $hist->total_score }}"
                                    data-attempt-passed="{{ $hist->is_passed ? '1' : '0' }}"
                                    data-attempt-date="{{ $histDate }}"
                                    data-attempt-best="{{ $hist->is_best ? '1' : '0' }}" @endif>
                                <div class="an-hist-left">
                                    <span class="an-hist-idx">#{{ $hist->attempt_number }}</span>
                                    <div>
                                        <div class="an-hist-name">
                                            <strong>Percobaan #{{ $hist->attempt_number }}</strong>
                                            @if ($isCurrentHist)
                                                <span class="an-mini-tag tag-curr">Dibuka</span>
                                            @endif
                                            @if ($hist->is_best)
                                                <span class="an-mini-tag tag-best">★ Terbaik</span>
                                            @endif
                                        </div>
                                        <small>
                                            {{ $histDate }}
                                            @if (!is_null($hist->score_diff))
                                                · <em
                                                    class="{{ $hist->score_diff >= 0 ? 'c-emerald' : 'c-rose' }}">{{ $hist->score_diff >= 0 ? '+' : '' }}{{ $hist->score_diff }}</em>
                                            @endif
                                        </small>
                                    </div>
                                </div>

                                <div class="an-hist-right">
                                    <strong>{{ $hist->total_score }}</strong>
                                    <span class="an-status-dot {{ $hist->is_passed ? 'pass' : 'fail' }}"
                                        title="{{ $hist->is_passed ? 'Lulus PG' : 'Belum Lulus PG' }}"></span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        <!-- ===================================================================
                 TAB 2: BEDAH SOAL & PEMBAHASAN (BERSIH, TANPA DUPLIKASI OPSI)
                 =================================================================== -->
        <section class="an-tab-panel" id="panel-questions">
            @if ($questionLogs->count() > 0)
                <div class="an-q-layout">
                    <!-- Kolom Kiri: Konten Soal & Pembahasan -->
                    <div class="an-q-stage">
                        <div class="an-q-nav-bar">
                            <button type="button" class="an-nav-btn" id="btn-prev-q">
                                &larr; <span class="hide-xs">Sebelumnya</span>
                            </button>

                            <div class="an-q-counter">
                                <strong id="active-q-position">Soal 1 dari {{ $questionLogs->count() }}</strong>
                                <small class="kb-hint">Gunakan tombol ◀ ▶ di keyboard</small>
                            </div>

                            <button type="button" class="an-nav-btn is-primary" id="btn-next-q">
                                <span class="hide-xs">Selanjutnya</span> &rarr;
                            </button>
                        </div>

                        <div id="question-stage-deck">
                            @foreach ($questionLogs as $idx => $qLog)
                                <article class="an-q-card {{ $idx === 0 ? 'is-active' : '' }}"
                                    id="q-slide-{{ $qLog->display_number }}" data-q-index="{{ $idx }}"
                                    data-q-num="{{ $qLog->display_number }}" data-category="{{ $qLog->category }}"
                                    data-status="{{ $qLog->answer_status }}"
                                    data-overtime="{{ $qLog->is_overtime ? '1' : '0' }}"
                                    data-doubtful="{{ $qLog->is_doubtful ? '1' : '0' }}"
                                    data-search="{{ strtolower($qLog->question_text . ' ' . $qLog->chapter . ' ' . $qLog->sub_chapter . ' ' . $qLog->category) }}">

                                    <!-- Header Soal Ringkas -->
                                    <div class="an-qc-head">
                                        <div class="an-qc-left">
                                            <span class="an-q-num">Soal #{{ $qLog->display_number }}</span>
                                            <span
                                                class="an-cat-pill cat-{{ strtolower($qLog->category) }}">{{ $qLog->category }}</span>
                                            <span class="an-q-topic">{{ $qLog->sub_chapter }}</span>
                                        </div>

                                        <div class="an-qc-right">
                                            @if ($qLog->is_doubtful)
                                                <span class="an-chip-meta is-purple">🚩 Ragu</span>
                                            @endif
                                            <span class="an-chip-meta {{ $qLog->is_overtime ? 'is-rose' : '' }}">
                                                ⏱ {{ $qLog->time_spent_seconds }}s / {{ $qLog->ideal_time_seconds }}s
                                            </span>
                                            <span class="an-res-pill res-{{ $qLog->answer_status }}">
                                                @if ($qLog->answer_status === 'correct')
                                                    ✓ Benar (+{{ $qLog->score_earned }})
                                                @elseif ($qLog->answer_status === 'partial')
                                                    Parsial (+{{ $qLog->score_earned }}/{{ $qLog->max_weight }})
                                                @elseif ($qLog->answer_status === 'empty')
                                                    Kosong (0)
                                                @else
                                                    ✕ Salah ({{ $qLog->score_earned }})
                                                @endif
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Teks Soal -->
                                    <div class="an-qc-question">
                                        <div class="an-qc-text">{!! nl2br(e($qLog->question_text)) !!}</div>

                                        @if (!empty($qLog->question_image))
                                            <div class="an-qc-img-wrap">
                                                <img src="{{ $qLog->question_image }}"
                                                    alt="Gambar Soal #{{ $qLog->display_number }}"
                                                    class="an-zoomable-img"
                                                    data-img-title="Gambar Soal #{{ $qLog->display_number }}">
                                                <span>Klik gambar untuk memperbesar</span>
                                            </div>
                                        @endif
                                    </div>

                                    <!-- Ringkasan 1 Baris: Pilihan Anda vs Kunci (Tanpa Duplikasi Teks) -->
                                    <div class="an-answer-strip">
                                        <div class="an-strip-item">
                                            <small>Pilihan Anda</small>
                                            <strong
                                                class="{{ $qLog->answer_status === 'correct' ? 'c-emerald' : ($qLog->answer_status === 'partial' ? 'c-amber' : 'c-rose') }}">
                                                @if ($qLog->selected_option)
                                                    Opsi {{ $qLog->selected_option->option_label }}
                                                    (+{{ $qLog->selected_option->score_weight }} Poin)
                                                @else
                                                    Tidak Dijawab (0 Poin)
                                                @endif
                                            </strong>
                                        </div>
                                        <span class="an-strip-div"></span>
                                        <div class="an-strip-item">
                                            <small>Kunci Jawaban</small>
                                            <strong class="c-primary">
                                                @if ($qLog->correct_option)
                                                    Opsi {{ $qLog->correct_option->option_label }}
                                                    (+{{ $qLog->correct_option->score_weight }} Poin)
                                                @else
                                                    Belum tersedia
                                                @endif
                                            </strong>
                                        </div>
                                    </div>

                                    <!-- Daftar Opsi A - E -->
                                    <div class="an-opt-list">
                                        @foreach ($qLog->options as $opt)
                                            @php
                                                $isPicked = $qLog->selected_option_id == $opt->id;
                                                $isKey = $qLog->correct_option && $qLog->correct_option->id == $opt->id;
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
                                                    <div class="an-opt-txt">{{ $opt->option_text }}</div>
                                                    @if (!empty($opt->option_image))
                                                        <div class="an-opt-img">
                                                            <img src="{{ $opt->option_image }}"
                                                                alt="Opsi {{ $opt->option_label }}"
                                                                class="an-zoomable-img"
                                                                data-img-title="Soal #{{ $qLog->display_number }} - Opsi {{ $opt->option_label }}">
                                                        </div>
                                                    @endif
                                                </div>

                                                <div class="an-opt-meta">
                                                    <span
                                                        class="an-opt-pt {{ $opt->score_weight >= $qLog->max_weight ? 'is-max' : ($opt->score_weight > 0 ? 'is-mid' : '') }}">
                                                        +{{ $opt->score_weight }}
                                                    </span>
                                                    @if ($isPicked)
                                                        <span
                                                            class="an-opt-tag {{ $isKey ? 'tag-ok' : ($isPartial ? 'tag-mid' : 'tag-err') }}">
                                                            Pilihan Anda
                                                        </span>
                                                    @endif
                                                    @if ($isKey)
                                                        <span class="an-opt-tag tag-key">Kunci</span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    <!-- Pembahasan Soal -->
                                    <div class="an-discussion-box">
                                        <div class="an-disc-head">
                                            <div>
                                                <h4>Pembahasan Soal #{{ $qLog->display_number }}</h4>
                                                <small>{{ $qLog->chapter }} &rsaquo; {{ $qLog->sub_chapter }}</small>
                                            </div>
                                            <div class="an-disc-actions">
                                                @if (!empty($qLog->discussion_video_url))
                                                    <button type="button" class="an-btn-disc-vid trigger-disc-video"
                                                        data-video-url="{{ $qLog->discussion_video_url }}"
                                                        data-video-title="Pembahasan Soal #{{ $qLog->display_number }} ({{ $qLog->sub_chapter }})">
                                                        ▶ Video
                                                    </button>
                                                @endif
                                                <button type="button" class="an-btn-disc-copy an-btn-copy"
                                                    data-copy-target="disc-content-{{ $qLog->display_number }}">
                                                    Salin
                                                </button>
                                            </div>
                                        </div>

                                        <div class="an-disc-body" id="disc-content-{{ $qLog->display_number }}">
                                            @if (!empty($qLog->discussion_text))
                                                {!! nl2br(e($qLog->discussion_text)) !!}
                                            @else
                                                <p>
                                                    Berdasarkan konsep <strong>{{ $qLog->chapter }}
                                                        ({{ $qLog->sub_chapter }})</strong>,
                                                    jawaban dengan bobot tertinggi (+{{ $qLog->max_weight }} Poin) adalah
                                                    <strong>Opsi
                                                        {{ $qLog->correct_option->option_label ?? '-' }}</strong>:
                                                    <em>"{{ $qLog->correct_option->option_text ?? '-' }}"</em>.
                                                </p>
                                            @endif
                                        </div>

                                        @if (!empty($qLog->discussion_image))
                                            <div class="an-disc-img">
                                                <img src="{{ $qLog->discussion_image }}"
                                                    alt="Ilustrasi Pembahasan #{{ $qLog->display_number }}"
                                                    class="an-zoomable-img"
                                                    data-img-title="Ilustrasi Pembahasan Soal #{{ $qLog->display_number }}">
                                            </div>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>

                        <div class="an-empty-state" id="q-filter-empty" style="display: none;">
                            <h4>Tidak ada soal yang sesuai filter</h4>
                            <p>Ubah filter atau hapus kata kunci pencarian untuk menampilkan soal kembali.</p>
                            <button type="button" class="an-btn-outline" id="btn-reset-q-filter">Reset Filter</button>
                        </div>
                    </div>

                    <!-- Kolom Kanan: Sidebar Navigasi Nomor Soal -->
                    <aside class="an-q-sidebar">
                        <div class="an-card an-side-panel">
                            <h4 class="an-side-title">Navigasi Nomor Soal</h4>

                            <input type="text" id="q-search-input" class="an-search-input"
                                placeholder="Cari kata kunci soal atau bab...">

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
                                    <button type="button" class="an-pill" data-q-filter="overtime">Overtime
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

        <!-- ===================================================================
                 TAB 3: PETA KOMPETENSI BAB & REKOMENDASI MATERI
                 =================================================================== -->
        <section class="an-tab-panel" id="panel-competency">
            <div class="an-card">
                <div class="an-card-top an-wrap-head">
                    <div>
                        <h3 class="an-card-title">Peta Penguasaan Sub-Bab</h3>
                        <p class="an-card-sub">
                            Diurutkan dari yang paling membutuhkan perbaikan terlebih dahulu
                        </p>
                    </div>

                    <div class="an-pill-row" id="comp-status-filters">
                        <button type="button" class="an-pill active" data-comp-filter="all">
                            Semua ({{ $attemptTopics->count() }})
                        </button>
                        <button type="button" class="an-pill" data-comp-filter="lemah">
                            Perlu Diperbaiki ({{ $attemptMetrics['lemah_count'] }})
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
                                        Rata-rata Akurasi <strong>{{ $catGroup->avg_accuracy }}%</strong> ·
                                        {{ $catGroup->topics->count() }} Sub-Bab
                                    </span>
                                </div>

                                <div class="an-comp-grid">
                                    @foreach ($catGroup->topics as $diag)
                                        @php $stClass = strtolower($diag->status_label); @endphp
                                        <div class="an-comp-card" data-comp-status="{{ $stClass }}">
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
                                                    ({{ $diag->total_correct }}/{{ $diag->total_answered }})</span>
                                                <span>{{ number_format($diag->avg_time_seconds, 0) }} dtk/soal</span>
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

            @if ($recommendedMaterials->count() > 0)
                <div class="an-card" style="margin-top: 16px;">
                    <div class="an-card-top">
                        <div>
                            <h3 class="an-card-title">Rekomendasi Video Penguatan</h3>
                            <p class="an-card-sub">Dipilih otomatis untuk sub-bab yang masih perlu ditingkatkan</p>
                        </div>
                        <a href="{{ route('dashboard.materials') }}" class="an-text-btn">Semua Materi &rarr;</a>
                    </div>

                    <div class="an-video-grid">
                        @foreach ($recommendedMaterials as $mat)
                            <div class="an-video-card">
                                <div>
                                    <span class="an-vid-tag">{{ $mat->subject_name }} · {{ $mat->topic_name }}</span>
                                    <h4>{{ $mat->title }}</h4>
                                    <p>{{ $mat->instructor_name ?? 'Mentor Forecasting Academy' }}</p>
                                </div>
                                <button type="button" class="an-btn-outline an-btn-block trigger-disc-video"
                                    data-video-url="{{ $mat->content_url ?? '' }}"
                                    data-video-title="{{ $mat->title }}">
                                    ▶ Tonton Video
                                </button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>

        <!-- ===================================================================
                 TAB 4: AUDIT KECEPATAN WAKTU
                 =================================================================== -->
        <section class="an-tab-panel" id="panel-timelog">
            <div class="an-card">
                <div class="an-card-top an-wrap-head">
                    <div>
                        <h3 class="an-card-title">Audit Kecepatan per Butir Soal</h3>
                        <p class="an-card-sub">Klik <strong>Bedah</strong> untuk membuka soal &amp; pembahasannya secara
                            langsung</p>
                    </div>

                    <div class="an-log-filters">
                        @if ($questionCategories->count() > 1)
                            <div class="an-pill-row" id="log-cat-filters">
                                <button type="button" class="an-pill active" data-log-cat="all">Semua Sub-Tes</button>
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
                                ({{ $questionLogs->count() - $attemptMetrics['overtime_count'] }})</button>
                        </div>
                    </div>
                </div>

                @if ($questionLogs->count() > 0)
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
                                    <th>Evaluasi</th>
                                    <th>Hasil</th>
                                    <th></th>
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
                                        <td class="an-td-clip">
                                            {{ \Illuminate\Support\Str::limit($log->question_text, 54) }}</td>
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
                                            <strong>{{ $log->time_spent_seconds }}s</strong>
                                            <div class="an-td-sub">Ideal {{ $log->ideal_time_seconds }}s ·
                                                {{ $log->visit_count }}x</div>
                                        </td>
                                        <td>
                                            <span
                                                class="an-st-pill {{ $log->is_overtime ? 'pill-lemah' : 'pill-unggul' }}">
                                                {{ $log->is_overtime ? '+' . ($log->time_spent_seconds - $log->ideal_time_seconds) . 's OT' : 'Ideal' }}
                                            </span>
                                        </td>
                                        <td>
                                            <span
                                                class="an-st-pill {{ $log->is_answer_correct ? 'pill-unggul' : ($log->is_partial ? 'pill-cukup' : 'pill-lemah') }}">
                                                {{ $log->is_answer_correct ? 'Benar' : ($log->is_partial ? 'Parsial ' . $log->score_earned . 'p' : 'Salah') }}
                                            </span>
                                        </td>
                                        <td>
                                            <button type="button" class="an-btn-row js-inspect-question"
                                                data-inspect-index="{{ $idx }}">
                                                Bedah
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

    <!-- Payload JSON Terstruktur untuk Tom Select -->
    <script id="an-switcher-data" type="application/json">@json($switcherData)</script>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <script src="{{ asset('assets-dashboard/js/pages/analysis.js') }}"></script>
@endpush

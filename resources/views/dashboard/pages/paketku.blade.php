@extends('dashboard.layouts.frame-peserta')

@section('title', 'Paketku')
@section('breadcrumb', 'Paketku')
@section('page_title', 'Paketku')
@section('show_search', true)
@section('search_placeholder', 'Pencarian')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @php
        $paketkuCssRel = 'assets-dashboard/css/pages/paketku.css';
        $paketkuCssPath = public_path($paketkuCssRel);
        $paketkuCssVer = is_file($paketkuCssPath) ? (filemtime($paketkuCssPath) ?: '20261227-2') : '20261227-2';
    @endphp
    <link rel="stylesheet" href="{{ asset($paketkuCssRel) }}?v={{ $paketkuCssVer }}">
@endpush

@section('content')
    @php
        $catalogUrl = \Illuminate\Support\Facades\Route::has('dashboard.packages')
            ? route('dashboard.packages')
            : url('/dashboard/paket');

        $hasStreamRoute = \Illuminate\Support\Facades\Route::has('dashboard.materials.stream');
        $wmUser = auth()->user();
        $watermarkLabel = trim(($wmUser->name ?? 'Peserta') . ' • ' . ($wmUser->email ?? 'ID-' . ($wmUser->id ?? '0')));

        // Helper Parser [tanggal] (contoh: [22122026] Zoom Numerik)
        $idDays = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $idMonths = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];
        $idMonthsShort = [
            1 => 'JAN',
            2 => 'FEB',
            3 => 'MAR',
            4 => 'APR',
            5 => 'MEI',
            6 => 'JUN',
            7 => 'JUL',
            8 => 'AGU',
            9 => 'SEP',
            10 => 'OKT',
            11 => 'NOV',
            12 => 'DES',
        ];

        $parseClassDate = function (?string $rawTitle) use ($idDays, $idMonths, $idMonthsShort): ?array {
            $raw = trim((string) $rawTitle);
            $day = 0;
            $month = 0;
            $year = 0;
            $cleanTitle = '';

            if (preg_match('/^\[\s*(\d{2})[-\/\.]?(\d{2})[-\/\.]?(\d{4})\s*\]\s*(.+)$/u', $raw, $m)) {
                $day = (int) $m[1];
                $month = (int) $m[2];
                $year = (int) $m[3];
                $cleanTitle = trim($m[4]);
            } elseif (preg_match('/^\[\s*(\d{4})[-\/\.]?(\d{2})[-\/\.]?(\d{2})\s*\]\s*(.+)$/u', $raw, $m)) {
                $year = (int) $m[1];
                $month = (int) $m[2];
                $day = (int) $m[3];
                $cleanTitle = trim($m[4]);
            } else {
                return null;
            }

            if (!checkdate($month, $day, $year)) {
                return null;
            }

            $ts = mktime(0, 0, 0, $month, $day, $year);
            $dayName = $idDays[(int) date('w', $ts)] ?? '';
            $monthName = $idMonths[$month] ?? '';
            $monthShort = $idMonthsShort[$month] ?? '';

            return [
                'sort_key' => sprintf('%04d%02d%02d', $year, $month, $day),
                'raw_code' => sprintf('%02d%02d%04d', $day, $month, $year),
                'day_num' => sprintf('%02d', $day),
                'month_short' => $monthShort,
                'year' => (string) $year,
                'label_full' => trim("{$dayName}, {$day} {$monthName} {$year}"),
                'clean_title' => $cleanTitle !== '' ? $cleanTitle : $raw,
            ];
        };

        // Payload media terproteksi (Base64 agar URL tidak muncul langsung di DOM)
        $protectedMediaMap = [];
        foreach ($activePackages as $pkgItem) {
            foreach ($pkgItem->materials as $mItem) {
                $isPdf = strtolower((string) ($mItem->type ?? 'video')) !== 'video';
                $parsedMeta = $parseClassDate($mItem->title ?? '');
                $protectedMediaMap[(int) $mItem->id] = [
                    'id' => (int) $mItem->id,
                    'title' => $parsedMeta ? $parsedMeta['clean_title'] : (string) ($mItem->title ?? 'Materi Belajar'),
                    'kind' => $isPdf ? 'pdf' : 'video',
                    'category' => strtoupper((string) ($mItem->category ?? 'UMUM')),
                    'date_label' => $parsedMeta ? $parsedMeta['label_full'] : '',
                    'chapter' => (string) ($mItem->chapter ?? ''),
                    'sub_chapter' => (string) ($mItem->sub_chapter ?? ''),
                    'instructor' => (string) ($mItem->instructor_name ?? 'Tim Pengajar'),
                    'duration' => (string) ($mItem->duration_label ?? ''),
                    'src' => (string) ($mItem->content_url ?? ''),
                    'stream' => $hasStreamRoute ? route('dashboard.materials.stream', $mItem->id) : '',
                ];
            }
        }
        $protectedMediaBlob = base64_encode(
            json_encode($protectedMediaMap, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
        );
    @endphp

    <div class="pk-workspace">
        {{-- 1. TOOLBAR PENCARIAN & FILTER RINGKAS (SELECT2) --}}
        <div class="pk-toolbar">
            <div class="pk-search-box">
                <svg class="pk-search-ic" width="15" height="15" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <path d="m21 21-4.35-4.35" />
                </svg>
                <input type="text" id="pk-live-search" class="pk-search-input" placeholder="Pencarian"
                    autocomplete="off">
                <button type="button" id="pk-clear-search" class="pk-clear-btn" aria-label="Hapus pencarian"
                    style="display:none;">&times;</button>
            </div>

            <div class="pk-toolbar-right">
                @if (count($packageTypes) > 1)
                    <div class="pk-select-wrap">
                        <select id="pk-filter-type" class="pk-select2" aria-label="Filter Tipe Paket">
                            <option value="ALL">Semua Tipe</option>
                            @foreach ($packageTypes as $tKey => $tLabel)
                                <option value="{{ $tKey }}">{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" id="pk-filter-type" value="ALL">
                @endif

                @if ($activePackages->count() > 1)
                    <button type="button" id="pk-toggle-all-btn" class="pk-btn pk-btn-ghost" data-expanded="false"
                        onclick="toggleAllPaketCardsSmart()">
                        <span id="pk-toggle-all-label">Buka Semua</span>
                    </button>
                @endif

                <a href="{{ $catalogUrl }}" class="pk-btn pk-btn-primary">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.6" stroke-linecap="round" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    <span>Paket</span>
                </a>
            </div>
        </div>

        {{-- 2. DAFTAR PAKET AKTIF --}}
        @if ($activePackages->isEmpty())
            <div class="pk-empty-card">
                <div class="pk-empty-ic">📦</div>
                <h4>Belum Ada Paket Aktif</h4>
                <p>Aktifkan paket belajar untuk mulai tryout, kelas, dan mengakses materi video serta modul PDF.</p>
                <a href="{{ $catalogUrl }}" class="pk-btn pk-btn-primary">Lihat Katalog Paket</a>
            </div>
        @else
            <div class="pk-cards-stack" id="pk-cards-container">
                @foreach ($activePackages as $idx => $pkg)
                    @php
                        $isFocused = $focusPackageId ? (string) $focusPackageId === (string) $pkg->id : $idx === 0;

                        $pkgThemeIndex = $idx % 5;

                        // Pisahkan item bertanggal [tanggal] ke Tab "Kelas" vs item reguler
                        $classGroupsRaw = [];
                        $regularTryouts = collect();
                        $regularVideos = collect();
                        $regularPdfs = collect();

                        foreach ($pkg->tryouts as $toItem) {
                            $parsed = $parseClassDate($toItem->title ?? '');
                            if ($parsed) {
                                $k = $parsed['sort_key'];
                                if (!isset($classGroupsRaw[$k])) {
                                    $classGroupsRaw[$k] = [
                                        'meta' => $parsed,
                                        'videos' => [],
                                        'pdfs' => [],
                                        'tryouts' => [],
                                    ];
                                }
                                $clonedTo = clone $toItem;
                                $clonedTo->display_title = $parsed['clean_title'];
                                $clonedTo->date_meta = $parsed;
                                $classGroupsRaw[$k]['tryouts'][] = $clonedTo;
                            } else {
                                $regularTryouts->push($toItem);
                            }
                        }

                        foreach ($pkg->materials as $mItem) {
                            $isVideo = strtolower((string) ($mItem->type ?? 'video')) === 'video';
                            $parsed = $parseClassDate($mItem->title ?? '');
                            if ($parsed) {
                                $k = $parsed['sort_key'];
                                if (!isset($classGroupsRaw[$k])) {
                                    $classGroupsRaw[$k] = [
                                        'meta' => $parsed,
                                        'videos' => [],
                                        'pdfs' => [],
                                        'tryouts' => [],
                                    ];
                                }
                                $clonedM = clone $mItem;
                                $clonedM->display_title = $parsed['clean_title'];
                                $clonedM->date_meta = $parsed;
                                if ($isVideo) {
                                    $classGroupsRaw[$k]['videos'][] = $clonedM;
                                } else {
                                    $classGroupsRaw[$k]['pdfs'][] = $clonedM;
                                }
                            } else {
                                if ($isVideo) {
                                    $regularVideos->push($mItem);
                                } else {
                                    $regularPdfs->push($mItem);
                                }
                            }
                        }

                        krsort($classGroupsRaw);
                        $classGroups = array_values($classGroupsRaw);

                        $classTotalItems = 0;
                        $classSearchExtra = [];
                        foreach ($classGroups as $cg) {
                            $classTotalItems += count($cg['videos']) + count($cg['pdfs']) + count($cg['tryouts']);
                            $classSearchExtra[] = $cg['meta']['raw_code'] . ' ' . $cg['meta']['label_full'];
                        }

                        $hasClasses = count($classGroups) > 0;
                        $hasTryouts = $regularTryouts->isNotEmpty();
                        $hasVideos = $regularVideos->isNotEmpty();
                        $hasPdfs = $regularPdfs->isNotEmpty();
                        $hasMentors = $pkg->mentors->isNotEmpty() || $pkg->private_sessions_count > 0;

                        $defaultTab = $hasTryouts
                            ? 'tryouts'
                            : ($hasClasses
                                ? 'kelas'
                                : ($hasVideos
                                    ? 'videos'
                                    : ($hasPdfs
                                        ? 'pdfs'
                                        : 'mentors')));

                        $tabCount =
                            ($hasTryouts ? 1 : 0) +
                            ($hasClasses ? 1 : 0) +
                            ($hasVideos ? 1 : 0) +
                            ($hasPdfs ? 1 : 0) +
                            ($hasMentors ? 1 : 0);

                        $pkgFullSearch = trim(
                            $pkg->search_haystack . ' ' . strtolower(implode(' ', $classSearchExtra)),
                        );
                    @endphp

                    <section class="pk-pkg-card pk-theme-{{ $pkgThemeIndex }} {{ $isFocused ? 'is-open' : '' }}"
                        id="paket-card-{{ $pkg->id }}" style="--pk-anim-delay: {{ min($idx * 65, 320) }}ms;"
                        data-pkg-id="{{ $pkg->id }}" data-pkg-type="{{ $pkg->type }}"
                        data-search="{{ $pkgFullSearch }}">

                        {{-- HEADER PAKET DENGAN GRADASI BERBEDA & ELEMEN VISUAL MENARIK --}}
                        <header class="pk-pkg-header" onclick="togglePaketCard({{ $pkg->id }})">
                            <span class="pk-hdr-orb pk-hdr-orb-1" aria-hidden="true"></span>
                            <span class="pk-hdr-orb pk-hdr-orb-2" aria-hidden="true"></span>
                            <span class="pk-hdr-grid" aria-hidden="true"></span>

                            <div class="pk-pkg-head-left">
                                <div class="pk-pkg-icon-tile" aria-hidden="true">
                                    @if ($hasClasses)
                                        🎓
                                    @elseif ($hasTryouts)
                                        🎯
                                    @elseif ($hasVideos)
                                        🎬
                                    @else
                                        📦
                                    @endif
                                </div>

                                <div class="pk-pkg-info">
                                    <div class="pk-pkg-badges">
                                        <span class="pk-type-badge">{{ $pkg->type_label }}</span>
                                        @if (!empty($pkg->badge_text))
                                            <span class="pk-star-badge">★ {{ $pkg->badge_text }}</span>
                                        @endif
                                    </div>

                                    <h2 class="pk-pkg-title">{{ $pkg->name }}</h2>

                                    @if (!empty($pkg->short_description))
                                        <p class="pk-pkg-desc">
                                            {{ \Illuminate\Support\Str::limit($pkg->short_description, 115) }}</p>
                                    @endif

                                    <div class="pk-pkg-metrics">
                                        @if ($hasClasses)
                                            <span class="pk-metric-chip">
                                                🎓 <b>{{ count($classGroups) }}</b> Sesi Kelas
                                            </span>
                                        @endif

                                        @if ($hasTryouts)
                                            <span class="pk-metric-chip">
                                                📝 <b>{{ $regularTryouts->count() }}</b> Tryout
                                            </span>
                                        @endif

                                        @if ($hasVideos)
                                            <span class="pk-metric-chip">
                                                🎬 <b>{{ $regularVideos->count() }}</b> Video
                                            </span>
                                        @endif

                                        @if ($hasPdfs)
                                            <span class="pk-metric-chip">
                                                📄 <b>{{ $regularPdfs->count() }}</b> PDF
                                            </span>
                                        @endif

                                        @if ($hasMentors)
                                            <span class="pk-metric-chip">
                                                👨‍🏫
                                                @if ($pkg->mentors->isNotEmpty())
                                                    <b>{{ $pkg->mentors->count() }}</b> Pengajar
                                                @else
                                                    Tim Pengajar
                                                @endif
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <div class="pk-pkg-head-right">
                                <span class="pk-toggle-pill">
                                    <span class="pk-tp-open">Tutup</span>
                                    <span class="pk-tp-closed">Buka Paket</span>
                                    <span class="pk-caret" aria-hidden="true">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2.6" stroke-linecap="round"
                                            stroke-linejoin="round">
                                            <path d="m6 9 6 6 6-6" />
                                        </svg>
                                    </span>
                                </span>
                            </div>
                        </header>

                        {{-- BODY PAKET --}}
                        <div class="pk-pkg-body">
                            {{-- TAB INTERNAL PAKET --}}
                            @if ($tabCount > 1)
                                <div class="pk-tabs-bar" role="tablist">
                                    @if ($hasTryouts)
                                        <button type="button"
                                            class="pk-tab {{ $defaultTab === 'tryouts' ? 'is-active' : '' }}"
                                            data-pkg-id="{{ $pkg->id }}" data-tab-target="tryouts"
                                            onclick="switchPaketTab({{ $pkg->id }}, 'tryouts', this)">
                                            <span>📝 Tryout &amp; Analisis</span>
                                            <span class="pk-tab-cnt">{{ $regularTryouts->count() }}</span>
                                        </button>
                                    @endif

                                    @if ($hasClasses)
                                        <button type="button"
                                            class="pk-tab {{ $defaultTab === 'kelas' ? 'is-active' : '' }}"
                                            data-pkg-id="{{ $pkg->id }}" data-tab-target="kelas"
                                            onclick="switchPaketTab({{ $pkg->id }}, 'kelas', this)">
                                            <span>🎓 Kelas</span>
                                            <span class="pk-tab-cnt">{{ $classTotalItems }}</span>
                                        </button>
                                    @endif

                                    @if ($hasVideos)
                                        <button type="button"
                                            class="pk-tab {{ $defaultTab === 'videos' ? 'is-active' : '' }}"
                                            data-pkg-id="{{ $pkg->id }}" data-tab-target="videos"
                                            onclick="switchPaketTab({{ $pkg->id }}, 'videos', this)">
                                            <span>🎬 Video Materi</span>
                                            <span class="pk-tab-cnt">{{ $regularVideos->count() }}</span>
                                        </button>
                                    @endif

                                    @if ($hasPdfs)
                                        <button type="button"
                                            class="pk-tab {{ $defaultTab === 'pdfs' ? 'is-active' : '' }}"
                                            data-pkg-id="{{ $pkg->id }}" data-tab-target="pdfs"
                                            onclick="switchPaketTab({{ $pkg->id }}, 'pdfs', this)">
                                            <span>📄 Modul PDF</span>
                                            <span class="pk-tab-cnt">{{ $regularPdfs->count() }}</span>
                                        </button>
                                    @endif

                                    @if ($hasMentors)
                                        <button type="button"
                                            class="pk-tab {{ $defaultTab === 'mentors' ? 'is-active' : '' }}"
                                            data-pkg-id="{{ $pkg->id }}" data-tab-target="mentors"
                                            onclick="switchPaketTab({{ $pkg->id }}, 'mentors', this)">
                                            <span>👨‍🏫 Informasi Pengajar</span>
                                            @if ($pkg->mentors->isNotEmpty())
                                                <span class="pk-tab-cnt">{{ $pkg->mentors->count() }}</span>
                                            @endif
                                        </button>
                                    @endif
                                </div>
                            @endif

                            {{-- PANEL 1: TRYOUT & ANALISIS (REGULER) --}}
                            @if ($hasTryouts)
                                <div class="pk-tab-panel {{ $defaultTab === 'tryouts' ? 'is-active' : '' }}"
                                    data-pkg-panel="{{ $pkg->id }}" data-tab-panel="tryouts">
                                    <div class="pk-to-grid">
                                        @foreach ($regularTryouts as $tIdx => $to)
                                            @php
                                                $statusCls = match ($to->status) {
                                                    'passed' => 'st-pass',
                                                    'failed' => 'st-fail',
                                                    default => 'st-idle',
                                                };
                                                $statusTxt = match ($to->status) {
                                                    'passed' => '✓ Lulus PG',
                                                    'failed' => '✕ Belum Lulus',
                                                    default => 'Belum Mulai',
                                                };
                                                $isFast =
                                                    $to->avg_time_seconds > 0 &&
                                                    $to->avg_time_seconds <= $to->avg_ideal_seconds;
                                            @endphp

                                            <article class="pk-to-card status-{{ $to->status }}"
                                                data-to-search="{{ $to->search_haystack }}">

                                                <div class="pk-to-top">
                                                    <div class="pk-to-tags">
                                                        <span class="pk-idx-tag">#{{ $tIdx + 1 }}</span>
                                                        <span class="pk-code-tag">{{ $to->code }}</span>
                                                        <span class="pk-info-tag">{{ $to->duration_minutes }}m</span>
                                                        @if ($to->total_questions > 0)
                                                            <span class="pk-info-tag">{{ $to->total_questions }}
                                                                soal</span>
                                                        @endif
                                                    </div>
                                                    <span
                                                        class="pk-verdict {{ $statusCls }}">{{ $statusTxt }}</span>
                                                </div>

                                                <h3 class="pk-to-title">{{ $to->title }}</h3>

                                                @if ($to->attempt_count > 0)
                                                    <div class="pk-to-score-band">
                                                        <div class="pk-score-main">
                                                            <small>Skor Terbaik</small>
                                                            <div class="pk-score-num-row">
                                                                <strong>{{ $to->best_score }}</strong>
                                                                @if (!is_null($to->score_delta))
                                                                    <span
                                                                        class="pk-delta {{ $to->score_delta >= 0 ? 'is-up' : 'is-down' }}">
                                                                        {{ $to->score_delta >= 0 ? '▲+' . $to->score_delta : '▼' . $to->score_delta }}
                                                                    </span>
                                                                @endif
                                                            </div>
                                                            <span>Akhir: {{ $to->latest_score }}
                                                                ({{ $to->attempt_count }}x)</span>
                                                        </div>

                                                        <div class="pk-score-minis">
                                                            <div class="pk-mini-stat">
                                                                <small>Akurasi</small>
                                                                <strong>{{ $to->accuracy_pct }}%</strong>
                                                                <span>{{ $to->total_correct }}/{{ $to->total_answered }}</span>
                                                            </div>
                                                            <div class="pk-mini-stat">
                                                                <small>Tempo</small>
                                                                <strong
                                                                    class="{{ $isFast ? 'c-emerald' : 'c-amber' }}">{{ $to->avg_time_seconds }}d</strong>
                                                                <span>Ideal {{ $to->avg_ideal_seconds }}d</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @else
                                                    <div class="pk-to-ready-box">
                                                        <span class="pk-ready-dot"></span>
                                                        <span>Siap dikerjakan · Analisis skor &amp; topik muncul setelah
                                                            selesai</span>
                                                    </div>
                                                @endif

                                                @if (!empty($to->category_breakdown))
                                                    <div class="pk-pg-panel">
                                                        @foreach ($to->category_breakdown as $cb)
                                                            @php
                                                                $catSlug = strtolower($cb->category);
                                                                $fillCls =
                                                                    $to->attempt_count === 0
                                                                        ? 'is-idle'
                                                                        : ($cb->is_passed
                                                                            ? 'is-ok'
                                                                            : 'is-fail');
                                                            @endphp
                                                            <div class="pk-pg-row">
                                                                <div class="pk-pg-meta">
                                                                    <div class="pk-pg-left">
                                                                        <span
                                                                            class="pk-cat-pill cat-{{ $catSlug }}">{{ $cb->category }}</span>
                                                                        <small>{{ $cb->display_quota }} soal</small>
                                                                    </div>
                                                                    <div class="pk-pg-right">
                                                                        @if ($to->attempt_count > 0)
                                                                            <strong>{{ $cb->score_earned }}</strong>
                                                                            <small>/ PG {{ $cb->passing_grade }}</small>
                                                                            <span
                                                                                class="pk-gap {{ $cb->is_passed ? 'is-ok' : 'is-fail' }}">
                                                                                {{ $cb->is_passed ? '+' . $cb->gap_pg : $cb->gap_pg }}
                                                                            </span>
                                                                        @else
                                                                            <small>Target PG
                                                                                <b>{{ $cb->passing_grade }}</b></small>
                                                                        @endif
                                                                    </div>
                                                                </div>
                                                                <div class="pk-pg-track">
                                                                    <div class="pk-pg-fill {{ $fillCls }}"
                                                                        style="width: {{ $to->attempt_count > 0 ? $cb->pct : 0 }}%">
                                                                    </div>
                                                                    @if ($cb->pg_marker_pct > 0 && $cb->pg_marker_pct < 100)
                                                                        <span class="pk-pg-mark"
                                                                            style="left: {{ $cb->pg_marker_pct }}%"
                                                                            title="Batas PG {{ $cb->passing_grade }}"></span>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @endif

                                                @if ($to->attempt_count > 0 && ($to->strongest_topic || $to->weakest_topic))
                                                    <div class="pk-insights">
                                                        @if ($to->strongest_topic)
                                                            <span class="pk-ins is-strong" title="Sub-topik terkuat">
                                                                💪
                                                                {{ \Illuminate\Support\Str::limit($to->strongest_topic->topic_name, 20) }}
                                                                <b>{{ $to->strongest_topic->accuracy_pct }}%</b>
                                                            </span>
                                                        @endif
                                                        @if ($to->weakest_topic)
                                                            <span class="pk-ins is-weak" title="Prioritas latihan">
                                                                🔥
                                                                {{ \Illuminate\Support\Str::limit($to->weakest_topic->topic_name, 20) }}
                                                                <b>{{ $to->weakest_topic->accuracy_pct }}%</b>
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif

                                                <div class="pk-to-actions">
                                                    @if ($to->attempt_count > 0)
                                                        <button type="button" class="pk-btn pk-btn-soft-indigo"
                                                            onclick="openTryoutAnalysisModal({{ $to->id }})">
                                                            <span>Ringkasan</span>
                                                        </button>
                                                        <a href="{{ $to->latest_analysis_url }}"
                                                            class="pk-btn pk-btn-ghost">
                                                            <span>Pembahasan</span>
                                                        </a>
                                                        <a href="{{ $to->cat_url }}" class="pk-btn pk-btn-primary">
                                                            <span>Ulangi</span>
                                                        </a>
                                                    @else
                                                        <a href="{{ $to->cat_url }}"
                                                            class="pk-btn pk-btn-primary pk-btn-block">
                                                            <span>Mulai Tryout</span>
                                                            <svg width="14" height="14" viewBox="0 0 24 24"
                                                                fill="none" stroke="currentColor" stroke-width="2.5"
                                                                stroke-linecap="round" stroke-linejoin="round"
                                                                aria-hidden="true">
                                                                <path d="M5 12h14M12 5l7 7-7 7" />
                                                            </svg>
                                                        </a>
                                                    @endif
                                                </div>
                                            </article>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            {{-- PANEL 2: TAB KELAS (HEADER TANGGAL BERGRADASI) --}}
                            @if ($hasClasses)
                                <div class="pk-tab-panel {{ $defaultTab === 'kelas' ? 'is-active' : '' }}"
                                    data-pkg-panel="{{ $pkg->id }}" data-tab-panel="kelas">
                                    <div class="pk-class-stack">
                                        @foreach ($classGroups as $cgIdx => $cg)
                                            @php
                                                $cgMeta = $cg['meta'];
                                                $cgVideos = $cg['videos'];
                                                $cgPdfs = $cg['pdfs'];
                                                $cgTryouts = $cg['tryouts'];
                                                $cgDateText = strtolower(
                                                    $cgMeta['raw_code'] .
                                                        ' ' .
                                                        $cgMeta['label_full'] .
                                                        ' ' .
                                                        $cgMeta['month_short'] .
                                                        ' ' .
                                                        $cgMeta['year'],
                                                );
                                                $cgTotalCnt = count($cgVideos) + count($cgPdfs) + count($cgTryouts);
                                                $cgDomId = "pk-cls-{$pkg->id}-{$cgMeta['sort_key']}";
                                                $cgThemeIdx = $cgIdx % 4;
                                            @endphp

                                            <div class="pk-class-group pk-ctheme-{{ $cgThemeIdx }} is-open"
                                                id="{{ $cgDomId }}" data-class-date-search="{{ $cgDateText }}">
                                                <div class="pk-class-head"
                                                    onclick="toggleClassDateGroup('{{ $cgDomId }}')">
                                                    <span class="pk-ch-glow" aria-hidden="true"></span>

                                                    <div class="pk-class-head-left">
                                                        <div class="pk-cal-badge" aria-hidden="true">
                                                            <span class="pk-cal-mon">{{ $cgMeta['month_short'] }}</span>
                                                            <strong class="pk-cal-day">{{ $cgMeta['day_num'] }}</strong>
                                                            <span class="pk-cal-yr">{{ $cgMeta['year'] }}</span>
                                                        </div>
                                                        <div class="pk-class-date-info">
                                                            <span class="pk-class-eyebrow">Sesi Kelas</span>
                                                            <h4>{{ $cgMeta['label_full'] }}</h4>
                                                            <div class="pk-class-counts">
                                                                @if (count($cgVideos) > 0)
                                                                    <span class="pk-cc-pill">🎬 {{ count($cgVideos) }}
                                                                        Video</span>
                                                                @endif
                                                                @if (count($cgPdfs) > 0)
                                                                    <span class="pk-cc-pill">📄 {{ count($cgPdfs) }}
                                                                        PDF</span>
                                                                @endif
                                                                @if (count($cgTryouts) > 0)
                                                                    <span class="pk-cc-pill">📝 {{ count($cgTryouts) }}
                                                                        Tryout</span>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div class="pk-class-head-right">
                                                        <span class="pk-class-total">{{ $cgTotalCnt }} materi</span>
                                                        <span class="pk-class-caret" aria-hidden="true">
                                                            <svg width="14" height="14" viewBox="0 0 24 24"
                                                                fill="none" stroke="currentColor" stroke-width="2.6"
                                                                stroke-linecap="round" stroke-linejoin="round">
                                                                <path d="m6 9 6 6 6-6" />
                                                            </svg>
                                                        </span>
                                                    </div>
                                                </div>

                                                <div class="pk-class-body">
                                                    @if (count($cgVideos) > 0 || count($cgPdfs) > 0)
                                                        <div class="pk-media-grid">
                                                            @foreach ($cgVideos as $vid)
                                                                @php
                                                                    $vidCatSlug = strtolower($vid->category);
                                                                    $vidSearch = strtolower(
                                                                        $vid->title .
                                                                            ' ' .
                                                                            $vid->display_title .
                                                                            ' ' .
                                                                            $cgDateText .
                                                                            ' ' .
                                                                            $vid->category .
                                                                            ' ' .
                                                                            $vid->chapter .
                                                                            ' ' .
                                                                            $vid->sub_chapter .
                                                                            ' ' .
                                                                            $vid->instructor_name .
                                                                            ' video kelas',
                                                                    );
                                                                @endphp
                                                                <article class="pk-media-card pk-video-card"
                                                                    data-media-search="{{ $vidSearch }}"
                                                                    onclick="openProtectedMedia({{ $vid->id }})">
                                                                    <div class="pk-media-cover is-video">
                                                                        <div class="pk-mc-top">
                                                                            <span
                                                                                class="pk-cat-pill cat-{{ $vidCatSlug }}">{{ $vid->category }}</span>
                                                                            <span class="pk-mc-badge">🎬
                                                                                {{ $vid->duration_label }}</span>
                                                                        </div>

                                                                        <div class="pk-play-orb" aria-hidden="true">
                                                                            <svg width="22" height="22"
                                                                                viewBox="0 0 24 24" fill="currentColor">
                                                                                <path d="M8 5.14v14l11-7-11-7z" />
                                                                            </svg>
                                                                        </div>

                                                                        <div class="pk-mc-bottom">
                                                                            <span class="pk-mc-seq">Video Kelas</span>
                                                                        </div>
                                                                    </div>

                                                                    <div class="pk-media-body">
                                                                        <h4 class="pk-media-title">
                                                                            {{ $vid->display_title }}</h4>
                                                                        @if (!empty($vid->chapter) || !empty($vid->sub_chapter))
                                                                            <p class="pk-media-sub">
                                                                                {{ $vid->chapter }}@if (!empty($vid->chapter) && !empty($vid->sub_chapter))
                                                                                    ›
                                                                                @endif
                                                                                {{ $vid->sub_chapter }}
                                                                            </p>
                                                                        @endif

                                                                        <div class="pk-media-foot">
                                                                            <span class="pk-media-author">
                                                                                <i class="pk-author-dot"></i>
                                                                                {{ $vid->instructor_name }}
                                                                            </span>
                                                                            <button type="button"
                                                                                class="pk-btn pk-btn-primary pk-btn-sm"
                                                                                onclick="event.stopPropagation(); openProtectedMedia({{ $vid->id }})">
                                                                                <svg width="12" height="12"
                                                                                    viewBox="0 0 24 24"
                                                                                    fill="currentColor"
                                                                                    aria-hidden="true">
                                                                                    <path d="M8 5v14l11-7z" />
                                                                                </svg>
                                                                                <span>Putar</span>
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                </article>
                                                            @endforeach

                                                            @foreach ($cgPdfs as $pdf)
                                                                @php
                                                                    $pdfCatSlug = strtolower($pdf->category);
                                                                    $pdfSearch = strtolower(
                                                                        $pdf->title .
                                                                            ' ' .
                                                                            $pdf->display_title .
                                                                            ' ' .
                                                                            $cgDateText .
                                                                            ' ' .
                                                                            $pdf->category .
                                                                            ' ' .
                                                                            $pdf->chapter .
                                                                            ' ' .
                                                                            $pdf->sub_chapter .
                                                                            ' ' .
                                                                            $pdf->instructor_name .
                                                                            ' pdf modul kelas',
                                                                    );
                                                                @endphp
                                                                <article class="pk-media-card pk-pdf-card"
                                                                    data-media-search="{{ $pdfSearch }}"
                                                                    onclick="openProtectedMedia({{ $pdf->id }})">
                                                                    <div class="pk-media-cover is-pdf">
                                                                        <div class="pk-mc-top">
                                                                            <span
                                                                                class="pk-cat-pill cat-{{ $pdfCatSlug }}">{{ $pdf->category }}</span>
                                                                            <span
                                                                                class="pk-mc-badge is-pdf-badge">PDF</span>
                                                                        </div>

                                                                        <div class="pk-pdf-sheet" aria-hidden="true">
                                                                            <svg width="26" height="26"
                                                                                viewBox="0 0 24 24" fill="none"
                                                                                stroke="currentColor" stroke-width="2"
                                                                                stroke-linecap="round"
                                                                                stroke-linejoin="round">
                                                                                <path
                                                                                    d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                                                                <polyline points="14 2 14 8 20 8" />
                                                                                <line x1="16" y1="13"
                                                                                    x2="8" y2="13" />
                                                                                <line x1="16" y1="17"
                                                                                    x2="8" y2="17" />
                                                                                <polyline points="10 9 9 9 8 9" />
                                                                            </svg>
                                                                        </div>

                                                                        <div class="pk-mc-bottom">
                                                                            <span class="pk-mc-seq">Modul Kelas</span>
                                                                        </div>
                                                                    </div>

                                                                    <div class="pk-media-body">
                                                                        <h4 class="pk-media-title">
                                                                            {{ $pdf->display_title }}</h4>
                                                                        @if (!empty($pdf->chapter) || !empty($pdf->sub_chapter))
                                                                            <p class="pk-media-sub">
                                                                                {{ $pdf->chapter }}@if (!empty($pdf->chapter) && !empty($pdf->sub_chapter))
                                                                                    ›
                                                                                @endif
                                                                                {{ $pdf->sub_chapter }}
                                                                            </p>
                                                                        @endif

                                                                        <div class="pk-media-foot">
                                                                            <span class="pk-media-author">
                                                                                <i class="pk-author-dot is-rose"></i>
                                                                                {{ $pdf->instructor_name }}
                                                                            </span>
                                                                            <button type="button"
                                                                                class="pk-btn pk-btn-soft-rose pk-btn-sm"
                                                                                onclick="event.stopPropagation(); openProtectedMedia({{ $pdf->id }})">
                                                                                <span>Baca PDF</span>
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                </article>
                                                            @endforeach
                                                        </div>
                                                    @endif

                                                    @if (count($cgTryouts) > 0)
                                                        <div
                                                            class="pk-to-grid {{ count($cgVideos) > 0 || count($cgPdfs) > 0 ? 'pk-class-to-gap' : '' }}">
                                                            @foreach ($cgTryouts as $to)
                                                                @php
                                                                    $statusCls = match ($to->status) {
                                                                        'passed' => 'st-pass',
                                                                        'failed' => 'st-fail',
                                                                        default => 'st-idle',
                                                                    };
                                                                    $statusTxt = match ($to->status) {
                                                                        'passed' => '✓ Lulus PG',
                                                                        'failed' => '✕ Belum Lulus',
                                                                        default => 'Belum Mulai',
                                                                    };
                                                                    $isFast =
                                                                        $to->avg_time_seconds > 0 &&
                                                                        $to->avg_time_seconds <= $to->avg_ideal_seconds;
                                                                    $clsToSearch = strtolower(
                                                                        $to->search_haystack .
                                                                            ' ' .
                                                                            $cgDateText .
                                                                            ' tryout kelas',
                                                                    );
                                                                @endphp

                                                                <article class="pk-to-card status-{{ $to->status }}"
                                                                    data-to-search="{{ $clsToSearch }}">
                                                                    <div class="pk-to-top">
                                                                        <div class="pk-to-tags">
                                                                            <span
                                                                                class="pk-code-tag">{{ $to->code }}</span>
                                                                            <span
                                                                                class="pk-info-tag">{{ $to->duration_minutes }}m</span>
                                                                            @if ($to->total_questions > 0)
                                                                                <span
                                                                                    class="pk-info-tag">{{ $to->total_questions }}
                                                                                    soal</span>
                                                                            @endif
                                                                        </div>
                                                                        <span
                                                                            class="pk-verdict {{ $statusCls }}">{{ $statusTxt }}</span>
                                                                    </div>

                                                                    <h3 class="pk-to-title">{{ $to->display_title }}</h3>

                                                                    @if ($to->attempt_count > 0)
                                                                        <div class="pk-to-score-band">
                                                                            <div class="pk-score-main">
                                                                                <small>Skor Terbaik</small>
                                                                                <div class="pk-score-num-row">
                                                                                    <strong>{{ $to->best_score }}</strong>
                                                                                    @if (!is_null($to->score_delta))
                                                                                        <span
                                                                                            class="pk-delta {{ $to->score_delta >= 0 ? 'is-up' : 'is-down' }}">
                                                                                            {{ $to->score_delta >= 0 ? '▲+' . $to->score_delta : '▼' . $to->score_delta }}
                                                                                        </span>
                                                                                    @endif
                                                                                </div>
                                                                                <span>Akhir: {{ $to->latest_score }}
                                                                                    ({{ $to->attempt_count }}x)</span>
                                                                            </div>

                                                                            <div class="pk-score-minis">
                                                                                <div class="pk-mini-stat">
                                                                                    <small>Akurasi</small>
                                                                                    <strong>{{ $to->accuracy_pct }}%</strong>
                                                                                    <span>{{ $to->total_correct }}/{{ $to->total_answered }}</span>
                                                                                </div>
                                                                                <div class="pk-mini-stat">
                                                                                    <small>Tempo</small>
                                                                                    <strong
                                                                                        class="{{ $isFast ? 'c-emerald' : 'c-amber' }}">{{ $to->avg_time_seconds }}d</strong>
                                                                                    <span>Ideal
                                                                                        {{ $to->avg_ideal_seconds }}d</span>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    @else
                                                                        <div class="pk-to-ready-box">
                                                                            <span class="pk-ready-dot"></span>
                                                                            <span>Siap dikerjakan · Analisis muncul setelah
                                                                                selesai</span>
                                                                        </div>
                                                                    @endif

                                                                    @if (!empty($to->category_breakdown))
                                                                        <div class="pk-pg-panel">
                                                                            @foreach ($to->category_breakdown as $cb)
                                                                                @php
                                                                                    $catSlug = strtolower(
                                                                                        $cb->category,
                                                                                    );
                                                                                    $fillCls =
                                                                                        $to->attempt_count === 0
                                                                                            ? 'is-idle'
                                                                                            : ($cb->is_passed
                                                                                                ? 'is-ok'
                                                                                                : 'is-fail');
                                                                                @endphp
                                                                                <div class="pk-pg-row">
                                                                                    <div class="pk-pg-meta">
                                                                                        <div class="pk-pg-left">
                                                                                            <span
                                                                                                class="pk-cat-pill cat-{{ $catSlug }}">{{ $cb->category }}</span>
                                                                                            <small>{{ $cb->display_quota }}
                                                                                                soal</small>
                                                                                        </div>
                                                                                        <div class="pk-pg-right">
                                                                                            @if ($to->attempt_count > 0)
                                                                                                <strong>{{ $cb->score_earned }}</strong>
                                                                                                <small>/ PG
                                                                                                    {{ $cb->passing_grade }}</small>
                                                                                                <span
                                                                                                    class="pk-gap {{ $cb->is_passed ? 'is-ok' : 'is-fail' }}">
                                                                                                    {{ $cb->is_passed ? '+' . $cb->gap_pg : $cb->gap_pg }}
                                                                                                </span>
                                                                                            @else
                                                                                                <small>Target PG
                                                                                                    <b>{{ $cb->passing_grade }}</b></small>
                                                                                            @endif
                                                                                        </div>
                                                                                    </div>
                                                                                    <div class="pk-pg-track">
                                                                                        <div class="pk-pg-fill {{ $fillCls }}"
                                                                                            style="width: {{ $to->attempt_count > 0 ? $cb->pct : 0 }}%">
                                                                                        </div>
                                                                                        @if ($cb->pg_marker_pct > 0 && $cb->pg_marker_pct < 100)
                                                                                            <span class="pk-pg-mark"
                                                                                                style="left: {{ $cb->pg_marker_pct }}%"
                                                                                                title="Batas PG {{ $cb->passing_grade }}"></span>
                                                                                        @endif
                                                                                    </div>
                                                                                </div>
                                                                            @endforeach
                                                                        </div>
                                                                    @endif

                                                                    <div class="pk-to-actions">
                                                                        @if ($to->attempt_count > 0)
                                                                            <button type="button"
                                                                                class="pk-btn pk-btn-soft-indigo"
                                                                                onclick="openTryoutAnalysisModal({{ $to->id }})">
                                                                                <span>Ringkasan</span>
                                                                            </button>
                                                                            <a href="{{ $to->latest_analysis_url }}"
                                                                                class="pk-btn pk-btn-ghost">
                                                                                <span>Pembahasan</span>
                                                                            </a>
                                                                            <a href="{{ $to->cat_url }}"
                                                                                class="pk-btn pk-btn-primary">
                                                                                <span>Ulangi</span>
                                                                            </a>
                                                                        @else
                                                                            <a href="{{ $to->cat_url }}"
                                                                                class="pk-btn pk-btn-primary pk-btn-block">
                                                                                <span>Mulai Tryout</span>
                                                                                <svg width="14" height="14"
                                                                                    viewBox="0 0 24 24" fill="none"
                                                                                    stroke="currentColor"
                                                                                    stroke-width="2.5"
                                                                                    stroke-linecap="round"
                                                                                    stroke-linejoin="round"
                                                                                    aria-hidden="true">
                                                                                    <path d="M5 12h14M12 5l7 7-7 7" />
                                                                                </svg>
                                                                            </a>
                                                                        @endif
                                                                    </div>
                                                                </article>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            {{-- PANEL 3: VIDEO MATERI (REGULER) --}}
                            @if ($hasVideos)
                                <div class="pk-tab-panel {{ $defaultTab === 'videos' ? 'is-active' : '' }}"
                                    data-pkg-panel="{{ $pkg->id }}" data-tab-panel="videos">
                                    <div class="pk-media-grid">
                                        @foreach ($regularVideos as $vIdx => $vid)
                                            @php
                                                $vidCatSlug = strtolower($vid->category);
                                                $vidSearch = strtolower(
                                                    $vid->title .
                                                        ' ' .
                                                        $vid->category .
                                                        ' ' .
                                                        $vid->chapter .
                                                        ' ' .
                                                        $vid->sub_chapter .
                                                        ' ' .
                                                        $vid->instructor_name .
                                                        ' video',
                                                );
                                            @endphp
                                            <article class="pk-media-card pk-video-card"
                                                data-media-search="{{ $vidSearch }}"
                                                onclick="openProtectedMedia({{ $vid->id }})">
                                                <div class="pk-media-cover is-video">
                                                    <div class="pk-mc-top">
                                                        <span
                                                            class="pk-cat-pill cat-{{ $vidCatSlug }}">{{ $vid->category }}</span>
                                                        <span class="pk-mc-badge">🎬 {{ $vid->duration_label }}</span>
                                                    </div>

                                                    <div class="pk-play-orb" aria-hidden="true">
                                                        <svg width="22" height="22" viewBox="0 0 24 24"
                                                            fill="currentColor">
                                                            <path d="M8 5.14v14l11-7-11-7z" />
                                                        </svg>
                                                    </div>

                                                    <div class="pk-mc-bottom">
                                                        <span class="pk-mc-seq">Video #{{ $vIdx + 1 }}</span>
                                                    </div>
                                                </div>

                                                <div class="pk-media-body">
                                                    <h4 class="pk-media-title">{{ $vid->title }}</h4>
                                                    @if (!empty($vid->chapter) || !empty($vid->sub_chapter))
                                                        <p class="pk-media-sub">
                                                            {{ $vid->chapter }}@if (!empty($vid->chapter) && !empty($vid->sub_chapter))
                                                                ›
                                                            @endif{{ $vid->sub_chapter }}
                                                        </p>
                                                    @endif

                                                    <div class="pk-media-foot">
                                                        <span class="pk-media-author">
                                                            <i class="pk-author-dot"></i>
                                                            {{ $vid->instructor_name }}
                                                        </span>
                                                        <button type="button" class="pk-btn pk-btn-primary pk-btn-sm"
                                                            onclick="event.stopPropagation(); openProtectedMedia({{ $vid->id }})">
                                                            <svg width="12" height="12" viewBox="0 0 24 24"
                                                                fill="currentColor" aria-hidden="true">
                                                                <path d="M8 5v14l11-7z" />
                                                            </svg>
                                                            <span>Putar</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </article>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            {{-- PANEL 4: MODUL PDF (REGULER) --}}
                            @if ($hasPdfs)
                                <div class="pk-tab-panel {{ $defaultTab === 'pdfs' ? 'is-active' : '' }}"
                                    data-pkg-panel="{{ $pkg->id }}" data-tab-panel="pdfs">
                                    <div class="pk-media-grid">
                                        @foreach ($regularPdfs as $pIdx => $pdf)
                                            @php
                                                $pdfCatSlug = strtolower($pdf->category);
                                                $pdfSearch = strtolower(
                                                    $pdf->title .
                                                        ' ' .
                                                        $pdf->category .
                                                        ' ' .
                                                        $pdf->chapter .
                                                        ' ' .
                                                        $pdf->sub_chapter .
                                                        ' ' .
                                                        $pdf->instructor_name .
                                                        ' pdf modul',
                                                );
                                            @endphp
                                            <article class="pk-media-card pk-pdf-card"
                                                data-media-search="{{ $pdfSearch }}"
                                                onclick="openProtectedMedia({{ $pdf->id }})">
                                                <div class="pk-media-cover is-pdf">
                                                    <div class="pk-mc-top">
                                                        <span
                                                            class="pk-cat-pill cat-{{ $pdfCatSlug }}">{{ $pdf->category }}</span>
                                                        <span class="pk-mc-badge is-pdf-badge">PDF</span>
                                                    </div>

                                                    <div class="pk-pdf-sheet" aria-hidden="true">
                                                        <svg width="26" height="26" viewBox="0 0 24 24"
                                                            fill="none" stroke="currentColor" stroke-width="2"
                                                            stroke-linecap="round" stroke-linejoin="round">
                                                            <path
                                                                d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                                            <polyline points="14 2 14 8 20 8" />
                                                            <line x1="16" y1="13" x2="8"
                                                                y2="13" />
                                                            <line x1="16" y1="17" x2="8"
                                                                y2="17" />
                                                            <polyline points="10 9 9 9 8 9" />
                                                        </svg>
                                                    </div>

                                                    <div class="pk-mc-bottom">
                                                        <span class="pk-mc-seq">Modul #{{ $pIdx + 1 }}</span>
                                                    </div>
                                                </div>

                                                <div class="pk-media-body">
                                                    <h4 class="pk-media-title">{{ $pdf->title }}</h4>
                                                    @if (!empty($pdf->chapter) || !empty($pdf->sub_chapter))
                                                        <p class="pk-media-sub">
                                                            {{ $pdf->chapter }}@if (!empty($pdf->chapter) && !empty($pdf->sub_chapter))
                                                                ›
                                                            @endif{{ $pdf->sub_chapter }}
                                                        </p>
                                                    @endif

                                                    <div class="pk-media-foot">
                                                        <span class="pk-media-author">
                                                            <i class="pk-author-dot is-rose"></i>
                                                            {{ $pdf->instructor_name }}
                                                        </span>
                                                        <button type="button" class="pk-btn pk-btn-soft-rose pk-btn-sm"
                                                            onclick="event.stopPropagation(); openProtectedMedia({{ $pdf->id }})">
                                                            <span>Baca PDF</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </article>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            {{-- PANEL 5: INFORMASI PENGAJAR --}}
                            @if ($hasMentors)
                                <div class="pk-tab-panel {{ $defaultTab === 'mentors' ? 'is-active' : '' }}"
                                    data-pkg-panel="{{ $pkg->id }}" data-tab-panel="mentors">
                                    <div class="pk-mentor-banner">
                                        <div>
                                            <strong>Tim Pengajar &amp; Pembimbing</strong>
                                            <p>Pengajar berpengalaman yang mendampingi pembelajaran dan pembahasan materi
                                                paket ini.</p>
                                        </div>
                                        @if ($pkg->mentors->isNotEmpty())
                                            <span class="pk-mentor-quota">{{ $pkg->mentors->count() }} Pengajar</span>
                                        @endif
                                    </div>

                                    <div class="pk-mentor-grid">
                                        @forelse ($pkg->mentors as $mentor)
                                            <div class="pk-mentor-card">
                                                <div class="pk-mentor-avatar">
                                                    {{ strtoupper(substr($mentor->name, 0, 1)) }}</div>
                                                <div class="pk-mentor-info">
                                                    <h4>{{ $mentor->name }}</h4>
                                                    <span class="pk-mentor-role">Pengajar &amp; Mentor Akademik</span>
                                                    @if (!empty($mentor->email))
                                                        <small>{{ $mentor->email }}</small>
                                                    @endif
                                                </div>
                                            </div>
                                        @empty
                                            <p class="pk-muted">Informasi pengajar akan segera diperbarui oleh admin.</p>
                                        @endforelse
                                    </div>
                                </div>
                            @endif
                        </div>
                    </section>
                @endforeach
            </div>

            {{-- EMPTY STATE SAAT FILTER KOSONG --}}
            <div class="pk-empty-card" id="pk-filter-empty" style="display:none;">
                <div class="pk-empty-ic">🔍</div>
                <h4>Tidak Ada Hasil</h4>
                <p>Coba kata kunci atau tipe paket lainnya.</p>
                <button type="button" class="pk-btn pk-btn-primary" onclick="resetPaketkuFilters()">
                    Reset Filter
                </button>
            </div>
        @endif
    </div>
@endsection

@section('modals')
    {{-- =====================================================================
         MODAL 1: RINGKASAN ANALISIS & RIWAYAT PER TRYOUT
         ===================================================================== --}}
    <div class="pk-modal-backdrop" id="pk-analysis-modal" aria-hidden="true">
        <div class="pk-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="pk-modal-title">
            <header class="pk-modal-head">
                <div class="pk-modal-head-info">
                    <div class="pk-modal-eyebrow">
                        <span class="pk-code-tag" id="pk-modal-code">TO</span>
                        <span class="pk-muted" id="pk-modal-meta">-</span>
                    </div>
                    <h3 id="pk-modal-title">Analisis Tryout</h3>
                </div>
                <button type="button" class="pk-close-btn" onclick="closeTryoutAnalysisModal()" aria-label="Tutup">
                    &times;
                </button>
            </header>

            <div class="pk-modal-body" id="pk-modal-body"></div>

            <footer class="pk-modal-foot">
                <a href="#" id="pk-modal-cat-link" class="pk-btn pk-btn-ghost">Kerjakan Ulang</a>
                <div class="pk-modal-foot-right">
                    <a href="#" id="pk-modal-full-link" class="pk-btn pk-btn-primary">Buka Pembahasan</a>
                    <button type="button" class="pk-btn pk-btn-ghost"
                        onclick="closeTryoutAnalysisModal()">Tutup</button>
                </div>
            </footer>
        </div>
    </div>

    {{-- =====================================================================
         MODAL 2: PROTECTED EMBED VIEWER (VIDEO & PDF + FULLSCREEN)
         ===================================================================== --}}
    <div class="pk-viewer-backdrop" id="pk-media-modal" aria-hidden="true">
        <div class="pk-viewer-dialog" id="pk-viewer-shell" role="dialog" aria-modal="true"
            aria-labelledby="pk-viewer-title">
            <header class="pk-viewer-head">
                <div class="pk-viewer-head-left">
                    <div class="pk-viewer-eyebrow">
                        <span class="pk-viewer-kind" id="pk-viewer-kind">VIDEO</span>
                        <span class="pk-viewer-cat" id="pk-viewer-cat">UMUM</span>
                    </div>
                    <h3 id="pk-viewer-title">Memuat Materi...</h3>
                </div>

                <div class="pk-viewer-actions">
                    <button type="button" class="pk-vbtn" id="pk-btn-fullscreen" onclick="toggleProtectedFullscreen()"
                        title="Layar Penuh">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path
                                d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3" />
                        </svg>
                        <span id="pk-fs-label">Layar Penuh</span>
                    </button>
                    <button type="button" class="pk-vbtn is-close" onclick="closeProtectedMedia()" aria-label="Tutup">
                        &times;
                    </button>
                </div>
            </header>

            <div class="pk-viewer-stage" id="pk-viewer-stage" oncontextmenu="return false;">
                <div class="pk-embed-mount" id="pk-embed-mount"></div>

                {{-- Watermark Dinamis --}}
                <div class="pk-wm-layer" id="pk-wm-layer" aria-hidden="true">
                    <div class="pk-wm-float" id="pk-wm-float"></div>
                    <div class="pk-wm-grid" id="pk-wm-grid"></div>
                </div>

                {{-- Tirai Privasi Anti-Screenshot / Anti-Rekam Layar --}}
                <div class="pk-privacy-curtain" id="pk-privacy-curtain" aria-hidden="true">
                    <div class="pk-curtain-box">
                        <div class="pk-curtain-ic">🛡️</div>
                        <h4 id="pk-curtain-title">Proteksi Konten Aktif</h4>
                        <p id="pk-curtain-msg">
                            Screenshot, rekam layar, dan pengunduhan materi tidak diizinkan. Konten disembunyikan sementara
                            demi keamanan hak cipta.
                        </p>
                        <button type="button" class="pk-btn pk-btn-primary" onclick="dismissPrivacyCurtain()">
                            Lanjutkan Belajar
                        </button>
                    </div>
                </div>
            </div>

            <footer class="pk-viewer-foot">
                <span class="pk-viewer-meta" id="pk-viewer-sub">-</span>
            </footer>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    @php
        $paketkuJsRel = 'assets-dashboard/js/pages/paketku.js';
        $paketkuJsPath = public_path($paketkuJsRel);
        $paketkuJsVer = is_file($paketkuJsPath) ? (filemtime($paketkuJsPath) ?: '20261227-2') : '20261227-2';
    @endphp
    <script>
        window.__PAKETKU_TRYOUT_ANALYSIS__ = @json($tryoutAnalysisPayload);
        window.__PK_MEDIA_BLOB__ = "{{ $protectedMediaBlob }}";
        window.__PK_WM_TEXT__ = @json($watermarkLabel);
    </script>
    <script src="{{ asset($paketkuJsRel) }}?v={{ $paketkuJsVer }}"></script>
@endpush

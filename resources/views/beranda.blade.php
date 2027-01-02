<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">

    <title>{{ ($settings['brand_name'] ?? 'Forecasting') . ' ' . ($settings['brand_subname'] ?? 'Academy') }} - Platform
        Persiapan SKD, STIS & Psikologi</title>

    @php
        $berandaLogoUrl = $assetUrls['logo'] ?? '/assets/Logo_FAC.png?v=' . time();
        $berandaCssUrl = $assetUrls['css'] ?? '/assets-beranda/beranda.css?v=' . time();
        $berandaJsUrl = $assetUrls['js'] ?? '/assets-beranda/beranda.js?v=' . time();
        $mascotFullUrl = $assetUrls['mascot_full'] ?? '/assets/FAC_Full_Body.png?v=' . time();
        $mascotHeadUrl = $assetUrls['mascot_head'] ?? '/assets/FAC_Head.png?v=' . time();
        $waFloatingUrl = $waConfig['floating_url'] ?? 'https://wa.me/6282285993357';
        $waConsultUrl = $waConfig['consult_url'] ?? $waFloatingUrl;
        $waDisplayPhone = $waConfig['display_phone'] ?? '0822-8599-3357';
        $defaultPkgFilter = $defaultPackageFilter ?? 'promo';
    @endphp

    <!-- Favicon dari Logo FAC -->
    <link rel="icon" type="image/png" href="{{ $berandaLogoUrl }}">

    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <!-- Pemanggilan CSS Terpisah dengan Cache-Busting Otomatis -->
    <link rel="stylesheet" href="{{ $berandaCssUrl }}">
</head>

<body>
    @php
        $authDashboardUrl = route('dashboard');
        $authDashboardLabel = 'Dashboard Saya';
        $authPackageCtaLabel = 'Buka di Dashboard';

        if (auth()->check()) {
            $authDashboardUrl = match (auth()->user()->role) {
                'admin', 'instructor' => route('admin.dashboard'),
                default => route('dashboard'),
            };
            $authDashboardLabel = match (auth()->user()->role) {
                'admin', 'instructor' => 'Panel Admin',
                default => 'Dashboard Saya',
            };
            $authPackageCtaLabel = match (auth()->user()->role) {
                'admin', 'instructor' => 'Kelola di Panel Admin',
                default => 'Buka di Dashboard',
            };
        }

        // Data statik pratinjau Competency Diagnostic
        $previewTopDiagnostics = [
            [
                'topic' => 'TIU · Deret Angka & Pola',
                'status' => 'Unggul',
                'accuracy' => 92,
                'avg_time' => 36,
            ],
            [
                'topic' => 'TWK · Pilar Negara & UUD',
                'status' => 'Unggul',
                'accuracy' => 85,
                'avg_time' => 44,
            ],
        ];

        $previewPriorityDiagnostics = [
            [
                'topic' => 'TKP · Pelayanan Publik',
                'status' => 'Cukup',
                'accuracy' => 64,
                'avg_time' => 52,
            ],
            [
                'topic' => 'TIU · Penalaran Silogisme',
                'status' => 'Lemah',
                'accuracy' => 35,
                'avg_time' => 94,
            ],
            [
                'topic' => 'STIS · Peluang & Kombinatorika',
                'status' => 'Lemah',
                'accuracy' => 28,
                'avg_time' => 108,
            ],
        ];
    @endphp

    <!-- Background Beranimasi Lembut -->
    <div class="animated-bg" aria-hidden="true">
        <canvas id="bg-canvas"></canvas>
        <div class="bg-blob blob-1"></div>
        <div class="bg-blob blob-2"></div>
        <div class="bg-blob blob-3"></div>
    </div>

    <!-- Navbar Minimalis & Frosted Glass -->
    <header class="navbar" id="navbar">
        <div class="container nav-container">
            <a href="{{ route('beranda') }}" class="brand-logo">
                <img src="{{ $berandaLogoUrl }}" alt="Logo {{ $settings['brand_name'] ?? 'Forecasting Academy' }}"
                    class="brand-logo-img">
                <div class="brand-text">
                    <span class="brand-title">{{ $settings['brand_name'] ?? 'Forecasting' }}</span>
                    <span class="brand-subtitle">{{ $settings['brand_subname'] ?? 'Academy' }}</span>
                </div>
            </a>

            <!-- Menu Desktop & Drawer Mobile -->
            <nav class="nav-links" id="nav-links">
                @foreach ($navbarMenus as $menu)
                    <a href="{{ $menu->url }}" class="nav-link">{{ $menu->title }}</a>
                @endforeach

                <div class="mobile-nav-cta">
                    @auth
                        <a href="{{ $authDashboardUrl }}" class="btn-login-nav btn-login-mobile">
                            <span>{{ $authDashboardLabel }}</span>
                        </a>
                    @else
                        <button type="button" class="btn-login-nav btn-login-mobile login-modal-trigger">
                            <span>Masuk</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </button>
                    @endauth
                </div>
            </nav>

            <!-- Aksi Kanan -->
            <div class="nav-actions">
                @auth
                    <a href="{{ $authDashboardUrl }}" class="btn-login-nav desktop-only">
                        <span>{{ $authDashboardLabel }}</span>
                    </a>
                @else
                    <button type="button" class="btn-login-nav desktop-only" id="btn-login-trigger">
                        <span>Masuk</span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                        </svg>
                    </button>
                @endauth

                <button type="button" class="mobile-menu-toggle" id="mobile-menu-toggle"
                    aria-label="Buka Menu Navigasi">
                    <span class="bar"></span>
                    <span class="bar"></span>
                    <span class="bar"></span>
                </button>
            </div>
        </div>
    </header>

    <!-- ======================================================================
         HERO SECTION (PALING ATAS DENGAN KARAKTER FAC_Full_Body.png)
         ====================================================================== -->
    <section class="hero-section" id="tentang">
        <div class="container hero-grid">
            <div class="hero-content reveal-up">
                @if (!empty($settings['hero_badge']))
                    <div class="badge-pill">
                        <span class="pulse-dot"></span>
                        <span>{{ $settings['hero_badge'] }}</span>
                    </div>
                @endif

                <h1 class="hero-title">
                    {{ $settings['hero_title_prefix'] ?? '' }}
                    <span class="text-gradient">{{ $settings['hero_title_highlight'] ?? '' }}</span>
                    {{ $settings['hero_title_suffix'] ?? '' }}
                </h1>

                @if (!empty($settings['hero_description']))
                    <p class="hero-description">{{ $settings['hero_description'] }}</p>
                @endif

                <div class="hero-cta-group">
                    @if (!empty($settings['hero_primary_btn']))
                        <a href="#paket" class="btn-primary btn-lg">
                            <span>{{ $settings['hero_primary_btn'] }}</span>
                            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                    @endif
                    @if (!empty($settings['hero_secondary_btn']))
                        <a href="#diagnostic-preview" class="btn-secondary btn-lg">
                            <span>{{ $settings['hero_secondary_btn'] }}</span>
                        </a>
                    @endif
                </div>

                @if (!empty($settings['hero_stats']) && is_array($settings['hero_stats']))
                    <div class="hero-stats">
                        @foreach ($settings['hero_stats'] as $stat)
                            <div class="stat-item">
                                <span
                                    class="stat-number">{{ $stat['number'] }}<small>{{ $stat['unit'] }}</small></span>
                                <span class="stat-label">{{ $stat['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Visual Paling Atas: Stage Karakter FAC_Full_Body.png + Floating Glass Cards -->
            <div class="hero-visual reveal-up">
                <div class="hero-mascot-stage">
                    <div class="hero-mascot-halo" aria-hidden="true"></div>
                    <div class="hero-mascot-ring" aria-hidden="true"></div>

                    <!-- Bubble Sapaan Atas -->
                    <div class="hm-float hm-top-left">
                        <span class="hm-dot-live"></span>
                        <div class="hm-float-copy">
                            <strong>Halo Pejuang SKD &amp; STIS! 👋</strong>
                            <small>Siap tembus Passing Grade bareng FAC?</small>
                        </div>
                    </div>

                    <!-- Karakter Full Body FAC -->
                    <img src="{{ $mascotFullUrl }}" alt="Maskot Forecasting Academy" class="hero-mascot-img"
                        fetchpriority="high">

                    <div class="hero-mascot-pedestal" aria-hidden="true"></div>

                    <!-- Floating Card Kanan -->
                    <div class="hm-float hm-mid-right">
                        <span class="hm-ic ic-blue">⏱️</span>
                        <div class="hm-float-copy">
                            <strong>Smart CBT Timer</strong>
                            <small>Audit kecepatan tiap soal</small>
                        </div>
                    </div>

                    <!-- Floating Card Bawah Kiri -->
                    <div class="hm-float hm-bot-left">
                        <span class="hm-ic ic-emerald">📊</span>
                        <div class="hm-float-copy">
                            <strong>Live Diagnostic</strong>
                            <small>Peta sub-bab unggul &amp; lemah</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ======================================================================
         SHOWCASE LIVE COMPETENCY DIAGNOSTIC (TEPAT DI BAWAH HERO)
         ====================================================================== -->
    <section class="section-block section-tinted diagnostic-showcase-section" id="diagnostic-preview">
        <div class="container diag-showcase-grid">
            <div class="diag-showcase-info reveal-up">
                <span class="section-tag">SMART CBT ANALYTICS</span>
                <h2 class="section-title diag-showcase-title">
                    Bukan Sekadar Skor — Pahami <span class="text-gradient">Kelemahan Tiap Sub-Bab</span>
                </h2>
                <p class="diag-showcase-desc">
                    Setiap sesi tryout otomatis mencatat akurasi jawaban dan durasi pengerjaan per butir soal, lalu
                    menyusun rekomendasi belajar paling tepat sasaran untuk mendongkrak skor Anda.
                </p>

                <div class="diag-points-list">
                    <div class="diag-point-item">
                        <span class="dp-ic ic-blue">⏱️</span>
                        <div>
                            <strong>Audit Waktu per Butir Soal</strong>
                            <p>Ketahui soal mana yang menyita waktu melebihi batas ideal agar strategi ujian lebih
                                tenang.</p>
                        </div>
                    </div>
                    <div class="diag-point-item">
                        <span class="dp-ic ic-emerald">📈</span>
                        <div>
                            <strong>Peta Sub-Topik Unggul &amp; Prioritas</strong>
                            <p>Fokus berlatih pada sub-bab bernilai rendah terlebih dahulu untuk kenaikan skor tercepat.
                            </p>
                        </div>
                    </div>
                    <div class="diag-point-item">
                        <span class="dp-ic ic-amber">🎯</span>
                        <div>
                            <strong>Rekomendasi Video &amp; Modul Otomatis</strong>
                            <p>Coach FAC langsung mengarahkan materi pembahasan sesuai hasil rapor tryout Anda.</p>
                        </div>
                    </div>
                </div>

                <div class="diag-showcase-cta">
                    <a href="#paket" class="btn-primary btn-lg">
                        <span>Lihat Paket Promo🔥</span>
                        <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2.2"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                    </a>
                </div>
            </div>

            <!-- Kartu Pratinjau Competency Diagnostic + Avatar Coach FAC_Head.png -->
            <div class="diag-showcase-visual reveal-up">
                <div class="mockup-card">
                    <div class="mockup-header">
                        <div class="mockup-head-left">
                            <img src="{{ $berandaLogoUrl }}" alt="FAC" class="mockup-mini-logo">
                            <span class="mockup-title">Competency Diagnostic</span>
                        </div>
                        <span class="badge-live">Contoh Rapor CBT</span>
                    </div>

                    <div class="mockup-body">
                        <div class="question-timer-preview">
                            <div class="qt-info">
                                <span class="qt-badge">TIU · Deret Angka</span>
                                <h4>Soal #14: 3, 7, 15, 31, 63, ... berapakah angka berikutnya?</h4>
                            </div>
                            <div class="qt-clock">
                                <span class="qt-time-val">38<small>dtk</small></span>
                                <span class="qt-ideal">Ideal 45s · Cepat!</span>
                            </div>
                        </div>

                        <div class="diagnostic-bars">
                            <div class="diag-section-heading is-good">
                                <span>Sub-Topik Unggulan</span>
                                <span>Siap Ujian</span>
                            </div>
                            @foreach ($previewTopDiagnostics as $diag)
                                @php
                                    $statusClass = strtolower($diag['status']);
                                @endphp
                                <div class="diag-item">
                                    <div class="diag-head">
                                        <span class="diag-topic">{{ $diag['topic'] }}</span>
                                        <span class="diag-status status-{{ $statusClass }}">
                                            {{ $diag['status'] }} · {{ $diag['accuracy'] }}%
                                            <small>({{ $diag['avg_time'] }}s/soal)</small>
                                        </span>
                                    </div>
                                    <div class="progress-track">
                                        <div class="progress-fill fill-{{ $statusClass }}"
                                            style="width: {{ $diag['accuracy'] }}%"></div>
                                    </div>
                                </div>
                            @endforeach

                            <div class="diag-section-heading is-priority">
                                <span>Prioritas Perbaikan</span>
                                <span>Target Naik Skor</span>
                            </div>
                            @foreach ($previewPriorityDiagnostics as $diag)
                                @php
                                    $statusClass = strtolower($diag['status']);
                                @endphp
                                <div class="diag-item">
                                    <div class="diag-head">
                                        <span class="diag-topic">{{ $diag['topic'] }}</span>
                                        <span class="diag-status status-{{ $statusClass }}">
                                            {{ $diag['status'] }} · {{ $diag['accuracy'] }}%
                                            <small>({{ $diag['avg_time'] }}s/soal)</small>
                                        </span>
                                    </div>
                                    <div class="progress-track">
                                        <div class="progress-fill fill-{{ $statusClass }}"
                                            style="width: {{ $diag['accuracy'] }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <!-- Rekomendasi Belajar dengan Avatar Maskot FAC_Head.png -->
                        <div class="recommendation-alert has-mascot">
                            <div class="rec-mascot-avatar">
                                <img src="{{ $mascotHeadUrl }}" alt="Maskot FAC" loading="lazy">
                            </div>
                            <div class="rec-copy">
                                <span class="rec-mascot-tag">Rekomendasi Coach FAC</span>
                                <p>Kecepatan <em>Penalaran Silogisme</em> (94s/soal) melewati batas ideal. Tonton
                                    <strong>Video Trik 15 Detik Silogisme</strong> untuk dongkrak skor hingga +25 poin.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Fitur Unggulan Section -->
    <section class="section-block" id="fitur">
        <div class="container">
            <div class="section-header reveal-up">
                @if (!empty($settings['feature_section_tag']))
                    <span class="section-tag">{{ $settings['feature_section_tag'] }}</span>
                @endif
                <h2 class="section-title">{{ $settings['feature_section_title'] ?? 'Fitur Unggulan' }}</h2>
                @if (!empty($settings['feature_section_subtitle']))
                    <p class="section-subtitle">{{ $settings['feature_section_subtitle'] }}</p>
                @endif
            </div>

            <div class="features-grid">
                @foreach ($features as $feat)
                    <div class="feature-card reveal-up">
                        <div class="feature-icon icon-{{ $feat->color_theme }}">
                            @switch($feat->icon_key)
                                @case('chart')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                    </svg>
                                @break

                                @case('clock')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                @break

                                @case('brain')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />
                                    </svg>
                                @break

                                @case('video')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                @break

                                @case('layers')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                    </svg>
                                @break

                                @default
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                            @endswitch
                        </div>
                        <h3>{{ $feat->title }}</h3>
                        <p>{{ $feat->description }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Program & Silabus Section -->
    <section class="section-block section-tinted" id="program">
        <div class="container">
            <div class="section-header reveal-up">
                @if (!empty($settings['program_section_tag']))
                    <span class="section-tag">{{ $settings['program_section_tag'] }}</span>
                @endif
                <h2 class="section-title">{{ $settings['program_section_title'] ?? 'Fokus Program' }}</h2>
                @if (!empty($settings['program_section_subtitle']))
                    <p class="section-subtitle">{{ $settings['program_section_subtitle'] }}</p>
                @endif
            </div>

            <div class="programs-grid">
                @foreach ($programs as $prog)
                    <div class="program-card reveal-up">
                        <div>
                            <span class="prog-badge">{{ $prog->badge_text ?? 'Program Prioritas' }}</span>
                            <h3 class="prog-title">{{ $prog->name }}</h3>
                            <p class="prog-desc">{{ $prog->description }}</p>
                        </div>

                        <div class="subjects-list">
                            <span class="subj-heading">Cakupan Mata Uji & Ambang Batas</span>
                            @if (count($prog->subjects) > 0)
                                @foreach ($prog->subjects as $subj)
                                    <div class="subject-item">
                                        <span class="subj-name">{{ $subj->name }}</span>
                                        <span class="subj-pg">PG {{ $subj->passing_grade }}</span>
                                    </div>
                                @endforeach
                            @elseif ($prog->custom_stat_label)
                                <div class="subject-item">
                                    <span class="subj-name">{{ $prog->custom_stat_label }}</span>
                                    <span class="subj-pg">Aktif</span>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- Paket Pembelajaran Section -->
    <section class="section-block" id="paket" data-default-filter="{{ $defaultPkgFilter }}">
        <div class="container">
            <div class="section-header reveal-up">
                @if (!empty($settings['package_section_tag']))
                    <span class="section-tag">{{ $settings['package_section_tag'] }}</span>
                @endif
                <h2 class="section-title">{{ $settings['package_section_title'] ?? 'Pilihan Paket Belajar' }}</h2>
                @if (!empty($settings['package_section_subtitle']))
                    <p class="section-subtitle">{{ $settings['package_section_subtitle'] }}</p>
                @endif
            </div>

            <!-- Filter Kategori Paket: Semua Paket, Promo🔥 (Default), TryOut, Per Materi, Exclusive Class -->
            <div class="package-filters-wrapper reveal-up">
                <div class="package-filters" role="tablist" aria-label="Filter Kategori Paket Belajar">
                    <button type="button" class="filter-btn {{ $defaultPkgFilter === 'all' ? 'active' : '' }}"
                        data-filter="all" role="tab"
                        aria-selected="{{ $defaultPkgFilter === 'all' ? 'true' : 'false' }}">
                        <span>Semua Paket</span>
                        <span class="filter-count">{{ $packageTabCounts['all'] ?? $packages->count() }}</span>
                    </button>

                    <button type="button"
                        class="filter-btn filter-btn-promo {{ $defaultPkgFilter === 'promo' ? 'active' : '' }}"
                        data-filter="promo" role="tab"
                        aria-selected="{{ $defaultPkgFilter === 'promo' ? 'true' : 'false' }}">
                        <span>Promo🔥</span>
                        <span class="filter-count">{{ $packageTabCounts['promo'] ?? 0 }}</span>
                    </button>

                    <button type="button" class="filter-btn {{ $defaultPkgFilter === 'tryout' ? 'active' : '' }}"
                        data-filter="tryout" role="tab"
                        aria-selected="{{ $defaultPkgFilter === 'tryout' ? 'true' : 'false' }}">
                        <span>TryOut</span>
                        <span class="filter-count">{{ $packageTabCounts['tryout'] ?? 0 }}</span>
                    </button>

                    <button type="button"
                        class="filter-btn {{ $defaultPkgFilter === 'per_materi' ? 'active' : '' }}"
                        data-filter="per_materi" role="tab"
                        aria-selected="{{ $defaultPkgFilter === 'per_materi' ? 'true' : 'false' }}">
                        <span>Per Materi</span>
                        <span class="filter-count">{{ $packageTabCounts['per_materi'] ?? 0 }}</span>
                    </button>

                    <button type="button" class="filter-btn {{ $defaultPkgFilter === 'exclusive' ? 'active' : '' }}"
                        data-filter="exclusive" role="tab"
                        aria-selected="{{ $defaultPkgFilter === 'exclusive' ? 'true' : 'false' }}">
                        <span>Exclusive Class</span>
                        <span class="filter-count">{{ $packageTabCounts['exclusive'] ?? 0 }}</span>
                    </button>
                </div>
            </div>

            <div class="packages-grid" id="packages-grid">
                @foreach ($packages as $pkg)
                    @php
                        $matchesDefault = in_array($defaultPkgFilter, $pkg->filter_tags ?? ['all'], true);
                    @endphp
                    <div class="package-card {{ $pkg->is_featured ? 'featured-package' : '' }} {{ $pkg->is_unavailable ? 'is-pkg-unavailable' : '' }} {{ $pkg->thumbnail_url ? 'has-thumbnail' : '' }} {{ !$matchesDefault ? 'pkg-hidden' : '' }} reveal-up"
                        data-category="{{ $pkg->type }}"
                        data-filters="{{ implode(' ', $pkg->filter_tags ?? ['all']) }}">

                        <div class="pkg-top-content">
                            {{-- Cover Thumbnail Paket (mendukung file lokal, URL langsung & Google Drive) --}}
                            @if ($pkg->thumbnail_url)
                                <div class="pkg-cover-wrap">
                                    <img src="{{ $pkg->thumbnail_url }}" data-raw-src="{{ $pkg->thumbnail }}"
                                        alt="{{ $pkg->name }}" class="pkg-cover-img" referrerpolicy="no-referrer"
                                        loading="lazy">
                                    <div class="pkg-cover-badges">
                                        @if ($pkg->has_discount && $pkg->discount_pct > 0)
                                            <span class="pkg-cover-pill pill-promo">🔥 Hemat
                                                {{ $pkg->discount_pct }}%</span>
                                        @endif
                                        @if ($pkg->availability_state === 'full')
                                            <span class="pkg-cover-pill pill-full">🔒 Kuota Penuh</span>
                                        @elseif ($pkg->availability_state === 'upcoming')
                                            <span class="pkg-cover-pill pill-upcoming">🕒 Segera Dibuka</span>
                                        @elseif ($pkg->availability_state === 'closed')
                                            <span class="pkg-cover-pill pill-closed">⛔ Ditutup</span>
                                        @elseif ($pkg->is_featured)
                                            <span class="pkg-cover-pill pill-popular">★ Terlaris</span>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            <div class="pkg-card-inner">
                                <div class="pkg-badges-row">
                                    <span class="pkg-type-badge">{{ $pkg->badge_text ?? 'Paket Belajar' }}</span>
                                    <div class="pkg-right-badges">
                                        @if (!$pkg->thumbnail_url && $pkg->has_discount && $pkg->discount_pct > 0)
                                            <span class="promo-pill">🔥 -{{ $pkg->discount_pct }}%</span>
                                        @endif
                                        @if (!$pkg->thumbnail_url && $pkg->is_featured)
                                            <span class="popular-pill">Terlaris</span>
                                        @endif
                                    </div>
                                </div>

                                <h3 class="pkg-name">{{ $pkg->name }}</h3>

                                @if ($pkg->short_description)
                                    <p class="pkg-short-desc">{{ $pkg->short_description }}</p>
                                @endif

                                {{-- Ringkasan Isi Bundling (Tryout / Video / Modul / Private) --}}
                                @if ($pkg->tryout_count > 0 || $pkg->video_count > 0 || $pkg->pdf_count > 0 || $pkg->private_sessions_count > 0)
                                    <div class="pkg-bundle-chips">
                                        @if ($pkg->tryout_count > 0)
                                            <span class="pkg-bchip bc-to">🗂️ {{ $pkg->tryout_count }} TryOut</span>
                                        @endif
                                        @if ($pkg->video_count > 0)
                                            <span class="pkg-bchip bc-vid">🎬 {{ $pkg->video_count }} Video</span>
                                        @endif
                                        @if ($pkg->pdf_count > 0)
                                            <span class="pkg-bchip bc-pdf">📄 {{ $pkg->pdf_count }} Modul</span>
                                        @endif
                                        @if ($pkg->private_sessions_count > 0)
                                            <span class="pkg-bchip bc-priv">👨‍🏫 {{ $pkg->private_sessions_count }}x
                                                Private</span>
                                        @endif
                                    </div>
                                @endif

                                {{-- Harga & Masa Aktif --}}
                                <div class="pkg-pricing">
                                    @if ($pkg->has_discount)
                                        <div class="price-strike-row">
                                            <span class="price-strike">Rp
                                                {{ number_format($pkg->price, 0, ',', '.') }}</span>
                                            <span class="price-save-tag">Hemat Rp
                                                {{ number_format($pkg->price - $pkg->discount_price, 0, ',', '.') }}</span>
                                        </div>
                                        <div class="price-main">
                                            <span class="currency">Rp</span>
                                            <span
                                                class="amount">{{ number_format($pkg->discount_price, 0, ',', '.') }}</span>
                                            <span class="period">/ {{ $pkg->active_period_days ?? 365 }} hari</span>
                                        </div>
                                    @else
                                        <div class="price-main">
                                            <span class="currency">Rp</span>
                                            <span class="amount">{{ number_format($pkg->price, 0, ',', '.') }}</span>
                                            <span class="period">/ {{ $pkg->active_period_days ?? 365 }} hari</span>
                                        </div>
                                    @endif
                                </div>

                                {{-- Panel Kuota, Full Note & Jadwal Pendaftaran --}}
                                @if (
                                    $pkg->max_quota ||
                                        $pkg->is_full ||
                                        $pkg->full_note ||
                                        $pkg->registration_open_label ||
                                        $pkg->registration_close_label)
                                    <div class="pkg-availability-box state-{{ $pkg->availability_state }}">
                                        <div class="pkg-av-top">
                                            @if ($pkg->availability_state === 'full')
                                                <span class="pkg-av-status">🔴 Kuota Penuh</span>
                                            @elseif ($pkg->availability_state === 'upcoming')
                                                <span class="pkg-av-status">🕒 Segera Dibuka</span>
                                            @elseif ($pkg->availability_state === 'closed')
                                                <span class="pkg-av-status">⛔ Pendaftaran Ditutup</span>
                                            @elseif ($pkg->availability_state === 'nearly_full')
                                                <span class="pkg-av-status">⚡ Sisa {{ $pkg->remaining_quota }}
                                                    Kursi!</span>
                                            @else
                                                <span class="pkg-av-status">✅ Kuota Tersedia</span>
                                            @endif

                                            @if ($pkg->max_quota)
                                                <span
                                                    class="pkg-av-count">{{ $pkg->enrolled_count }}/{{ $pkg->max_quota }}
                                                    peserta</span>
                                            @endif
                                        </div>

                                        @if ($pkg->max_quota)
                                            <div class="pkg-av-bar">
                                                <div class="pkg-av-fill" style="width: {{ $pkg->quota_pct }}%">
                                                </div>
                                            </div>
                                        @endif

                                        @if ($pkg->full_note)
                                            <p class="pkg-av-note">{{ $pkg->full_note }}</p>
                                        @endif

                                        @if ($pkg->availability_state === 'upcoming' && $pkg->registration_open_label)
                                            <p class="pkg-av-sched">Dibuka:
                                                <strong>{{ $pkg->registration_open_label }}</strong></p>
                                        @elseif ($pkg->registration_close_label && !$pkg->is_unavailable)
                                            <p class="pkg-av-sched">Ditutup:
                                                <strong>{{ $pkg->registration_close_label }}</strong></p>
                                        @endif
                                    </div>
                                @endif

                                {{-- Checklist Fitur Etalase --}}
                                @if (count($pkg->features_list) > 0)
                                    <ul class="pkg-features">
                                        @foreach ($pkg->features_list as $featItem)
                                            <li>
                                                <svg class="check-icon" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fill-rule="evenodd"
                                                        d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                                        clip-rule="evenodd" />
                                                </svg>
                                                <span>{{ $featItem }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </div>

                        <div class="pkg-footer {{ $pkg->thumbnail_url ? 'pkg-footer-padded' : '' }}">
                            @if ($pkg->is_unavailable)
                                <a href="{{ $pkg->wa_inquiry_url }}" target="_blank" rel="noopener noreferrer"
                                    class="btn-choose-pkg btn-waitlist">
                                    @if ($pkg->availability_state === 'full')
                                        <span>Kuota Penuh · Daftar Waitlist WA</span>
                                    @elseif ($pkg->availability_state === 'upcoming')
                                        <span>Segera Dibuka · Ingatkan via WA</span>
                                    @else
                                        <span>Tutup · Tanya Batch Berikutnya</span>
                                    @endif
                                </a>
                            @else
                                @auth
                                    <a href="{{ $authDashboardUrl }}"
                                        class="btn-choose-pkg {{ $pkg->is_featured ? 'btn-primary' : 'btn-outline' }}">
                                        <span>{{ $authPackageCtaLabel }}</span>
                                        <svg width="16" height="16" fill="none" stroke="currentColor"
                                            stroke-width="2.2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                        </svg>
                                    </a>
                                @else
                                    <button type="button"
                                        class="btn-choose-pkg {{ $pkg->is_featured ? 'btn-primary' : 'btn-outline' }} login-modal-trigger"
                                        data-package="{{ $pkg->name }}">
                                        <span>{{ $pkg->has_discount ? 'Ambil Promo Sekarang' : 'Ambil Paket Ini' }}</span>
                                        <svg width="16" height="16" fill="none" stroke="currentColor"
                                            stroke-width="2.2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                        </svg>
                                    </button>
                                @endauth
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Empty State jika kategori (misal Promo🔥) sedang tidak memiliki paket aktif -->
            <div class="pkg-empty-state" id="pkg-empty-state"
                style="{{ ($packageTabCounts[$defaultPkgFilter] ?? 0) > 0 ? 'display:none;' : '' }}">
                <img src="{{ $mascotHeadUrl }}" alt="Maskot FAC" class="pkg-empty-mascot" loading="lazy">
                <h4 id="pkg-empty-title">Belum ada paket di kategori ini</h4>
                <p id="pkg-empty-desc">Cek kategori paket lainnya atau klik tombol di bawah untuk melihat seluruh
                    katalog kami.</p>
                <button type="button" class="btn-primary btn-empty-show-all" id="btn-empty-show-all">
                    Lihat Semua Paket
                </button>
            </div>
        </div>
    </section>

    <!-- Konsultasi Cepat Banner (Coach FAC Concierge Card dengan FAC_Head.png) -->
    <section class="section-block mascot-spotlight-section" id="konsultasi">
        <div class="container">
            <div class="mascot-banner reveal-up">
                <div class="mascot-banner-glow" aria-hidden="true"></div>

                <div class="mascot-banner-content">
                    <div class="mascot-pill">
                        <span class="hm-dot-live"></span>
                        <span>Konsultasi Belajar Gratis · Admin Aktif</span>
                    </div>

                    <h2 class="mascot-banner-title">
                        Masih Bingung Pilih Paket atau Strategi Lolos <span class="text-gradient">SKD &amp;
                            STIS?</span>
                    </h2>

                    <p class="mascot-banner-desc">
                        Ceritakan target ujian, kendala materi, atau jadwal belajarmu. Tim konsultan Forecasting Academy
                        siap bantu pilihkan paket paling hemat dan strategi latihan yang pas untukmu.
                    </p>

                    <div class="mascot-highlights">
                        <span class="mascot-hl-chip">✅ Rekomendasi Paket Sesuai Target</span>
                        <span class="mascot-hl-chip">⚡ Respon Cepat via WhatsApp</span>
                        <span class="mascot-hl-chip">🎯 Konsultasi Gratis</span>
                    </div>

                    <div class="mascot-cta-row">
                        <a href="{{ $waConsultUrl }}" target="_blank" rel="noopener noreferrer"
                            class="btn-wa-primary btn-lg">
                            <svg width="20" height="20" viewBox="0 0 32 32" fill="currentColor"
                                aria-hidden="true">
                                <path
                                    d="M16.002 3.2c-7.06 0-12.8 5.74-12.8 12.8 0 2.256.59 4.456 1.71 6.394L3.1 29l6.784-1.778A12.74 12.74 0 0 0 16.002 28.8c7.06 0 12.8-5.74 12.8-12.8s-5.74-12.8-12.8-12.8zm7.46 18.08c-.314.888-1.836 1.696-2.556 1.804-.65.098-1.494.14-2.412-.152-.556-.176-1.27-.412-2.186-.808-3.848-1.662-6.36-5.536-6.552-5.792-.192-.256-1.564-2.08-1.564-3.968s.99-2.816 1.34-3.2c.352-.384.768-.48 1.024-.48.256 0 .512.002.736.014.236.012.552-.09.864.66.32.768 1.088 2.656 1.184 2.848.096.192.16.416.032.672-.128.256-.192.416-.384.64-.192.224-.404.5-.576.672-.192.192-.392.4-.168.784.224.384.996 1.644 2.14 2.664 1.47 1.31 2.71 1.716 3.094 1.908.384.192.608.16.832-.096.224-.256.96-1.12 1.216-1.504.256-.384.512-.32.864-.192.352.128 2.24 1.056 2.624 1.248.384.192.64.288.736.448.096.16.096.928-.218 1.816z" />
                            </svg>
                            <span>Konsultasi via WhatsApp</span>
                        </a>

                        @guest
                            <button type="button" class="btn-secondary btn-lg login-modal-trigger">
                                <span>Daftar Akun Gratis</span>
                            </button>
                        @else
                            <a href="{{ $authDashboardUrl }}" class="btn-secondary btn-lg">
                                <span>{{ $authDashboardLabel }}</span>
                            </a>
                        @endguest
                    </div>
                </div>

                <!-- Coach FAC Concierge Card -->
                <div class="coach-concierge-card">
                    <div class="coach-avatar-ring">
                        <img src="{{ $mascotHeadUrl }}" alt="Coach Forecasting Academy" loading="lazy">
                        <span class="coach-online-badge" title="Admin Online"></span>
                    </div>
                    <strong class="coach-card-name">Coach &amp; Admin FAC</strong>
                    <span class="coach-card-phone">WhatsApp · {{ $waDisplayPhone }}</span>
                    <div class="coach-chat-bubble">
                        "Halo! Kirim pesan saja kalau butuh dibantu pilih paket promo atau info jadwal Exclusive Class."
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Popup Modal Login Interaktif & Beranimasi -->
    <div class="modal-overlay {{ $errors->any() || session('error') || session('open_login_modal') ? 'active' : '' }}"
        id="login-modal" role="dialog" aria-modal="true" aria-labelledby="login-modal-title">
        <div class="modal-box">
            <!-- Dekorasi Garis Gradasi & Ambient Glow -->
            <div class="modal-accent-bar" aria-hidden="true"></div>
            <div class="modal-ambient-glow" aria-hidden="true"></div>

            <button type="button" class="modal-close" id="modal-close" aria-label="Tutup Modal">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>

            <div class="modal-brand-head modal-anim-item" style="--anim-order: 1;">
                <div class="modal-logo-ring">
                    <img src="{{ $berandaLogoUrl }}" alt="Logo FAC" class="modal-logo-img">
                </div>
                <h3 class="modal-title" id="login-modal-title">Selamat Datang</h3>
                <p class="modal-subtitle" id="modal-selected-pkg">
                    Akses materi pembelajaran, simulasi CBT, dan laporan kompetensi Anda.
                </p>
            </div>

            @if ($errors->any())
                <div class="modal-alert-error modal-anim-item" style="--anim-order: 1.5;">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <circle cx="12" cy="12" r="10" />
                        <line x1="12" y1="8" x2="12" y2="12" />
                        <line x1="12" y1="16" x2="12.01" y2="16" />
                    </svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif
            @if (session('error'))
                <div class="modal-alert-error modal-anim-item" style="--anim-order: 1.5;">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2">
                        <circle cx="12" cy="12" r="10" />
                        <line x1="12" y1="8" x2="12" y2="12" />
                        <line x1="12" y1="16" x2="12.01" y2="16" />
                    </svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            <!-- Opsi Utama (Highlight): Daftar/Masuk dengan Google -->
            <div class="google-highlight-block modal-anim-item" style="--anim-order: 2;">
                <div class="google-rec-pill">
                    <span class="rec-live-dot"></span>
                    <span>Direkomendasikan · 1 Klik Langsung Masuk</span>
                </div>

                <a href="{{ route('login.google') }}" class="btn-google-highlight">
                    <span class="google-shimmer" aria-hidden="true"></span>
                    <span class="google-icon-badge">
                        <svg class="google-icon" viewBox="0 0 24 24">
                            <path fill="#4285F4"
                                d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z" />
                            <path fill="#34A853"
                                d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24z" />
                            <path fill="#FBBC05"
                                d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14z" />
                            <path fill="#EA4335"
                                d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96z" />
                        </svg>
                    </span>
                    <span class="google-btn-copy">
                        <strong>Daftar/Masuk dengan Google</strong>
                        <small>Cepat, aman &amp; otomatis daftar bagi pengguna baru</small>
                    </span>
                    <span class="google-btn-arrow" aria-hidden="true">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4"
                            viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                    </span>
                </a>
            </div>

            <div class="modal-divider modal-anim-item" style="--anim-order: 3;">
                <span>atau masuk dengan email</span>
            </div>

            <!-- Opsi 2: Email & Password -->
            <form action="{{ route('login.post') }}" method="POST" class="modal-login-form modal-anim-item"
                style="--anim-order: 4;">
                @csrf
                <div class="form-group-modal">
                    <label for="login-email">Email</label>
                    <div class="input-icon-wrap">
                        <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                        </svg>
                        <input type="email" id="login-email" name="email" value="{{ old('email') }}"
                            placeholder="nama@email.com" required autocomplete="email">
                    </div>
                </div>

                <div class="form-group-modal">
                    <label for="login-password">Password</label>
                    <div class="input-icon-wrap">
                        <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                        <input type="password" id="login-password" name="password" placeholder="Masukkan password"
                            required autocomplete="current-password">
                        <button type="button" class="toggle-pass-btn" id="toggle-pass-btn"
                            aria-label="Lihat Password">
                            <svg class="eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                            <svg class="eye-closed" width="18" height="18" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2" style="display:none;">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24" />
                                <line x1="1" y1="1" x2="23" y2="23" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="form-options-modal">
                    <label class="remember-me">
                        <input type="checkbox" name="remember" checked>
                        <span>Ingat saya</span>
                    </label>
                </div>

                <button type="submit" class="btn-submit-email">
                    <span>Masuk dengan Email</span>
                    <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2"
                        viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                    </svg>
                </button>
            </form>
        </div>
    </div>

    <!-- Footer Bersih & Dinamis -->
    <footer class="footer">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-col">
                    <a href="{{ route('beranda') }}" class="brand-logo footer-logo">
                        <img src="{{ $berandaLogoUrl }}"
                            alt="Logo {{ $settings['brand_name'] ?? 'Forecasting Academy' }}"
                            class="brand-logo-img">
                        <div class="brand-text">
                            <span class="brand-title">{{ $settings['brand_name'] ?? 'Forecasting' }}</span>
                            <span class="brand-subtitle">{{ $settings['brand_subname'] ?? 'Academy' }}</span>
                        </div>
                    </a>

                    @if (!empty($settings['footer_about']))
                        <p class="footer-about-text">{{ $settings['footer_about'] }}</p>
                    @endif

                    @if ($footerSocials->count() > 0)
                        <div class="footer-socials">
                            @foreach ($footerSocials as $soc)
                                <a href="{{ $soc->value }}" target="_blank" rel="noopener" class="social-pill">
                                    {{ $soc->label }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if ($footerQuicklinks->count() > 0)
                    <div class="footer-col">
                        <h4 class="footer-heading">Navigasi</h4>
                        <ul class="footer-links">
                            @foreach ($footerQuicklinks as $qlink)
                                <li><a href="{{ $qlink->url }}">{{ $qlink->title }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($footerContacts->count() > 0)
                    <div class="footer-col">
                        <h4 class="footer-heading">Kontak & Alamat</h4>
                        <ul class="footer-contact-list">
                            @foreach ($footerContacts as $contact)
                                <li>
                                    <span class="contact-label">{{ $contact->label }}</span>
                                    <span class="contact-val">{{ $contact->value }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            @if (!empty($settings['footer_copyright']))
                <div class="footer-bottom">
                    &copy; {{ date('Y') }} {{ $settings['footer_copyright'] }}
                </div>
            @endif
        </div>
    </footer>

    <!-- Floating WhatsApp Button (Pojok Kanan Bawah dengan Maskot FAC_Head.png) -->
    <div class="wa-float-wrap" id="wa-float-wrap">
        <div class="wa-tooltip" id="wa-tooltip" role="status">
            <img src="{{ $mascotHeadUrl }}" alt="Maskot FAC" class="wa-tooltip-avatar">
            <div class="wa-tooltip-text">
                <strong>Butuh bantuan?</strong>
                <span>Chat Admin FAC ({{ $waDisplayPhone }})</span>
            </div>
            <button type="button" class="wa-tooltip-close" id="wa-tooltip-close"
                aria-label="Tutup pesan singkat">×</button>
        </div>

        <a href="{{ $waFloatingUrl }}" target="_blank" rel="noopener noreferrer" class="wa-float-btn"
            aria-label="Hubungi Admin Forecasting Academy via WhatsApp">
            <span class="wa-pulse-ring" aria-hidden="true"></span>
            <span class="wa-btn-mascot">
                <img src="{{ $mascotHeadUrl }}" alt="FAC">
            </span>
            <span class="wa-btn-ic" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 32 32" fill="currentColor">
                    <path
                        d="M16.002 3.2c-7.06 0-12.8 5.74-12.8 12.8 0 2.256.59 4.456 1.71 6.394L3.1 29l6.784-1.778A12.74 12.74 0 0 0 16.002 28.8c7.06 0 12.8-5.74 12.8-12.8s-5.74-12.8-12.8-12.8zm7.46 18.08c-.314.888-1.836 1.696-2.556 1.804-.65.098-1.494.14-2.412-.152-.556-.176-1.27-.412-2.186-.808-3.848-1.662-6.36-5.536-6.552-5.792-.192-.256-1.564-2.08-1.564-3.968s.99-2.816 1.34-3.2c.352-.384.768-.48 1.024-.48.256 0 .512.002.736.014.236.012.552-.09.864.66.32.768 1.088 2.656 1.184 2.848.096.192.16.416.032.672-.128.256-.192.416-.384.64-.192.224-.404.5-.576.672-.192.192-.392.4-.168.784.224.384.996 1.644 2.14 2.664 1.47 1.31 2.71 1.716 3.094 1.908.384.192.608.16.832-.096.224-.256.96-1.12 1.216-1.504.256-.384.512-.32.864-.192.352.128 2.24 1.056 2.624 1.248.384.192.64.288.736.448.096.16.096.928-.218 1.816z" />
                </svg>
            </span>
            <span class="wa-btn-label">Chat Admin</span>
        </a>
    </div>

    <!-- Pemanggilan JavaScript Terpisah dengan Cache-Busting Otomatis -->
    <script src="{{ $berandaJsUrl }}"></script>
</body>

</html>

@php
    $user =
        $user ??
        (auth()->user() ??
            (object) [
                'id' => 0,
                'name' => 'Peserta',
                'email' => '-',
                'role' => 'student',
                'avatar' => null,
                'password' => null,
            ]);
    $settings = $settings ?? [];
    $navCounts = $navCounts ?? [];
    $diagSummary = $diagSummary ?? [];

    $paketkuBadgeCount = $navCounts['paketku'] ?? ($paketkuStats['total_packages'] ?? null);

    $isPaketkuActive = request()->routeIs('dashboard.paketku', 'dashboard.analysis', 'dashboard.diagnostic');
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>@yield('title', 'Dashboard Peserta') —
        {{ ($settings['brand_name'] ?? 'Forecasting') . ' ' . ($settings['brand_subname'] ?? 'Academy') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/Logo_FAC.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <!-- CSS Master Frame Peserta -->
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/frame-peserta.css') }}">
    <!-- CSS Khusus Fitur Aktif -->
    @stack('styles')
</head>

<body>
    <!-- Efek Background Ambient & Pola Grid Halus -->
    <div class="fp-bg-decor" aria-hidden="true">
        <div class="fp-bg-grid"></div>
        <div class="fp-blob fp-blob-1"></div>
        <div class="fp-blob fp-blob-2"></div>
        <div class="fp-blob fp-blob-3"></div>
    </div>

    <!-- Overlay Sidebar Mobile -->
    <div class="fp-overlay" id="fp-overlay"></div>

    <!-- Floating Tooltip Khusus Mode Sidebar Collapsed -->
    <div class="fp-float-tooltip" id="fp-float-tooltip" role="tooltip" aria-hidden="true"></div>

    <div class="fp-shell" id="fp-shell">
        <!-- ==============================================================
             NAVBAR / SIDEBAR UTAMA PESERTA
             ============================================================== -->
        <aside class="fp-sidebar" id="fp-sidebar">
            <!-- Tombol Ciutkan / Lebarkan Mengambang di Tepi Sidebar -->
            <button type="button" class="fp-collapse-btn" id="fp-collapse-btn" title="Ciutkan / Lebarkan Sidebar"
                aria-label="Ciutkan atau Lebarkan Sidebar">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </button>

            <div class="fp-sb-top">
                <a href="{{ route('beranda') }}" class="fp-brand" data-tooltip="Halaman Beranda">
                    <div class="fp-logo-box">
                        <img src="{{ asset('assets/Logo_FAC.png') }}" alt="FA"
                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <span class="fp-logo-fallback" style="display:none;">FA</span>
                    </div>
                    <div class="fp-brand-txt">
                        <strong>{{ $settings['brand_name'] ?? 'Forecasting' }}</strong>
                        <small>{{ $settings['brand_subname'] ?? 'Academy' }}</small>
                    </div>
                </a>

                <button type="button" class="fp-sb-close" id="fp-sb-close" aria-label="Tutup Menu">&times;</button>
            </div>

            <!-- Kartu Profil Mini -->
            <div class="fp-user-card">
                <div class="fp-avatar-ring">
                    <img src="{{ $user->avatar ?? 'https://ui-avatars.com/api/?name=' . urlencode($user->name) . '&background=2563EB&color=fff&bold=true' }}"
                        alt="{{ $user->name }}" class="fp-user-avatar">
                    <span class="fp-avatar-status" title="Online"></span>
                </div>
                <div class="fp-user-info">
                    <strong class="fp-user-name">{{ $user->name }}</strong>
                    <span class="fp-role-pill">
                        <i class="fp-online-dot"></i>
                        {{ strtoupper($user->role ?? 'STUDENT') }}
                    </span>
                </div>
            </div>

            <!-- Daftar Menu Navigasi -->
            <nav class="fp-nav" aria-label="Menu Utama Peserta">
                <div class="fp-nav-group">
                    <span class="fp-nav-label">UTAMA</span>
                    <a href="{{ route('dashboard') }}"
                        class="fp-nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"
                        data-tooltip="Ringkasan & Progres">
                        <span class="fp-ico">📊</span>
                        <span class="fp-txt">Ringkasan & Progres</span>
                    </a>
                    <a href="{{ route('dashboard.paketku') }}"
                        class="fp-nav-link {{ $isPaketkuActive ? 'active' : '' }}" data-tooltip="Paketku">
                        <span class="fp-ico">📦</span>
                        <span class="fp-txt">Paketku</span>
                        @if (($paketkuBadgeCount ?? 0) > 0)
                            <span class="fp-badge fp-badge-blue">{{ $paketkuBadgeCount }}</span>
                        @endif
                    </a>
                </div>

                <div class="fp-nav-group">
                    <span class="fp-nav-label">RUANG BELAJAR</span>
                    <a href="{{ route('dashboard.tryouts') }}"
                        class="fp-nav-link {{ request()->routeIs('dashboard.tryouts') ? 'active' : '' }}"
                        data-tooltip="Simulasi Tryout (CBT)">
                        <span class="fp-ico">📝</span>
                        <span class="fp-txt">Simulasi Tryout (CBT)</span>
                        <span class="fp-badge fp-badge-blue">{{ $navCounts['tryouts'] ?? 0 }}</span>
                    </a>
                    <a href="{{ route('dashboard.materials') }}"
                        class="fp-nav-link {{ request()->routeIs('dashboard.materials', 'dashboard.materials.*') ? 'active' : '' }}"
                        data-tooltip="Video Materi & Modul">
                        <span class="fp-ico">🎬</span>
                        <span class="fp-txt">Video Materi & Modul</span>
                    </a>
                </div>

                <div class="fp-nav-group">
                    <span class="fp-nav-label">AKSES & AKUN</span>
                    <a href="{{ route('dashboard.packages') }}"
                        class="fp-nav-link {{ request()->routeIs('dashboard.packages') ? 'active' : '' }}"
                        data-tooltip="Katalog Paket & Akses">
                        <span class="fp-ico">🛒</span>
                        <span class="fp-txt">Katalog Paket & Akses</span>
                    </a>
                    <a href="{{ route('dashboard.settings') }}"
                        class="fp-nav-link {{ request()->routeIs('dashboard.settings') ? 'active' : '' }}"
                        data-tooltip="Pengaturan & Password">
                        <span class="fp-ico">🔐</span>
                        <span class="fp-txt">Pengaturan & Password</span>
                        @if (empty($user->password))
                            <span class="fp-badge fp-badge-amber">Baru</span>
                        @endif
                    </a>
                </div>
            </nav>

            <!-- Footer Sidebar -->
            <div class="fp-sb-bottom">
                <a href="{{ route('beranda') }}" class="fp-sb-action fp-action-home" data-tooltip="Halaman Beranda">
                    <span class="fp-sb-act-ic">🌐</span>
                    <span class="fp-txt">Halaman Beranda</span>
                </a>
                <form action="{{ route('logout') }}" method="POST" id="fp-logout-form">
                    @csrf
                    <button type="submit" class="fp-sb-action fp-action-logout" data-tooltip="Keluar (Logout)">
                        <span class="fp-sb-act-ic">🚪</span>
                        <span class="fp-txt">Keluar (Logout)</span>
                    </button>
                </form>
            </div>
        </aside>

        <!-- ==============================================================
             AREA UTAMA (HEADER + KONTEN FITUR + FOOTER)
             ============================================================== -->
        <div class="fp-main">
            <!-- HEADER / TOPBAR -->
            <header class="fp-header" id="fp-header">
                <div class="fp-hd-left">
                    <button type="button" class="fp-hamburger" id="fp-sb-open" aria-label="Buka Navigasi">
                        <span></span><span></span><span></span>
                    </button>

                    <div class="fp-hd-heading">
                        <div class="fp-breadcrumb">
                            <a href="{{ route('dashboard') }}">Ruang Peserta</a>
                            <span class="fp-bc-sep">/</span>
                            <strong>@yield('breadcrumb', 'Ringkasan')</strong>
                        </div>
                        <h1 class="fp-page-title">@yield('page_title', 'Halo, ' . explode(' ', $user->name)[0] . '! 👋')</h1>
                    </div>
                </div>

                <div class="fp-hd-right">
                    <!-- Quick Search (opsional di setiap fitur) -->
                    @hasSection('show_search')
                        <div class="fp-search-wrap">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2.2">
                                <circle cx="11" cy="11" r="8" />
                                <path stroke-linecap="round" d="M21 21l-4.35-4.35" />
                            </svg>
                            <input type="text" id="fp-global-search" placeholder="@yield('search_placeholder', 'Cari cepat...')"
                                autocomplete="off">
                            <kbd class="fp-kbd hide-xs">Ctrl K</kbd>
                        </div>
                    @endif

                    @yield('header_actions')

                    @if (empty($user->password))
                        <a href="{{ route('dashboard.settings') }}" class="fp-stat-chip chip-warn">
                            <span class="fp-chip-ic">🔑</span>
                            <span class="hide-xs">Buat Password</span>
                        </a>
                    @else
                        <a href="{{ route('dashboard.paketku') }}" class="fp-stat-chip">
                            <span class="fp-chip-ic">⚡</span>
                            <span
                                class="hide-xs">{{ $diagSummary['avg_speed'] ?? ($paketkuStats['avg_speed_seconds'] ?? 0) }}
                                dtk/soal</span>
                        </a>
                    @endif

                    <!-- Dropdown Profil Cepat -->
                    <div class="fp-profile-menu" id="fp-profile-menu">
                        <button type="button" class="fp-profile-trigger" id="fp-profile-btn"
                            aria-label="Menu Profil" aria-expanded="false">
                            <img src="{{ $user->avatar ?? 'https://ui-avatars.com/api/?name=' . urlencode($user->name) . '&background=2563EB&color=fff&bold=true' }}"
                                alt="Avatar">
                            <span class="fp-caret hide-xs">▾</span>
                        </button>
                        <div class="fp-profile-dropdown" id="fp-profile-dropdown">
                            <div class="fp-pd-head">
                                <strong>{{ $user->name }}</strong>
                                <small>{{ $user->email }}</small>
                            </div>
                            <a href="{{ route('dashboard.paketku') }}"><span>📦</span> Paketku</a>
                            <a href="{{ route('dashboard.settings') }}"><span>🔐</span> Pengaturan & Password</a>
                            <a href="{{ route('dashboard.packages') }}"><span>🛒</span> Katalog Paket & Akses</a>
                            <a href="{{ route('beranda') }}"><span>🌐</span> Ke Beranda Publik</a>
                            <hr>
                            <button type="button" class="fp-pd-logout"
                                onclick="document.getElementById('fp-logout-form').submit()">
                                <span>🚪</span> Keluar Akun
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Scroll Progress Indicator -->
                <div class="fp-scroll-progress" id="fp-scroll-progress" aria-hidden="true"></div>
            </header>

            <!-- KONTEN UTAMA FITUR -->
            <main class="fp-content">
                @if (session('success'))
                    <div class="fp-alert fp-alert-success">
                        <span class="fp-alert-msg">✅ {{ session('success') }}</span>
                        <button type="button" class="fp-alert-close" aria-label="Tutup">&times;</button>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="fp-alert fp-alert-danger">
                        <span class="fp-alert-msg">⚠️ {{ $errors->first() }}</span>
                        <button type="button" class="fp-alert-close" aria-label="Tutup">&times;</button>
                    </div>
                @endif

                @yield('content')
            </main>

            <!-- FOOTER PESERTA -->
            <footer class="fp-footer">
                <div class="fp-ft-left">
                    <span class="fp-ft-dot"></span>
                    <strong>{{ ($settings['brand_name'] ?? 'Forecasting') . ' ' . ($settings['brand_subname'] ?? 'Academy') }}</strong>
                    <span class="fp-ft-sep">&bull;</span>
                    <span>Smart CBT &amp; Competency Diagnostic</span>
                </div>
                <div class="fp-ft-right">
                    <a href="{{ route('dashboard.paketku') }}">Paketku</a>
                    <a href="{{ route('dashboard.tryouts') }}">Tryout</a>
                    <a href="{{ route('dashboard.materials') }}">Materi</a>
                    <a href="{{ route('dashboard.packages') }}">Katalog</a>
                    @if (!empty($settings['footer_whatsapp']))
                        <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $settings['footer_whatsapp']) }}"
                            target="_blank">Bantuan WA</a>
                    @endif
                    <span class="fp-ft-copy">&copy; {{ date('Y') }}</span>
                </div>
            </footer>
        </div>
    </div>

    <!-- ==============================================================
         MOBILE BOTTOM NAVIGATION BAR (KHUSUS HANDPHONE)
         ============================================================== -->
    <nav class="fp-mobile-nav" aria-label="Navigasi Mobile">
        <a href="{{ route('dashboard') }}" class="fp-mn-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <span class="fp-mn-ic">📊</span>
            <span>Beranda</span>
        </a>
        <a href="{{ route('dashboard.paketku') }}" class="fp-mn-item {{ $isPaketkuActive ? 'active' : '' }}">
            <span class="fp-mn-ic">📦</span>
            <span>Paketku</span>
        </a>
        <a href="{{ route('dashboard.tryouts') }}"
            class="fp-mn-item {{ request()->routeIs('dashboard.tryouts') ? 'active' : '' }}">
            <span class="fp-mn-ic">📝</span>
            <span>Tryout</span>
        </a>
        <a href="{{ route('dashboard.materials') }}"
            class="fp-mn-item {{ request()->routeIs('dashboard.materials', 'dashboard.materials.*') ? 'active' : '' }}">
            <span class="fp-mn-ic">🎬</span>
            <span>Materi</span>
        </a>
        <button type="button"
            class="fp-mn-item {{ request()->routeIs('dashboard.packages', 'dashboard.settings') ? 'active' : '' }}"
            id="fp-mn-more">
            <span class="fp-mn-ic">☰</span>
            <span>Lainnya</span>
        </button>
    </nav>

    <!-- MODAL KHUSUS FITUR (OPSIONAL) -->
    @yield('modals')

    <!-- MODAL GLOBAL RINGAN (Dapat Dipanggil dari Semua Fitur) -->
    <div class="fp-modal" id="fp-modal" aria-hidden="true">
        <div class="fp-modal-box">
            <button type="button" class="fp-modal-close" id="fp-modal-close" aria-label="Tutup">&times;</button>
            <div class="fp-modal-ic" id="fp-modal-ic">🚀</div>
            <h3 id="fp-modal-title">Informasi</h3>
            <p id="fp-modal-body">Memuat konten...</p>
            <div class="fp-modal-extra" id="fp-modal-extra"></div>
            <button type="button" class="fp-btn fp-btn-primary fp-btn-block" id="fp-modal-ok">Mengerti</button>
        </div>
    </div>

    <!-- JS Master Frame Peserta -->
    <script src="{{ asset('assets-dashboard/js/frame-peserta.js') }}"></script>
    <!-- JS Khusus Fitur Aktif -->
    @stack('scripts')
</body>

</html>

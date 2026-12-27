@php
    $currentUser = $admin ?? auth()->user();
    $userRole = $currentUser->role ?? '';
    $isAdmin = $userRole === 'admin';
    $isInstructor = $userRole === 'instructor';

    // Instruktur diarahkan ke Master Tryout sebagai halaman utama karena menu UTAMA khusus Admin
    $panelHomeUrl = $isAdmin ? route('admin.dashboard') : route('admin.tryouts.index');
    $panelLabel = $isAdmin ? 'Control Center' : 'Panel Instruktur';
@endphp
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>@yield('title', $panelLabel) — Forecasting Academy {{ $isAdmin ? 'Admin' : 'Instruktur' }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/Logo_FAC.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">

    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <!-- CSS Master Frame -->
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/frame-admin.css') }}">
    <!-- CSS Khusus Fitur Aktif -->
    @stack('styles')
</head>

<body data-admin-base="{{ url('/control-admin') }}" data-flash-success="{{ session('success') ?? '' }}"
    data-flash-error="{{ session('error') ?? ($errors->any() ? $errors->first() : '') }}">

    <div class="fa-sidebar-overlay" id="fa-sidebar-overlay"></div>

    <div class="fa-admin-shell" id="fa-admin-shell">
        <!-- ==============================================================
             NAVBAR / SIDEBAR UTAMA (COLLAPSIBLE TANPA MEMOTONG LOGO)
             ============================================================== -->
        <aside class="fa-sidebar" id="fa-sidebar">
            <!-- Tombol Ciutkan / Lebarkan Mengambang di Tepi Kanan Sidebar -->
            <button type="button" class="fa-collapse-btn" id="fa-collapse-btn" title="Ciutkan / Lebarkan Sidebar"
                aria-label="Toggle Sidebar">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
            </button>

            <div class="fa-sb-header">
                <a href="{{ $panelHomeUrl }}" class="fa-brand" title="Forecasting Academy {{ $panelLabel }}">
                    <div class="fa-brand-logo">
                        <img src="{{ asset('assets/Logo_FAC.png') }}" alt="FA"
                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <span class="fa-logo-fallback" style="display:none;">FA</span>
                    </div>
                    <div class="fa-brand-text">
                        <strong>Forecasting</strong>
                        <small>{{ $panelLabel }}</small>
                    </div>
                </a>
                <button type="button" class="fa-sb-close" id="fa-sb-close" aria-label="Tutup Menu">&times;</button>
            </div>

            <nav class="fa-sb-nav">
                {{-- UTAMA: Hanya Admin --}}
                @if ($isAdmin)
                    <div class="fa-nav-group">
                        <span class="fa-nav-label">UTAMA</span>
                        <a href="{{ route('admin.dashboard') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"
                            title="Ringkasan & Alur">
                            <span class="fa-nav-ico">📊</span>
                            <span class="fa-nav-txt">Ringkasan & Alur</span>
                        </a>
                    </div>
                @endif

                {{-- AKADEMIK & SMART CBT: Admin dan Instruktur --}}
                @if ($isAdmin || $isInstructor)
                    <div class="fa-nav-group">
                        <span class="fa-nav-label">AKADEMIK & SMART CBT</span>
                        <a href="{{ route('admin.tryouts.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.tryouts.*') ? 'active' : '' }}"
                            title="Master Tryout & Kuota">
                            <span class="fa-nav-ico">🗂️</span>
                            <span class="fa-nav-txt">Master Tryout & Kuota</span>
                            <span class="fa-nav-badge">{{ $navCounts['tryouts'] ?? 0 }}</span>
                        </a>
                        <a href="{{ route('admin.tryout-monitoring.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.tryout-monitoring.*') ? 'active' : '' }}"
                            title="Monitoring Hasil & Peringkat Tryout">
                            <span class="fa-nav-ico">🏆</span>
                            <span class="fa-nav-txt">Hasil & Peringkat TO</span>
                        </a>
                        <a href="{{ route('admin.questions.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.questions.*') ? 'active' : '' }}"
                            title="Bank Soal Terpusat">
                            <span class="fa-nav-ico">❓</span>
                            <span class="fa-nav-txt">Bank Soal Terpusat</span>
                            <span class="fa-nav-badge">{{ $navCounts['questions'] ?? 0 }}</span>
                        </a>
                        <a href="{{ route('admin.materials.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.materials.*') ? 'active' : '' }}"
                            title="Video Materi & Modul">
                            <span class="fa-nav-ico">🎬</span>
                            <span class="fa-nav-txt">Video Materi & Modul</span>
                            <span class="fa-nav-badge">{{ $navCounts['materials'] ?? 0 }}</span>
                        </a>
                        <a href="{{ route('admin.curriculum.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.curriculum.*') ? 'active' : '' }}"
                            title="Program, Mapel & Bab">
                            <span class="fa-nav-ico">📚</span>
                            <span class="fa-nav-txt">Program, Mapel & Bab</span>
                        </a>
                    </div>
                @endif

                {{-- PRODUK & BERANDA: Hanya Admin --}}
                @if ($isAdmin)
                    <div class="fa-nav-group">
                        <span class="fa-nav-label">PRODUK & BERANDA</span>
                        <a href="{{ route('admin.packages.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.packages.*') ? 'active' : '' }}"
                            title="Paket & Isi Bundling">
                            <span class="fa-nav-ico">📦</span>
                            <span class="fa-nav-txt">Paket & Isi Bundling</span>
                            <span class="fa-nav-badge">{{ $navCounts['packages'] ?? 0 }}</span>
                        </a>
                        <a href="{{ route('admin.cms.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.cms.*') ? 'active' : '' }}"
                            title="CMS Tampilan Beranda">
                            <span class="fa-nav-ico">🌐</span>
                            <span class="fa-nav-txt">CMS Tampilan Beranda</span>
                        </a>
                    </div>
                @endif

                {{-- PENGGUNA & PEMBAYARAN: Hanya Admin --}}
                @if ($isAdmin)
                    <div class="fa-nav-group">
                        <span class="fa-nav-label">PENGGUNA & PEMBAYARAN</span>
                        <a href="{{ route('admin.payment.verify.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.payment.verify.*') ? 'active' : '' }}"
                            title="Verifikasi Pembayaran QRIS">
                            <span class="fa-nav-ico">✅</span>
                            <span class="fa-nav-txt">Verifikasi Pembayaran</span>
                            @if (($navCounts['pendingTrx'] ?? 0) > 0)
                                <span class="fa-nav-badge badge-warn">{{ $navCounts['pendingTrx'] }}</span>
                            @endif
                        </a>
                        <a href="{{ route('admin.transactions.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.transactions.*') ? 'active' : '' }}"
                            title="Transaksi & Hak Akses">
                            <span class="fa-nav-ico">💳</span>
                            <span class="fa-nav-txt">Transaksi & Hak Akses</span>
                        </a>
                        <a href="{{ route('admin.users.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}"
                            title="Manajemen Pengguna">
                            <span class="fa-nav-ico">👥</span>
                            <span class="fa-nav-txt">Manajemen Pengguna</span>
                            <span class="fa-nav-badge">{{ $navCounts['users'] ?? 0 }}</span>
                        </a>
                        <a href="{{ route('admin.results.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.results.*') ? 'active' : '' }}"
                            title="Hasil & Diagnostik">
                            <span class="fa-nav-ico">📈</span>
                            <span class="fa-nav-txt">Hasil & Diagnostik</span>
                        </a>
                    </div>
                @endif

                {{-- MONITORING & AUDIT: Hanya Admin --}}
                @if ($isAdmin)
                    <div class="fa-nav-group">
                        <span class="fa-nav-label">MONITORING & AUDIT</span>
                        <a href="{{ route('admin.logs.index') }}"
                            class="fa-nav-link {{ request()->routeIs('admin.logs.*') ? 'active' : '' }}"
                            title="Log Aktivitas User & Error Akses">
                            <span class="fa-nav-ico">🛡️</span>
                            <span class="fa-nav-txt">Log Aktivitas & Error</span>
                            @if (($navCounts['unresolvedErrors'] ?? 0) > 0)
                                <span class="fa-nav-badge" style="background:#ef4444;color:#ffffff;">
                                    {{ $navCounts['unresolvedErrors'] }}
                                </span>
                            @endif
                        </a>
                    </div>
                @endif
            </nav>

            <div class="fa-sb-footer">
                <div class="fa-admin-mini"
                    title="{{ $currentUser->name ?? ($isAdmin ? 'Super Admin' : 'Instruktur') }} ({{ $currentUser->email ?? '' }})">
                    <div class="fa-avatar">{{ strtoupper(substr($currentUser->name ?? 'A', 0, 1)) }}</div>
                    <div class="fa-admin-meta">
                        <strong>{{ $currentUser->name ?? ($isAdmin ? 'Super Admin' : 'Instruktur') }}</strong>
                        <small>{{ $currentUser->email ?? 'admin@forecasting.id' }}</small>
                    </div>
                </div>
                <form action="{{ route('logout') }}" method="POST" id="fa-logout-form">
                    @csrf
                    <button type="button" class="fa-btn-logout" onclick="confirmLogout()" title="Keluar (Logout)">
                        <span>🚪</span>
                        <span class="fa-nav-txt">Keluar (Logout)</span>
                    </button>
                </form>
            </div>
        </aside>

        <!-- ==============================================================
             AREA UTAMA: HEADER + KONTEN FITUR + FOOTER
             ============================================================== -->
        <div class="fa-main-wrap">
            <header class="fa-topbar">
                <div class="fa-tb-left">
                    <button type="button" class="fa-hamburger" id="fa-sb-open" aria-label="Buka Menu">
                        <span></span><span></span><span></span>
                    </button>
                    <div class="fa-tb-heading">
                        <div class="fa-breadcrumb">
                            <a href="{{ $panelHomeUrl }}">{{ $panelLabel }}</a>
                            <span>/</span>
                            <strong>@yield('breadcrumb', $isAdmin ? 'Ringkasan' : 'Akademik')</strong>
                        </div>
                        <h1 class="fa-page-title">@yield('page_title', $isAdmin ? 'Dashboard Admin' : 'Panel Akademik')</h1>
                    </div>
                </div>

                <div class="fa-tb-right">
                    <div class="fa-search-box">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.2">
                            <circle cx="11" cy="11" r="8" />
                            <path stroke-linecap="round" d="M21 21l-4.35-4.35" />
                        </svg>
                        <input type="text" id="fa-quick-search" placeholder="Cari data di tabel... (Ctrl+K)"
                            autocomplete="off">
                    </div>

                    @yield('header_actions')

                    <a href="{{ route('beranda') }}" target="_blank" class="fa-btn-site"
                        title="Lihat Beranda Publik">
                        <span>🌐</span>
                        <span class="hide-sm">Beranda</span>
                        <span>&nearr;</span>
                    </a>
                </div>
            </header>

            <main class="fa-content">
                @yield('content')
            </main>

            <footer class="fa-footer">
                <div class="fa-footer-left">
                    <span class="fa-status-dot"></span>
                    <strong>Forecasting Academy {{ $panelLabel }}</strong>
                    <span class="fa-sep">&bull;</span>
                    <span>Sinkronisasi 20+ Tabel MySQL & Audit Log Aktif</span>
                </div>
                <div class="fa-footer-right">
                    @if ($isAdmin)
                        <a href="{{ route('admin.payment.verify.index') }}">Verifikasi Bayar</a>
                    @endif
                    <a href="{{ route('admin.tryouts.index') }}">Tryout</a>
                    <a href="{{ route('admin.questions.index') }}">Bank Soal</a>
                    @if ($isInstructor)
                        <a href="{{ route('admin.materials.index') }}">Materi</a>
                        <a href="{{ route('admin.curriculum.index') }}">Kurikulum</a>
                    @endif
                    @if ($isAdmin)
                        <a href="{{ route('admin.logs.index') }}">Log & Error</a>
                    @endif
                    <a href="{{ route('beranda') }}" target="_blank">Beranda Publik</a>
                    <span class="fa-copy">&copy; {{ date('Y') }} Forecasting Academy</span>
                </div>
            </footer>
        </div>
    </div>

    <!-- TEMPLATE FORM MODAL SWEETALERT2 KHUSUS FITUR -->
    @yield('modals')

    <!-- MOBILE BOTTOM NAVIGATION (TERSEMBUNYI PENUH DI DESKTOP) -->
    <nav class="fa-mobile-nav" aria-label="Navigasi Mobile">
        @if ($isAdmin)
            <a href="{{ route('admin.dashboard') }}"
                class="fa-mn-item {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">📊<span>Home</span></a>
            <a href="{{ route('admin.payment.verify.index') }}"
                class="fa-mn-item {{ request()->routeIs('admin.payment.verify.*') ? 'active' : '' }}">✅<span>Verifikasi</span></a>
            <a href="{{ route('admin.tryouts.index') }}"
                class="fa-mn-item {{ request()->routeIs('admin.tryouts.*') ? 'active' : '' }}">🗂️<span>Tryout</span></a>
            <a href="{{ route('admin.questions.index') }}"
                class="fa-mn-item {{ request()->routeIs('admin.questions.*') ? 'active' : '' }}">❓<span>Soal</span></a>
            <a href="{{ route('admin.logs.index') }}"
                class="fa-mn-item {{ request()->routeIs('admin.logs.*') ? 'active' : '' }}">🛡️<span>Log</span></a>
        @elseif ($isInstructor)
            <a href="{{ route('admin.tryouts.index') }}"
                class="fa-mn-item {{ request()->routeIs('admin.tryouts.*') ? 'active' : '' }}">🗂️<span>Tryout</span></a>
            <a href="{{ route('admin.questions.index') }}"
                class="fa-mn-item {{ request()->routeIs('admin.questions.*') ? 'active' : '' }}">❓<span>Soal</span></a>
            <a href="{{ route('admin.materials.index') }}"
                class="fa-mn-item {{ request()->routeIs('admin.materials.*') ? 'active' : '' }}">🎬<span>Materi</span></a>
            <a href="{{ route('admin.curriculum.index') }}"
                class="fa-mn-item {{ request()->routeIs('admin.curriculum.*') ? 'active' : '' }}">📚<span>Kurikulum</span></a>
        @endif
    </nav>

    <!-- UNIVERSAL TOGGLE & DELETE FORMS -->
    <form id="universal-toggle-form" method="POST" style="display:none;">@csrf</form>
    <form id="universal-delete-form" method="POST" style="display:none;">@csrf @method('DELETE')</form>

    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- JS Master Frame -->
    <script src="{{ asset('assets-dashboard/admin/js/frame-admin.js') }}"></script>
    <!-- JS Khusus Fitur Aktif -->
    @stack('scripts')
</body>

</html>

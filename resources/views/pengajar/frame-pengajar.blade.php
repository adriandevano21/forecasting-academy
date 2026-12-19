<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard Pengajar') — Forecasting Academy</title>

    {{-- Google Fonts: Plus Jakarta Sans --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    {{-- FontAwesome 6 --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    {{-- Select2 CSS --}}
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">

    {{-- SweetAlert2 CSS --}}
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">

    {{-- Custom CSS Pengajar di public/assets-pengajar/css/pengajar.css --}}
    <link rel="stylesheet" href="{{ asset('assets-pengajar/css/pengajar.css') }}">

    @stack('styles')
</head>
<body class="pg-body">

    {{-- Overlay Mobile Sidebar --}}
    <div id="pg-sidebar-overlay" class="pg-sidebar-overlay" onclick="toggleMobileSidebar(false)"></div>

    <div class="pg-shell">
        {{-- ================= SIDEBAR DESKTOP & MOBILE DRAWER ================= --}}
        <aside id="pg-sidebar" class="pg-sidebar">
            <div class="pg-brand">
                <div class="pg-brand-icon">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                <div class="pg-brand-text">
                    <strong>Forecasting Academy</strong>
                    <span>Portal Instruktur</span>
                </div>
                <button type="button" class="pg-close-drawer" onclick="toggleMobileSidebar(false)" aria-label="Tutup Menu">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="pg-mentor-card">
                <div class="pg-avatar">
                    @if (!empty($instructor->avatar))
                        <img src="{{ $instructor->avatar }}" alt="{{ $instructor->name }}">
                    @else
                        <span>{{ strtoupper(substr($instructor->name ?? 'P', 0, 2)) }}</span>
                    @endif
                </div>
                <div class="pg-mentor-info">
                    <div class="pg-mentor-name">{{ $instructor->name ?? 'Instruktur' }}</div>
                    <div class="pg-mentor-role">
                        <span class="pg-dot-online"></span>
                        {{ strtoupper($instructor->role ?? 'INSTRUCTOR') }}
                    </div>
                </div>
            </div>

            <nav class="pg-nav">
                <div class="pg-nav-label">MENU UTAMA</div>

                <a href="{{ route('pengajar.dashboard') }}"
                   class="pg-nav-link {{ request()->routeIs('pengajar.dashboard') ? 'active' : '' }}">
                    <i class="fa-solid fa-chart-pie"></i>
                    <span>Ringkasan Pengajar</span>
                </a>

                <a href="{{ route('pengajar.hasil-siswa') }}"
                   class="pg-nav-link {{ request()->routeIs('pengajar.hasil-siswa*') ? 'active' : '' }}">
                    <i class="fa-solid fa-users-viewfinder"></i>
                    <span>Cek Hasil Siswa</span>
                </a>

                <a href="{{ route('pengajar.bank-soal') }}"
                   class="pg-nav-link {{ request()->routeIs('pengajar.bank-soal') ? 'active' : '' }}">
                    <i class="fa-solid fa-file-pen"></i>
                    <span>Soal & Kunci Tryout</span>
                </a>

                <div class="pg-nav-label mt-16">NAVIGASI CEPAT</div>

                <a href="{{ url('/') }}" class="pg-nav-link">
                    <i class="fa-solid fa-globe"></i>
                    <span>Beranda Utama</span>
                </a>

                @if (($instructor->role ?? '') === 'admin' && Route::has('admin.dashboard'))
                    <a href="{{ route('admin.dashboard') }}" class="pg-nav-link">
                        <i class="fa-solid fa-shield-halved"></i>
                        <span>Panel Super Admin</span>
                    </a>
                @endif
            </nav>

            <div class="pg-sidebar-footer">
                @if (Route::has('logout'))
                    <form action="{{ route('logout') }}" method="POST" id="pg-logout-form">
                        @csrf
                        <button type="button" class="pg-btn-logout" onclick="confirmLogoutPengajar()">
                            <i class="fa-solid fa-right-from-bracket"></i>
                            <span>Keluar Sesi</span>
                        </button>
                    </form>
                @else
                    <a href="{{ url('/') }}" class="pg-btn-logout">
                        <i class="fa-solid fa-arrow-left"></i>
                        <span>Kembali ke Beranda</span>
                    </a>
                @endif
            </div>
        </aside>

        {{-- ================= MAIN WORKSPACE ================= --}}
        <div class="pg-main">
            {{-- Topbar --}}
            <header class="pg-topbar">
                <div class="pg-topbar-left">
                    <button type="button" class="pg-menu-toggle" onclick="toggleMobileSidebar(true)" aria-label="Buka Menu">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                    <div>
                        <h1 class="pg-page-title">@yield('page_title', 'Dashboard Instruktur')</h1>
                        <p class="pg-page-subtitle">@yield('page_subtitle', 'Pantau progres hasil siswa & kelola kualitas soal tryout')</p>
                    </div>
                </div>

                <div class="pg-topbar-right">
                    @yield('topbar_actions')
                    <div class="pg-date-pill">
                        <i class="fa-regular fa-calendar"></i>
                        <span>{{ now()->translatedFormat('d M Y') }}</span>
                    </div>
                </div>
            </header>

            {{-- Main Content Area --}}
            <main class="pg-content">
                @yield('content')
            </main>
        </div>
    </div>

    {{-- ================= BOTTOM NAVIGATION KHUSUS HP ================= --}}
    <nav class="pg-bottom-nav" aria-label="Navigasi Mobile">
        <a href="{{ route('pengajar.dashboard') }}" class="pg-bnav-item {{ request()->routeIs('pengajar.dashboard') ? 'active' : '' }}">
            <i class="fa-solid fa-chart-pie"></i>
            <span>Beranda</span>
        </a>
        <a href="{{ route('pengajar.hasil-siswa') }}" class="pg-bnav-item {{ request()->routeIs('pengajar.hasil-siswa*') ? 'active' : '' }}">
            <i class="fa-solid fa-users-viewfinder"></i>
            <span>Hasil Siswa</span>
        </a>
        <a href="{{ route('pengajar.bank-soal') }}" class="pg-bnav-item {{ request()->routeIs('pengajar.bank-soal') ? 'active' : '' }}">
            <i class="fa-solid fa-file-pen"></i>
            <span>Bank Soal</span>
        </a>
        <button type="button" class="pg-bnav-item" onclick="toggleMobileSidebar(true)">
            <i class="fa-solid fa-bars"></i>
            <span>Menu</span>
        </button>
    </nav>

    {{-- Data Global Routes untuk JavaScript --}}
    <script>
        window.PENGAJAR_CONFIG = {
            csrfToken: "{{ csrf_token() }}",
            apiQuestionDetailBase: "{{ url('/pengajar/api/soal') }}",
            apiAttemptDetailBase: "{{ url('/pengajar/api/hasil-siswa') }}",
            saveQuestionUrl: "{{ route('pengajar.soal.save') }}",
            deleteQuestionBase: "{{ url('/pengajar/soal') }}",
            flashSuccess: @json(session('success')),
            flashError: @json(session('error'))
        };
    </script>

    {{-- jQuery (Wajib untuk Select2) --}}
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    {{-- Select2 JS --}}
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    {{-- SweetAlert2 JS --}}
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    {{-- Custom JS Pengajar di public/assets-pengajar/js/pengajar.js --}}
    <script src="{{ asset('assets-pengajar/js/pengajar.js') }}"></script>

    @stack('scripts')
</body>
</html>
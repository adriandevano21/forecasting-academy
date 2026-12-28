@extends('admin.frame-admin')

@section('title', 'Log Aktivitas User & Error Akses')
@section('breadcrumb', 'Log Aktivitas & Error')
@section('page_title', 'Monitoring Aktivitas User & Error Akses')

@push('styles')
    @php
        $alCssRel = 'assets-dashboard/admin/css/activity-logs.css';
        $alCssPath = public_path($alCssRel);
        $alCssVer = is_file($alCssPath) ? (filemtime($alCssPath) ?: '20261227-1') : '20261227-1';
    @endphp
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <link rel="stylesheet" href="{{ asset($alCssRel) }}?v={{ $alCssVer }}">
@endpush

@section('header_actions')
    <div class="al-topbar-actions">
        <a href="{{ route('admin.logs.export', 'activities') }}" class="al-tb-btn al-tb-blue"
            title="Unduh Rekap Aktivitas User (.csv)">
            <span>⬇</span>
            <span class="hide-sm">CSV Aktivitas</span>
        </a>
        <a href="{{ route('admin.logs.export', 'errors') }}" class="al-tb-btn al-tb-danger"
            title="Unduh Rekap Error Akses (.csv)">
            <span>⬇</span>
            <span class="hide-sm">CSV Error</span>
        </a>
    </div>
@endsection

@section('content')
    @php
        $growthDiff = $activitySummary['today_growth_diff'] ?? 0;
        $growthSign = $growthDiff > 0 ? '+' : '';
        $avgMs = $activitySummary['avg_duration_ms'] ?? 0;
        $perfClass = $avgMs >= 1000 ? 'kpi-danger' : ($avgMs >= 500 ? 'kpi-amber' : 'kpi-emerald');
    @endphp

    <div class="al-page">
        {{-- =================================================================
             0. INFO FILTER PENGECUALIAN AKUN INTERNAL/TESTING
             ================================================================= --}}
        <div class="al-exclusion-banner">
            <div class="al-ex-left">
                <span class="al-ex-badge">🛡️ Filter Rekap Aktif</span>
                <span class="al-ex-text">
                    Akun internal/uji coba dikecualikan otomatis dari KPI, Rekap, Tabel Log, dan Export CSV:
                    @foreach ($excludedEmails ?? [] as $exEmail)
                        <code>{{ $exEmail }}</code>
                    @endforeach
                </span>
            </div>
            <div class="al-ex-right">
                <span class="al-pill pill-slate">IP Unik Hari Ini:
                    {{ number_format($activitySummary['unique_ips_today'] ?? 0) }}</span>
                <span
                    class="al-pill {{ ($activitySummary['error_rate_today'] ?? 0) > 5 ? 'pill-danger' : 'pill-success' }}">
                    Rasio Error Hari Ini: {{ $activitySummary['error_rate_today'] ?? 0 }}%
                </span>
            </div>
        </div>

        {{-- =================================================================
             1. KPI RINGKASAN AKTIVITAS, PERFORMA & ERROR AKSES
             ================================================================= --}}
        <div class="al-kpi-grid">
            <div class="al-kpi-card kpi-blue">
                <div class="al-kpi-icon">📘</div>
                <div class="al-kpi-body">
                    <span class="al-kpi-label">Total Aktivitas User</span>
                    <strong class="al-kpi-value">{{ number_format($activitySummary['total_activities'] ?? 0) }}</strong>
                    <small class="al-kpi-sub">
                        <strong>+{{ number_format($activitySummary['today_activities'] ?? 0) }}</strong> hari ini
                        <span class="al-delta {{ $growthDiff >= 0 ? 'delta-up' : 'delta-down' }}">
                            ({{ $growthSign }}{{ number_format($growthDiff) }} vs kemarin)
                        </span>
                    </small>
                    <small class="al-kpi-foot">7 hari terakhir:
                        {{ number_format($activitySummary['week_activities'] ?? 0) }} aktivitas</small>
                </div>
            </div>

            <div class="al-kpi-card kpi-cyan">
                <div class="al-kpi-icon">👥</div>
                <div class="al-kpi-body">
                    <span class="al-kpi-label">Pengguna Aktif &amp; Interaksi Hari Ini</span>
                    <strong class="al-kpi-value">
                        {{ number_format($activitySummary['active_users_today'] ?? 0) }}
                        <span class="al-kpi-unit">User</span>
                    </strong>
                    <small class="al-kpi-sub">
                        🔐 {{ number_format($activitySummary['today_logins'] ?? 0) }} Login ·
                        📝 {{ number_format($activitySummary['today_tryouts'] ?? 0) }} Tryout ·
                        📦 {{ number_format($activitySummary['today_checkouts'] ?? 0) }} Paket
                    </small>
                    <small class="al-kpi-foot">Dari {{ number_format($activitySummary['unique_ips_today'] ?? 0) }} alamat
                        IP unik</small>
                </div>
            </div>

            <div class="al-kpi-card {{ $perfClass }}">
                <div class="al-kpi-icon">⚡</div>
                <div class="al-kpi-body">
                    <span class="al-kpi-label">Rata-rata Respon Server</span>
                    <strong class="al-kpi-value">
                        {{ number_format($avgMs) }}
                        <span class="al-kpi-unit">ms</span>
                    </strong>
                    <small class="al-kpi-sub">
                        Request lambat (&ge;1 dtk):
                        <strong>{{ number_format($activitySummary['slow_requests_count'] ?? 0) }}</strong>
                    </small>
                    <small class="al-kpi-foot">
                        Status: {{ $avgMs >= 1000 ? 'Perlu Optimasi' : ($avgMs >= 500 ? 'Cukup Baik' : 'Cepat & Stabil') }}
                    </small>
                </div>
            </div>

            <div class="al-kpi-card {{ ($activitySummary['unresolved_errors'] ?? 0) > 0 ? 'kpi-danger' : 'kpi-emerald' }}">
                <div class="al-kpi-icon">🚨</div>
                <div class="al-kpi-body">
                    <span class="al-kpi-label">Error Akses Belum Selesai</span>
                    <strong class="al-kpi-value">{{ number_format($activitySummary['unresolved_errors'] ?? 0) }}</strong>
                    <small class="al-kpi-sub">
                        Kritis 500+ Open: <strong>{{ number_format($activitySummary['critical_500_open'] ?? 0) }}</strong>
                        ·
                        Hari ini: <strong>{{ number_format($activitySummary['today_errors'] ?? 0) }}</strong>
                    </small>
                    <small class="al-kpi-foot">
                        Total {{ number_format($activitySummary['total_errors'] ?? 0) }} error
                        ({{ number_format($activitySummary['resolved_errors'] ?? 0) }} selesai)
                    </small>
                </div>
            </div>
        </div>

        {{-- =================================================================
             2. GRAFIK TREN 7 HARI TERAKHIR (AKTIVITAS VS ERROR)
             ================================================================= --}}
        <div class="al-card al-trend-card">
            <div class="al-card-head">
                <div>
                    <h3>📈 Tren Aktivitas &amp; Error 7 Hari Terakhir</h3>
                    <p>Perbandingan volume interaksi pengguna nyata dan error akses harian (tanpa akun internal/testing).
                    </p>
                </div>
                <div class="al-trend-legend">
                    <span class="al-legend-item"><i class="dot-blue"></i> Aktivitas</span>
                    <span class="al-legend-item"><i class="dot-red"></i> Error Akses</span>
                </div>
            </div>
            <div class="al-trend-bars">
                @foreach ($dailyTrend ?? [] as $day)
                    @php
                        $actPct =
                            $maxTrendVal > 0
                                ? max($day['activities'] > 0 ? 8 : 0, round(($day['activities'] / $maxTrendVal) * 100))
                                : 0;
                        $errPct =
                            $maxTrendVal > 0
                                ? max($day['errors'] > 0 ? 8 : 0, round(($day['errors'] / $maxTrendVal) * 100))
                                : 0;
                    @endphp
                    <div class="al-trend-col {{ $day['is_today'] ? 'is-today' : '' }}"
                        title="{{ $day['label'] }}: {{ $day['activities'] }} aktivitas, {{ $day['errors'] }} error">
                        <div class="al-trend-nums">
                            <span class="t-act">{{ number_format($day['activities']) }}</span>
                            @if ($day['errors'] > 0)
                                <span class="t-err">/ {{ number_format($day['errors']) }}</span>
                            @endif
                        </div>
                        <div class="al-trend-track">
                            <div class="al-bar bar-act" style="height: {{ $actPct }}%;"></div>
                            <div class="al-bar bar-err" style="height: {{ $errPct }}%;"></div>
                        </div>
                        <div class="al-trend-lbl">
                            <strong>{{ $day['day_short'] }}</strong>
                            <span>{{ $day['label'] }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- =================================================================
             3. REKAP BARIS 1: AKTIVITAS PER MODUL & ERROR PER FITUR
             ================================================================= --}}
        <div class="al-recap-grid">
            <div class="al-card">
                <div class="al-card-head">
                    <div>
                        <h3>📊 Rekap Aktivitas per Modul</h3>
                        <p>Klik baris modul untuk langsung memfilter riwayat aktivitas.</p>
                    </div>
                    <span class="al-pill pill-blue">{{ $activityRecapByModule->count() }} Modul</span>
                </div>
                <div class="al-table-wrap">
                    <table class="al-mini-table">
                        <thead>
                            <tr>
                                <th>Modul Fitur</th>
                                <th class="text-center">User Unik</th>
                                <th class="text-right">Avg ms</th>
                                <th class="text-right">Hari Ini</th>
                                <th class="text-right">Total &amp; Porsi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($activityRecapByModule as $rec)
                                <tr class="al-clickable-row"
                                    data-quick-filter-url="{{ route('admin.logs.index', ['log_subtab' => 'activities', 'log_module' => $rec->module]) }}">
                                    <td>
                                        <span class="al-pill pill-blue">{{ strtoupper($rec->module) }}</span>
                                        @if (!empty($rec->last_activity_at))
                                            <div class="al-tiny-meta">
                                                Terakhir:
                                                {{ \Carbon\Carbon::parse($rec->last_activity_at)->diffForHumans() }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-center">{{ number_format($rec->unique_users ?? 0) }}</td>
                                    <td class="text-right al-nowrap">
                                        {{ $rec->avg_duration_ms !== null ? number_format($rec->avg_duration_ms) . ' ms' : '-' }}
                                    </td>
                                    <td class="text-right"><strong>{{ number_format($rec->today_total) }}</strong></td>
                                    <td class="text-right">
                                        <strong>{{ number_format($rec->total) }}</strong>
                                        <small class="al-share-txt">({{ $rec->share_pct ?? 0 }}%)</small>
                                        <div class="al-mini-progress">
                                            <span style="width: {{ min(100, $rec->share_pct ?? 0) }}%;"></span>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="al-empty">Belum ada aktivitas user yang tercatat.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="al-card">
                <div class="al-card-head">
                    <div>
                        <h3>🚨 Rekap Error Akses per Fitur</h3>
                        <p>Klik baris fitur untuk meninjau daftar error akses pada fitur tersebut.</p>
                    </div>
                    <span
                        class="al-pill {{ ($activitySummary['unresolved_errors'] ?? 0) > 0 ? 'pill-danger' : 'pill-success' }}">
                        {{ $activitySummary['unresolved_errors'] ?? 0 }} Open
                    </span>
                </div>
                <div class="al-table-wrap">
                    <table class="al-mini-table">
                        <thead>
                            <tr>
                                <th>Fitur</th>
                                <th class="text-center">Open</th>
                                <th class="text-center">Done</th>
                                <th class="text-center">403</th>
                                <th class="text-center">404</th>
                                <th class="text-center">500+</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($errorRecapByFeature as $ef)
                                <tr class="al-clickable-row"
                                    data-quick-filter-url="{{ route('admin.logs.index', ['log_subtab' => 'errors', 'err_feature' => $ef->feature_module]) }}">
                                    <td>
                                        <span class="al-pill pill-slate">{{ strtoupper($ef->feature_module) }}</span>
                                        @if (!empty($ef->last_error_at))
                                            <div class="al-tiny-meta">
                                                Terakhir: {{ \Carbon\Carbon::parse($ef->last_error_at)->diffForHumans() }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="al-pill {{ $ef->open_errors > 0 ? 'pill-danger' : 'pill-success' }}">
                                            {{ $ef->open_errors }}
                                        </span>
                                    </td>
                                    <td class="text-center">{{ $ef->resolved_errors ?? 0 }}</td>
                                    <td class="text-center">{{ $ef->count_403 }}</td>
                                    <td class="text-center">{{ $ef->count_404 }}</td>
                                    <td class="text-center">
                                        <strong
                                            class="{{ $ef->count_500 > 0 ? 'al-text-danger' : '' }}">{{ $ef->count_500 }}</strong>
                                    </td>
                                    <td class="text-right"><strong>{{ number_format($ef->total_errors) }}</strong></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="al-empty">Belum ada error akses tercatat di seluruh fitur.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- =================================================================
             4. REKAP BARIS 2: TOP PENGGUNA AKTIF & TOP AKSI TERPOPULER
             ================================================================= --}}
        <div class="al-recap-grid al-recap-equal">
            <div class="al-card">
                <div class="al-card-head">
                    <div>
                        <h3>🏆 Top Pengguna Paling Aktif</h3>
                        <p>Klik pengguna untuk melihat jejak aktivitas lengkapnya (tanpa 3 email internal).</p>
                    </div>
                    <span class="al-pill pill-blue">Top {{ $topActiveUsers->count() }}</span>
                </div>
                <div class="al-table-wrap">
                    <table class="al-mini-table">
                        <thead>
                            <tr>
                                <th>Pengguna</th>
                                <th class="text-center">Tryout</th>
                                <th class="text-right">Hari Ini</th>
                                <th class="text-right">Total Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($topActiveUsers as $tu)
                                <tr class="al-clickable-row"
                                    data-quick-filter-url="{{ route('admin.logs.index', ['log_subtab' => 'activities', 'log_user_id' => $tu->user_id]) }}">
                                    <td>
                                        <div class="al-user-cell">
                                            <strong>{{ $tu->user_name }}</strong>
                                            <span
                                                class="al-role-badge role-{{ $tu->user_role }}">{{ strtoupper($tu->user_role) }}</span>
                                        </div>
                                        <div class="al-tiny-meta">
                                            {{ $tu->user_email }}
                                            @if (!empty($tu->last_seen_at))
                                                · Aktif {{ \Carbon\Carbon::parse($tu->last_seen_at)->diffForHumans() }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span
                                            class="al-pill pill-slate">{{ number_format($tu->tryout_actions ?? 0) }}</span>
                                    </td>
                                    <td class="text-right"><strong>{{ number_format($tu->today_actions ?? 0) }}</strong>
                                    </td>
                                    <td class="text-right"><strong>{{ number_format($tu->total_actions ?? 0) }}</strong>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="al-empty">Belum ada data pengguna aktif.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="al-card">
                <div class="al-card-head">
                    <div>
                        <h3>⚡ Top Aksi Terpopuler</h3>
                        <p>Klik baris aksi untuk memfilter log pada modul dan aksi tersebut.</p>
                    </div>
                    <span class="al-pill pill-slate">Top {{ $topActions->count() }}</span>
                </div>
                <div class="al-table-wrap">
                    <table class="al-mini-table">
                        <thead>
                            <tr>
                                <th>Modul &amp; Kode Aksi</th>
                                <th class="text-right">Avg ms</th>
                                <th class="text-right">Hari Ini</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($topActions as $ta)
                                <tr class="al-clickable-row"
                                    data-quick-filter-url="{{ route('admin.logs.index', ['log_subtab' => 'activities', 'log_module' => $ta->module, 'log_action' => $ta->action]) }}">
                                    <td>
                                        <span class="al-pill pill-blue">{{ strtoupper($ta->module) }}</span>
                                        <code class="al-inline-code">{{ $ta->action }}</code>
                                    </td>
                                    <td class="text-right al-nowrap">
                                        {{ $ta->avg_duration_ms !== null ? number_format($ta->avg_duration_ms) . ' ms' : '-' }}
                                    </td>
                                    <td class="text-right"><strong>{{ number_format($ta->today_total ?? 0) }}</strong>
                                    </td>
                                    <td class="text-right"><strong>{{ number_format($ta->total ?? 0) }}</strong></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="al-empty">Belum ada data aksi tercatat.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- =================================================================
             5. PANEL HAPUS LOG BERDASARKAN PILIHAN (SELECT2)
             ================================================================= --}}
        <div class="al-card al-cleanup-card">
            <div class="al-card-head">
                <div>
                    <h3>🧹 Hapus Log Berdasarkan Pilihan</h3>
                    <p>Pilih jenis log, rentang waktu (termasuk hapus semua), modul/fitur, serta cakupan pengguna sebelum
                        mengeksekusi penghapusan permanen.</p>
                </div>
                <button type="button" class="al-btn al-btn-muted al-btn-sm" id="btn-toggle-cleanup">
                    ⚙️ Tampilkan / Sembunyikan Panel Hapus
                </button>
            </div>

            <form action="{{ route('admin.logs.prune') }}" method="POST" id="form-prune-logs" class="al-cleanup-form">
                @csrf
                <input type="hidden" name="delete_mode" value="criteria">
                <input type="hidden" name="return_subtab" id="prune-return-subtab" value="{{ $activeSubtab }}">

                <div class="al-cleanup-grid">
                    <div class="al-filter-group">
                        <label for="del-target">Target Jenis Log</label>
                        <select name="delete_target" id="del-target" class="al-input al-select2"
                            data-placeholder="Pilih Target Log">
                            <option value="both_resolved">Aktivitas + Error Resolved (Aman)</option>
                            <option value="activities">Hanya Log Aktivitas User</option>
                            <option value="errors_resolved">Hanya Log Error (Sudah Resolved)</option>
                            <option value="errors_open">Hanya Log Error (Masih Open)</option>
                            <option value="errors_all">Semua Log Error (Open &amp; Resolved)</option>
                            <option value="all_logs">SEMUA LOG (Aktivitas + Semua Error)</option>
                        </select>
                    </div>

                    <div class="al-filter-group">
                        <label for="del-range">Rentang Waktu</label>
                        <select name="delete_range" id="del-range" class="al-input al-select2"
                            data-placeholder="Pilih Rentang Waktu">
                            <option value="older_30">Lebih dari 30 Hari</option>
                            <option value="older_7">Lebih dari 7 Hari</option>
                            <option value="older_14">Lebih dari 14 Hari</option>
                            <option value="older_90">Lebih dari 90 Hari</option>
                            <option value="today">Hanya Log Hari Ini</option>
                            <option value="all">Semua Waktu (Hapus Semua)</option>
                        </select>
                    </div>

                    <div class="al-filter-group">
                        <label for="del-module">Modul / Fitur</label>
                        <select name="delete_module" id="del-module" class="al-input al-select2"
                            data-placeholder="Semua Modul / Fitur">
                            <option value="all">Semua Modul / Fitur</option>
                            @foreach (array_values(array_unique(array_merge($availableModules ?? [], $availableFeatures ?? []))) as $mf)
                                <option value="{{ $mf }}">{{ strtoupper($mf) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="al-filter-group">
                        <label for="del-user-scope">Cakupan Pengguna</label>
                        <select name="delete_user_scope" id="del-user-scope" class="al-input al-select2"
                            data-placeholder="Semua Pengguna">
                            <option value="all">Semua Pengguna</option>
                            <option value="excluded_only">Khusus 3 Akun Internal/Testing</option>
                            <option value="guest">Hanya Pengunjung (Guest)</option>
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} — {{ $u->email }}
                                    ({{ strtoupper($u->role) }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="al-filter-btns al-cleanup-submit">
                        <button type="button" class="al-btn al-btn-danger" id="btn-prune-logs">
                            🗑️ Hapus Sesuai Pilihan
                        </button>
                    </div>
                </div>
            </form>
        </div>

        {{-- =================================================================
             6. BAR SUB-TAB & STATUS FILTER AKTIF
             ================================================================= --}}
        <div class="al-toolbar">
            <div class="al-subtabs" role="tablist">
                <button type="button" class="al-subtab-btn {{ $activeSubtab === 'activities' ? 'active' : '' }}"
                    data-subtab="pane-activities" data-subtab-key="activities">
                    <span>📘 Riwayat Aktivitas User</span>
                    <span class="al-tab-count">{{ $activityLogs->count() }}</span>
                </button>
                <button type="button" class="al-subtab-btn {{ $activeSubtab === 'errors' ? 'active' : '' }}"
                    data-subtab="pane-errors" data-subtab-key="errors">
                    <span>🚨 Log Error Akses Semua Fitur</span>
                    <span
                        class="al-tab-count {{ ($activitySummary['unresolved_errors'] ?? 0) > 0 ? 'count-danger' : '' }}">
                        {{ $errorLogs->count() }}
                    </span>
                </button>
            </div>

            <div class="al-toolbar-note">
                Menampilkan maks. <strong>{{ $logFilters['log_limit'] ?? 200 }}</strong> baris terbaru · Gunakan kotak
                pencarian atas untuk filter instan.
            </div>
        </div>

        {{-- =================================================================
             7. PANE A: TABEL RIWAYAT AKTIVITAS USER
             ================================================================= --}}
        <section class="al-pane {{ $activeSubtab === 'activities' ? 'active' : '' }}" id="pane-activities">
            <form method="GET" action="{{ route('admin.logs.index') }}" class="al-filter-bar">
                <input type="hidden" name="log_subtab" value="activities">

                <div class="al-filter-group">
                    <label for="f-log-module">Modul</label>
                    <select name="log_module" id="f-log-module" class="al-input al-select2"
                        data-placeholder="Semua Modul">
                        <option value="all">Semua Modul</option>
                        @foreach ($availableModules ?? [] as $m)
                            <option value="{{ $m }}"
                                {{ ($logFilters['log_module'] ?? 'all') === $m ? 'selected' : '' }}>
                                {{ strtoupper($m) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-log-action">Aksi</label>
                    <select name="log_action" id="f-log-action" class="al-input al-select2"
                        data-placeholder="Semua Aksi">
                        <option value="all">Semua Aksi</option>
                        @foreach ($availableActions ?? [] as $act)
                            <option value="{{ $act }}"
                                {{ ($logFilters['log_action'] ?? 'all') === $act ? 'selected' : '' }}>
                                {{ $act }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-log-role">Role</label>
                    <select name="log_role" id="f-log-role" class="al-input al-select2" data-placeholder="Semua Role">
                        <option value="all" {{ ($logFilters['log_role'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua
                            Role</option>
                        <option value="student" {{ ($logFilters['log_role'] ?? '') === 'student' ? 'selected' : '' }}>
                            STUDENT</option>
                        <option value="instructor"
                            {{ ($logFilters['log_role'] ?? '') === 'instructor' ? 'selected' : '' }}>INSTRUCTOR</option>
                        <option value="admin" {{ ($logFilters['log_role'] ?? '') === 'admin' ? 'selected' : '' }}>ADMIN
                        </option>
                        <option value="guest" {{ ($logFilters['log_role'] ?? '') === 'guest' ? 'selected' : '' }}>GUEST
                        </option>
                    </select>
                </div>

                <div class="al-filter-group al-fg-wide">
                    <label for="f-log-user">Pengguna</label>
                    <select name="log_user_id" id="f-log-user" class="al-input al-select2"
                        data-placeholder="Semua User">
                        <option value="all">Semua User</option>
                        <option value="guest" {{ ($logFilters['log_user_id'] ?? '') === 'guest' ? 'selected' : '' }}>
                            Guest (Belum Login)</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}"
                                {{ (string) ($logFilters['log_user_id'] ?? 'all') === (string) $u->id ? 'selected' : '' }}>
                                {{ $u->name }} — {{ $u->email }} ({{ strtoupper($u->role) }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-log-http">HTTP Status</label>
                    <select name="log_http_group" id="f-log-http" class="al-input al-select2"
                        data-placeholder="Semua HTTP">
                        <option value="all"
                            {{ ($logFilters['log_http_group'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua HTTP</option>
                        <option value="2xx" {{ ($logFilters['log_http_group'] ?? '') === '2xx' ? 'selected' : '' }}>
                            2xx (Sukses)</option>
                        <option value="3xx" {{ ($logFilters['log_http_group'] ?? '') === '3xx' ? 'selected' : '' }}>
                            3xx (Redirect)</option>
                        <option value="4xx" {{ ($logFilters['log_http_group'] ?? '') === '4xx' ? 'selected' : '' }}>
                            4xx (Client Error)</option>
                        <option value="5xx" {{ ($logFilters['log_http_group'] ?? '') === '5xx' ? 'selected' : '' }}>
                            5xx (Server Error)</option>
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-log-from">Dari Tanggal</label>
                    <input type="date" name="log_date_from" id="f-log-from" class="al-input"
                        value="{{ $logFilters['log_date_from'] ?? '' }}">
                </div>

                <div class="al-filter-group">
                    <label for="f-log-to">Sampai Tanggal</label>
                    <input type="date" name="log_date_to" id="f-log-to" class="al-input"
                        value="{{ $logFilters['log_date_to'] ?? '' }}">
                </div>

                <div class="al-filter-group al-fg-sm">
                    <label for="f-log-limit">Tampilkan</label>
                    <select name="log_limit" id="f-log-limit" class="al-input al-select2">
                        @foreach ([50, 100, 200, 500] as $lim)
                            <option value="{{ $lim }}"
                                {{ (int) ($logFilters['log_limit'] ?? 200) === $lim ? 'selected' : '' }}>
                                {{ $lim }} Baris
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-btns">
                    <button type="submit" class="al-btn al-btn-primary">Terapkan Filter</button>
                    <a href="{{ route('admin.logs.index', ['log_subtab' => 'activities']) }}"
                        class="al-btn al-btn-muted">Reset</a>
                </div>
            </form>

            {{-- Form Bulk Delete Checkbox untuk Aktivitas --}}
            <form action="{{ route('admin.logs.prune') }}" method="POST" id="form-bulk-delete-activities">
                @csrf
                <input type="hidden" name="delete_mode" value="selected">
                <input type="hidden" name="selected_target" value="activities">

                <div class="al-bulk-bar" id="bulk-bar-activities">
                    <div class="al-bulk-info">
                        <span class="al-bulk-count" id="count-selected-activities">0</span>
                        <span>log aktivitas dipilih</span>
                    </div>
                    <div class="al-bulk-actions">
                        <button type="button" class="al-btn al-btn-muted al-btn-sm btn-clear-selection"
                            data-target="activities">
                            Batal Pilih
                        </button>
                        <button type="button" class="al-btn al-btn-danger al-btn-sm btn-submit-bulk-delete"
                            data-form-id="form-bulk-delete-activities" data-target="activities" disabled>
                            🗑️ Hapus Terpilih
                        </button>
                    </div>
                </div>

                <div class="al-card">
                    <div class="al-table-wrap">
                        <table class="al-data-table" id="table-activity-logs">
                            <thead>
                                <tr>
                                    <th class="al-col-chk text-center">
                                        <input type="checkbox" id="chk-all-activities" class="al-chk-master"
                                            data-target="activities" title="Pilih semua baris yang tampil">
                                    </th>
                                    <th>Waktu</th>
                                    <th>Pengguna</th>
                                    <th>Modul &amp; Aksi</th>
                                    <th>Deskripsi, Endpoint &amp; Perangkat</th>
                                    <th>HTTP / Performa</th>
                                    <th>IP Address</th>
                                    <th class="text-center">Detail</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($activityLogs as $log)
                                    @php
                                        $detailPayload = [
                                            'id' => $log->id,
                                            'waktu' => $log->created_at,
                                            'user' =>
                                                ($log->user_name ?? 'Guest') . ' (' . ($log->user_email ?? '-') . ')',
                                            'role' => $log->user_role,
                                            'module' => $log->module,
                                            'action' => $log->action,
                                            'description' => $log->description,
                                            'subject' => $log->subject_type
                                                ? $log->subject_type . ' #' . $log->subject_id
                                                : '-',
                                            'http_method' => $log->http_method,
                                            'status_code' => $log->status_code,
                                            'duration_ms' => $log->duration_ms,
                                            'route_name' => $log->route_name,
                                            'url' => $log->url,
                                            'ip_address' => $log->ip_address,
                                            'device' => $log->device_summary ?? '-',
                                            'user_agent' => $log->user_agent,
                                            'metadata' => $log->metadata ? json_decode($log->metadata, true) : null,
                                        ];
                                        $isSlow = $log->duration_ms !== null && (int) $log->duration_ms >= 1000;
                                    @endphp
                                    <tr class="al-searchable-row">
                                        <td class="al-col-chk text-center">
                                            <input type="checkbox" name="selected_ids[]" value="{{ $log->id }}"
                                                class="al-chk-row chk-activities" data-target="activities">
                                        </td>
                                        <td class="al-nowrap">
                                            <strong>{{ \Carbon\Carbon::parse($log->created_at)->format('d/m/Y') }}</strong>
                                            <div class="al-tiny-meta">
                                                {{ \Carbon\Carbon::parse($log->created_at)->format('H:i:s') }}
                                            </div>
                                            <div class="al-rel-time">
                                                {{ \Carbon\Carbon::parse($log->created_at)->diffForHumans() }}
                                            </div>
                                        </td>
                                        <td>
                                            <div class="al-user-cell">
                                                <strong>{{ $log->user_name ?? 'Guest' }}</strong>
                                                <span
                                                    class="al-role-badge role-{{ $log->user_role }}">{{ strtoupper($log->user_role) }}</span>
                                            </div>
                                            @if ($log->user_email)
                                                <div class="al-tiny-meta">{{ $log->user_email }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="al-pill pill-blue">{{ strtoupper($log->module) }}</span>
                                            <div class="al-action-code"><code>{{ $log->action }}</code></div>
                                            @if ($log->subject_type)
                                                <div class="al-tiny-meta">🔗 {{ $log->subject_type }}
                                                    #{{ $log->subject_id }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="al-desc-text">{{ $log->description }}</div>
                                            <div class="al-url-meta">
                                                <span
                                                    class="al-method-tag method-{{ strtolower($log->http_method) }}">{{ $log->http_method }}</span>
                                                <span>{{ \Illuminate\Support\Str::limit($log->url, 80) }}</span>
                                            </div>
                                            <div class="al-device-meta">
                                                💻 {{ $log->device_summary ?? 'Tidak diketahui' }}
                                                @if ($log->route_name)
                                                    · <span class="al-route-tag">{{ $log->route_name }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="al-nowrap">
                                            <span
                                                class="al-pill {{ $log->status_code >= 500 ? 'pill-danger' : ($log->status_code >= 400 ? 'pill-amber' : 'pill-success') }}">
                                                {{ $log->status_code }}
                                            </span>
                                            @if ($log->duration_ms !== null)
                                                <div class="al-tiny-meta {{ $isSlow ? 'al-text-danger' : '' }}">
                                                    {{ number_format($log->duration_ms) }} ms
                                                    @if ($isSlow)
                                                        <span class="al-slow-tag">Lambat</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td class="al-nowrap"><code class="al-ip">{{ $log->ip_address ?? '-' }}</code>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="al-icon-btn btn-inspect-log"
                                                title="Lihat Detail JSON"
                                                data-log-title="Detail Aktivitas #{{ $log->id }}"
                                                data-log-json="{{ json_encode($detailPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
                                                🔍 Detail
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="al-empty">Tidak ada data aktivitas user yang sesuai
                                            filter.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
        </section>

        {{-- =================================================================
             8. PANE B: TABEL LOG ERROR AKSES SEMUA FITUR
             ================================================================= --}}
        <section class="al-pane {{ $activeSubtab === 'errors' ? 'active' : '' }}" id="pane-errors">
            <form method="GET" action="{{ route('admin.logs.index') }}" class="al-filter-bar">
                <input type="hidden" name="log_subtab" value="errors">

                <div class="al-filter-group">
                    <label for="f-err-feature">Fitur</label>
                    <select name="err_feature" id="f-err-feature" class="al-input al-select2"
                        data-placeholder="Semua Fitur">
                        <option value="all">Semua Fitur</option>
                        @foreach ($availableFeatures ?? [] as $f)
                            <option value="{{ $f }}"
                                {{ ($logFilters['err_feature'] ?? 'all') === $f ? 'selected' : '' }}>
                                {{ strtoupper($f) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-err-type">Tipe Error</label>
                    <select name="err_type" id="f-err-type" class="al-input al-select2" data-placeholder="Semua Tipe">
                        <option value="all">Semua Tipe</option>
                        @foreach ($availableErrorTypes ?? [] as $et)
                            <option value="{{ $et }}"
                                {{ ($logFilters['err_type'] ?? 'all') === $et ? 'selected' : '' }}>
                                {{ $et }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-err-status">Status</label>
                    <select name="err_status" id="f-err-status" class="al-input al-select2"
                        data-placeholder="Semua Status">
                        <option value="all" {{ ($logFilters['err_status'] ?? 'all') === 'all' ? 'selected' : '' }}>
                            Semua Status</option>
                        <option value="open" {{ ($logFilters['err_status'] ?? 'all') === 'open' ? 'selected' : '' }}>
                            Belum Selesai (Open)</option>
                        <option value="resolved"
                            {{ ($logFilters['err_status'] ?? 'all') === 'resolved' ? 'selected' : '' }}>Sudah Selesai
                            (Resolved)</option>
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-err-http">Kode HTTP</label>
                    <select name="err_http" id="f-err-http" class="al-input al-select2" data-placeholder="Semua HTTP">
                        <option value="all" {{ ($logFilters['err_http'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua
                            HTTP</option>
                        <option value="401" {{ ($logFilters['err_http'] ?? '') === '401' ? 'selected' : '' }}>401
                            Unauthorized</option>
                        <option value="403" {{ ($logFilters['err_http'] ?? '') === '403' ? 'selected' : '' }}>403
                            Forbidden</option>
                        <option value="404" {{ ($logFilters['err_http'] ?? '') === '404' ? 'selected' : '' }}>404 Not
                            Found</option>
                        <option value="419" {{ ($logFilters['err_http'] ?? '') === '419' ? 'selected' : '' }}>419 CSRF
                            Expired</option>
                        <option value="422" {{ ($logFilters['err_http'] ?? '') === '422' ? 'selected' : '' }}>422
                            Validation</option>
                        <option value="429" {{ ($logFilters['err_http'] ?? '') === '429' ? 'selected' : '' }}>429 Rate
                            Limit</option>
                        <option value="500+" {{ ($logFilters['err_http'] ?? '') === '500+' ? 'selected' : '' }}>500+
                            Server Error</option>
                    </select>
                </div>

                <div class="al-filter-group al-fg-wide">
                    <label for="f-err-user">Pengguna</label>
                    <select name="err_user_id" id="f-err-user" class="al-input al-select2"
                        data-placeholder="Semua User">
                        <option value="all">Semua User</option>
                        <option value="guest" {{ ($logFilters['err_user_id'] ?? '') === 'guest' ? 'selected' : '' }}>
                            Guest (Belum Login)</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}"
                                {{ (string) ($logFilters['err_user_id'] ?? 'all') === (string) $u->id ? 'selected' : '' }}>
                                {{ $u->name }} — {{ $u->email }} ({{ strtoupper($u->role) }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-err-from">Dari Tanggal</label>
                    <input type="date" name="log_date_from" id="f-err-from" class="al-input"
                        value="{{ $logFilters['log_date_from'] ?? '' }}">
                </div>

                <div class="al-filter-group">
                    <label for="f-err-to">Sampai Tanggal</label>
                    <input type="date" name="log_date_to" id="f-err-to" class="al-input"
                        value="{{ $logFilters['log_date_to'] ?? '' }}">
                </div>

                <div class="al-filter-group al-fg-sm">
                    <label for="f-err-limit">Tampilkan</label>
                    <select name="log_limit" id="f-err-limit" class="al-input al-select2">
                        @foreach ([50, 100, 200, 500] as $lim)
                            <option value="{{ $lim }}"
                                {{ (int) ($logFilters['log_limit'] ?? 200) === $lim ? 'selected' : '' }}>
                                {{ $lim }} Baris
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-btns">
                    <button type="submit" class="al-btn al-btn-primary">Filter Error</button>
                    <a href="{{ route('admin.logs.index', ['log_subtab' => 'errors']) }}"
                        class="al-btn al-btn-muted">Reset</a>
                </div>
            </form>

            {{-- Form Bulk Delete Checkbox untuk Error --}}
            <form action="{{ route('admin.logs.prune') }}" method="POST" id="form-bulk-delete-errors">
                @csrf
                <input type="hidden" name="delete_mode" value="selected">
                <input type="hidden" name="selected_target" value="errors">

                <div class="al-bulk-bar" id="bulk-bar-errors">
                    <div class="al-bulk-info">
                        <span class="al-bulk-count" id="count-selected-errors">0</span>
                        <span>log error dipilih</span>
                    </div>
                    <div class="al-bulk-actions">
                        <button type="button" class="al-btn al-btn-muted al-btn-sm btn-clear-selection"
                            data-target="errors">
                            Batal Pilih
                        </button>
                        <button type="button" class="al-btn al-btn-danger al-btn-sm btn-submit-bulk-delete"
                            data-form-id="form-bulk-delete-errors" data-target="errors" disabled>
                            🗑️ Hapus Terpilih
                        </button>
                    </div>
                </div>

                <div class="al-card">
                    <div class="al-table-wrap">
                        <table class="al-data-table" id="table-error-logs">
                            <thead>
                                <tr>
                                    <th class="al-col-chk text-center">
                                        <input type="checkbox" id="chk-all-errors" class="al-chk-master"
                                            data-target="errors" title="Pilih semua baris yang tampil">
                                    </th>
                                    <th>Waktu</th>
                                    <th>Pengguna</th>
                                    <th>Fitur &amp; Tipe Error</th>
                                    <th>HTTP</th>
                                    <th>Pesan Error, Lokasi &amp; Perangkat</th>
                                    <th>Status</th>
                                    <th class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($errorLogs as $err)
                                    @php
                                        $errPayload = [
                                            'id' => $err->id,
                                            'waktu' => $err->created_at,
                                            'user' =>
                                                ($err->user_name ?? 'Guest') . ' (' . ($err->user_email ?? '-') . ')',
                                            'role' => $err->user_role,
                                            'feature_module' => $err->feature_module,
                                            'error_type' => $err->error_type,
                                            'http_status' => $err->http_status,
                                            'error_code' => $err->error_code,
                                            'error_message' => $err->error_message,
                                            'exception_class' => $err->exception_class,
                                            'file_location' => $err->file_path
                                                ? $err->file_path . ':' . $err->line_number
                                                : '-',
                                            'route_name' => $err->route_name,
                                            'http_method' => $err->http_method,
                                            'url' => $err->url,
                                            'ip_address' => $err->ip_address,
                                            'device' => $err->device_summary ?? '-',
                                            'user_agent' => $err->user_agent,
                                            'request_payload' => $err->request_payload
                                                ? json_decode($err->request_payload, true)
                                                : null,
                                            'is_resolved' => (bool) $err->is_resolved,
                                            'resolved_by' => $err->resolver_name,
                                            'resolved_at' => $err->resolved_at,
                                        ];
                                    @endphp
                                    <tr
                                        class="al-searchable-row {{ $err->is_resolved ? 'al-row-resolved' : 'al-row-open' }}">
                                        <td class="al-col-chk text-center">
                                            <input type="checkbox" name="selected_ids[]" value="{{ $err->id }}"
                                                class="al-chk-row chk-errors" data-target="errors">
                                        </td>
                                        <td class="al-nowrap">
                                            <strong>{{ \Carbon\Carbon::parse($err->created_at)->format('d/m/Y') }}</strong>
                                            <div class="al-tiny-meta">
                                                {{ \Carbon\Carbon::parse($err->created_at)->format('H:i:s') }}
                                            </div>
                                            <div class="al-rel-time">
                                                {{ \Carbon\Carbon::parse($err->created_at)->diffForHumans() }}
                                            </div>
                                        </td>
                                        <td>
                                            <div class="al-user-cell">
                                                <strong>{{ $err->user_name ?? 'Guest' }}</strong>
                                                <span
                                                    class="al-role-badge role-{{ $err->user_role }}">{{ strtoupper($err->user_role) }}</span>
                                            </div>
                                            @if ($err->user_email)
                                                <div class="al-tiny-meta">{{ $err->user_email }}</div>
                                            @endif
                                            <div class="al-tiny-meta"><code
                                                    class="al-ip">{{ $err->ip_address ?? '-' }}</code></div>
                                        </td>
                                        <td>
                                            <span
                                                class="al-pill pill-slate">{{ strtoupper($err->feature_module) }}</span>
                                            <div class="al-action-code"><code>{{ $err->error_type }}</code></div>
                                            @if ($err->error_code)
                                                <div class="al-tiny-meta">{{ $err->error_code }}</div>
                                            @endif
                                        </td>
                                        <td class="al-nowrap">
                                            <span
                                                class="al-pill {{ $err->http_status >= 500 ? 'pill-danger' : 'pill-amber' }}">
                                                {{ $err->http_status }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="al-err-msg">
                                                {{ \Illuminate\Support\Str::limit($err->error_message, 140) }}
                                            </div>
                                            <div class="al-url-meta">
                                                <span
                                                    class="al-method-tag method-{{ strtolower($err->http_method) }}">{{ $err->http_method }}</span>
                                                <span>{{ \Illuminate\Support\Str::limit($err->url, 70) }}</span>
                                            </div>
                                            <div class="al-device-meta">
                                                💻 {{ $err->device_summary ?? 'Tidak diketahui' }}
                                                @if ($err->file_path)
                                                    · <span class="al-file-loc">📄
                                                        {{ $err->file_path }}:{{ $err->line_number }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="al-nowrap">
                                            @if ($err->is_resolved)
                                                <span class="al-pill pill-success">Resolved</span>
                                                @if ($err->resolver_name)
                                                    <div class="al-tiny-meta">oleh {{ $err->resolver_name }}</div>
                                                @endif
                                                @if ($err->resolved_at)
                                                    <div class="al-rel-time">
                                                        {{ \Carbon\Carbon::parse($err->resolved_at)->diffForHumans() }}
                                                    </div>
                                                @endif
                                            @else
                                                <span class="al-pill pill-danger">Open</span>
                                            @endif
                                        </td>
                                        <td class="al-nowrap text-center">
                                            <div class="al-row-actions">
                                                <button type="button" class="al-icon-btn btn-inspect-log"
                                                    title="Inspeksi Detail Error"
                                                    data-log-title="Detail Error #{{ $err->id }} (HTTP {{ $err->http_status }})"
                                                    data-log-json="{{ json_encode($errPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
                                                    🔍
                                                </button>
                                                <button type="button"
                                                    class="al-icon-btn btn-trigger-resolve {{ $err->is_resolved ? 'btn-reopen' : 'btn-resolve' }}"
                                                    data-resolve-url="{{ route('admin.logs.resolve', $err->id) }}"
                                                    title="{{ $err->is_resolved ? 'Buka Kembali (Open)' : 'Tandai Sudah Ditangani (Resolved)' }}">
                                                    {{ $err->is_resolved ? '↩' : '✓' }}
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="al-empty">Tidak ada error akses tercatat sesuai filter.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>

            {{-- Form Hidden untuk Toggle Resolve/Reopen (terpisah dari form bulk delete agar tidak nested form) --}}
            <form method="POST" id="form-toggle-resolve-error" style="display:none;">
                @csrf
            </form>
        </section>
    </div>
@endsection

@push('scripts')
    @php
        $alJsRel = 'assets-dashboard/admin/js/activity-logs.js';
        $alJsPath = public_path($alJsRel);
        $alJsVer = is_file($alJsPath) ? (filemtime($alJsPath) ?: '20261227-1') : '20261227-1';
    @endphp
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset($alJsRel) }}?v={{ $alJsVer }}"></script>
@endpush

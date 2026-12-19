@extends('admin.frame-admin')

@section('title', 'Log Aktivitas User & Error Akses')
@section('breadcrumb', 'Log Aktivitas & Error')
@section('page_title', 'Monitoring Aktivitas User & Error Akses')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/activity-logs.css') }}">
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
    <div class="al-page">
        {{-- =================================================================
             1. KPI RINGKASAN AKTIVITAS & ERROR AKSES
             ================================================================= --}}
        <div class="al-kpi-grid">
            <div class="al-kpi-card kpi-blue">
                <div class="al-kpi-icon">📘</div>
                <div class="al-kpi-body">
                    <span class="al-kpi-label">Total Aktivitas Terekam</span>
                    <strong class="al-kpi-value">{{ number_format($activitySummary['total_activities'] ?? 0) }}</strong>
                    <small class="al-kpi-sub">+{{ number_format($activitySummary['today_activities'] ?? 0) }} hari
                        ini</small>
                </div>
            </div>

            <div class="al-kpi-card kpi-cyan">
                <div class="al-kpi-icon">🔐</div>
                <div class="al-kpi-body">
                    <span class="al-kpi-label">Login & Tryout Hari Ini</span>
                    <strong class="al-kpi-value">
                        {{ number_format($activitySummary['today_logins'] ?? 0) }}
                        <span class="al-kpi-slash">/</span>
                        {{ number_format($activitySummary['today_tryouts'] ?? 0) }}
                    </strong>
                    <small class="al-kpi-sub">Login User / Sesi Tryout CAT</small>
                </div>
            </div>

            <div class="al-kpi-card kpi-amber">
                <div class="al-kpi-icon">📦</div>
                <div class="al-kpi-body">
                    <span class="al-kpi-label">Pengambilan Paket Hari Ini</span>
                    <strong class="al-kpi-value">{{ number_format($activitySummary['today_checkouts'] ?? 0) }}</strong>
                    <small class="al-kpi-sub">Checkout, Verifikasi & Aktivasi</small>
                </div>
            </div>

            <div class="al-kpi-card {{ ($activitySummary['unresolved_errors'] ?? 0) > 0 ? 'kpi-danger' : 'kpi-emerald' }}">
                <div class="al-kpi-icon">🚨</div>
                <div class="al-kpi-body">
                    <span class="al-kpi-label">Error Akses Belum Selesai</span>
                    <strong class="al-kpi-value">{{ number_format($activitySummary['unresolved_errors'] ?? 0) }}</strong>
                    <small class="al-kpi-sub">
                        Total {{ number_format($activitySummary['total_errors'] ?? 0) }} error
                        ({{ number_format($activitySummary['today_errors'] ?? 0) }} hari ini)
                    </small>
                </div>
            </div>
        </div>

        {{-- =================================================================
             2. REKAP DUA KOLOM: AKTIVITAS PER MODUL & ERROR PER FITUR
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
                                <th class="text-right">Hari Ini</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($activityRecapByModule as $rec)
                                <tr class="al-clickable-row"
                                    data-quick-filter-url="{{ route('admin.logs.index', ['log_subtab' => 'activities', 'log_module' => $rec->module]) }}">
                                    <td><span class="al-pill pill-blue">{{ strtoupper($rec->module) }}</span></td>
                                    <td class="text-right"><strong>{{ number_format($rec->today_total) }}</strong></td>
                                    <td class="text-right">{{ number_format($rec->total) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="al-empty">Belum ada aktivitas user yang tercatat.</td>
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
                                        <div class="al-tiny-meta">
                                            Terakhir: {{ \Carbon\Carbon::parse($ef->last_error_at)->diffForHumans() }}
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="al-pill {{ $ef->open_errors > 0 ? 'pill-danger' : 'pill-success' }}">
                                            {{ $ef->open_errors }}
                                        </span>
                                    </td>
                                    <td class="text-center">{{ $ef->count_403 }}</td>
                                    <td class="text-center">{{ $ef->count_404 }}</td>
                                    <td class="text-center">{{ $ef->count_500 }}</td>
                                    <td class="text-right"><strong>{{ number_format($ef->total_errors) }}</strong></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="al-empty">Belum ada error akses tercatat di seluruh fitur.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- =================================================================
             3. BAR SUB-TAB & AKSI PEMBERSIHAN LOG LAMA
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

            <form action="{{ route('admin.logs.prune') }}" method="POST" id="form-prune-logs">
                @csrf
                <input type="hidden" name="days" value="30">
                <button type="button" class="al-btn al-btn-muted" id="btn-prune-logs">
                    🧹 Bersihkan Log &gt;30 Hari
                </button>
            </form>
        </div>

        {{-- =================================================================
             4. PANE A: TABEL RIWAYAT AKTIVITAS USER
             ================================================================= --}}
        <section class="al-pane {{ $activeSubtab === 'activities' ? 'active' : '' }}" id="pane-activities">
            <form method="GET" action="{{ route('admin.logs.index') }}" class="al-filter-bar">
                <input type="hidden" name="log_subtab" value="activities">

                <div class="al-filter-group">
                    <label for="f-log-module">Modul</label>
                    <select name="log_module" id="f-log-module" class="al-input">
                        <option value="all">Semua Modul</option>
                        @foreach (['auth', 'beranda', 'dashboard', 'tryout', 'tryout_cat', 'material', 'psikotes', 'package', 'package_payment', 'transaction', 'diagnostic', 'settings', 'admin', 'system'] as $m)
                            <option value="{{ $m }}"
                                {{ ($logFilters['log_module'] ?? 'all') === $m ? 'selected' : '' }}>
                                {{ strtoupper($m) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-log-user">Pengguna</label>
                    <select name="log_user_id" id="f-log-user" class="al-input">
                        <option value="all">Semua User</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}"
                                {{ (string) ($logFilters['log_user_id'] ?? 'all') === (string) $u->id ? 'selected' : '' }}>
                                {{ $u->name }} ({{ strtoupper($u->role) }})
                            </option>
                        @endforeach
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

                <div class="al-filter-btns">
                    <button type="submit" class="al-btn al-btn-primary">Terapkan Filter</button>
                    <a href="{{ route('admin.logs.index', ['log_subtab' => 'activities']) }}"
                        class="al-btn al-btn-muted">Reset</a>
                </div>
            </form>

            <div class="al-card">
                <div class="al-table-wrap">
                    <table class="al-data-table" id="table-activity-logs">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Pengguna</th>
                                <th>Modul &amp; Aksi</th>
                                <th>Deskripsi &amp; Endpoint</th>
                                <th>HTTP / Durasi</th>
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
                                        'user' => ($log->user_name ?? 'Guest') . ' (' . ($log->user_email ?? '-') . ')',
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
                                        'user_agent' => $log->user_agent,
                                        'metadata' => $log->metadata ? json_decode($log->metadata, true) : null,
                                    ];
                                @endphp
                                <tr class="al-searchable-row">
                                    <td class="al-nowrap">
                                        <strong>{{ \Carbon\Carbon::parse($log->created_at)->format('d/m/Y') }}</strong>
                                        <div class="al-tiny-meta">
                                            {{ \Carbon\Carbon::parse($log->created_at)->format('H:i:s') }}</div>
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
                                    </td>
                                    <td>
                                        <div class="al-desc-text">{{ $log->description }}</div>
                                        <div class="al-url-meta">
                                            <span class="al-method-tag">{{ $log->http_method }}</span>
                                            <span>{{ \Illuminate\Support\Str::limit($log->url, 80) }}</span>
                                        </div>
                                    </td>
                                    <td class="al-nowrap">
                                        <span
                                            class="al-pill {{ $log->status_code >= 400 ? 'pill-danger' : 'pill-success' }}">
                                            {{ $log->status_code }}
                                        </span>
                                        @if ($log->duration_ms !== null)
                                            <div class="al-tiny-meta">{{ $log->duration_ms }} ms</div>
                                        @endif
                                    </td>
                                    <td class="al-nowrap"><code class="al-ip">{{ $log->ip_address ?? '-' }}</code></td>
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
                                    <td colspan="7" class="al-empty">Tidak ada data aktivitas user yang sesuai filter.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        {{-- =================================================================
             5. PANE B: TABEL LOG ERROR AKSES SEMUA FITUR
             ================================================================= --}}
        <section class="al-pane {{ $activeSubtab === 'errors' ? 'active' : '' }}" id="pane-errors">
            <form method="GET" action="{{ route('admin.logs.index') }}" class="al-filter-bar">
                <input type="hidden" name="log_subtab" value="errors">

                <div class="al-filter-group">
                    <label for="f-err-feature">Fitur</label>
                    <select name="err_feature" id="f-err-feature" class="al-input">
                        <option value="all">Semua Fitur</option>
                        @foreach (['auth', 'beranda', 'dashboard', 'tryout_cat', 'material', 'psikotes', 'package_payment', 'diagnostic', 'settings', 'admin', 'system'] as $f)
                            <option value="{{ $f }}"
                                {{ ($logFilters['err_feature'] ?? 'all') === $f ? 'selected' : '' }}>
                                {{ strtoupper($f) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-err-type">Tipe Error</label>
                    <select name="err_type" id="f-err-type" class="al-input">
                        <option value="all">Semua Tipe</option>
                        @foreach (['auth_error', 'access_denied', 'not_found', 'validation_error', 'csrf_expired', 'rate_limit', 'server_exception', 'client_ajax_error'] as $et)
                            <option value="{{ $et }}"
                                {{ ($logFilters['err_type'] ?? 'all') === $et ? 'selected' : '' }}>
                                {{ $et }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="al-filter-group">
                    <label for="f-err-status">Status</label>
                    <select name="err_status" id="f-err-status" class="al-input">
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
                    <label for="f-err-from">Dari Tanggal</label>
                    <input type="date" name="log_date_from" id="f-err-from" class="al-input"
                        value="{{ $logFilters['log_date_from'] ?? '' }}">
                </div>

                <div class="al-filter-group">
                    <label for="f-err-to">Sampai Tanggal</label>
                    <input type="date" name="log_date_to" id="f-err-to" class="al-input"
                        value="{{ $logFilters['log_date_to'] ?? '' }}">
                </div>

                <div class="al-filter-btns">
                    <button type="submit" class="al-btn al-btn-primary">Filter Error</button>
                    <a href="{{ route('admin.logs.index', ['log_subtab' => 'errors']) }}"
                        class="al-btn al-btn-muted">Reset</a>
                </div>
            </form>

            <div class="al-card">
                <div class="al-table-wrap">
                    <table class="al-data-table" id="table-error-logs">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Pengguna</th>
                                <th>Fitur &amp; Tipe Error</th>
                                <th>HTTP</th>
                                <th>Pesan Error &amp; Lokasi</th>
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
                                        'user' => ($err->user_name ?? 'Guest') . ' (' . ($err->user_email ?? '-') . ')',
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
                                        'user_agent' => $err->user_agent,
                                        'request_payload' => $err->request_payload
                                            ? json_decode($err->request_payload, true)
                                            : null,
                                        'is_resolved' => (bool) $err->is_resolved,
                                        'resolved_by' => $err->resolver_name,
                                        'resolved_at' => $err->resolved_at,
                                    ];
                                @endphp
                                <tr class="al-searchable-row {{ $err->is_resolved ? 'al-row-resolved' : 'al-row-open' }}">
                                    <td class="al-nowrap">
                                        <strong>{{ \Carbon\Carbon::parse($err->created_at)->format('d/m/Y') }}</strong>
                                        <div class="al-tiny-meta">
                                            {{ \Carbon\Carbon::parse($err->created_at)->format('H:i:s') }}</div>
                                    </td>
                                    <td>
                                        <div class="al-user-cell">
                                            <strong>{{ $err->user_name ?? 'Guest' }}</strong>
                                            <span
                                                class="al-role-badge role-{{ $err->user_role }}">{{ strtoupper($err->user_role) }}</span>
                                        </div>
                                        <div class="al-tiny-meta">{{ $err->ip_address ?? '-' }}</div>
                                    </td>
                                    <td>
                                        <span class="al-pill pill-slate">{{ strtoupper($err->feature_module) }}</span>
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
                                            {{ \Illuminate\Support\Str::limit($err->error_message, 130) }}</div>
                                        <div class="al-url-meta">
                                            <span class="al-method-tag">{{ $err->http_method }}</span>
                                            <span>{{ \Illuminate\Support\Str::limit($err->url, 70) }}</span>
                                        </div>
                                        @if ($err->file_path)
                                            <div class="al-file-loc">📄 {{ $err->file_path }}:{{ $err->line_number }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="al-nowrap">
                                        @if ($err->is_resolved)
                                            <span class="al-pill pill-success">Resolved</span>
                                            @if ($err->resolver_name)
                                                <div class="al-tiny-meta">oleh {{ $err->resolver_name }}</div>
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
                                            <form action="{{ route('admin.logs.resolve', $err->id) }}" method="POST"
                                                class="form-resolve-error">
                                                @csrf
                                                <button type="submit"
                                                    class="al-icon-btn {{ $err->is_resolved ? 'btn-reopen' : 'btn-resolve' }}"
                                                    title="{{ $err->is_resolved ? 'Buka Kembali (Open)' : 'Tandai Sudah Ditangani (Resolved)' }}">
                                                    {{ $err->is_resolved ? '↩' : '✓' }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="al-empty">Tidak ada error akses tercatat sesuai filter.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/activity-logs.js') }}"></script>
@endpush

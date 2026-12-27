@extends('admin.frame-admin')

@section('title', 'Monitoring Hasil & Peringkat Tryout')
@section('breadcrumb', 'Hasil & Peringkat TO')
@section('page_title', 'Monitoring Hasil Tryout & Peringkat Peserta')

@push('styles')
    @php
        $tmCssRel = 'assets-dashboard/admin/css/features/tryout-monitoring.css';
        $tmCssPath = public_path($tmCssRel);
        $tmCssVer = is_file($tmCssPath) ? (filemtime($tmCssPath) ?: '20261227-1') : '20261227-1';
    @endphp
    <link rel="stylesheet" href="{{ asset($tmCssRel) }}?v={{ $tmCssVer }}">
@endpush

@section('header_actions')
    <div class="tm-header-actions">
        @if ($selectedTryout)
            <a href="{{ route('admin.tryout-monitoring.export', ['tryoutId' => $selectedTryout->id, 'mode' => 'leaderboard']) }}"
                class="tm-btn-soft tm-btn-emerald-soft" title="Unduh Peringkat CSV">
                <span>📥</span>
                <span>Export Ranking CSV</span>
            </a>
            <a href="{{ route('admin.tryout-monitoring.export', ['tryoutId' => $selectedTryout->id, 'mode' => 'attempts']) }}"
                class="tm-btn-soft" title="Unduh Semua Percobaan CSV">
                <span>📄</span>
                <span class="tm-hide-xs">Export Semua Percobaan</span>
            </a>
        @endif
    </div>
@endsection

@section('content')
    {{-- =====================================================================
         1. BANNER PERAN AKSES (ADMIN VS INSTRUKTUR / MENTOR)
         ===================================================================== --}}
    <div class="tm-role-banner {{ $isAdmin ? 'role-admin' : 'role-instructor' }}">
        <div class="tm-rb-left">
            <div class="tm-rb-icon">{{ $isAdmin ? '🛡️' : '👨‍🏫' }}</div>
            <div>
                <h2 class="tm-rb-title">
                    {{ $isAdmin ? 'Pantau Seluruh Hasil Tryout, Peringkat & Riwayat Percobaan' : 'Pantau Perkembangan & Peringkat Peserta Paket Bimbingan Anda' }}
                </h2>
                <p class="tm-rb-desc">
                    @if ($isAdmin)
                        Anda memiliki kontrol penuh untuk melihat peringkat tiap paket Tryout, mengevaluasi rincian skor per
                        kategori, serta menghapus sesi percobaan peserta jika diperlukan.
                    @else
                        Menampilkan khusus Tryout yang terhubung dengan paket tempat akun Anda terdaftar sebagai mentor:
                        <strong>
                            {{ $scope['mentor_packages']->pluck('name')->implode(', ') ?: 'Belum ada paket yang ditugaskan' }}
                        </strong>.
                    @endif
                </p>
            </div>
        </div>
        <div class="tm-rb-right">
            <div class="tm-rb-mini-stat">
                <small>TO Terpantau</small>
                <strong>{{ $globalStats['total_tryouts'] }} Paket</strong>
            </div>
            <div class="tm-rb-mini-stat">
                <small>Total Percobaan</small>
                <strong>{{ $globalStats['total_attempts'] }} Sesi</strong>
            </div>
        </div>
    </div>

    @if ($tryoutCards->isEmpty())
        {{-- EMPTY STATE JIKA BELUM ADA TRYOUT TERSEDIA --}}
        <div class="tm-empty-hero">
            <div class="tm-eh-icon">📭</div>
            <h3>{{ $isAdmin ? 'Belum Ada Paket Tryout Terdaftar' : 'Belum Ada Paket Tryout pada Bimbingan Anda' }}</h3>
            <p>
                @if ($isAdmin)
                    Buat Master Tryout terlebih dahulu untuk mulai memantau hasil pengerjaan dan peringkat peserta.
                @else
                    Akun instruktur Anda saat ini belum terdaftar sebagai mentor (<strong>Private 1-on-1</strong>) pada
                    paket belajar yang memiliki Tryout. Hubungi Admin untuk menautkan akun Anda di menu <strong>Paket & Isi
                        Bundling</strong>.
                @endif
            </p>
            @if ($isAdmin)
                <a href="{{ route('admin.tryouts.index') }}" class="tm-btn-primary">🗂️ Buka Master Tryout</a>
            @endif
        </div>
    @else
        {{-- =====================================================================
             2. KPI STRIP RINGKASAN (BERWARNA & RESPONSIF)
             ===================================================================== --}}
        <div class="tm-kpi-grid">
            <div class="tm-kpi-card kpi-blue">
                <div class="tm-kpi-head">
                    <span>Peserta Unik (TO Ini)</span>
                    <span class="tm-kpi-ico">👥</span>
                </div>
                <strong class="tm-kpi-val">{{ $tryoutSummary['unique_participants'] }}</strong>
                <small class="tm-kpi-sub">{{ $tryoutSummary['total_attempts'] }} total percobaan
                    ({{ $tryoutSummary['ongoing_attempts'] }} berlangsung)</small>
            </div>

            <div class="tm-kpi-card kpi-emerald">
                <div class="tm-kpi-head">
                    <span>Kelulusan Passing Grade</span>
                    <span class="tm-kpi-ico">✅</span>
                </div>
                <strong class="tm-kpi-val">{{ $tryoutSummary['pass_rate_users'] }}%</strong>
                <small class="tm-kpi-sub">{{ $tryoutSummary['passed_users'] }} dari
                    {{ $tryoutSummary['unique_participants'] }} peserta lulus PG</small>
            </div>

            <div class="tm-kpi-card kpi-amber">
                <div class="tm-kpi-head">
                    <span>Skor Tertinggi (Top #1)</span>
                    <span class="tm-kpi-ico">🏆</span>
                </div>
                <strong class="tm-kpi-val">{{ $tryoutSummary['highest_score'] }} <small>Poin</small></strong>
                <small class="tm-kpi-sub">Skor terendah: {{ $tryoutSummary['lowest_score'] }} poin</small>
            </div>

            <div class="tm-kpi-card kpi-violet">
                <div class="tm-kpi-head">
                    <span>Rata-rata Skor & Durasi</span>
                    <span class="tm-kpi-ico">📊</span>
                </div>
                <strong class="tm-kpi-val">{{ $tryoutSummary['avg_score'] }} <small>Poin</small></strong>
                <small class="tm-kpi-sub">Rata-rata durasi: {{ $tryoutSummary['avg_duration_label'] }}</small>
            </div>
        </div>

        {{-- =====================================================================
             3. PEMILIH PAKET TRYOUT (DROPDOWN CEPAT + KARTU RINGKAS)
             ===================================================================== --}}
        <section class="tm-card tm-selector-card">
            <div class="tm-card-head">
                <div>
                    <h3 class="tm-card-title">🗂️ Pilih Paket Tryout yang Dipantau</h3>
                    <p class="tm-card-sub">Klik salah satu kartu paket Tryout di bawah untuk melihat peringkat dan seluruh
                        riwayat pengerjaan peserta.</p>
                </div>
                <div class="tm-select-wrap">
                    <select id="tm-tryout-select" class="tm-select-input" onchange="window.location.href=this.value">
                        @foreach ($tryoutCards as $tc)
                            <option
                                value="{{ route('admin.tryout-monitoring.index', ['tryout_id' => $tc->id, 'tab' => $activeTab]) }}"
                                {{ $selectedTryout && $selectedTryout->id === $tc->id ? 'selected' : '' }}>
                                [{{ $tc->code }}] {{ $tc->title }} ({{ $tc->unique_users }} peserta •
                                {{ $tc->attempts_count }} sesi)
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="tm-tryout-scroller">
                @foreach ($tryoutCards as $tc)
                    @php
                        $isSelected = $selectedTryout && $selectedTryout->id === $tc->id;
                    @endphp
                    <a href="{{ route('admin.tryout-monitoring.index', ['tryout_id' => $tc->id, 'tab' => $activeTab]) }}"
                        class="tm-to-chip {{ $isSelected ? 'active' : '' }}">
                        <div class="tm-tc-top">
                            <span class="tm-code-tag">{{ $tc->code }}</span>
                            <span
                                class="tm-pass-pill {{ $tc->pass_rate >= 60 ? 'is-good' : ($tc->pass_rate > 0 ? 'is-mid' : 'is-empty') }}">
                                {{ $tc->pass_rate }}% PG
                            </span>
                        </div>
                        <strong class="tm-tc-title">{{ Str::limit($tc->title, 44) }}</strong>
                        @if (!empty($tc->packages_list))
                            <div class="tm-tc-pkgs">📦 {{ Str::limit(implode(', ', $tc->packages_list), 38) }}</div>
                        @endif
                        <div class="tm-tc-meta">
                            <span>👥 <b>{{ $tc->unique_users }}</b> peserta</span>
                            <span>📝 <b>{{ $tc->attempts_count }}</b> sesi</span>
                            <span>⭐ <b>{{ $tc->avg_score }}</b></span>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>

        {{-- =====================================================================
             4. ANALITIK PER KATEGORI & DISTRIBUSI KELULUSAN (TO TERPILIH)
             ===================================================================== --}}
        @if ($categoryAnalytics->isNotEmpty())
            <section class="tm-card tm-analytics-card">
                <div class="tm-card-head">
                    <div>
                        <h3 class="tm-card-title">
                            🎯 Analitik Sub-Tes & Ambang Batas — <span
                                class="tm-highlight-blue">[{{ $selectedTryout->code }}]
                                {{ $selectedTryout->title }}</span>
                        </h3>
                        <p class="tm-card-sub">Perbandingan rata-rata skor peserta terhadap Passing Grade (PG) pada setiap
                            kategori ujian.</p>
                    </div>
                    <div class="tm-dist-pills">
                        <span class="tm-pill pill-emerald-soft">✅ Lulus PG:
                            <b>{{ $tryoutSummary['passed_attempts'] }}</b></span>
                        <span class="tm-pill pill-rose-soft">⚠️ Belum PG:
                            <b>{{ $tryoutSummary['failed_attempts'] }}</b></span>
                        @if ($tryoutSummary['ongoing_attempts'] > 0)
                            <span class="tm-pill pill-amber-soft">⏳ Berlangsung:
                                <b>{{ $tryoutSummary['ongoing_attempts'] }}</b></span>
                        @endif
                    </div>
                </div>

                <div class="tm-cat-analytics-grid">
                    @foreach ($categoryAnalytics as $ca)
                        @php
                            $catSlug = strtolower($ca->category);
                            $catTheme = match ($catSlug) {
                                'twk' => 'theme-blue',
                                'tiu' => 'theme-violet',
                                'tkp' => 'theme-emerald',
                                'mtk' => 'theme-amber',
                                'psikotes' => 'theme-rose',
                                default => 'theme-cyan',
                            };
                        @endphp
                        <div class="tm-cat-box {{ $catTheme }}">
                            <div class="tm-cb-head">
                                <span class="tm-cat-badge cat-{{ $catSlug }}">{{ $ca->category }}</span>
                                <span class="tm-cb-pg">PG: <strong>{{ $ca->passing_grade }}</strong></span>
                            </div>
                            <div class="tm-cb-score-row">
                                <strong>{{ $ca->avg_score }}</strong>
                                <span>rata-rata poin</span>
                            </div>
                            <div class="tm-cb-bar">
                                <div class="tm-cb-fill" style="width: {{ min(100, max(0, $ca->pass_rate)) }}%"></div>
                            </div>
                            <div class="tm-cb-foot">
                                <span>Lolos PG: <b>{{ $ca->passed_count }}/{{ $ca->total_count }}</b>
                                    ({{ $ca->pass_rate }}%)
                                </span>
                                <span>Max: <b>{{ $ca->max_score }}</b></span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- =====================================================================
             5. PANEL UTAMA: TAB PERINGKAT (LEADERBOARD) & TAB RIWAYAT PERCOBAAN
             ===================================================================== --}}
        <section class="tm-card tm-main-board">
            {{-- Tab Switcher + Filter Toolbar --}}
            <div class="tm-board-toolbar">
                <div class="tm-tabs" role="tablist">
                    <button type="button" class="tm-tab-btn {{ $activeTab === 'leaderboard' ? 'active' : '' }}"
                        data-tm-tab="leaderboard" role="tab">
                        <span>🏆</span>
                        <span>Peringkat Peserta</span>
                        <span class="tm-tab-count">{{ $leaderboard->count() }}</span>
                    </button>
                    <button type="button" class="tm-tab-btn {{ $activeTab === 'attempts' ? 'active' : '' }}"
                        data-tm-tab="attempts" role="tab">
                        <span>📋</span>
                        <span>Semua Percobaan</span>
                        <span class="tm-tab-count">{{ $attemptsList->count() }}</span>
                    </button>
                </div>

                <div class="tm-filter-group">
                    <div class="tm-search-box">
                        <span>🔍</span>
                        <input type="text" id="tm-search-input" class="tm-input"
                            placeholder="Cari nama atau email peserta..." autocomplete="off">
                    </div>
                    <select id="tm-status-filter" class="tm-input tm-select-sm">
                        <option value="all">Semua Status</option>
                        <option value="passed">✅ Lulus PG</option>
                        <option value="failed">⚠️ Belum Lulus PG</option>
                        <option value="ongoing">⏳ Sedang Ujian</option>
                    </select>
                </div>
            </div>

            {{-- ================================================================
                 TAB A: PERINGKAT / LEADERBOARD PESERTA PER PAKET TRYOUT
                 ================================================================ --}}
            <div class="tm-pane {{ $activeTab === 'leaderboard' ? 'active' : '' }}" id="tm-pane-leaderboard">
                @if ($leaderboard->isEmpty())
                    <div class="tm-empty-box">
                        <div class="tm-eb-ico">🏁</div>
                        <h4>Belum Ada Peserta yang Menyelesaikan Tryout Ini</h4>
                        <p>Peringkat akan terbentuk otomatis segera setelah ada peserta yang menyelesaikan ujian pada
                            <strong>{{ $selectedTryout->title }}</strong>.
                        </p>
                    </div>
                @else
                    {{-- PODIUM TOP 3 JUARA --}}
                    @php
                        $topThree = $leaderboard->take(3);
                    @endphp
                    <div class="tm-podium-grid">
                        @foreach ($topThree as $top)
                            @php
                                $medalClass =
                                    $top->rank === 1
                                        ? 'podium-gold'
                                        : ($top->rank === 2
                                            ? 'podium-silver'
                                            : 'podium-bronze');
                                $medalEmoji = $top->rank === 1 ? '🥇' : ($top->rank === 2 ? '🥈' : '🥉');
                                $rankLabel =
                                    $top->rank === 1
                                        ? 'Peringkat #1'
                                        : ($top->rank === 2
                                            ? 'Peringkat #2'
                                            : 'Peringkat #3');
                            @endphp
                            <div class="tm-podium-card {{ $medalClass }}">
                                <div class="tm-pod-top">
                                    <span class="tm-pod-rank">{{ $medalEmoji }} {{ $rankLabel }}</span>
                                    <span class="tm-status-badge {{ $top->is_passed ? 'st-pass' : 'st-fail' }}">
                                        {{ $top->is_passed ? 'Lulus PG' : 'Belum PG' }}
                                    </span>
                                </div>
                                <div class="tm-pod-user">
                                    <div class="tm-avatar">{{ $top->initials }}</div>
                                    <div class="tm-pod-user-meta">
                                        <strong>{{ $top->user_name }}</strong>
                                        <small>{{ $top->user_email }}</small>
                                    </div>
                                </div>
                                <div class="tm-pod-score-box">
                                    <div>
                                        <small>Skor Terbaik</small>
                                        <strong class="tm-pod-score">{{ $top->total_score }}</strong>
                                    </div>
                                    <div class="tm-pod-extra">
                                        <span>🎯 {{ $top->accuracy_pct }}%</span>
                                        <span>⏱️ {{ $top->duration_label }}</span>
                                        <span>🔄 {{ $top->user_attempts_count }}x coba</span>
                                    </div>
                                </div>
                                @if (!empty($top->category_scores))
                                    <div class="tm-pod-cats">
                                        @foreach ($top->category_scores as $cName => $cData)
                                            <span class="tm-mini-cat {{ $cData['is_passed'] ? 'mc-pass' : 'mc-fail' }}">
                                                {{ $cName }}: <b>{{ $cData['score'] }}</b>
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                                <button type="button" class="tm-btn-detail-full"
                                    onclick="openAttemptDetailModal({{ $top->id }})">
                                    🔍 Lihat Rapor & Analisis Detail
                                </button>
                            </div>
                        @endforeach
                    </div>

                    {{-- TABEL LEADERBOARD LENGKAP (RESPONSIF CARD DI HP) --}}
                    <div class="tm-table-wrap">
                        <table class="tm-table" id="tm-leaderboard-table">
                            <thead>
                                <tr>
                                    <th style="width:76px;">Rank</th>
                                    <th>Peserta</th>
                                    @foreach ($categoryRules as $rl)
                                        <th class="text-center">
                                            {{ strtoupper($rl->category) }}
                                            @if ($rl->passing_grade > 0)
                                                <small class="tm-th-sub">PG {{ $rl->passing_grade }}</small>
                                            @endif
                                        </th>
                                    @endforeach
                                    <th class="text-center">Total Skor</th>
                                    <th class="text-center">Akurasi & Durasi</th>
                                    <th class="text-center">Status PG</th>
                                    <th class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($leaderboard as $row)
                                    @php
                                        $rankBadgeClass =
                                            $row->rank === 1
                                                ? 'rk-1'
                                                : ($row->rank === 2
                                                    ? 'rk-2'
                                                    : ($row->rank === 3
                                                        ? 'rk-3'
                                                        : 'rk-n'));
                                    @endphp
                                    <tr class="tm-filter-row"
                                        data-search="{{ strtolower($row->user_name . ' ' . $row->user_email) }}"
                                        data-status="{{ $row->is_passed ? 'passed' : 'failed' }}">
                                        <td data-label="Peringkat">
                                            <span class="tm-rank-badge {{ $rankBadgeClass }}">
                                                @if ($row->rank === 1)
                                                    🥇
                                                @elseif ($row->rank === 2)
                                                    🥈
                                                @elseif ($row->rank === 3)
                                                    🥉
                                                @endif
                                                #{{ $row->rank }}
                                            </span>
                                        </td>
                                        <td data-label="Peserta">
                                            <div class="tm-user-cell">
                                                <div class="tm-avatar sm">{{ $row->initials }}</div>
                                                <div>
                                                    <strong class="tm-user-name">{{ $row->user_name }}</strong>
                                                    <small class="tm-user-email">{{ $row->user_email }}</small>
                                                    <div class="tm-user-submeta">
                                                        <span>🔄 {{ $row->user_attempts_count }}x percobaan</span>
                                                        @if ($row->score_improvement > 0)
                                                            <span class="tm-delta-up">▲ +{{ $row->score_improvement }}
                                                                poin</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        @foreach ($categoryRules as $rl)
                                            @php
                                                $cKey = strtoupper(trim((string) $rl->category));
                                                $cInfo = $row->category_scores[$cKey] ?? [
                                                    'score' => 0,
                                                    'is_passed' => false,
                                                ];
                                            @endphp
                                            <td class="text-center" data-label="{{ $cKey }}">
                                                <span
                                                    class="tm-score-chip {{ $cInfo['is_passed'] ? 'sc-pass' : 'sc-fail' }}">
                                                    {{ $cInfo['score'] }}
                                                </span>
                                            </td>
                                        @endforeach
                                        <td class="text-center" data-label="Total Skor">
                                            <strong class="tm-total-score">{{ $row->total_score }}</strong>
                                        </td>
                                        <td class="text-center" data-label="Akurasi & Durasi">
                                            <div class="tm-metric-cell">
                                                <span class="tm-acc-pill">🎯 {{ $row->accuracy_pct }}%</span>
                                                <small>⏱️ {{ $row->duration_label }}</small>
                                            </div>
                                        </td>
                                        <td class="text-center" data-label="Status PG">
                                            <span class="tm-status-badge {{ $row->is_passed ? 'st-pass' : 'st-fail' }}">
                                                {{ $row->is_passed ? '✅ Lulus PG' : '⚠️ Belum PG' }}
                                            </span>
                                        </td>
                                        <td class="text-right" data-label="Aksi">
                                            <div class="tm-action-btns">
                                                <button type="button" class="tm-btn-xs tm-btn-info"
                                                    onclick="openAttemptDetailModal({{ $row->id }})">
                                                    🔍 Rapor
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- ================================================================
                 TAB B: SEMUA RIWAYAT PERCOBAAN (TERMASUK HAPUS UNTUK ADMIN)
                 ================================================================ --}}
            <div class="tm-pane {{ $activeTab === 'attempts' ? 'active' : '' }}" id="tm-pane-attempts">
                @if ($isAdmin && $attemptsList->isNotEmpty())
                    {{-- TOOLBAR BULK DELETE KHUSUS ADMIN --}}
                    <div class="tm-bulk-bar" id="tm-bulk-bar">
                        <div class="tm-bulk-left">
                            <label class="tm-chk-wrap">
                                <input type="checkbox" id="tm-check-all" onchange="toggleAllAttemptChecks(this.checked)">
                                <span>Pilih Semua Tampil</span>
                            </label>
                            <span class="tm-bulk-counter" id="tm-bulk-counter">0 percobaan dipilih</span>
                        </div>
                        <button type="button" class="tm-btn-danger-sm" id="tm-btn-bulk-delete"
                            onclick="confirmBulkDeleteAttempts()" disabled>
                            🗑️ Hapus Percobaan Terpilih
                        </button>
                    </div>
                @endif

                @if ($attemptsList->isEmpty())
                    <div class="tm-empty-box">
                        <div class="tm-eb-ico">📝</div>
                        <h4>Belum Ada Riwayat Percobaan pada Tryout Ini</h4>
                        <p>Semua sesi ujian peserta (baik yang sudah selesai maupun yang sedang berlangsung) akan muncul di
                            sini.</p>
                    </div>
                @else
                    <div class="tm-table-wrap">
                        <table class="tm-table" id="tm-attempts-table">
                            <thead>
                                <tr>
                                    @if ($isAdmin)
                                        <th style="width:42px;" class="text-center">✓</th>
                                    @endif
                                    <th>Peserta & Sesi</th>
                                    <th class="text-center">Rincian Skor Kategori</th>
                                    <th class="text-center">Skor Total</th>
                                    <th class="text-center">Waktu & Durasi</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($attemptsList as $att)
                                    @php
                                        $rowStatus = !$att->is_finished
                                            ? 'ongoing'
                                            : ($att->is_passed
                                                ? 'passed'
                                                : 'failed');
                                        $deletePayload = [
                                            'id' => $att->id,
                                            'user_name' => $att->user_name,
                                            'attempt_number' => $att->attempt_number,
                                            'total_score' => $att->total_score,
                                            'tryout_code' => $selectedTryout->code,
                                            'url' => route('admin.tryout-monitoring.attempt.delete', $att->id),
                                        ];
                                    @endphp
                                    <tr class="tm-filter-row"
                                        data-search="{{ strtolower($att->user_name . ' ' . $att->user_email . ' #' . $att->id) }}"
                                        data-status="{{ $rowStatus }}">
                                        @if ($isAdmin)
                                            <td class="text-center tm-chk-cell" data-label="Pilih">
                                                <input type="checkbox" class="tm-attempt-chk"
                                                    value="{{ $att->id }}" onchange="syncAttemptBulkBar()">
                                            </td>
                                        @endif
                                        <td data-label="Peserta & Sesi">
                                            <div class="tm-user-cell">
                                                <div class="tm-avatar sm">{{ $att->initials }}</div>
                                                <div>
                                                    <div class="tm-name-line">
                                                        <strong class="tm-user-name">{{ $att->user_name }}</strong>
                                                        <span class="tm-attempt-pill">Percobaan
                                                            #{{ $att->attempt_number }}</span>
                                                        @if ($att->is_best_attempt && $att->is_finished)
                                                            <span class="tm-best-pill">★ Terbaik</span>
                                                        @endif
                                                    </div>
                                                    <small class="tm-user-email">{{ $att->user_email }} • ID Sesi
                                                        #{{ $att->id }}</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-center" data-label="Skor Kategori">
                                            <div class="tm-inline-cats">
                                                @forelse ($att->category_scores as $cName => $cData)
                                                    <span
                                                        class="tm-mini-cat {{ $cData['is_passed'] ? 'mc-pass' : 'mc-fail' }}">
                                                        {{ $cName }}: <b>{{ $cData['score'] }}</b>
                                                    </span>
                                                @empty
                                                    <small class="text-muted">Belum ada jawaban</small>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="text-center" data-label="Skor Total">
                                            <strong class="tm-total-score">{{ $att->total_score }}</strong>
                                            <small class="d-block text-muted">🎯 {{ $att->accuracy_pct }}%
                                                ({{ $att->answered_count }}/{{ $att->total_questions }})
                                            </small>
                                        </td>
                                        <td class="text-center" data-label="Waktu & Durasi">
                                            <div class="tm-time-cell">
                                                <strong>{{ $att->finished_label }}</strong>
                                                <small>⏱️ {{ $att->duration_label }}</small>
                                            </div>
                                        </td>
                                        <td class="text-center" data-label="Status">
                                            @if (!$att->is_finished)
                                                <span class="tm-status-badge st-ongoing">⏳ Sedang Ujian</span>
                                            @elseif ($att->is_passed)
                                                <span class="tm-status-badge st-pass">✅ Lulus PG</span>
                                            @else
                                                <span class="tm-status-badge st-fail">⚠️ Belum PG</span>
                                            @endif
                                        </td>
                                        <td class="text-right" data-label="Aksi">
                                            <div class="tm-action-btns">
                                                <button type="button" class="tm-btn-xs tm-btn-info"
                                                    onclick="openAttemptDetailModal({{ $att->id }})">
                                                    🔍 Detail
                                                </button>
                                                @if ($isAdmin)
                                                    <button type="button" class="tm-btn-xs tm-btn-danger"
                                                        onclick="confirmDeleteSingleAttempt({{ json_encode($deletePayload) }})">
                                                        🗑️ Hapus
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        {{-- FORM HIDDEN KHUSUS ADMIN UNTUK DELETE SATUAN & MASSAL --}}
        @if ($isAdmin)
            <form id="tm-single-delete-form" method="POST" style="display:none;">
                @csrf
                @method('DELETE')
            </form>
            <form id="tm-bulk-delete-form" action="{{ route('admin.tryout-monitoring.attempt.bulk-delete') }}"
                method="POST" style="display:none;">
                @csrf
                <input type="hidden" name="tryout_id" value="{{ $selectedTryout->id }}">
                <div id="tm-bulk-hidden-inputs"></div>
            </form>
        @endif
    @endif
@endsection

@section('modals')
    {{-- MODAL DETAIL RAPOR PERCOBAAN PESERTA (DIRENDER DINAMIS VIA AJAX) --}}
    <div class="tm-modal-overlay" id="tm-detail-modal" aria-hidden="true">
        <div class="tm-modal-dialog" role="dialog" aria-modal="true">
            <div class="tm-modal-head">
                <div>
                    <span class="tm-modal-kicker" id="tm-md-kicker">RAPOR HASIL TRYOUT PESERTA</span>
                    <h3 id="tm-md-title">Memuat Detail Percobaan...</h3>
                </div>
                <button type="button" class="tm-modal-close" onclick="closeAttemptDetailModal()"
                    aria-label="Tutup">&times;</button>
            </div>
            <div class="tm-modal-body" id="tm-md-body">
                <div class="tm-modal-loader">
                    <div class="tm-spinner"></div>
                    <p>Mengambil rincian jawaban & pemetaan sub-bab peserta...</p>
                </div>
            </div>
            <div class="tm-modal-foot" id="tm-md-foot">
                <button type="button" class="tm-btn-soft" onclick="closeAttemptDetailModal()">Tutup</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @php
        $tmJsRel = 'assets-dashboard/admin/js/features/tryout-monitoring.js';
        $tmJsPath = public_path($tmJsRel);
        $tmJsVer = is_file($tmJsPath) ? (filemtime($tmJsPath) ?: '20261227-1') : '20261227-1';

        $tmConfig = [
            'isAdmin' => (bool) $isAdmin,
            'detailUrlTemplate' => route('admin.tryout-monitoring.attempt-detail', ['attemptId' => '__ATTEMPT_ID__']),
            'selectedTryoutCode' => $selectedTryout->code ?? '',
        ];
    @endphp
    <script>
        window.__TM_CONFIG__ = @json($tmConfig);
    </script>
    <script src="{{ asset($tmJsRel) }}?v={{ $tmJsVer }}"></script>
@endpush

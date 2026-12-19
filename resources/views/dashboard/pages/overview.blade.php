@extends('dashboard.layouts.frame-peserta')

@section('title', 'Ringkasan & Progres')
@section('breadcrumb', 'Ringkasan')
@section('page_title', 'Halo, ' . explode(' ', $user->name)[0] . '! 👋')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/overview.css') }}">
@endpush

@section('content')
    @if (empty($user->password))
        <div class="ov-pwd-bar">
            <div class="ov-pwd-left">
                <span>💡</span>
                <div>
                    <strong>Anda masuk lewat Google.</strong>
                    <span>Atur password agar bisa login langsung memakai Email &amp; Password.</span>
                </div>
            </div>
            <a href="{{ route('dashboard.settings') }}" class="fp-btn fp-btn-primary fp-btn-sm">Atur Password</a>
        </div>
    @endif

    @if ($user->role === 'admin' && $roleStats)
        <div class="ov-role-box">
            <h4>🛡️ Ringkasan Administrator</h4>
            <div class="ov-role-grid">
                <div><small>Total Peserta</small><strong>{{ $roleStats['total_students'] }} Siswa</strong></div>
                <div><small>Total Mentor</small><strong>{{ $roleStats['total_mentors'] }} Pengajar</strong></div>
                <div><small>Total Sesi Tryout</small><strong>{{ $roleStats['total_attempts'] }} Sesi</strong></div>
                <div><small>Pendapatan Lunas</small><strong>Rp
                        {{ number_format($roleStats['total_revenue'], 0, ',', '.') }}</strong></div>
            </div>
        </div>
    @elseif($user->role === 'instructor' && $roleStats)
        <div class="ov-role-box">
            <h4>👨‍🏫 Ringkasan Mentor</h4>
            <div class="ov-role-grid">
                <div><small>Video Materi Saya</small><strong>{{ $roleStats['my_materials_count'] }} Modul</strong></div>
                <div><small>Total Ditonton</small><strong>{{ $roleStats['total_views'] }} Kali</strong></div>
            </div>
        </div>
    @endif

    <!-- Hero Banner -->
    <div class="ov-hero">
        <div class="ov-hero-txt">
            <span class="ov-hero-badge">🔥 Smart Analytics CBT</span>
            <h2>Pantau Pemetaan Sub-Topik &amp; Kecepatan Menjawabmu!</h2>
            @if ($attemptsHistory->count() > 0)
                <p>Anda telah menyelesaikan <strong>{{ $attemptsHistory->count() }} sesi tryout</strong>. Terdapat
                    <strong>{{ $diagSummary['lemah'] }} topik Lemah</strong> yang siap diperbaiki.
                </p>
            @else
                <p>Belum ada riwayat tryout di akun Anda. Mulai simulasi pertama sekarang untuk melihat rapor pemetaan topik
                    otomatis!</p>
            @endif
            <div class="ov-hero-btns">
                <a href="{{ route('dashboard.tryouts') }}" class="fp-btn fp-btn-white">🚀 Mulai Tryout</a>
                <a href="{{ route('dashboard.diagnostic') }}" class="fp-btn fp-btn-glass">🎯 Analisis Hasil</a>
            </div>
        </div>
        <div class="ov-ring" data-accuracy="{{ $diagSummary['avg_accuracy'] }}">
            <span class="ov-ring-val">{{ $diagSummary['avg_accuracy'] }}%</span>
            <span class="ov-ring-lbl">Akurasi</span>
        </div>
    </div>

    <!-- 4 KPI Bento Cards -->
    <div class="ov-kpi-grid">
        <a href="{{ route('dashboard.packages') }}" class="ov-kpi-card">
            <div class="ov-kpi-ic ic-blue">📦</div>
            <div>
                <span class="ov-kpi-lbl">Paket Aktif</span>
                <strong class="ov-kpi-val">{{ $myAccesses->where('is_active', true)->count() }}
                    <small>Paket</small></strong>
            </div>
        </a>
        <a href="{{ route('dashboard.diagnostic') }}" class="ov-kpi-card">
            <div class="ov-kpi-ic ic-emerald">🏆</div>
            <div>
                <span class="ov-kpi-lbl">Topik Unggul</span>
                <strong class="ov-kpi-val">{{ $diagSummary['unggul'] }} <small>Topik</small></strong>
            </div>
        </a>
        <a href="{{ route('dashboard.diagnostic') }}" class="ov-kpi-card">
            <div class="ov-kpi-ic ic-amber">⏱️</div>
            <div>
                <span class="ov-kpi-lbl">Kecepatan Rata-rata</span>
                <strong class="ov-kpi-val">{{ $diagSummary['avg_speed'] }} <small>dtk/soal</small></strong>
            </div>
        </a>
        <a href="{{ route('dashboard.diagnostic') }}" class="ov-kpi-card">
            <div class="ov-kpi-ic ic-rose">📝</div>
            <div>
                <span class="ov-kpi-lbl">Tryout Selesai</span>
                <strong class="ov-kpi-val">{{ $attemptsHistory->count() }} <small>Sesi</small></strong>
            </div>
        </a>
    </div>

    <!-- 2 Kolom Utama -->
    <div class="ov-two-col">
        <!-- Riwayat Tryout Terakhir -->
        <div class="fp-card">
            <div class="fp-card-head">
                <div>
                    <h3 class="fp-card-title">🎯 Hasil Tryout Terakhir Anda</h3>
                    <p class="fp-card-sub">Klik tombol analisis untuk bedah soal &amp; waktu per butir</p>
                </div>
                @if ($attemptsHistory->count() > 0)
                    <a href="{{ route('dashboard.diagnostic') }}" class="fp-link">Semua Sesi &rarr;</a>
                @endif
            </div>

            @if ($attemptsHistory->count() > 0)
                <div class="ov-attempt-list">
                    @foreach ($attemptsHistory->take(4) as $att)
                        <div class="ov-attempt-item">
                            <div>
                                <div class="ov-att-badges">
                                    <span
                                        class="fp-tag">{{ strtoupper(str_replace('_', ' ', $att->tryout_type ?? 'CBT')) }}</span>
                                    <span class="fp-pill {{ $att->is_passed ? 'fp-pill-unggul' : 'fp-pill-lemah' }}">
                                        {{ $att->is_passed ? 'LULUS PG' : 'BELUM LULUS' }}
                                    </span>
                                </div>
                                <h4>{{ $att->tryout_title }}</h4>
                                <small>Skor: <strong>{{ $att->total_score }} Poin</strong> • ⏱️ {{ $att->avg_speed }}
                                    dtk/soal</small>
                            </div>
                            <a href="{{ route('dashboard.analysis', $att->id) }}" class="fp-btn fp-btn-primary fp-btn-sm">
                                📊 Analisis
                            </a>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="fp-empty">
                    <div class="fp-empty-ic">📭</div>
                    <h4>Belum Ada Riwayat Tryout</h4>
                    <p>Kerjakan simulasi Tryout pertama Anda untuk membuka rapor diagnostik otomatis.</p>
                    <a href="{{ route('dashboard.tryouts') }}" class="fp-btn fp-btn-primary">Kerjakan Tryout</a>
                </div>
            @endif
        </div>

        <!-- Kolom Kanan: Paket Aktif & Peta Topik -->
        <div class="ov-side-stack">
            <div class="fp-card">
                <div class="fp-card-head">
                    <h3 class="fp-card-title">🎟️ Paket Aktif Saya</h3>
                    <a href="{{ route('dashboard.packages') }}" class="fp-link">+ Beli Paket</a>
                </div>
                @if ($myAccesses->count() > 0)
                    <div class="ov-pkg-list">
                        @foreach ($myAccesses as $acc)
                            <div class="ov-pkg-mini">
                                <div class="ov-pkg-top">
                                    <span>{{ $acc->badge_text ?? 'Paket Aktif' }}</span>
                                    <em>Sisa {{ $acc->days_remaining }} Hari</em>
                                </div>
                                <strong>{{ $acc->package_name }}</strong>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="fp-empty">
                        <p>Belum ada paket belajar aktif.</p>
                        <a href="{{ route('dashboard.packages') }}" class="fp-btn fp-btn-primary fp-btn-sm">Pilih Paket</a>
                    </div>
                @endif
            </div>

            <div class="fp-card">
                <div class="fp-card-head">
                    <h3 class="fp-card-title">📈 Topik Prioritas Perbaikan</h3>
                </div>
                @if ($diagnostics->count() > 0)
                    <div class="ov-diag-list">
                        @foreach ($diagnostics->take(3) as $diag)
                            @php $st = strtolower($diag->status_label); @endphp
                            <div class="ov-diag-row">
                                <div class="ov-diag-top">
                                    <div>
                                        <span class="fp-tag">{{ $diag->subject_name }}</span>
                                        <strong>{{ $diag->topic_name }}</strong>
                                    </div>
                                    <span
                                        class="fp-pill fp-pill-{{ $st }}">{{ number_format($diag->accuracy_percentage, 0) }}%</span>
                                </div>
                                <div class="fp-progress-bg">
                                    <div class="fp-progress-fill fp-fill-{{ $st }}"
                                        style="width: {{ $diag->accuracy_percentage }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="fp-card-sub">Data akan muncul setelah Anda menyelesaikan tryout pertama.</p>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/js/pages/overview.js') }}"></script>
@endpush

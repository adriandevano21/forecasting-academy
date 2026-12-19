@extends('dashboard.layouts.frame-peserta')

@section('title', 'Analisis Hasil Tryout')
@section('breadcrumb', 'Analisis Hasil')
@section('page_title', '🎯 Analisis Hasil & Diagnostik')
@section('show_search', true)
@section('search_placeholder', 'Cari nama tryout... (Ctrl+K)')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/diagnostic.css') }}">
@endpush

@section('content')
    <div class="fp-section-head">
        <span class="fp-section-tag">Skor Tertinggi &amp; Akumulasi Tryout Dimiliki</span>
        <h2>Rapor Terbaik &amp; Peta Kompetensi Anda</h2>
        <p>Menampilkan tryout yang Anda miliki berdasarkan <strong>nilai tertinggi</strong> di tiap tryout berbeda. Klik
            kartu tryout untuk membuka rincian analisis dan pembahasan.</p>
    </div>

    <!-- Ringkasan Akumulasi Awal (Lintas Tryout Berbeda - Nilai Tertinggi) -->
    @if ($bestAttempts->count() > 0)
        <div class="dg-kpi-grid">
            <div class="dg-kpi-card">
                <div class="dg-kpi-icon dg-ic-blue">📚</div>
                <div>
                    <span class="dg-kpi-label">Tryout Dimiliki Selesai</span>
                    <strong class="dg-kpi-val">
                        {{ $accumulatedSummary['completed_tryouts'] }}
                        <small>/ {{ $accumulatedSummary['total_owned_tryouts'] }} Tryout</small>
                    </strong>
                </div>
            </div>
            <div class="dg-kpi-card">
                <div class="dg-kpi-icon dg-ic-amber">🏆</div>
                <div>
                    <span class="dg-kpi-label">Skor Tertinggi</span>
                    <strong class="dg-kpi-val">
                        {{ $accumulatedSummary['highest_score'] }} <small>Poin</small>
                    </strong>
                    <span class="dg-kpi-sub">Rata-rata terbaik: {{ $accumulatedSummary['avg_best_score'] }} poin</span>
                </div>
            </div>
            <div class="dg-kpi-card">
                <div class="dg-kpi-icon dg-ic-emerald">🎯</div>
                <div>
                    <span class="dg-kpi-label">Akurasi Akumulasi</span>
                    <strong class="dg-kpi-val">
                        {{ number_format($accumulatedSummary['avg_accuracy'], 1) }}<small>%</small>
                    </strong>
                    <span class="dg-kpi-sub">Dari {{ $accumulatedSummary['total_questions_evaluated'] }} butir soal
                        terbaik</span>
                </div>
            </div>
            <div class="dg-kpi-card">
                <div class="dg-kpi-icon dg-ic-violet">⏱️</div>
                <div>
                    <span class="dg-kpi-label">Kecepatan Rata-rata</span>
                    <strong class="dg-kpi-val">
                        {{ $accumulatedSummary['avg_speed'] }} <small>dtk/soal</small>
                    </strong>
                    <span class="dg-kpi-sub">Lulus PG:
                        {{ $accumulatedSummary['passed_count'] }}/{{ $accumulatedSummary['completed_tryouts'] }}
                        tryout</span>
                </div>
            </div>
        </div>
    @endif

    <!-- Filter Status Kelulusan Tryout -->
    <div class="dg-toolbar">
        <div class="fp-filter-bar" id="diag-filters">
            <button type="button" class="fp-filter-chip active" data-filter="all">
                Semua Tryout ({{ $bestAttempts->count() }})
            </button>
            <button type="button" class="fp-filter-chip" data-filter="passed">
                ✅ Lulus PG ({{ $bestAttempts->where('is_passed', true)->count() }})
            </button>
            <button type="button" class="fp-filter-chip" data-filter="failed">
                ⚠️ Belum Lulus ({{ $bestAttempts->where('is_passed', false)->count() }})
            </button>
        </div>
        @if ($bestAttempts->count() > 0)
            <span class="dg-sort-note">Diurutkan dari nilai tertinggi • 1 skor terbaik per tryout</span>
        @endif
    </div>

    <!-- Daftar Tryout Dimiliki (Hanya Nilai Tertinggi) -->
    @if ($bestAttempts->count() > 0)
        <div class="dg-grid" id="dg-grid">
            @foreach ($bestAttempts as $idx => $att)
                <a href="{{ route('dashboard.analysis', $att->id) }}"
                    class="dg-card dg-card-link {{ $idx === 0 ? 'dg-card-top-rank' : '' }}"
                    data-status="{{ $att->is_passed ? 'passed' : 'failed' }}"
                    data-search="{{ strtolower($att->tryout_title . ' ' . ($att->tryout_type ?? '')) }}">
                    <div>
                        <div class="dg-top">
                            <span class="fp-tag {{ $idx === 0 ? 'dg-tag-gold' : '' }}">
                                {{ $idx === 0 ? '🏆 NILAI TERTINGGI' : '#' . ($idx + 1) . ' TERBAIK' }} •
                                {{ strtoupper(str_replace('_', ' ', $att->tryout_type ?? 'CBT')) }}
                            </span>
                            <span class="fp-pill {{ $att->is_passed ? 'fp-pill-unggul' : 'fp-pill-lemah' }}">
                                {{ $att->is_passed ? '✅ LULUS PG' : '⚠️ BELUM LULUS' }}
                            </span>
                        </div>

                        <h3 class="dg-title">{{ $att->tryout_title }}</h3>

                        <div class="dg-meta-row">
                            <span>🗓️
                                {{ $att->finished_at ? \Carbon\Carbon::parse($att->finished_at)->format('d M Y • H:i') : 'Selesai' }}</span>
                            <span class="dg-attempt-badge">🔁 {{ $att->attempts_count }}x Percobaan</span>
                        </div>
                    </div>

                    <div>
                        <div class="dg-metrics">
                            <div>
                                <small>Skor Tertinggi</small>
                                <strong class="dg-score">{{ $att->total_score }} Poin</strong>
                            </div>
                            <div>
                                <small>Akurasi</small>
                                <strong>{{ $att->accuracy }}%</strong>
                            </div>
                            <div>
                                <small>Kecepatan</small>
                                <strong>⏱️ {{ $att->avg_speed }} dtk</strong>
                            </div>
                        </div>

                        <div class="dg-card-cta">
                            <span>🔍 Buka Rincian Analisis &amp; Pembahasan</span>
                            <span class="dg-arrow">&rarr;</span>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="fp-card dg-filter-empty" id="dg-filter-empty" style="display: none;">
            <div class="fp-empty">
                <div class="fp-empty-ic">🔎</div>
                <h4>Tryout Tidak Ditemukan</h4>
                <p>Tidak ada tryout yang cocok dengan filter atau kata kunci pencarian Anda.</p>
                <button type="button" class="fp-btn fp-btn-primary" id="dg-reset-filter">Reset Filter</button>
            </div>
        </div>
    @else
        <div class="fp-card">
            <div class="fp-empty">
                <div class="fp-empty-ic">📊</div>
                @if ($accumulatedSummary['total_owned_tryouts'] === 0)
                    <h4>Belum Ada Paket Tryout Aktif</h4>
                    <p>Anda belum memiliki paket tryout aktif. Pilih paket belajar terlebih dahulu untuk mengakses simulasi
                        dan analisis diagnostik.</p>
                    <a href="{{ \Illuminate\Support\Facades\Route::has('dashboard.packages') ? route('dashboard.packages') : route('dashboard.tryouts') }}"
                        class="fp-btn fp-btn-primary">Lihat Katalog Paket</a>
                @else
                    <h4>Belum Ada Tryout yang Diselesaikan</h4>
                    <p>Kerjakan salah satu dari {{ $accumulatedSummary['total_owned_tryouts'] }} tryout yang Anda miliki
                        agar rapor nilai tertinggi dan akumulasi kompetensi muncul di sini.</p>
                    <a href="{{ route('dashboard.tryouts') }}" class="fp-btn fp-btn-primary">Mulai Tryout Pertama</a>
                @endif
            </div>
        </div>
    @endif

    <!-- Akumulasi Peta Kompetensi Sub-Topik (Dari Tryout Berbeda, Hanya Nilai Tertinggi) -->
    @if ($diagnostics->count() > 0)
        <div class="fp-card dg-global-wrap">
            <div class="fp-card-head dg-topic-head">
                <div>
                    <h3 class="fp-card-title">🧭 Akumulasi Peta Kompetensi Sub-Topik</h3>
                    <p class="fp-card-sub">
                        Akumulasi dari <strong>{{ $bestAttempts->count() }} tryout berbeda</strong> (hanya nilai tertinggi
                        per tryout) •
                        Unggul: <strong>{{ $diagSummary['unggul'] }}</strong> •
                        Cukup: <strong>{{ $diagSummary['cukup'] }}</strong> •
                        Lemah: <strong>{{ $diagSummary['lemah'] }}</strong>
                    </p>
                </div>

                <div class="fp-filter-bar dg-topic-filters" id="topic-filters">
                    <button type="button" class="fp-filter-chip active" data-topic-filter="all">Semua
                        ({{ $diagnostics->count() }})</button>
                    <button type="button" class="fp-filter-chip" data-topic-filter="lemah">Lemah
                        ({{ $diagSummary['lemah'] }})</button>
                    <button type="button" class="fp-filter-chip" data-topic-filter="cukup">Cukup
                        ({{ $diagSummary['cukup'] }})</button>
                    <button type="button" class="fp-filter-chip" data-topic-filter="unggul">Unggul
                        ({{ $diagSummary['unggul'] }})</button>
                </div>
            </div>

            <div class="dg-topic-grid" id="dg-topic-grid">
                @foreach ($diagnostics as $diag)
                    @php $st = strtolower($diag->status_label); @endphp
                    <div class="dg-topic-card dg-border-{{ $st }}" data-topic-status="{{ $st }}">
                        <div class="dg-top">
                            <span class="fp-tag">{{ $diag->subject_name }}</span>
                            <span class="fp-pill fp-pill-{{ $st }}">{{ $diag->status_label }}</span>
                        </div>
                        <h4>{{ $diag->topic_name }}</h4>
                        <div class="dg-topic-meta">
                            <span>Akurasi: <strong>{{ number_format($diag->accuracy_percentage, 0) }}%</strong>
                                ({{ $diag->total_correct }}/{{ $diag->total_answered }})</span>
                            <span>⏱️ {{ number_format($diag->avg_time_seconds, 0) }} dtk</span>
                        </div>
                        <div class="fp-progress-bg">
                            <div class="fp-progress-fill fp-fill-{{ $st }}"
                                style="width: {{ min(100, $diag->accuracy_percentage) }}%"></div>
                        </div>
                        <div class="dg-topic-foot">
                            <span>Akumulasi dari {{ $diag->tryouts_count }} tryout terbaik</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/js/pages/diagnostic.js') }}"></script>
@endpush

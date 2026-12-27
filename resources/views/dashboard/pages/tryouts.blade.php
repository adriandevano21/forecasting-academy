@extends('dashboard.layouts.frame-peserta')

@section('title', 'Simulasi Tryout (CBT)')
@section('breadcrumb', 'Simulasi Tryout')
@section('page_title', '📝 Simulasi Tryout (CBT)')
@section('show_search', true)
@section('search_placeholder', 'Cari judul tryout atau nama paket... (Ctrl+K)')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/tryouts.css') }}">
    <style>
        .to-stats-strip {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 0.85rem;
            margin-bottom: 1.5rem;
        }

        .to-stat-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 0.9rem 1.1rem;
        }

        .to-stat-box span {
            display: block;
            font-size: 0.78rem;
            color: #64748b;
            margin-bottom: 0.25rem;
        }

        .to-stat-box strong {
            font-size: 1.25rem;
            color: #0f172a;
        }

        .to-pkg-group {
            margin-bottom: 2rem;
        }

        .to-pkg-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 1.25rem;
            margin-bottom: 1rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #2563eb;
            border-radius: 12px;
        }

        .to-pkg-header h3 {
            margin: 0.25rem 0 0;
            font-size: 1.1rem;
            color: #0f172a;
        }

        .to-pkg-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.85rem;
            color: #475569;
        }
    </style>
@endpush

@section('content')
    @php
        $purchasedPackages = $purchasedPackages ?? collect();
        $tryoutTypes = $tryoutTypes ?? collect();
        $totalAccessibleTryouts = (int) ($totalAccessibleTryouts ?? 0);
        $tryoutStats = array_merge(
            [
                'total_packages' => $purchasedPackages->count(),
                'total_tryouts' => $totalAccessibleTryouts,
                'completed_count' => 0,
                'remaining_count' => $totalAccessibleTryouts,
                'total_attempts' => 0,
                'best_score' => 0,
                'avg_score' => 0,
                'passed_count' => 0,
            ],
            is_array($tryoutStats ?? null) ? $tryoutStats : [],
        );
    @endphp

    <div class="fp-section-head">
        <span class="fp-section-tag">Computer Based Test (CBT)</span>
        <h2>Daftar Simulasi Tryout Paket Anda</h2>
        <p>Hanya tryout dari paket aktif yang telah Anda beli yang ditampilkan di halaman ini.</p>
    </div>

    @if ($purchasedPackages->isNotEmpty())
        {{-- Ringkasan Statistik Tryout Peserta --}}
        <div class="to-stats-strip">
            <div class="to-stat-box">
                <span>📦 Paket Aktif</span>
                <strong>{{ $tryoutStats['total_packages'] }} Paket</strong>
            </div>
            <div class="to-stat-box">
                <span>📝 Total Tryout</span>
                <strong>{{ $tryoutStats['total_tryouts'] }} Modul</strong>
            </div>
            <div class="to-stat-box">
                <span>✅ Sudah Dikerjakan</span>
                <strong>{{ $tryoutStats['completed_count'] }} / {{ $tryoutStats['total_tryouts'] }}</strong>
            </div>
            <div class="to-stat-box">
                <span>🏆 Skor Tertinggi</span>
                <strong>{{ $tryoutStats['best_score'] }} Poin</strong>
            </div>
        </div>

        {{-- Filter Tipe Tryout --}}
        <div class="fp-filter-bar" id="to-filters">
            <button type="button" class="fp-filter-chip active" data-type="all">
                Semua ({{ $totalAccessibleTryouts }})
            </button>
            @foreach ($tryoutTypes as $type)
                <button type="button" class="fp-filter-chip" data-type="{{ $type }}">
                    {{ strtoupper(str_replace('_', ' ', $type)) }}
                </button>
            @endforeach
        </div>

        {{-- Filter Cepat Berdasarkan Paket yang Dibeli (Muncul jika punya > 1 paket) --}}
        @if ($purchasedPackages->count() > 1)
            <div class="fp-filter-bar" id="to-pkg-filters" style="margin-top: -0.5rem;">
                <button type="button" class="fp-filter-chip active" data-pkg="all">
                    📦 Semua Paket ({{ $purchasedPackages->count() }})
                </button>
                @foreach ($purchasedPackages as $pkg)
                    <button type="button" class="fp-filter-chip" data-pkg="pkg-{{ $pkg->package_id }}">
                        {{ $pkg->package_name }} ({{ $pkg->tryouts->count() }})
                    </button>
                @endforeach
            </div>
        @endif

        {{-- Pengelompokan Tryout Berdasarkan Paket yang Dibeli --}}
        @foreach ($purchasedPackages as $pkg)
            <section class="to-pkg-group" data-pkg-group="pkg-{{ $pkg->package_id }}">
                <div class="to-pkg-header">
                    <div>
                        <span class="fp-tag">
                            {{ $pkg->badge_text ?: strtoupper(str_replace('_', ' ', $pkg->package_type ?? 'PAKET')) }}
                        </span>
                        <h3>📦 {{ $pkg->package_name }}</h3>
                    </div>
                    <div class="to-pkg-meta">
                        <span class="fp-pill fp-pill-neutral">📝 {{ $pkg->tryouts->count() }} Tryout</span>
                        <span class="fp-pill fp-pill-neutral">
                            📅 Aktif s/d:
                            {{ $pkg->expires_at ? \Carbon\Carbon::parse($pkg->expires_at)->translatedFormat('d M Y') : 'Selamanya' }}
                        </span>
                    </div>
                </div>

                <div class="to-grid">
                    @forelse ($pkg->tryouts as $to)
                        <article class="to-card" data-type="{{ $to->type }}" data-pkg="pkg-{{ $pkg->package_id }}"
                            data-search="{{ strtolower(($to->title ?? '') . ' ' . ($to->instruction ?? '') . ' ' . ($to->type ?? '') . ' ' . ($pkg->package_name ?? '')) }}">
                            <div>
                                <div class="to-top">
                                    <span class="fp-tag">{{ strtoupper(str_replace('_', ' ', $to->type ?? 'CBT')) }}</span>
                                    <span class="fp-pill fp-pill-neutral">⏱️ {{ (int) ($to->duration_minutes ?? 0) }}
                                        Menit</span>
                                </div>
                                <h3 class="to-title">{{ $to->title }}</h3>
                                <p class="to-desc">{{ $to->instruction }}</p>
                            </div>

                            <div>
                                <div class="to-specs">
                                    <div>
                                        <span>Jumlah Soal</span>
                                        <strong>{{ (int) ($to->total_questions ?? 0) }} Butir</strong>
                                    </div>
                                    <div>
                                        <span>Riwayat Anda</span>
                                        <strong>
                                            {{ ($to->user_attempts_count ?? 0) > 0 ? $to->user_attempts_count . 'x (Skor: ' . ($to->best_score ?? 0) . ')' : 'Belum Pernah' }}
                                        </strong>
                                    </div>
                                </div>

                                <div class="to-actions">
                                    <a href="{{ route('cat.show', $to->id) }}" class="fp-btn fp-btn-primary fp-btn-block">
                                        🚀 {{ ($to->user_attempts_count ?? 0) > 0 ? 'Kerjakan Ulang' : 'Mulai Kerjakan' }}
                                    </a>
                                    @if (!empty($to->latest_attempt_id))
                                        <a href="{{ route('dashboard.analysis', $to->latest_attempt_id) }}"
                                            class="fp-btn fp-btn-outline fp-btn-block">
                                            📊 Analisis Hasil Terakhir
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="fp-card" style="grid-column: 1/-1;">
                            <div class="fp-empty">
                                <div class="fp-empty-ic">📂</div>
                                <h4>Belum Ada Tryout di Paket Ini</h4>
                                <p>Paket <strong>{{ $pkg->package_name }}</strong> belum memiliki modul tryout atau hanya
                                    berisi materi video/PDF.</p>
                            </div>
                        </div>
                    @endforelse
                </div>
            </section>
        @endforeach
    @else
        {{-- Tampilan jika user BELUM membeli paket apa pun / semua paket sudah kadaluwarsa --}}
        <div class="fp-card">
            <div class="fp-empty">
                <div class="fp-empty-ic">🔒</div>
                <h4>Belum Ada Paket Tryout Aktif</h4>
                <p>Anda belum membeli paket belajar atau masa aktif paket Anda telah berakhir. Pilih paket di katalog untuk
                    mulai mengerjakan simulasi CAT.</p>
                <div style="margin-top: 1rem;">
                    <a href="{{ \Illuminate\Support\Facades\Route::has('dashboard.packages') ? route('dashboard.packages') : url('/dashboard/packages') }}"
                        class="fp-btn fp-btn-primary">
                        🛒 Lihat Katalog Paket Belajar
                    </a>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/js/pages/tryouts.js') }}"></script>
@endpush

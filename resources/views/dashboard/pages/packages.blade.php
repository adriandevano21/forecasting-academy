@extends('dashboard.layouts.frame-peserta')

@section('title', 'Katalog Paket & Akses')
@section('breadcrumb', 'Katalog Paket')
@section('page_title', '🛒 Katalog Paket & Transaksi')
@section('show_search', true)
@section('search_placeholder', 'Cari paket, tryout, atau materi...')

@push('styles')
    @php
        $packagesCssRel = 'assets-dashboard/css/pages/packages.css';
        $packagesCssPath = public_path($packagesCssRel);
        $packagesCssVer = is_file($packagesCssPath) ? (filemtime($packagesCssPath) ?: '20270102-1') : '20270102-1';
    @endphp
    <link rel="stylesheet" href="{{ asset($packagesCssRel) }}?v={{ $packagesCssVer }}">
@endpush

@section('content')
    @php
        $packageStats = $packageStats ?? [
            'total_catalog' => $catalogPackages->count(),
            'owned_count' => $catalogPackages->where('is_owned', true)->count(),
            'available_count' => $catalogPackages->where('is_owned', false)->count(),
            'unavailable_count' => 0,
            'promo_count' => $catalogPackages->where('is_promo', true)->count(),
            'overlap_count' => 0,
            'pending_count' => $transactions->where('payment_status', 'pending')->count(),
        ];
        $transactionStats = $transactionStats ?? [
            'total' => $transactions->count(),
            'paid_count' => $transactions->where('payment_status', 'paid')->count(),
            'pending_count' => $transactions->where('payment_status', 'pending')->count(),
            'expired_count' => $transactions->whereNotIn('payment_status', ['paid', 'pending'])->count(),
            'total_spent' => (int) $transactions->where('payment_status', 'paid')->sum('total_amount'),
        ];
        $packageTypeLabels = $packageTypeLabels ?? [];
        $paketkuUrl = Route::has('dashboard.paketku') ? route('dashboard.paketku') : null;
    @endphp

    {{-- 1. HERO & RINGKASAN KATALOG --}}
    <section class="pkg-hero">
        <div class="pkg-hero-main">
            <span class="pkg-eyebrow">✨ Katalog Belajar ({{ $packageStats['total_catalog'] }} Pilihan)</span>
            <h2 class="pkg-hero-title">Pilih Paket Belajar SKD, STIS &amp; Tes Psikologi</h2>
            <p class="pkg-hero-sub">
                Klik paket untuk melihat rincian isi tryout, video, modul, status kuota, serta cek otomatis konten yang
                sudah aktif di akun Anda sebelum checkout.
            </p>
            <div class="pkg-hero-actions">
                <a href="#riwayat-transaksi" class="pkg-btn pkg-btn-soft js-scroll-to">
                    🧾 Riwayat Transaksi
                    @if ($transactionStats['pending_count'] > 0)
                        <span class="pkg-chip-count is-warn">{{ $transactionStats['pending_count'] }}</span>
                    @elseif ($transactionStats['total'] > 0)
                        <span class="pkg-chip-count">{{ $transactionStats['total'] }}</span>
                    @endif
                </a>
                @if ($paketkuUrl && $packageStats['owned_count'] > 0)
                    <a href="{{ $paketkuUrl }}" class="pkg-btn pkg-btn-glass">
                        📦 Buka Paketku ({{ $packageStats['owned_count'] }})
                    </a>
                @endif
            </div>
        </div>

        <div class="pkg-hero-stats">
            <div class="pkg-stat-tile">
                <span class="pkg-stat-label">Total Paket</span>
                <strong class="pkg-stat-val">{{ $packageStats['total_catalog'] }}</strong>
                <small class="pkg-stat-sub">{{ $packageStats['available_count'] }} siap dibeli</small>
            </div>
            <div class="pkg-stat-tile is-emerald">
                <span class="pkg-stat-label">Sudah Aktif</span>
                <strong class="pkg-stat-val">{{ $packageStats['owned_count'] }}</strong>
                <small class="pkg-stat-sub">Dimiliki akun ini</small>
            </div>
            <a href="#riwayat-transaksi"
                class="pkg-stat-tile {{ $transactionStats['pending_count'] > 0 ? 'is-amber is-clickable' : '' }} js-scroll-to"
                data-trx-jump="{{ $transactionStats['pending_count'] > 0 ? 'pending' : 'all' }}">
                <span class="pkg-stat-label">Menunggu Bayar</span>
                <strong class="pkg-stat-val">{{ $transactionStats['pending_count'] }}</strong>
                <small class="pkg-stat-sub">
                    {{ $transactionStats['pending_count'] > 0 ? 'Klik untuk bayar →' : 'Tidak ada tagihan' }}
                </small>
            </a>
            <div
                class="pkg-stat-tile {{ $packageStats['promo_count'] > 0 ? 'is-promo' : ($packageStats['overlap_count'] > 0 ? 'is-indigo' : '') }}">
                @if ($packageStats['promo_count'] > 0)
                    <span class="pkg-stat-label">Paket Promo🔥</span>
                    <strong class="pkg-stat-val">{{ $packageStats['promo_count'] }}</strong>
                    <small class="pkg-stat-sub">Harga spesial aktif</small>
                @else
                    <span class="pkg-stat-label">Ada Irisan Isi</span>
                    <strong class="pkg-stat-val">{{ $packageStats['overlap_count'] }}</strong>
                    <small class="pkg-stat-sub">Otomatis ditandai</small>
                @endif
            </div>
        </div>
    </section>

    {{-- 2. BANNER PENGINGAT INVOICE PENDING --}}
    @if ($transactionStats['pending_count'] > 0)
        <div class="pkg-pending-banner">
            <div class="pkg-pb-left">
                <span class="pkg-pb-dot" aria-hidden="true"></span>
                <div>
                    <strong>Anda memiliki {{ $transactionStats['pending_count'] }} transaksi menunggu pembayaran.</strong>
                    <span>Selesaikan pembayaran agar akses tryout &amp; materi langsung aktif otomatis di akun Anda.</span>
                </div>
            </div>
            <a href="#riwayat-transaksi" class="pkg-btn pkg-btn-amber pkg-btn-sm js-scroll-to" data-trx-jump="pending">
                💳 Lihat Tagihan
            </a>
        </div>
    @endif

    {{-- 3. TOOLBAR FILTER & PENCARIAN --}}
    <div class="pkg-toolbar">
        <div class="pkg-toolbar-top">
            <div class="pkg-local-search">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.2" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <path stroke-linecap="round" d="M21 21l-4.35-4.35" />
                </svg>
                <input type="text" id="pkg-live-search"
                    placeholder="Cari nama paket, tryout, materi, atau catatan kuota..." autocomplete="off">
                <button type="button" id="pkg-clear-search" class="pkg-clear-btn" aria-label="Hapus pencarian"
                    style="display:none;">&times;</button>
            </div>

            <div class="pkg-toolbar-right">
                <div class="pkg-owned-segment" id="pkg-owned-filters" role="group" aria-label="Filter status kepemilikan">
                    <button type="button" class="pkg-seg-btn active" data-owned="all">Semua</button>
                    <button type="button" class="pkg-seg-btn" data-owned="available">Tersedia</button>
                    <button type="button" class="pkg-seg-btn" data-owned="owned">Aktif</button>
                </div>
                <span class="pkg-result-count" id="pkg-result-count">{{ $catalogPackages->count() }} paket</span>
            </div>
        </div>

        <div class="pkg-filter-chips" id="pkg-filters" role="group" aria-label="Filter tipe paket">
            <button type="button" class="pkg-chip active" data-type="all">Semua Tipe</button>
            @if ($packageStats['promo_count'] > 0)
                <button type="button" class="pkg-chip pkg-chip-promo" data-type="promo">
                    🔥 Promo <span class="pkg-trx-cnt">{{ $packageStats['promo_count'] }}</span>
                </button>
            @endif
            @foreach ($packageTypes as $pType)
                <button type="button" class="pkg-chip" data-type="{{ $pType }}">
                    {{ $packageTypeLabels[$pType] ?? strtoupper(str_replace('_', ' ', $pType)) }}
                </button>
            @endforeach
        </div>
    </div>

    {{-- 4. GRID KATALOG PAKET --}}
    @if ($catalogPackages->isEmpty())
        <div class="pkg-empty-card">
            <div class="pkg-empty-ic">📦</div>
            <h3>Katalog Paket Belum Tersedia</h3>
            <p>Admin belum mempublikasikan paket belajar saat ini. Silakan kembali beberapa saat lagi.</p>
        </div>
    @else
        <div class="pkg-grid" id="pkg-grid">
            @foreach ($catalogPackages as $pkg)
                @php
                    $previewFeatures = array_slice($pkg->features_list ?? [], 0, 5);
                    $remainingFeats = max(0, count($pkg->features_list ?? []) - count($previewFeatures));
                    $overlapNamesText = !empty($pkg->overlap_source_names)
                        ? implode(', ', array_slice($pkg->overlap_source_names, 0, 2))
                        : '';
                    $extraOverlapPkgs = max(0, count($pkg->overlap_source_names ?? []) - 2);
                    $isCardBlocked = !$pkg->is_owned && ($pkg->is_unavailable ?? false);
                    $availState = $pkg->availability_state ?? 'available';
                    $showAvailBox =
                        !$pkg->is_owned &&
                        (!empty($pkg->max_quota) ||
                            !empty($pkg->is_full) ||
                            !empty($pkg->full_note) ||
                            !empty($pkg->registration_open_label) ||
                            !empty($pkg->registration_close_label));
                    $fallbackEmoji = match ($pkg->type ?? 'bundling') {
                        'to_full' => '📝',
                        'to_materi' => '📚',
                        'private_1on1' => '👨‍🏫',
                        'custom' => '⚡',
                        default => '🎯',
                    };
                @endphp

                <article
                    class="pkg-card {{ $pkg->is_featured ? 'is-featured' : '' }} {{ $pkg->is_owned ? 'is-owned' : '' }} {{ $pkg->has_overlap ? 'has-overlap' : '' }} {{ $isCardBlocked ? 'is-unavailable' : '' }} {{ $pkg->thumbnail_url ? 'has-thumb' : 'no-thumb' }}"
                    data-pkg-id="{{ $pkg->id }}" data-type="{{ $pkg->type ?? '' }}"
                    data-promo="{{ $pkg->is_promo ? '1' : '0' }}"
                    data-owned="{{ $pkg->is_owned ? 'owned' : 'available' }}"
                    data-unavailable="{{ $isCardBlocked ? '1' : '0' }}"
                    data-overlap="{{ $pkg->has_overlap ? '1' : '0' }}" data-search="{{ $pkg->search_haystack }}">

                    {{-- COVER THUMBNAIL (DENGAN FALLBACK ESTETIS & GOOGLE DRIVE AUTO-FALLBACK) --}}
                    <div class="pkg-cover-wrap {{ $pkg->thumbnail_url ? '' : 'is-placeholder type-' . ($pkg->type ?? 'bundling') }} js-open-pkg-modal"
                        data-pkg-id="{{ $pkg->id }}" role="button" tabindex="0"
                        aria-label="Lihat detail {{ $pkg->name }}">
                        @if ($pkg->thumbnail_url)
                            <img src="{{ $pkg->thumbnail_url }}" data-raw-src="{{ $pkg->thumbnail }}"
                                alt="{{ $pkg->name }}" class="pkg-cover-img js-gdrive-thumb"
                                referrerpolicy="no-referrer" loading="lazy">
                            <div class="pkg-cover-scrim" aria-hidden="true"></div>
                        @else
                            <div class="pkg-cover-fallback" aria-hidden="true">
                                <span class="pkg-cf-icon">{{ $fallbackEmoji }}</span>
                                <span class="pkg-cf-label">{{ $pkg->type_label }}</span>
                            </div>
                        @endif

                        {{-- Overlay Badges Atas --}}
                        <div class="pkg-cover-top-badges">
                            <div class="pkg-cover-left-stack">
                                @if ($pkg->has_discount && $pkg->discount_percent > 0)
                                    <span class="pkg-cover-pill is-promo">🔥 Hemat {{ $pkg->discount_percent }}%</span>
                                @elseif ($pkg->is_promo)
                                    <span class="pkg-cover-pill is-promo">🔥 Promo</span>
                                @endif
                            </div>

                            <div class="pkg-cover-right-stack">
                                @if ($pkg->is_owned)
                                    <span class="pkg-cover-pill is-owned">✅ AKTIF</span>
                                @elseif ($availState === 'full')
                                    <span class="pkg-cover-pill is-full">🔒 PENUH</span>
                                @elseif ($availState === 'upcoming')
                                    <span class="pkg-cover-pill is-upcoming">🕒 SEGERA</span>
                                @elseif ($availState === 'closed')
                                    <span class="pkg-cover-pill is-closed">⛔ DITUTUP</span>
                                @elseif ($pkg->is_featured)
                                    <span class="pkg-cover-pill is-featured">⭐ FAVORIT</span>
                                @endif
                            </div>
                        </div>

                        {{-- Overlay Tipe Paket Bawah --}}
                        <div class="pkg-cover-bottom-bar">
                            <span class="pkg-cover-type">{{ $pkg->type_label }}</span>
                            @if (!empty($pkg->badge_text))
                                <span class="pkg-cover-tag">{{ $pkg->badge_text }}</span>
                            @endif
                        </div>
                    </div>

                    {{-- ISI KARTU --}}
                    <div class="pkg-card-inner">
                        <div class="pkg-card-top">
                            <h3 class="pkg-title">{{ $pkg->name }}</h3>

                            @if (!empty($pkg->short_description))
                                <p class="pkg-desc">{{ $pkg->short_description }}</p>
                            @endif

                            {{-- Ringkasan Isi Paket --}}
                            @if ($pkg->total_items_count > 0 || $pkg->private_sessions_count > 0)
                                <div class="pkg-contents-pills">
                                    @if ($pkg->tryouts_count > 0)
                                        <span class="pkg-mini-pill is-to">📝 <b>{{ $pkg->tryouts_count }}</b>
                                            Tryout</span>
                                    @endif
                                    @if ($pkg->videos_count > 0)
                                        <span class="pkg-mini-pill is-vid">🎬 <b>{{ $pkg->videos_count }}</b> Video</span>
                                    @endif
                                    @if ($pkg->pdfs_count > 0)
                                        <span class="pkg-mini-pill is-pdf">📄 <b>{{ $pkg->pdfs_count }}</b> Modul</span>
                                    @endif
                                    @if ($pkg->mentors_count > 0 || $pkg->private_sessions_count > 0)
                                        <span class="pkg-mini-pill is-priv">👨‍🏫
                                            <b>{{ max($pkg->mentors_count, $pkg->private_sessions_count) }}</b>
                                            Private</span>
                                    @endif
                                </div>
                            @endif

                            {{-- Panel Kuota, Catatan Full & Jadwal Pendaftaran --}}
                            @if ($showAvailBox)
                                <div class="pkg-avail-box state-{{ $availState }}">
                                    <div class="pkg-avail-top">
                                        @if ($availState === 'full')
                                            <span class="pkg-avail-status">🔴 Kuota Penuh</span>
                                        @elseif ($availState === 'upcoming')
                                            <span class="pkg-avail-status">🕒 Segera Dibuka</span>
                                        @elseif ($availState === 'closed')
                                            <span class="pkg-avail-status">⛔ Pendaftaran Ditutup</span>
                                        @elseif ($availState === 'nearly_full')
                                            <span class="pkg-avail-status">⚡ Sisa {{ $pkg->remaining_quota }}
                                                Kursi!</span>
                                        @else
                                            <span class="pkg-avail-status">✅ Kuota Tersedia</span>
                                        @endif

                                        @if (!empty($pkg->max_quota))
                                            <span
                                                class="pkg-avail-count">{{ $pkg->enrolled_count }}/{{ $pkg->max_quota }}
                                                peserta</span>
                                        @endif
                                    </div>

                                    @if (!empty($pkg->max_quota))
                                        <div class="pkg-avail-bar">
                                            <div class="pkg-avail-fill" style="width: {{ $pkg->quota_pct }}%"></div>
                                        </div>
                                    @endif

                                    @if (!empty($pkg->full_note))
                                        <p class="pkg-avail-note">💬 {{ $pkg->full_note }}</p>
                                    @endif

                                    @if ($availState === 'upcoming' && !empty($pkg->registration_open_label))
                                        <p class="pkg-avail-sched">Dibuka:
                                            <strong>{{ $pkg->registration_open_label }}</strong></p>
                                    @elseif (!$isCardBlocked && !empty($pkg->registration_close_label))
                                        <p class="pkg-avail-sched">Batas daftar:
                                            <strong>{{ $pkg->registration_close_label }}</strong></p>
                                    @endif
                                </div>
                            @endif

                            {{-- Penanda Irisan dengan Paket Aktif Lain --}}
                            @if ($pkg->has_overlap)
                                <div class="pkg-overlap-note {{ $pkg->all_items_owned ? 'is-full' : '' }}">
                                    <span class="pkg-ov-ic"
                                        aria-hidden="true">{{ $pkg->all_items_owned ? 'ℹ️' : '🔄' }}</span>
                                    <div class="pkg-ov-body">
                                        @if ($pkg->all_items_owned)
                                            <strong>Semua isi paket
                                                ({{ $pkg->owned_items_count }}/{{ $pkg->total_items_count }}) sudah
                                                dimiliki</strong>
                                        @else
                                            <strong>{{ $pkg->owned_items_count }} dari {{ $pkg->total_items_count }} isi
                                                sudah dimiliki</strong>
                                            <span class="pkg-ov-new">+{{ $pkg->new_items_count }} konten baru</span>
                                        @endif
                                        @if ($overlapNamesText !== '')
                                            <small>
                                                Irisan dari: {{ $overlapNamesText }}@if ($extraOverlapPkgs > 0)
                                                    , +{{ $extraOverlapPkgs }} paket lain
                                                @endif
                                            </small>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            {{-- Blok Harga (Tanpa label "Masa aktif 365 hari") --}}
                            <div class="pkg-price-box">
                                @if ($pkg->has_discount)
                                    <div class="pkg-price-old-row">
                                        <span class="pkg-price-old">Rp
                                            {{ number_format($pkg->normal_price, 0, ',', '.') }}</span>
                                        <span class="pkg-save-pill">Hemat Rp
                                            {{ number_format($pkg->savings_amount, 0, ',', '.') }}</span>
                                    </div>
                                @endif
                                <div class="pkg-price-now-row">
                                    <div class="pkg-price-now">
                                        Rp {{ number_format($pkg->effective_price, 0, ',', '.') }}
                                    </div>
                                    @if ($pkg->total_items_count > 0)
                                        <span class="pkg-content-total-tag">{{ $pkg->total_items_count }} konten</span>
                                    @endif
                                </div>
                            </div>

                            {{-- Highlight Keunggulan --}}
                            @if (!empty($previewFeatures))
                                <ul class="pkg-feats">
                                    @foreach ($previewFeatures as $feat)
                                        <li>
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="3" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                            </svg>
                                            <span>{{ $feat }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                @if ($remainingFeats > 0)
                                    <div class="pkg-more-feats">+{{ $remainingFeats }} fasilitas lainnya di detail paket
                                    </div>
                                @endif
                            @endif
                        </div>

                        {{-- Footer / Aksi Kartu --}}
                        <div class="pkg-card-foot">
                            @if ($pkg->is_owned)
                                <div class="pkg-owned-status">
                                    <span>✅ Sudah Aktif di Akun Anda</span>
                                    @if (!empty($pkg->owned_expires_label))
                                        <small>{{ $pkg->owned_expires_label }}</small>
                                    @endif
                                </div>
                                <div class="pkg-foot-row">
                                    <button type="button" class="pkg-btn pkg-btn-outline js-open-pkg-modal"
                                        data-pkg-id="{{ $pkg->id }}">
                                        🔍 Rincian Isi
                                    </button>
                                    @if ($paketkuUrl)
                                        <a href="{{ $paketkuUrl }}?package_id={{ $pkg->id }}"
                                            class="pkg-btn pkg-btn-primary">
                                            Buka &rarr;
                                        </a>
                                    @endif
                                </div>
                            @elseif ($isCardBlocked)
                                <div class="pkg-foot-row">
                                    <button type="button" class="pkg-btn pkg-btn-outline js-open-pkg-modal"
                                        data-pkg-id="{{ $pkg->id }}">
                                        🔍 Lihat Isi
                                    </button>
                                    <a href="{{ $pkg->wa_inquiry_url }}" target="_blank" rel="noopener noreferrer"
                                        class="pkg-btn pkg-btn-waitlist">
                                        @if ($availState === 'full')
                                            💬 Waitlist WA
                                        @elseif ($availState === 'upcoming')
                                            🔔 Ingatkan WA
                                        @else
                                            💬 Info Batch
                                        @endif
                                    </a>
                                </div>
                            @else
                                @if (!empty($pkg->pending_invoice_url))
                                    <a href="{{ $pkg->pending_invoice_url }}" class="pkg-pending-chip">
                                        <span>⏳ Invoice <b>{{ $pkg->pending_invoice_code }}</b> menunggu</span>
                                        <span class="pkg-pending-chip-cta">Bayar &rarr;</span>
                                    </a>
                                @endif
                                <button type="button" class="pkg-btn pkg-btn-primary pkg-btn-block js-open-pkg-modal"
                                    data-pkg-id="{{ $pkg->id }}">
                                    <span>{{ $pkg->has_discount ? '🔥 Ambil Promo' : '🛒 Beli Paket' }}</span>
                                    <span class="pkg-btn-sub-arrow">Lihat Isi &rarr;</span>
                                </button>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Empty State Hasil Filter --}}
        <div class="pkg-empty-card" id="pkg-filter-empty" style="display:none;">
            <div class="pkg-empty-ic">🔍</div>
            <h3>Paket Tidak Ditemukan</h3>
            <p>Coba ubah kata kunci pencarian atau pilih filter kategori paket yang lain.</p>
            <button type="button" class="pkg-btn pkg-btn-primary" id="pkg-reset-filters">
                ↺ Reset Filter
            </button>
        </div>
    @endif

    {{-- 5. RIWAYAT TRANSAKSI PEMBELIAN --}}
    <section class="pkg-trx-section" id="riwayat-transaksi">
        <div class="pkg-trx-head">
            <div>
                <h3 class="pkg-trx-title">🧾 Riwayat Transaksi Pembelian</h3>
                <p class="pkg-trx-sub">Pantau status invoice, lanjutkan pembayaran, atau hapus transaksi yang belum dibayar
                    / kedaluwarsa.</p>
            </div>

            @if ($transactions->count() > 0)
                <div class="pkg-trx-stats">
                    <div class="pkg-trx-stat">
                        <small>Total</small>
                        <strong>{{ $transactionStats['total'] }}</strong>
                    </div>
                    <div class="pkg-trx-stat is-paid">
                        <small>Lunas</small>
                        <strong>{{ $transactionStats['paid_count'] }}</strong>
                    </div>
                    <div class="pkg-trx-stat is-pending">
                        <small>Menunggu</small>
                        <strong>{{ $transactionStats['pending_count'] }}</strong>
                    </div>
                    <div class="pkg-trx-stat is-spent">
                        <small>Total Belanja</small>
                        <strong>Rp {{ number_format($transactionStats['total_spent'], 0, ',', '.') }}</strong>
                    </div>
                </div>
            @endif
        </div>

        @if (session('success'))
            <div class="pkg-trx-flash is-success" role="status">
                <span>✅ {{ session('success') }}</span>
            </div>
        @endif
        @if (session('error'))
            <div class="pkg-trx-flash is-error" role="alert">
                <span>⚠️ {{ session('error') }}</span>
            </div>
        @endif

        @if ($transactions->count() > 0)
            <div class="pkg-trx-filters" id="pkg-trx-filters" role="group" aria-label="Filter status transaksi">
                <button type="button" class="pkg-chip active" data-trx-status="all">
                    Semua <span class="pkg-trx-cnt">{{ $transactionStats['total'] }}</span>
                </button>
                <button type="button" class="pkg-chip" data-trx-status="pending">
                    Menunggu <span class="pkg-trx-cnt">{{ $transactionStats['pending_count'] }}</span>
                </button>
                <button type="button" class="pkg-chip" data-trx-status="paid">
                    Lunas <span class="pkg-trx-cnt">{{ $transactionStats['paid_count'] }}</span>
                </button>
                @if ($transactionStats['expired_count'] > 0)
                    <button type="button" class="pkg-chip" data-trx-status="other">
                        Lainnya <span class="pkg-trx-cnt">{{ $transactionStats['expired_count'] }}</span>
                    </button>
                @endif
            </div>

            {{-- Tampilan Tabel Desktop / Tablet --}}
            <div class="pkg-trx-table-wrap">
                <table class="pkg-trx-table">
                    <thead>
                        <tr>
                            <th>Invoice &amp; Tanggal</th>
                            <th>Paket Belajar</th>
                            <th>Metode</th>
                            <th>Nominal</th>
                            <th>Status</th>
                            <th class="pkg-th-action">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $trx)
                            @php
                                $st = $trx->status_normalized ?? strtolower((string) $trx->payment_status);
                                $stGroup = in_array($st, ['paid', 'pending'], true) ? $st : 'other';
                                $stClass = match ($st) {
                                    'paid' => 'is-paid',
                                    'pending' => 'is-pending',
                                    default => 'is-expired',
                                };
                                $stLabel = match ($st) {
                                    'paid' => 'Lunas',
                                    'pending' => 'Menunggu Bayar',
                                    'expired' => 'Kedaluwarsa',
                                    'failed' => 'Gagal',
                                    'cancelled', 'canceled' => 'Dibatalkan',
                                    default => strtoupper((string) $trx->payment_status),
                                };
                                $canDelete = $trx->can_delete ?? $st !== 'paid';
                                $deleteUrl = $trx->delete_url ?? url('/dashboard/transaksi/' . $trx->id);
                            @endphp
                            <tr class="js-trx-item" data-trx-status="{{ $stGroup }}">
                                <td>
                                    <div class="pkg-inv-code-row">
                                        <strong class="pkg-inv-code">{{ $trx->invoice_code }}</strong>
                                        <button type="button" class="pkg-copy-btn js-copy-invoice"
                                            data-copy="{{ $trx->invoice_code }}" title="Salin kode invoice"
                                            aria-label="Salin {{ $trx->invoice_code }}">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                                <rect x="9" y="9" width="13" height="13" rx="2"
                                                    ry="2" />
                                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
                                            </svg>
                                        </button>
                                    </div>
                                    <small class="pkg-trx-date">
                                        {{ $trx->created_formatted }}
                                        @if ($st === 'paid' && !empty($trx->paid_formatted))
                                            &bull; Dibayar {{ $trx->paid_formatted }}
                                        @endif
                                    </small>
                                </td>
                                <td>
                                    <div class="pkg-trx-pkg-name">{{ $trx->package_name }}</div>
                                    <div class="pkg-trx-pkg-meta">
                                        <span class="pkg-trx-type">{{ $trx->package_type_label }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="pkg-method-pill">💳 {{ $trx->payment_method }}</span>
                                </td>
                                <td>
                                    <strong class="pkg-trx-amount">Rp
                                        {{ number_format($trx->total_amount, 0, ',', '.') }}</strong>
                                </td>
                                <td>
                                    <span class="pkg-status-pill {{ $stClass }}">
                                        <i class="pkg-st-dot" aria-hidden="true"></i>
                                        {{ $stLabel }}
                                    </span>
                                </td>
                                <td class="pkg-td-action">
                                    <div class="pkg-action-stack">
                                        @if ($st === 'pending')
                                            <a href="{{ $trx->invoice_url }}" class="pkg-btn-pay">
                                                💳 Bayar Sekarang
                                            </a>
                                        @elseif ($st === 'paid')
                                            <a href="{{ $trx->invoice_url }}"
                                                class="pkg-btn pkg-btn-outline pkg-btn-xs">
                                                🧾 Invoice
                                            </a>
                                        @else
                                            <a href="{{ $trx->invoice_url }}" class="pkg-btn pkg-btn-soft pkg-btn-xs">
                                                Detail
                                            </a>
                                            @if (!empty($trx->checkout_url))
                                                <a href="{{ $trx->checkout_url }}"
                                                    class="pkg-btn pkg-btn-primary pkg-btn-xs">
                                                    Beli Ulang
                                                </a>
                                            @endif
                                        @endif

                                        @if ($canDelete)
                                            <button type="button"
                                                class="pkg-btn pkg-btn-danger-soft pkg-btn-xs js-delete-trx"
                                                data-delete-url="{{ $deleteUrl }}"
                                                data-invoice="{{ $trx->invoice_code }}"
                                                data-package="{{ $trx->package_name }}"
                                                data-amount="Rp {{ number_format($trx->total_amount, 0, ',', '.') }}"
                                                title="Hapus riwayat transaksi {{ $trx->invoice_code }}"
                                                aria-label="Hapus riwayat transaksi {{ $trx->invoice_code }}">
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

            {{-- Tampilan Kartu Mobile --}}
            <div class="pkg-trx-mobile-list">
                @foreach ($transactions as $trx)
                    @php
                        $st = $trx->status_normalized ?? strtolower((string) $trx->payment_status);
                        $stGroup = in_array($st, ['paid', 'pending'], true) ? $st : 'other';
                        $stClass = match ($st) {
                            'paid' => 'is-paid',
                            'pending' => 'is-pending',
                            default => 'is-expired',
                        };
                        $stLabel = match ($st) {
                            'paid' => 'Lunas',
                            'pending' => 'Menunggu Bayar',
                            'expired' => 'Kedaluwarsa',
                            'failed' => 'Gagal',
                            'cancelled', 'canceled' => 'Dibatalkan',
                            default => strtoupper((string) $trx->payment_status),
                        };
                        $canDelete = $trx->can_delete ?? $st !== 'paid';
                        $deleteUrl = $trx->delete_url ?? url('/dashboard/transaksi/' . $trx->id);
                    @endphp
                    <article class="pkg-trx-mcard js-trx-item {{ $st === 'pending' ? 'is-pending-card' : '' }}"
                        data-trx-status="{{ $stGroup }}">
                        <div class="pkg-mcard-top">
                            <div class="pkg-inv-code-row">
                                <strong class="pkg-inv-code">{{ $trx->invoice_code }}</strong>
                                <button type="button" class="pkg-copy-btn js-copy-invoice"
                                    data-copy="{{ $trx->invoice_code }}" title="Salin kode invoice"
                                    aria-label="Salin {{ $trx->invoice_code }}">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                        <rect x="9" y="9" width="13" height="13" rx="2" ry="2" />
                                        <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
                                    </svg>
                                </button>
                            </div>
                            <span class="pkg-status-pill {{ $stClass }}">
                                <i class="pkg-st-dot" aria-hidden="true"></i>
                                {{ $stLabel }}
                            </span>
                        </div>

                        <div class="pkg-mcard-pkg">
                            <strong>{{ $trx->package_name }}</strong>
                            <small>{{ $trx->package_type_label }} &bull; {{ $trx->created_formatted }}</small>
                        </div>

                        <div class="pkg-mcard-meta">
                            <div>
                                <small>Metode</small>
                                <span>💳 {{ $trx->payment_method }}</span>
                            </div>
                            <div class="pkg-text-right">
                                <small>Total Tagihan</small>
                                <strong class="pkg-trx-amount">Rp
                                    {{ number_format($trx->total_amount, 0, ',', '.') }}</strong>
                            </div>
                        </div>

                        <div class="pkg-mcard-actions">
                            @if ($st === 'pending')
                                <a href="{{ $trx->invoice_url }}" class="pkg-btn-pay">
                                    💳 Bayar Sekarang
                                </a>
                            @elseif ($st === 'paid')
                                <a href="{{ $trx->invoice_url }}" class="pkg-btn pkg-btn-outline pkg-btn-block">
                                    🧾 Lihat Invoice
                                </a>
                            @else
                                <a href="{{ $trx->invoice_url }}" class="pkg-btn pkg-btn-soft">Detail</a>
                                @if (!empty($trx->checkout_url))
                                    <a href="{{ $trx->checkout_url }}" class="pkg-btn pkg-btn-primary">Beli Ulang</a>
                                @endif
                            @endif

                            @if ($canDelete)
                                <button type="button" class="pkg-btn pkg-btn-danger-soft pkg-mcard-del-btn js-delete-trx"
                                    data-delete-url="{{ $deleteUrl }}" data-invoice="{{ $trx->invoice_code }}"
                                    data-package="{{ $trx->package_name }}"
                                    data-amount="Rp {{ number_format($trx->total_amount, 0, ',', '.') }}">
                                    🗑️ Hapus
                                </button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="pkg-trx-empty-filter" id="pkg-trx-filter-empty" style="display:none;">
                Tidak ada transaksi pada status ini.
            </div>
        @else
            <div class="pkg-trx-empty">
                <div class="pkg-empty-ic">🧾</div>
                <h4>Belum Ada Riwayat Transaksi</h4>
                <p>Pilih paket belajar di atas untuk membuat transaksi pertama Anda.</p>
            </div>
        @endif
    </section>

    {{-- Toast Notifikasi Salin Invoice --}}
    <div class="pkg-toast" id="pkg-toast" role="status" aria-live="polite"></div>
@endsection

@section('modals')
    {{-- MODAL DETAIL PAKET, THUMBNAIL, KUOTA, HARGA, ISI & DETEKSI IRISAN --}}
    <div class="pkg-modal-backdrop" id="pkg-detail-modal" aria-hidden="true">
        <div class="pkg-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="pkg-modal-title">
            <div class="pkg-modal-drag-bar" aria-hidden="true"></div>

            <header class="pkg-modal-head">
                <div class="pkg-modal-head-info">
                    <div class="pkg-modal-badges" id="pkg-modal-badges"></div>
                    <h3 id="pkg-modal-title">Detail Paket</h3>
                    <p id="pkg-modal-desc" class="pkg-modal-desc"></p>
                </div>
                <button type="button" class="pkg-modal-close" id="pkg-modal-close-btn" aria-label="Tutup popup">
                    &times;
                </button>
            </header>

            <div class="pkg-modal-body">
                {{-- Cover Thumbnail Paket di Modal (ditampilkan via JS jika tersedia) --}}
                <div class="pkg-modal-cover" id="pkg-modal-cover" style="display:none;"></div>

                {{-- Ringkasan Harga (Tanpa label Masa aktif 365 hari) --}}
                <div class="pkg-modal-price-card" id="pkg-modal-price-card"></div>

                {{-- Status Kuota, Catatan Full & Jadwal Pendaftaran --}}
                <div id="pkg-modal-avail-box" style="display:none;"></div>

                {{-- Banner Irisan Konten (ditampilkan via JS jika ada konten beririsan) --}}
                <div id="pkg-modal-overlap-banner" style="display:none;"></div>

                {{-- Banner Status Aktif / Invoice Pending --}}
                <div id="pkg-modal-pending-box" style="display:none;"></div>

                {{-- Fasilitas Utama Paket --}}
                <div class="pkg-modal-section" id="pkg-modal-features-section" style="display:none;">
                    <h4 class="pkg-modal-sec-title">✨ Fasilitas &amp; Keunggulan</h4>
                    <ul class="pkg-modal-feats" id="pkg-modal-features-list"></ul>
                </div>

                {{-- Rincian Isi Paket (Tryout, Video, Modul PDF, Mentor 1-on-1) --}}
                <div class="pkg-modal-section">
                    <div class="pkg-modal-sec-head">
                        <h4 class="pkg-modal-sec-title">📦 Rincian Isi Paket</h4>
                        <span class="pkg-modal-total-pill" id="pkg-modal-total-items">0 item</span>
                    </div>

                    <div class="pkg-modal-tabs" id="pkg-modal-tabs" role="tablist"></div>

                    <div class="pkg-modal-items-list" id="pkg-modal-items-list"></div>
                </div>
            </div>

            <footer class="pkg-modal-foot">
                <div class="pkg-modal-foot-price">
                    <small id="pkg-modal-foot-label">Total Harga</small>
                    <strong id="pkg-modal-foot-amount">Rp 0</strong>
                </div>
                <div class="pkg-modal-foot-actions" id="pkg-modal-foot-actions"></div>
            </footer>
        </div>
    </div>

    {{-- MODAL KONFIRMASI HAPUS RIWAYAT TRANSAKSI --}}
    <div class="pkg-modal-backdrop" id="pkg-delete-trx-modal" aria-hidden="true">
        <div class="pkg-modal-dialog pkg-confirm-dialog" role="dialog" aria-modal="true"
            aria-labelledby="pkg-del-trx-title">
            <div class="pkg-modal-drag-bar" aria-hidden="true"></div>

            <div class="pkg-confirm-body">
                <div class="pkg-confirm-icon" aria-hidden="true">🗑️</div>
                <h3 id="pkg-del-trx-title">Hapus Riwayat Transaksi?</h3>
                <p class="pkg-confirm-desc">
                    Invoice berikut akan dihapus permanen dari riwayat transaksi akun Anda:
                </p>

                <div class="pkg-confirm-summary">
                    <div class="pkg-cs-row">
                        <span>Kode Invoice</span>
                        <strong id="pkg-del-trx-invoice">-</strong>
                    </div>
                    <div class="pkg-cs-row">
                        <span>Paket Belajar</span>
                        <strong id="pkg-del-trx-package">-</strong>
                    </div>
                    <div class="pkg-cs-row">
                        <span>Nominal</span>
                        <strong id="pkg-del-trx-amount">Rp 0</strong>
                    </div>
                </div>
            </div>

            <form id="pkg-delete-trx-form" method="POST" class="pkg-confirm-foot">
                @csrf
                @method('DELETE')
                <button type="button" class="pkg-btn pkg-btn-outline" data-del-modal-close>Batal</button>
                <button type="submit" class="pkg-btn pkg-btn-danger-solid" id="pkg-del-trx-submit">
                    🗑️ Ya, Hapus Transaksi
                </button>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    @php
        $packagesJsRel = 'assets-dashboard/js/pages/packages.js';
        $packagesJsPath = public_path($packagesJsRel);
        $packagesJsVer = is_file($packagesJsPath) ? (filemtime($packagesJsPath) ?: '20270102-1') : '20270102-1';
    @endphp
    <script>
        window.__PACKAGES_MODAL_DATA__ = @json($packagesModalPayload ?? []);
        window.__PAKETKU_BASE_URL__ = @json($paketkuUrl);
    </script>
    <script src="{{ asset($packagesJsRel) }}?v={{ $packagesJsVer }}"></script>
@endpush

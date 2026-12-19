@extends('dashboard.layouts.frame-peserta')

@section('title', 'Katalog Paket & Akses')
@section('breadcrumb', 'Katalog Paket')
@section('page_title', '🛒 Katalog Paket & Transaksi')
@section('show_search', true)
@section('search_placeholder', 'Cari nama paket belajar...')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/packages.css') }}">
@endpush

@section('content')
    <div class="fp-section-head">
        <span class="fp-section-tag">Katalog Lengkap ({{ $catalogPackages->count() }} Pilihan)</span>
        <h2>Pilih Paket Belajar SKD, STIS &amp; Tes Psikologi</h2>
        <p>Tersedia paket Bundling Lengkap, Tryout Full, Mini TO per Materi, hingga Pendampingan Private.</p>
    </div>

    @if ($packageTypes->count() > 1)
        <div class="fp-filter-bar" id="pkg-filters">
            <button type="button" class="fp-filter-chip active" data-type="all">Semua Paket</button>
            @foreach ($packageTypes as $pType)
                <button type="button" class="fp-filter-chip" data-type="{{ $pType }}">
                    {{ strtoupper(str_replace('_', ' ', $pType)) }}
                </button>
            @endforeach
        </div>
    @endif

    <div class="pk-grid">
        @foreach ($catalogPackages as $pkg)
            <article class="pk-card {{ $pkg->is_featured ? 'is-featured' : '' }}" data-type="{{ $pkg->type ?? '' }}"
                data-search="{{ strtolower($pkg->name . ' ' . ($pkg->short_description ?? '')) }}">
                <div>
                    @if ($pkg->is_featured)
                        <div class="pk-ribbon">FAVORIT</div>
                    @endif
                    <span class="fp-tag">{{ $pkg->badge_text ?? 'Paket Belajar' }}</span>
                    <h3 class="pk-title">{{ $pkg->name }}</h3>
                    <p class="pk-desc">{{ $pkg->short_description }}</p>

                    <div class="pk-price">
                        @if ($pkg->discount_price)
                            <span class="pk-old">Rp {{ number_format($pkg->price, 0, ',', '.') }}</span>
                            <div class="pk-now">Rp {{ number_format($pkg->discount_price, 0, ',', '.') }}</div>
                        @else
                            <div class="pk-now">Rp {{ number_format($pkg->price, 0, ',', '.') }}</div>
                        @endif
                        <small>Masa aktif {{ $pkg->active_period_days }} Hari</small>
                    </div>

                    <ul class="pk-feats">
                        @foreach ($pkg->features_list as $f)
                            <li>✔️ {{ $f }}</li>
                        @endforeach
                    </ul>
                </div>

                @if ($pkg->is_owned)
                    <button type="button" class="fp-btn fp-btn-owned fp-btn-block" disabled>✅ Sudah Aktif di Akun
                        Anda</button>
                @else
                    <a href="{{ route('dashboard.payment.checkout', $pkg->id) }}"
                        class="fp-btn fp-btn-primary fp-btn-block">
                        💳 Beli &amp; Bayar via QRIS
                    </a>
                @endif
            </article>
        @endforeach
    </div>

    <!-- Riwayat Transaksi -->
    <div class="fp-card pk-trx-wrap">
        <div class="fp-card-head">
            <div>
                <h3 class="fp-card-title">🧾 Riwayat Transaksi Pembelian</h3>
                <p class="fp-card-sub">Daftar invoice pembelian paket belajar di akun Anda</p>
            </div>
        </div>

        @if ($transactions->count() > 0)
            <div class="pk-table-wrap">
                <table class="pk-table">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Nama Paket</th>
                            <th>Metode</th>
                            <th>Nominal</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $trx)
                            <tr>
                                <td><strong>{{ $trx->invoice_code }}</strong></td>
                                <td>{{ $trx->package_name }}</td>
                                <td>{{ $trx->payment_method }}</td>
                                <td>Rp {{ number_format($trx->total_amount, 0, ',', '.') }}</td>
                                <td>
                                    <span
                                        class="fp-pill {{ $trx->payment_status === 'paid' ? 'fp-pill-unggul' : 'fp-pill-cukup' }}">
                                        {{ strtoupper($trx->payment_status) }}
                                    </span>
                                    @if ($trx->payment_status === 'pending')
                                        <a href="{{ route('dashboard.payment.invoice', $trx->invoice_code) }}"
                                            class="fp-link" style="margin-left:8px;">
                                            Bayar &rarr;
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="fp-card-sub">Belum ada riwayat pembelian paket pada akun ini.</p>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/js/pages/packages.js') }}"></script>
@endpush

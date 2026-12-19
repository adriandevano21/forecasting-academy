@extends('dashboard.layouts.frame-peserta')

@section('title', 'Pembayaran QRIS - ' . $transaction->package_name)
@section('breadcrumb', 'Pembayaran QRIS')
@section('page_title', '💳 Pembayaran Paket via QRIS')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/payment.css') }}">
@endpush

@section('content')
    <div class="pay-wrap">
        <!-- Bar Navigasi Atas -->
        <div class="pay-top-bar">
            <a href="{{ route('dashboard.packages') }}" class="pay-back-btn">&larr; Kembali ke Katalog Paket</a>
            <div class="pay-status-chip st-{{ $transaction->payment_status }}">
                @if ($transaction->payment_status === 'paid')
                    ✅ PEMBAYARAN LUNAS &amp; PAKET AKTIF
                @elseif ($transaction->payment_status === 'expired')
                    ❌ TRANSAKSI DIBATALKAN / EXPIRED
                @else
                    ⏳ MENUNGGU PEMBAYARAN &amp; KONFIRMASI WA
                @endif
            </div>
        </div>

        @if ($transaction->payment_status === 'paid')
            <!-- Banner Sukses Jika Sudah Diverifikasi Admin -->
            <div class="pay-paid-banner">
                <div class="pay-paid-ic">🎉</div>
                <div>
                    <h3>Pembayaran Anda Telah Diverifikasi!</h3>
                    <p>Paket <strong>{{ $transaction->package_name }}</strong> sudah aktif pada akun
                        <strong>{{ $user->email }}</strong>. Anda bisa langsung mengerjakan Tryout dan mengakses Video
                        Materi sekarang.</p>
                    <div class="pay-paid-actions">
                        <a href="{{ route('dashboard.tryouts') }}" class="fp-btn fp-btn-primary">🚀 Mulai Kerjakan
                            Tryout</a>
                        <a href="{{ route('dashboard.materials') }}" class="fp-btn fp-btn-outline">🎬 Buka Video Materi</a>
                    </div>
                </div>
            </div>
        @endif

        <!-- Grid Utama 2 Kolom -->
        <div class="pay-grid">
            <!-- KOLOM KIRI: KARTU QRIS & KIRIM BUKTI WA -->
            <div class="fp-card pay-qris-card">
                <div class="pay-qris-head">
                    <span class="pay-method-badge">METODE AKTIF: QRIS ALL PAYMENT</span>
                    <h2>Scan Kode QRIS di Bawah Ini</h2>
                    <p>Mendukung GoPay, OVO, DANA, ShopeePay, LinkAja, BCA Mobile, Livin' Mandiri, BRImo, BNI Mobile, &amp;
                        seluruh aplikasi bank berlogo QRIS.</p>
                </div>

                <!-- Nominal & Invoice -->
                <div class="pay-amount-box">
                    <div class="pay-amt-row">
                        <span>Kode Invoice</span>
                        <div class="pay-copy-inline">
                            <strong id="txt-invoice">{{ $transaction->invoice_code }}</strong>
                            <button type="button" class="pay-mini-copy"
                                data-copy-text="{{ $transaction->invoice_code }}">📋 Salin</button>
                        </div>
                    </div>
                    <div class="pay-amt-divider"></div>
                    <div class="pay-amt-total">
                        <small>Total yang Harus Dibayar</small>
                        <div class="pay-price-line">
                            <strong>Rp {{ number_format($transaction->total_amount, 0, ',', '.') }}</strong>
                            <button type="button" class="pay-mini-copy"
                                data-copy-text="{{ $transaction->total_amount }}">📋 Nominal</button>
                        </div>
                    </div>
                </div>

                <!-- Gambar QRIS -->
                <div class="pay-qr-stage">
                    @if ($qrisExists)
                        <div class="pay-qr-frame">
                            <img src="{{ $qrisUrl }}" alt="Kode QRIS Pembayaran" id="qris-image-preview"
                                class="pay-qr-img">
                        </div>
                        <div class="pay-qr-tools">
                            <button type="button" class="fp-btn fp-btn-outline fp-btn-sm" id="btn-zoom-qris">
                                🔍 Perbesar QRIS
                            </button>
                            <a href="{{ $qrisUrl }}" download="QRIS-{{ $transaction->invoice_code }}.png"
                                class="fp-btn fp-btn-outline fp-btn-sm">
                                ⬇️ Simpan Gambar QRIS
                            </a>
                        </div>
                        <small class="pay-qr-tip">💡 Di HP? Klik <strong>Simpan Gambar QRIS</strong>, lalu unggah dari
                            galeri di aplikasi e-wallet / mobile banking Anda.</small>
                    @else
                        <div class="pay-qr-placeholder">
                            <div class="qr-ph-ic">📱</div>
                            <h4>Gambar QRIS Belum Diunggah</h4>
                            <p>Silakan simpan gambar QRIS resmi pada <code>public/assets-dashboard/img/qris.png</code> atau
                                hubungi Admin via WhatsApp di bawah.</p>
                        </div>
                    @endif
                </div>

                <!-- Langkah Konfirmasi WhatsApp -->
                <div class="pay-wa-box">
                    <div class="pay-wa-head">
                        <span class="wa-step-badge">LANGKAH WAJIB SETELAH BAYAR</span>
                        <h3>Kirim Bukti Pembayaran ke WhatsApp Admin</h3>
                        <p>Setelah transfer QRIS berhasil, screenshot bukti pembayarannya lalu kirim ke WhatsApp kami agar
                            Admin segera memverifikasi dan mengaktifkan akun Anda.</p>
                    </div>

                    <div class="pay-wa-actions">
                        <a href="{{ $waLink }}" target="_blank" rel="noopener" class="pay-btn-wa">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path
                                    d="M20.52 3.48A11.82 11.82 0 0012.06 0C5.49 0 .14 5.35.14 11.92c0 2.1.55 4.15 1.59 5.95L0 24l6.3-1.65a11.88 11.88 0 005.75 1.47h.01c6.57 0 11.92-5.35 11.92-11.92 0-3.18-1.24-6.17-3.46-8.42zM12.06 21.8h-.01a9.86 9.86 0 01-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.85 9.85 0 01-1.51-5.25c0-5.45 4.44-9.89 9.9-9.89 2.64 0 5.13 1.03 7 2.9a9.82 9.82 0 012.89 6.99c0 5.45-4.44 9.88-9.9 9.88zm5.42-7.4c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.22 3.08c.15.2 2.1 3.21 5.09 4.5.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35z" />
                            </svg>
                            <span>Kirim Bukti Transfer ke WhatsApp Admin</span>
                        </a>

                        <button type="button" class="fp-btn fp-btn-outline fp-btn-block" id="btn-copy-wa-msg"
                            data-wa-msg="{{ $waMessage }}">
                            📋 Salin Format Pesan Konfirmasi WA
                        </button>
                    </div>

                    <div class="pay-wa-meta">
                        <span>📞 Nomor WA Konfirmasi: <strong>+{{ $waNumber }}</strong></span>
                        <button type="button" class="pay-mini-copy" data-copy-text="+{{ $waNumber }}">Salin
                            Nomor</button>
                    </div>
                </div>
            </div>

            <!-- KOLOM KANAN: RINGKASAN PAKET, PANDUAN & RIWAYAT -->
            <div class="pay-side-col">
                <!-- Ringkasan Pesanan -->
                <div class="fp-card">
                    <div class="fp-card-head">
                        <h3 class="fp-card-title">📦 Ringkasan Paket Dipilih</h3>
                        <span class="fp-tag">{{ $transaction->badge_text ?? 'Paket Belajar' }}</span>
                    </div>

                    <h4 class="pay-pkg-name">{{ $transaction->package_name }}</h4>
                    <p class="pay-pkg-desc">{{ $transaction->short_description }}</p>

                    <div class="pay-summary-rows">
                        <div>
                            <span>Akun Penerima</span>
                            <strong>{{ $user->name }}</strong>
                        </div>
                        <div>
                            <span>Email Akun</span>
                            <strong>{{ $user->email }}</strong>
                        </div>
                        <div>
                            <span>Masa Aktif</span>
                            <strong>{{ $transaction->active_period_days }} Hari</strong>
                        </div>
                        <div>
                            <span>Harga Normal</span>
                            <span class="{{ $transaction->discount_price ? 'line-through' : '' }}">
                                Rp {{ number_format($transaction->original_price, 0, ',', '.') }}
                            </span>
                        </div>
                        <div class="row-total">
                            <span>Total Tagihan</span>
                            <strong>Rp {{ number_format($transaction->total_amount, 0, ',', '.') }}</strong>
                        </div>
                    </div>

                    @if (count($transaction->features_list) > 0)
                        <div class="pay-feat-box">
                            <small>Fasilitas yang Anda dapatkan:</small>
                            <ul>
                                @foreach ($transaction->features_list as $feat)
                                    <li>✔️ {{ $feat }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                <!-- Panduan 4 Langkah -->
                <div class="fp-card">
                    <h3 class="fp-card-title" style="margin-bottom: 12px;">🧭 Cara Pembayaran &amp; Aktivasi</h3>
                    <ol class="pay-steps">
                        <li>
                            <strong>Scan atau Simpan QRIS</strong>
                            <span>Buka aplikasi e-wallet atau mobile banking Anda, lalu scan kode QRIS di samping.</span>
                        </li>
                        <li>
                            <strong>Masukkan Nominal Sesuai Tagihan</strong>
                            <span>Pastikan nominal tepat <strong>Rp
                                    {{ number_format($transaction->total_amount, 0, ',', '.') }}</strong>.</span>
                        </li>
                        <li>
                            <strong>Kirim Screenshot ke WhatsApp</strong>
                            <span>Klik tombol hijau WhatsApp dan lampirkan foto/screenshot bukti transfer sukses
                                Anda.</span>
                        </li>
                        <li>
                            <strong>Verifikasi Cepat oleh Admin</strong>
                            <span>Admin mengecek bukti transfer dan mengaktifkan paket Anda. Refresh halaman ini untuk
                                melihat status Lunas.</span>
                        </li>
                    </ol>
                </div>

                <!-- Riwayat Invoice Terakhir -->
                @if ($recentTransactions->count() > 0)
                    <div class="fp-card">
                        <h3 class="fp-card-title" style="margin-bottom: 10px;">🧾 Tagihan Terakhir Anda</h3>
                        <div class="pay-recent-list">
                            @foreach ($recentTransactions as $rt)
                                <a href="{{ route('dashboard.payment.invoice', $rt->invoice_code) }}"
                                    class="pay-recent-item {{ $rt->invoice_code === $transaction->invoice_code ? 'is-active' : '' }}">
                                    <div>
                                        <strong>{{ $rt->invoice_code }}</strong>
                                        <small>{{ $rt->package_name }}</small>
                                    </div>
                                    <span
                                        class="fp-pill {{ $rt->payment_status === 'paid' ? 'fp-pill-unggul' : ($rt->payment_status === 'pending' ? 'fp-pill-cukup' : 'fp-pill-lemah') }}">
                                        {{ strtoupper($rt->payment_status) }}
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Modal Zoom QRIS -->
    <div class="pay-lightbox" id="pay-qris-lightbox" aria-hidden="true">
        <div class="pay-lightbox-box">
            <button type="button" class="pay-lb-close" id="pay-lb-close">&times;</button>
            <h4>Scan QRIS — {{ $transaction->invoice_code }}</h4>
            <img src="{{ $qrisUrl }}" alt="QRIS Full">
            <p>Nominal: <strong>Rp {{ number_format($transaction->total_amount, 0, ',', '.') }}</strong></p>
        </div>
    </div>

    <!-- Toast Notifikasi Salin -->
    <div class="pay-toast" id="pay-toast">✅ Berhasil disalin!</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/js/pages/payment.js') }}"></script>
@endpush

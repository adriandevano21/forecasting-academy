@extends('admin.frame-admin')

@section('title', 'Verifikasi Pembayaran QRIS')
@section('breadcrumb', 'Verifikasi Pembayaran')
@section('page_title', 'Verifikasi Pembayaran QRIS & Aktivasi Paket')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/verify-payment.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary" onclick="openManualActivateModal()">+ Aktivasi Manual</button>
@endsection

@section('content')
    @php
        $statusFilter = $statusFilter ?? request()->query('status', 'all');
        $students = $students ?? ($users ?? collect());
        $packages = $packages ?? collect();
        $stats = array_merge(
            [
                'all' => $transactions->count(),
                'pending' => $stats['pending_count'] ?? 0,
                'paid' => $stats['paid_count'] ?? 0,
                'rejected' => $stats['expired_count'] ?? 0,
                'revenue' => $stats['total_revenue'] ?? 0,
            ],
            $stats ?? [],
        );
    @endphp

    <!-- RINGKASAN KPI VERIFIKASI -->
    <div class="vp-kpi-grid">
        <a href="{{ route('admin.payment.verify.index', ['status' => 'pending']) }}"
            class="vp-kpi-card {{ $statusFilter === 'pending' ? 'is-selected' : '' }}">
            <div class="vp-kpi-ico bg-amber">⏳</div>
            <div>
                <small>Menunggu Verifikasi</small>
                <h3>{{ $stats['pending'] }} Transaksi</h3>
            </div>
        </a>
        <a href="{{ route('admin.payment.verify.index', ['status' => 'paid']) }}"
            class="vp-kpi-card {{ $statusFilter === 'paid' ? 'is-selected' : '' }}">
            <div class="vp-kpi-ico bg-emerald">✅</div>
            <div>
                <small>Terverifikasi Lunas</small>
                <h3>{{ $stats['paid'] }} Transaksi</h3>
            </div>
        </a>
        <a href="{{ route('admin.payment.verify.index', ['status' => 'rejected']) }}"
            class="vp-kpi-card {{ in_array($statusFilter, ['rejected', 'expired']) ? 'is-selected' : '' }}">
            <div class="vp-kpi-ico bg-rose">❌</div>
            <div>
                <small>Ditolak / Expired</small>
                <h3>{{ $stats['rejected'] }} Transaksi</h3>
            </div>
        </a>
        <a href="{{ route('admin.payment.verify.index') }}"
            class="vp-kpi-card {{ $statusFilter === 'all' ? 'is-selected' : '' }}">
            <div class="vp-kpi-ico bg-blue">💰</div>
            <div>
                <small>Total Dana Lunas</small>
                <h3>Rp {{ number_format($stats['revenue'], 0, ',', '.') }}</h3>
            </div>
        </a>
    </div>

    <!-- KARTU TABEL ANTREAN VERIFIKASI -->
    <div class="adm-card">
        <div class="adm-card-head">
            <div>
                <h3>🧾 Antrean Verifikasi Pembayaran QRIS</h3>
                <p>Cocokkan nominal &amp; kode invoice dengan bukti transfer QRIS masuk, lalu klik <strong>Setujui</strong>
                    agar hak akses paket peserta langsung aktif otomatis.</p>
            </div>

            <div class="vp-filter-tabs">
                <a href="{{ route('admin.payment.verify.index', ['status' => 'all']) }}"
                    class="vp-tab {{ $statusFilter === 'all' ? 'active' : '' }}">
                    Semua <span class="vp-tab-cnt">{{ $stats['all'] }}</span>
                </a>
                <a href="{{ route('admin.payment.verify.index', ['status' => 'pending']) }}"
                    class="vp-tab {{ $statusFilter === 'pending' ? 'active' : '' }}">
                    Pending <span class="vp-tab-cnt cnt-warn">{{ $stats['pending'] }}</span>
                </a>
                <a href="{{ route('admin.payment.verify.index', ['status' => 'paid']) }}"
                    class="vp-tab {{ $statusFilter === 'paid' ? 'active' : '' }}">
                    Lunas <span class="vp-tab-cnt cnt-ok">{{ $stats['paid'] }}</span>
                </a>
                <a href="{{ route('admin.payment.verify.index', ['status' => 'rejected']) }}"
                    class="vp-tab {{ in_array($statusFilter, ['rejected', 'expired']) ? 'active' : '' }}">
                    Ditolak/Expired <span class="vp-tab-cnt cnt-bad">{{ $stats['rejected'] }}</span>
                </a>
            </div>
        </div>

        <div class="table-wrap">
            <table class="adm-table" id="verify-payment-table">
                <thead>
                    <tr>
                        <th>Invoice &amp; Waktu Order</th>
                        <th>Akun Peserta</th>
                        <th>Paket &amp; Masa Aktif</th>
                        <th>Nominal &amp; Metode</th>
                        <th>Status</th>
                        <th style="min-width:215px;">Aksi Verifikasi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $tx)
                        @php
                            $st = strtolower($tx->payment_status ?? 'pending');
                            $isPending = $st === 'pending';
                            $isPaid = $st === 'paid';
                            $statusClass = $isPaid ? 'vp-st-paid' : ($isPending ? 'vp-st-pending' : 'vp-st-rejected');
                            $statusLabel = $isPaid
                                ? 'LUNAS (AKTIF)'
                                : ($isPending
                                    ? 'MENUNGGU VERIFIKASI'
                                    : strtoupper($st));
                            $amountFmt = 'Rp ' . number_format($tx->total_amount, 0, ',', '.');
                            $pkgDays = $tx->package_days ?? ($tx->active_period_days ?? 365);
                            $accessExp = !empty($tx->access_expires_at)
                                ? \Carbon\Carbon::parse($tx->access_expires_at)->format('d M Y')
                                : null;

                            $detailPayload = [
                                'id' => $tx->id,
                                'invoice_code' => $tx->invoice_code,
                                'user_name' => $tx->user_name ?? 'User #' . $tx->user_id,
                                'user_email' => $tx->user_email ?? '-',
                                'package_name' => $tx->package_name ?? 'Paket #' . $tx->package_id,
                                'package_days' => $pkgDays,
                                'amount_fmt' => $amountFmt,
                                'status_label' => $statusLabel,
                                'status_raw' => $st,
                                'method' => strtoupper($tx->payment_method ?? 'QRIS'),
                                'created_at' => $tx->created_at
                                    ? \Carbon\Carbon::parse($tx->created_at)->format('d M Y, H:i')
                                    : '-',
                                'paid_at' => !empty($tx->paid_at)
                                    ? \Carbon\Carbon::parse($tx->paid_at)->format('d M Y, H:i')
                                    : 'Belum lunas',
                                'notes' => $accessExp ? "Masa aktif paket berlaku s.d {$accessExp}" : '',
                            ];
                        @endphp
                        <tr class="{{ $isPending ? 'vp-row-pending' : '' }}">
                            <td>
                                <span class="vp-inv-code">{{ $tx->invoice_code }}</span>
                                <small class="d-block text-muted mt-4">
                                    🕒
                                    {{ $tx->created_at ? \Carbon\Carbon::parse($tx->created_at)->format('d M Y, H:i') : '—' }}
                                </small>
                                @if ($isPaid && !empty($tx->paid_at))
                                    <small class="d-block vp-paid-time">
                                        ✅ Lunas: {{ \Carbon\Carbon::parse($tx->paid_at)->format('d M Y, H:i') }}
                                    </small>
                                @endif
                            </td>

                            <td>
                                <div class="vp-user-cell">
                                    @if (!empty($tx->user_avatar))
                                        <img src="{{ $tx->user_avatar }}" alt="{{ $tx->user_name }}" class="vp-user-ava"
                                            style="object-fit:cover;">
                                    @else
                                        <div class="vp-user-ava">{{ strtoupper(substr($tx->user_name ?? 'U', 0, 1)) }}
                                        </div>
                                    @endif
                                    <div>
                                        <strong>{{ $tx->user_name ?? 'User #' . $tx->user_id }}</strong>
                                        <small class="d-block text-muted">{{ $tx->user_email ?? '—' }}</small>
                                        @if (!empty($tx->user_google_id))
                                            <span class="vp-google-tag">Google Verified</span>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            <td>
                                <strong>{{ $tx->package_name ?? 'Paket #' . $tx->package_id }}</strong>
                                <div class="mt-4">
                                    <span class="badge-tag">{{ strtoupper($tx->package_type ?? 'PAKET') }}</span>
                                    <small class="text-muted">• {{ $pkgDays }} Hari</small>
                                </div>
                                @if ($accessExp && \Carbon\Carbon::parse($tx->access_expires_at)->isFuture())
                                    <small class="d-block vp-paid-time">🎟️ Aktif s.d {{ $accessExp }}</small>
                                @endif
                            </td>

                            <td>
                                <strong class="vp-amount">{{ $amountFmt }}</strong>
                                <small class="d-block text-muted mt-4">
                                    Metode: <strong>{{ strtoupper($tx->payment_method ?? 'QRIS') }}</strong>
                                </small>
                            </td>

                            <td>
                                <span class="vp-status-pill {{ $statusClass }}">{{ $statusLabel }}</span>
                            </td>

                            <td>
                                <div class="vp-actions-wrap">
                                    @if ($isPending)
                                        <button type="button" class="btn-xs vp-btn-approve"
                                            data-url="{{ route('admin.payment.verify.approve', $tx->id) }}"
                                            onclick='confirmApprovePayment(this, @json($detailPayload))'>
                                            ✅ Setujui
                                        </button>
                                        <button type="button" class="btn-xs vp-btn-reject"
                                            data-url="{{ route('admin.payment.verify.reject', $tx->id) }}"
                                            onclick='confirmRejectPayment(this, @json($detailPayload))'>
                                            ✕ Tolak
                                        </button>
                                    @elseif ($isPaid)
                                        <button type="button" class="btn-xs vp-btn-revert"
                                            data-url="{{ route('admin.payment.verify.revert', $tx->id) }}"
                                            onclick='confirmRevertPayment(this, @json($detailPayload))'>
                                            ↩️ Batalkan Lunas
                                        </button>
                                    @else
                                        <button type="button" class="btn-xs vp-btn-approve"
                                            data-url="{{ route('admin.payment.verify.approve', $tx->id) }}"
                                            onclick='confirmApprovePayment(this, @json($detailPayload))'>
                                            ✅ Aktifkan
                                        </button>
                                        <button type="button" class="btn-xs vp-btn-revert"
                                            data-url="{{ route('admin.payment.verify.revert', $tx->id) }}"
                                            onclick='confirmRevertPayment(this, @json($detailPayload))'>
                                            ↩️ Pending
                                        </button>
                                    @endif

                                    <button type="button" class="btn-xs vp-btn-detail"
                                        onclick='openPaymentDetailModal(@json($detailPayload))'>
                                        🔍 Detail
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="vp-empty-cell">
                                <div class="vp-empty-ico">🎉</div>
                                <strong>Tidak ada data transaksi pada filter ini.</strong>
                                <small class="d-block text-muted mt-4">Semua antrean pembayaran QRIS sudah bersih atau belum
                                    ada pesanan masuk.</small>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- FORM HIDDEN UNTUK AKSI VERIFIKASI (APPROVE / REJECT / REVERT) -->
    <form id="vp-action-form" method="POST" style="display:none;">
        @csrf
        <input type="hidden" name="reason" id="vp-action-reason">
    </form>
@endsection

@section('modals')
    <!-- TEMPLATE MODAL SWEETALERT2: AKTIVASI MANUAL PAKET PESERTA -->
    <template id="tpl-modal-manual-activate">
        <form action="{{ route('admin.payment.verify.manual') }}" method="POST">
            @csrf
            <div class="vp-modal-info mb-8">
                <strong>Aktivasi Instan:</strong> Sistem akan langsung membuat invoice berstatus <strong>LUNAS
                    (PAID)</strong> dan membuka hak akses paket belajar pada akun peserta yang dipilih.
            </div>

            <div>
                <label class="adm-label">Pilih Akun Peserta</label>
                <select name="user_id" id="ma_user_id" class="adm-input" required>
                    <option value="">-- Pilih Peserta --</option>
                    @foreach ($students as $st)
                        <option value="{{ $st->id }}">{{ $st->name }} — {{ $st->email }}
                            ({{ strtoupper($st->role) }})</option>
                    @endforeach
                </select>
            </div>

            <div class="mt-10">
                <label class="adm-label">Pilih Paket Belajar</label>
                <select name="package_id" id="ma_package_id" class="adm-input" onchange="syncManualPackagePrice(this)"
                    required>
                    <option value="">-- Pilih Paket Belajar --</option>
                    @foreach ($packages as $pk)
                        @php $effPrice = ($pk->discount_price && $pk->discount_price > 0) ? $pk->discount_price : $pk->price; @endphp
                        <option value="{{ $pk->id }}" data-price="{{ $effPrice }}"
                            data-days="{{ $pk->active_period_days ?? 365 }}">
                            {{ $pk->name }} — Rp {{ number_format($effPrice, 0, ',', '.') }}
                            ({{ $pk->active_period_days ?? 365 }} Hari)
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-grid-2 mt-10">
                <div>
                    <label class="adm-label">Nominal Diterima (Rp)</label>
                    <input type="number" name="total_amount" id="ma_amount" class="adm-input" min="0"
                        placeholder="Contoh: 149000" required>
                </div>
                <div>
                    <label class="adm-label">Masa Aktif Paket (Hari)</label>
                    <input type="number" name="active_period_days" id="ma_days" class="adm-input" min="1"
                        value="365" required>
                </div>
            </div>

            <div class="mt-10">
                <label class="adm-label">Metode Pembayaran</label>
                <select name="payment_method" id="ma_method" class="adm-input">
                    <option value="QRIS (Manual WA)">QRIS (Konfirmasi WhatsApp)</option>
                    <option value="Transfer Bank Manual">Transfer Bank Manual</option>
                    <option value="Voucher / Beasiswa">Beasiswa / Voucher Gratis</option>
                </select>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/verify-payment.js') }}"></script>
@endpush

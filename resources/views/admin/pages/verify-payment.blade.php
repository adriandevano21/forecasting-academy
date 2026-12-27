@extends('admin.frame-admin')

@section('title', 'Verifikasi Pembayaran QRIS')
@section('breadcrumb', 'Verifikasi Pembayaran')
@section('page_title', 'Verifikasi Pembayaran QRIS & Aktivasi Paket')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/verify-payment.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary vp-btn-hero" onclick="openManualActivateModal()">
        <span>⚡</span>
        <span>Aktivasi Manual / Bulk</span>
    </button>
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

        $trxPayloadMap = [];
        $studentsPayload = $students
            ->map(function ($s) {
                return [
                    'id' => (int) $s->id,
                    'name' => (string) ($s->name ?? 'User #' . $s->id),
                    'email' => (string) ($s->email ?? '-'),
                    'role' => strtolower((string) ($s->role ?? 'student')),
                ];
            })
            ->values();
    @endphp

    <!-- RINGKASAN KPI VERIFIKASI -->
    <div class="vp-kpi-grid">
        <a href="{{ route('admin.payment.verify.index', ['status' => 'pending']) }}"
            class="vp-kpi-card kpi-amber {{ $statusFilter === 'pending' ? 'is-selected' : '' }}">
            <div class="vp-kpi-ico bg-amber">⏳</div>
            <div class="vp-kpi-body">
                <small>Menunggu Verifikasi</small>
                <h3>{{ $stats['pending'] }} <span>Transaksi</span></h3>
            </div>
            @if ($stats['pending'] > 0)
                <span class="vp-kpi-pulse" title="Ada antrean menunggu verifikasi"></span>
            @endif
        </a>

        <a href="{{ route('admin.payment.verify.index', ['status' => 'paid']) }}"
            class="vp-kpi-card kpi-emerald {{ $statusFilter === 'paid' ? 'is-selected' : '' }}">
            <div class="vp-kpi-ico bg-emerald">✅</div>
            <div class="vp-kpi-body">
                <small>Terverifikasi Lunas</small>
                <h3>{{ $stats['paid'] }} <span>Transaksi</span></h3>
            </div>
        </a>

        <a href="{{ route('admin.payment.verify.index', ['status' => 'rejected']) }}"
            class="vp-kpi-card kpi-rose {{ in_array($statusFilter, ['rejected', 'expired']) ? 'is-selected' : '' }}">
            <div class="vp-kpi-ico bg-rose">❌</div>
            <div class="vp-kpi-body">
                <small>Ditolak / Expired</small>
                <h3>{{ $stats['rejected'] }} <span>Transaksi</span></h3>
            </div>
        </a>

        <a href="{{ route('admin.payment.verify.index') }}"
            class="vp-kpi-card kpi-blue {{ $statusFilter === 'all' ? 'is-selected' : '' }}">
            <div class="vp-kpi-ico bg-blue">💰</div>
            <div class="vp-kpi-body">
                <small>Total Dana Lunas</small>
                <h3>Rp {{ number_format($stats['revenue'], 0, ',', '.') }}</h3>
            </div>
        </a>
    </div>

    <!-- KARTU TABEL ANTREAN VERIFIKASI -->
    <div class="adm-card vp-main-card">
        <div class="vp-card-top">
            <div class="vp-card-title">
                <h3>🧾 Antrean Verifikasi Pembayaran QRIS</h3>
                <p>Cocokkan nominal &amp; kode invoice dengan mutasi QRIS, klik <strong>Setujui</strong> untuk aktivasi
                    otomatis, atau klik judul kolom untuk mengurutkan data.</p>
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

        <!-- TOOLBAR PENCARIAN & SORTING -->
        <div class="vp-utility-bar">
            <div class="vp-search-wrap">
                <span class="vp-search-ico">🔍</span>
                <input type="text" id="vp-search-input" class="vp-search-input"
                    placeholder="Cari kode invoice, nama peserta, email, paket, atau metode..." autocomplete="off">
                <button type="button" id="vp-search-clear" class="vp-search-clear" title="Bersihkan pencarian"
                    style="display:none;">&times;</button>
            </div>

            <div class="vp-utility-right">
                <div class="vp-sort-select-wrap">
                    <label for="vp-quick-sort">Urutkan:</label>
                    <select id="vp-quick-sort" class="vp-sort-select">
                        <option value="default:asc">Prioritas Antrean (Default)</option>
                        <option value="date:desc">Waktu Order (Terbaru)</option>
                        <option value="date:asc">Waktu Order (Terlama)</option>
                        <option value="amount:desc">Nominal (Tertinggi)</option>
                        <option value="amount:asc">Nominal (Terendah)</option>
                        <option value="user:asc">Nama Peserta (A – Z)</option>
                        <option value="user:desc">Nama Peserta (Z – A)</option>
                        <option value="package:asc">Nama Paket (A – Z)</option>
                        <option value="status:asc">Status (Pending → Lunas → Expired)</option>
                    </select>
                </div>

                <div class="vp-result-badge">
                    Menampilkan <strong id="vp-visible-count">{{ $transactions->count() }}</strong>
                    dari <strong>{{ $transactions->count() }}</strong> data
                </div>
            </div>
        </div>

        <!-- BAR AKSI MASSAL (MUNCUL SAAT ADA BARIS DICENTANG) -->
        <div class="vp-bulk-bar" id="vp-bulk-bar" style="display:none;">
            <div class="vp-bulk-info">
                <span class="vp-bulk-count" id="vp-bulk-count">0</span>
                <div>
                    <strong>transaksi dipilih</strong>
                    <small id="vp-bulk-amount-summary">Total nominal: Rp 0</small>
                </div>
            </div>
            <div class="vp-bulk-actions">
                <button type="button" class="btn-xs vp-btn-detail" onclick="clearRowSelections()">
                    Batal Pilih
                </button>
                <button type="button" class="btn-xs vp-btn-delete-solid" onclick="confirmBulkDeletePayments()">
                    🗑️ Hapus Terpilih
                </button>
            </div>
        </div>

        <div class="table-wrap vp-table-wrap">
            <table class="adm-table vp-table" id="verify-payment-table">
                <thead>
                    <tr>
                        <th class="vp-col-check">
                            <input type="checkbox" id="vp-check-all" class="vp-checkbox" title="Pilih semua baris terlihat">
                        </th>
                        <th class="vp-sortable" data-sort-key="date" data-sort-type="number">
                            <span class="vp-th-inner">Invoice &amp; Waktu Order <i class="vp-sort-icon"></i></span>
                        </th>
                        <th class="vp-sortable" data-sort-key="user" data-sort-type="string">
                            <span class="vp-th-inner">Akun Peserta <i class="vp-sort-icon"></i></span>
                        </th>
                        <th class="vp-sortable" data-sort-key="package" data-sort-type="string">
                            <span class="vp-th-inner">Paket &amp; Masa Aktif <i class="vp-sort-icon"></i></span>
                        </th>
                        <th class="vp-sortable" data-sort-key="amount" data-sort-type="number">
                            <span class="vp-th-inner">Nominal &amp; Metode <i class="vp-sort-icon"></i></span>
                        </th>
                        <th class="vp-sortable" data-sort-key="status" data-sort-type="number">
                            <span class="vp-th-inner">Status <i class="vp-sort-icon"></i></span>
                        </th>
                        <th style="min-width:240px;">Aksi Verifikasi</th>
                    </tr>
                </thead>
                <tbody id="vp-table-body">
                    @forelse ($transactions as $index => $tx)
                        @php
                            $st = strtolower($tx->payment_status ?? 'pending');
                            $isPending = $st === 'pending';
                            $isPaid = $st === 'paid';
                            $statusOrder = $isPending ? 0 : ($isPaid ? 1 : 2);
                            $statusClass = $isPaid ? 'vp-st-paid' : ($isPending ? 'vp-st-pending' : 'vp-st-rejected');
                            $statusLabel = $isPaid
                                ? 'LUNAS (AKTIF)'
                                : ($isPending
                                    ? 'MENUNGGU VERIFIKASI'
                                    : strtoupper($st));
                            $amountFmt = 'Rp ' . number_format($tx->total_amount, 0, ',', '.');
                            $pkgDays = (int) ($tx->package_days ?? ($tx->active_period_days ?? 365));
                            $createdTs = $tx->created_at ? \Carbon\Carbon::parse($tx->created_at)->timestamp : 0;
                            $accessExp = !empty($tx->access_expires_at)
                                ? \Carbon\Carbon::parse($tx->access_expires_at)->format('d M Y')
                                : null;

                            $trxPayloadMap[$tx->id] = [
                                'id' => (int) $tx->id,
                                'invoice_code' => (string) $tx->invoice_code,
                                'user_name' => (string) ($tx->user_name ?? 'User #' . $tx->user_id),
                                'user_email' => (string) ($tx->user_email ?? '-'),
                                'package_name' => (string) ($tx->package_name ?? 'Paket #' . $tx->package_id),
                                'package_days' => $pkgDays,
                                'amount_raw' => (int) $tx->total_amount,
                                'amount_fmt' => $amountFmt,
                                'status_label' => $statusLabel,
                                'status_raw' => $st,
                                'method' => strtoupper((string) ($tx->payment_method ?? 'QRIS')),
                                'created_at' => $tx->created_at
                                    ? \Carbon\Carbon::parse($tx->created_at)->format('d M Y, H:i')
                                    : '-',
                                'paid_at' => !empty($tx->paid_at)
                                    ? \Carbon\Carbon::parse($tx->paid_at)->format('d M Y, H:i')
                                    : 'Belum lunas',
                                'notes' => !empty($tx->notes)
                                    ? (string) $tx->notes
                                    : ($accessExp
                                        ? "Masa aktif paket berlaku s.d {$accessExp}"
                                        : ''),
                            ];

                            $searchHaystack = strtolower(
                                implode(' ', [
                                    $tx->invoice_code ?? '',
                                    $tx->user_name ?? '',
                                    $tx->user_email ?? '',
                                    $tx->package_name ?? '',
                                    $tx->payment_method ?? 'QRIS',
                                    $statusLabel,
                                ]),
                            );
                        @endphp
                        <tr class="vp-data-row {{ $isPending ? 'vp-row-pending' : '' }}" data-id="{{ $tx->id }}"
                            data-default-order="{{ $index }}" data-sort-date="{{ $createdTs }}"
                            data-sort-user="{{ strtolower($tx->user_name ?? '') }}"
                            data-sort-package="{{ strtolower($tx->package_name ?? '') }}"
                            data-sort-amount="{{ (int) $tx->total_amount }}" data-sort-status="{{ $statusOrder }}"
                            data-amount="{{ (int) $tx->total_amount }}" data-status="{{ $st }}"
                            data-search="{{ $searchHaystack }}">
                            <td class="vp-col-check">
                                <input type="checkbox" class="vp-checkbox vp-row-check" value="{{ $tx->id }}"
                                    aria-label="Pilih transaksi {{ $tx->invoice_code }}">
                            </td>

                            <td>
                                <div class="vp-inv-row">
                                    <button type="button" class="vp-inv-code"
                                        onclick="copyInvoiceCode(this, '{{ $tx->invoice_code }}')"
                                        title="Klik untuk menyalin kode invoice">
                                        <span>{{ $tx->invoice_code }}</span>
                                        <span class="vp-copy-hint">📋</span>
                                    </button>
                                </div>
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
                                        <img src="{{ $tx->user_avatar }}" alt="{{ $tx->user_name }}"
                                            class="vp-user-ava" style="object-fit:cover;">
                                    @else
                                        <div class="vp-user-ava">{{ strtoupper(substr($tx->user_name ?? 'U', 0, 1)) }}
                                        </div>
                                    @endif
                                    <div class="vp-user-meta">
                                        <strong>{{ $tx->user_name ?? 'User #' . $tx->user_id }}</strong>
                                        <small class="d-block text-muted">{{ $tx->user_email ?? '—' }}</small>
                                        @if (!empty($tx->user_google_id))
                                            <span class="vp-google-tag">Google Verified</span>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            <td>
                                <strong
                                    class="vp-pkg-name">{{ $tx->package_name ?? 'Paket #' . $tx->package_id }}</strong>
                                <div class="mt-4 vp-pkg-sub">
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
                                    <span class="vp-method-pill">{{ strtoupper($tx->payment_method ?? 'QRIS') }}</span>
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
                                            onclick="confirmApprovePayment(this, {{ $tx->id }})">
                                            ✅ Setujui
                                        </button>
                                        <button type="button" class="btn-xs vp-btn-reject"
                                            data-url="{{ route('admin.payment.verify.reject', $tx->id) }}"
                                            onclick="confirmRejectPayment(this, {{ $tx->id }})">
                                            ✕ Tolak
                                        </button>
                                    @elseif ($isPaid)
                                        <button type="button" class="btn-xs vp-btn-revert"
                                            data-url="{{ route('admin.payment.verify.revert', $tx->id) }}"
                                            onclick="confirmRevertPayment(this, {{ $tx->id }})">
                                            ↩️ Batalkan Lunas
                                        </button>
                                    @else
                                        <button type="button" class="btn-xs vp-btn-approve"
                                            data-url="{{ route('admin.payment.verify.approve', $tx->id) }}"
                                            onclick="confirmApprovePayment(this, {{ $tx->id }})">
                                            ✅ Aktifkan
                                        </button>
                                        <button type="button" class="btn-xs vp-btn-revert"
                                            data-url="{{ route('admin.payment.verify.revert', $tx->id) }}"
                                            onclick="confirmRevertPayment(this, {{ $tx->id }})">
                                            ↩️ Pending
                                        </button>
                                    @endif

                                    <button type="button" class="btn-xs vp-btn-detail"
                                        onclick="openPaymentDetailModal({{ $tx->id }})"
                                        title="Lihat Detail Invoice">
                                        🔍 Detail
                                    </button>

                                    <button type="button" class="btn-xs vp-btn-delete"
                                        data-url="{{ route('admin.payment.verify.delete', $tx->id) }}"
                                        onclick="confirmDeletePayment(this, {{ $tx->id }})"
                                        title="Hapus Transaksi Ini">
                                        🗑️
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr class="vp-empty-row">
                            <td colspan="7" class="vp-empty-cell">
                                <div class="vp-empty-ico">🎉</div>
                                <strong>Tidak ada data transaksi pada filter ini.</strong>
                                <small class="d-block text-muted mt-4">Semua antrean pembayaran QRIS sudah bersih atau
                                    belum
                                    ada pesanan masuk.</small>
                            </td>
                        </tr>
                    @endforelse
                    <tr id="vp-no-search-row" style="display:none;">
                        <td colspan="7" class="vp-empty-cell">
                            <div class="vp-empty-ico">🔎</div>
                            <strong>Tidak ada transaksi yang cocok dengan pencarian Anda.</strong>
                            <small class="d-block text-muted mt-4">Coba kata kunci lain atau bersihkan kolom
                                pencarian.</small>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- FORM HIDDEN UNTUK AKSI SATUAN (APPROVE / REJECT / REVERT / DELETE) -->
    <form id="vp-action-form" method="POST" style="display:none;">
        @csrf
        <input type="hidden" name="_method" id="vp-action-method" value="POST">
        <input type="hidden" name="reason" id="vp-action-reason" value="">
        <input type="hidden" name="revoke_access" id="vp-action-revoke" value="1">
    </form>

    <!-- FORM HIDDEN UNTUK HAPUS MASSAL (BULK DELETE) -->
    <form id="vp-bulk-delete-form" action="{{ route('admin.payment.verify.bulk-delete') }}" method="POST"
        style="display:none;">
        @csrf
        <input type="hidden" name="revoke_access" id="vp-bulk-revoke" value="1">
        <div id="vp-bulk-ids-container"></div>
    </form>
@endsection

@section('modals')
    <!-- TEMPLATE MODAL SWEETALERT2: AKTIVASI MANUAL / BULK PAKET PESERTA -->
    <template id="tpl-modal-manual-activate">
        <form id="vp-manual-bulk-form" action="{{ route('admin.payment.verify.manual') }}" method="POST">
            @csrf

            <!-- STEP 1: PILIH PAKET & PENGATURAN TRANSAKSI -->
            <div class="vp-bulk-section">
                <div class="vp-sec-title">
                    <span class="vp-step-badge">1</span>
                    <span>Pilih Paket &amp; Detail Transaksi</span>
                </div>

                <div>
                    <label class="adm-label">Paket Belajar</label>
                    <select name="package_id" id="ma_package_id" class="adm-input"
                        onchange="syncManualPackagePrice(this)" required>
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

                <div class="form-grid-3 mt-10">
                    <div>
                        <label class="adm-label">Nominal / Peserta (Rp)</label>
                        <input type="number" name="total_amount" id="ma_amount" class="adm-input" min="0"
                            placeholder="149000" oninput="updateManualBulkSummary()" required>
                    </div>
                    <div>
                        <label class="adm-label">Masa Aktif (Hari)</label>
                        <input type="number" name="active_period_days" id="ma_days" class="adm-input" min="1"
                            value="365" required>
                    </div>
                    <div>
                        <label class="adm-label">Metode Pembayaran</label>
                        <select name="payment_method" id="ma_method" class="adm-input">
                            <option value="QRIS (Manual WA)">QRIS (Manual WA)</option>
                            <option value="Transfer Bank Manual">Transfer Bank Manual</option>
                            <option value="Kolektif / Rombongan">Kolektif / Rombongan</option>
                            <option value="Voucher / Beasiswa">Beasiswa / Voucher Gratis</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- STEP 2: PILIH 1 ATAU BANYAK PESERTA -->
            <div class="vp-bulk-section mt-12">
                <div class="vp-sec-head-row">
                    <div class="vp-sec-title">
                        <span class="vp-step-badge">2</span>
                        <span>Pilih Peserta (Bisa Lebih dari Satu)</span>
                    </div>
                    <span class="vp-selected-pill" id="ma-selected-counter">0 Peserta Dipilih</span>
                </div>

                <!-- MODE TABS: CHECKLIST VS PASTE EMAIL -->
                <div class="vp-mode-tabs">
                    <button type="button" class="vp-mode-tab active" data-ma-tab="picker"
                        onclick="switchManualUserTab('picker')">
                        👥 Pilih dari Daftar Akun
                    </button>
                    <button type="button" class="vp-mode-tab" data-ma-tab="emails"
                        onclick="switchManualUserTab('emails')">
                        📋 Tempel Daftar Email Massal
                    </button>
                </div>

                <!-- PANEL A: CHECKLIST MULTI-USER -->
                <div id="ma-panel-picker" class="vp-picker-panel">
                    <div class="vp-picker-toolbar">
                        <input type="text" id="ma-user-search" class="adm-input vp-picker-search"
                            placeholder="🔍 Ketik nama atau email peserta..." oninput="renderManualUserList()">
                        <select id="ma-role-filter" class="adm-input vp-picker-role" onchange="renderManualUserList()">
                            <option value="all">Semua Role</option>
                            <option value="student">Student</option>
                            <option value="instructor">Instructor</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>

                    <div class="vp-picker-quick-bar">
                        <small id="ma-list-meta" class="text-muted">Memuat daftar akun...</small>
                        <div class="vp-picker-quick-btns">
                            <button type="button" class="vp-mini-link" onclick="selectAllVisibleManualUsers()">
                                ✓ Pilih Semua Tampil
                            </button>
                            <button type="button" class="vp-mini-link text-rose" onclick="clearManualUserSelection()">
                                ✕ Reset Pilihan
                            </button>
                        </div>
                    </div>

                    <div id="ma-user-checklist" class="vp-user-checklist"></div>
                </div>

                <!-- PANEL B: PASTE EMAIL MASSAL -->
                <div id="ma-panel-emails" class="vp-picker-panel" style="display:none;">
                    <label class="adm-label">Tempel daftar email akun (pisahkan dengan baris baru, koma, atau
                        spasi)</label>
                    <textarea name="bulk_emails" id="ma-bulk-emails" class="adm-input vp-email-textarea" rows="5"
                        placeholder="peserta1@gmail.com&#10;peserta2@gmail.com&#10;peserta3@gmail.com" oninput="analyzeBulkEmailsInput()"></textarea>
                    <div id="ma-email-feedback" class="vp-email-feedback">
                        Email yang cocok dengan akun terdaftar akan otomatis diaktivasi pada paket terpilih.
                    </div>
                </div>

                <!-- CHIP RINGKASAN PESERTA TERPILIH -->
                <div id="ma-selected-chips" class="vp-selected-chips" style="display:none;"></div>

                <!-- CONTAINER HIDDEN INPUT user_ids[] -->
                <div id="ma-hidden-user-ids"></div>
            </div>

            <!-- STEP 3: OPSI DUPLIKASI & RINGKASAN TOTAL -->
            <div class="vp-bulk-footer-box mt-12">
                <div class="vp-dup-option">
                    <label class="adm-label" style="margin-bottom:4px;">Jika peserta sudah punya paket aktif yang
                        sama:</label>
                    <div class="vp-radio-inline">
                        <label>
                            <input type="radio" name="duplicate_mode" value="extend" checked>
                            <span>Perpanjang masa aktif otomatis</span>
                        </label>
                        <label>
                            <input type="radio" name="duplicate_mode" value="skip">
                            <span>Lewati peserta yang sudah aktif</span>
                        </label>
                    </div>
                </div>

                <div class="vp-summary-strip" id="ma-summary-strip">
                    <span>Ringkasan Estimasi:</span>
                    <strong id="ma-summary-text">Pilih peserta &amp; paket terlebih dahulu</strong>
                </div>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script>
        window.__VP_TRX_MAP__ = @json($trxPayloadMap);
        window.__VP_STUDENTS__ = @json($studentsPayload);
    </script>
    <script src="{{ asset('assets-dashboard/admin/js/features/verify-payment.js') }}"></script>
@endpush

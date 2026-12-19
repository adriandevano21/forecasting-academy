@extends('admin.frame-admin')

@section('title', 'Transaksi & Hak Akses')
@section('breadcrumb', 'Transaksi & Akses')
@section('page_title', 'Manajemen Transaksi & Hak Akses Paket')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/transactions.css') }}">
@endpush

@section('content')
    <div class="adm-two-col">
        <div class="adm-card">
            <div class="adm-card-head">
                <h3>💳 Transaksi (`transactions`)</h3>
                <button type="button" class="btn-primary" onclick="openTrxModal()">+ Transaksi</button>
            </div>
            <div class="table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Invoice & Siswa</th>
                            <th>Paket</th>
                            <th>Nominal & Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $tx)
                            <tr>
                                <td><strong>{{ $tx->invoice_code }}</strong><br><small>{{ $tx->user_name }}</small></td>
                                <td>{{ Str::limit($tx->package_name, 28) }}</td>
                                <td>
                                    <strong>Rp {{ number_format($tx->total_amount, 0, ',', '.') }}</strong><br>
                                    <span
                                        class="trx-status st-{{ $tx->payment_status }}">{{ strtoupper($tx->payment_status) }}</span>
                                </td>
                                <td>
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick='openTrxModal(@json($tx))'>✏️</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('transactions', {{ $tx->id }})">Hapus</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="adm-card">
            <div class="adm-card-head">
                <h3>🎟️ Hak Akses Paket (`user_accesses`)</h3>
                <button type="button" class="btn-primary" onclick="openAccessModal()">+ Beri Akses</button>
            </div>
            <div class="table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th>Paket</th>
                            <th>Berlaku Sampai</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($userAccesses as $ua)
                            <tr>
                                <td><strong>{{ $ua->user_name }}</strong></td>
                                <td>{{ Str::limit($ua->package_name, 30) }}</td>
                                <td>{{ \Carbon\Carbon::parse($ua->expires_at)->format('d M Y') }}</td>
                                <td>
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick='openAccessModal(@json($ua))'>✏️</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('user_accesses', {{ $ua->id }})">Cabut</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-trx">
        <form action="{{ route('admin.transactions.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="trx_id">
            <label class="adm-label">Siswa</label>
            <select name="user_id" id="trx_user" class="adm-input">
                @foreach ($users as $u)
                    <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                @endforeach
            </select>
            <div class="mt-10"><label class="adm-label">Paket Belajar</label><select name="package_id" id="trx_pkg"
                    class="adm-input">
                    @foreach ($packages as $p)
                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-grid-2 mt-10">
                <div><label class="adm-label">Nominal (Rp)</label><input type="number" name="total_amount" id="trx_amt"
                        class="adm-input" required></div>
                <div><label class="adm-label">Status Pembayaran</label><select name="payment_status" id="trx_status"
                        class="adm-input">
                        <option value="paid">PAID (Lunas & Buka Akses)</option>
                        <option value="pending">PENDING</option>
                        <option value="expired">EXPIRED</option>
                    </select></div>
            </div>
        </form>
    </template>

    <template id="tpl-modal-access">
        <form action="{{ route('admin.accesses.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="acc_id">
            <label class="adm-label">Siswa</label>
            <select name="user_id" id="acc_user" class="adm-input">
                @foreach ($users as $u)
                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                @endforeach
            </select>
            <div class="mt-10"><label class="adm-label">Paket Belajar</label><select name="package_id" id="acc_pkg"
                    class="adm-input">
                    @foreach ($packages as $p)
                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                    @endforeach
                </select></div>
            <div class="mt-10"><label class="adm-label">Berlaku Sampai Tanggal</label><input type="date"
                    name="expires_at" id="acc_exp" class="adm-input" value="{{ now()->addYear()->format('Y-m-d') }}"
                    required></div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/transactions.js') }}"></script>
@endpush

@extends('admin.frame-admin')

@section('title', 'Manajemen Pengguna')
@section('breadcrumb', 'Pengguna')
@section('page_title', 'Manajemen Akun Admin, Mentor & Peserta')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/users.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary" onclick="openUserModal()">+ Tambah User</button>
@endsection

@section('content')
    <div class="adm-card">
        <div class="adm-card-head">
            <div>
                <h3>👥 Daftar Pengguna Terdaftar (`users`)</h3>
            </div>
            <div class="usr-role-tabs">
                <button type="button" class="usr-filter-btn active" onclick="filterUserRole('ALL', this)">Semua</button>
                <button type="button" class="usr-filter-btn" onclick="filterUserRole('student', this)">Peserta</button>
                <button type="button" class="usr-filter-btn" onclick="filterUserRole('instructor', this)">Mentor</button>
                <button type="button" class="usr-filter-btn" onclick="filterUserRole('admin', this)">Admin</button>
            </div>
        </div>
        <div class="table-wrap">
            <table class="adm-table" id="users-table">
                <thead>
                    <tr>
                        <th>ID & Nama</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Google OAuth</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $u)
                        <tr data-role="{{ $u->role }}">
                            <td><strong>#{{ $u->id }} - {{ $u->name }}</strong></td>
                            <td>{{ $u->email }}</td>
                            <td><span class="role-badge role-{{ $u->role }}">{{ strtoupper($u->role) }}</span></td>
                            <td>{{ $u->google_id ? '✅ Terhubung' : '—' }}</td>
                            <td>
                                <button type="button" class="btn-xs btn-edit"
                                    onclick='openUserModal(@json($u))'>✏️ Edit</button>
                                @if ($u->id !== $admin->id)
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('users', {{ $u->id }})">Hapus</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-user">
        <form action="{{ route('admin.users.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="usr_id">
            <label class="adm-label">Nama Lengkap</label>
            <input type="text" name="name" id="usr_name" class="adm-input" required>
            <div class="form-grid-2 mt-10">
                <div><label class="adm-label">Email</label><input type="email" name="email" id="usr_email"
                        class="adm-input" required></div>
                <div>
                    <label class="adm-label">Role</label>
                    <select name="role" id="usr_role" class="adm-input">
                        <option value="student">Peserta (student)</option>
                        <option value="instructor">Mentor (instructor)</option>
                        <option value="admin">Admin (admin)</option>
                    </select>
                </div>
            </div>
            <div class="mt-10">
                <label class="adm-label">Password (Kosongkan jika tidak mengubah)</label>
                <input type="password" name="password" class="adm-input" placeholder="Default user baru: password123">
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/users.js') }}"></script>
@endpush

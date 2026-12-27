@extends('admin.frame-admin')

@section('title', 'Manajemen Pengguna')
@section('breadcrumb', 'Pengguna')
@section('page_title', 'Manajemen Akun Admin, Mentor & Peserta')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/users.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary usr-btn-add" onclick="openUserModal()">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
            <circle cx="9" cy="7" r="4" />
            <line x1="19" y1="8" x2="19" y2="14" />
            <line x1="22" y1="11" x2="16" y2="11" />
        </svg>
        <span>Tambah User</span>
    </button>
@endsection

@section('content')
    @php
        $totalUsers = $users->count();
        $studentCount = $users->where('role', 'student')->count();
        $instructorCount = $users->where('role', 'instructor')->count();
        $adminCount = $users->where('role', 'admin')->count();
        $oauthCount = $users->filter(fn($item) => !empty($item->google_id))->count();

        $roleLabels = [
            'admin' => 'Admin',
            'instructor' => 'Mentor',
            'student' => 'Peserta',
        ];
    @endphp

    <div class="usr-page">
        {{-- 1. KARTU STATISTIK RINGKAS --}}
        <div class="usr-stats-grid">
            <div class="usr-stat-card is-all">
                <div class="usr-stat-icon" aria-hidden="true">👥</div>
                <div class="usr-stat-body">
                    <span class="usr-stat-label">Total Pengguna</span>
                    <strong class="usr-stat-value">{{ number_format($totalUsers) }}</strong>
                </div>
            </div>
            <div class="usr-stat-card is-student">
                <div class="usr-stat-icon" aria-hidden="true">🎓</div>
                <div class="usr-stat-body">
                    <span class="usr-stat-label">Peserta</span>
                    <strong class="usr-stat-value">{{ number_format($studentCount) }}</strong>
                </div>
            </div>
            <div class="usr-stat-card is-instructor">
                <div class="usr-stat-icon" aria-hidden="true">🧑‍🏫</div>
                <div class="usr-stat-body">
                    <span class="usr-stat-label">Mentor</span>
                    <strong class="usr-stat-value">{{ number_format($instructorCount) }}</strong>
                </div>
            </div>
            <div class="usr-stat-card is-admin">
                <div class="usr-stat-icon" aria-hidden="true">🛡️</div>
                <div class="usr-stat-body">
                    <span class="usr-stat-label">Admin</span>
                    <strong class="usr-stat-value">{{ number_format($adminCount) }}</strong>
                </div>
            </div>
            <div class="usr-stat-card is-oauth">
                <div class="usr-stat-icon" aria-hidden="true">🔗</div>
                <div class="usr-stat-body">
                    <span class="usr-stat-label">Google OAuth</span>
                    <strong class="usr-stat-value">{{ number_format($oauthCount) }}</strong>
                </div>
            </div>
        </div>

        {{-- 2. KARTU UTAMA TABEL PENGGUNA --}}
        <div class="adm-card usr-card">
            <div class="usr-card-top">
                <div class="usr-card-title-wrap">
                    <h3 class="usr-card-title">Daftar Pengguna Terdaftar</h3>
                    <span class="usr-count-pill" id="usr-visible-counter">
                        Menampilkan {{ $totalUsers }} dari {{ $totalUsers }} akun
                    </span>
                </div>

                {{-- TAB FILTER ROLE --}}
                <div class="usr-role-tabs" role="tablist" aria-label="Filter Role Pengguna">
                    <button type="button" class="usr-filter-btn active" data-role-tab="ALL"
                        onclick="filterUserRole('ALL', this)">
                        <span>Semua</span>
                        <span class="usr-tab-cnt">{{ $totalUsers }}</span>
                    </button>
                    <button type="button" class="usr-filter-btn" data-role-tab="student"
                        onclick="filterUserRole('student', this)">
                        <span>Peserta</span>
                        <span class="usr-tab-cnt">{{ $studentCount }}</span>
                    </button>
                    <button type="button" class="usr-filter-btn" data-role-tab="instructor"
                        onclick="filterUserRole('instructor', this)">
                        <span>Mentor</span>
                        <span class="usr-tab-cnt">{{ $instructorCount }}</span>
                    </button>
                    <button type="button" class="usr-filter-btn" data-role-tab="admin"
                        onclick="filterUserRole('admin', this)">
                        <span>Admin</span>
                        <span class="usr-tab-cnt">{{ $adminCount }}</span>
                    </button>
                </div>
            </div>

            {{-- TOOLBAR PENCARIAN & FILTER SELECT2 --}}
            <div class="usr-toolbar">
                <div class="usr-search-box">
                    <svg class="usr-search-ic" width="15" height="15" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
                        aria-hidden="true">
                        <circle cx="11" cy="11" r="8" />
                        <path d="m21 21-4.35-4.35" />
                    </svg>
                    <input type="text" id="usr-search-input" class="usr-search-input"
                        placeholder="Cari nama, email, atau ID pengguna..." autocomplete="off">
                    <button type="button" id="usr-search-clear" class="usr-search-clear" aria-label="Hapus pencarian"
                        style="display:none;">&times;</button>
                </div>

                <div class="usr-toolbar-filters">
                    <div class="usr-select-wrap">
                        <select id="usr-filter-oauth" class="usr-select2" aria-label="Filter Status Google OAuth">
                            <option value="ALL">Semua Login (OAuth &amp; Manual)</option>
                            <option value="connected">Terhubung Google OAuth</option>
                            <option value="manual">Email &amp; Password Saja</option>
                        </select>
                    </div>

                    <div class="usr-select-wrap">
                        <select id="usr-sort-select" class="usr-select2" aria-label="Urutkan Pengguna">
                            <option value="id_desc">Urutkan: ID Terbaru</option>
                            <option value="id_asc">Urutkan: ID Terlama</option>
                            <option value="name_asc">Urutkan: Nama A → Z</option>
                            <option value="name_desc">Urutkan: Nama Z → A</option>
                            <option value="role_asc">Urutkan: Role</option>
                        </select>
                    </div>

                    <button type="button" id="usr-reset-btn" class="usr-btn-reset" onclick="resetUserFilters()"
                        style="display:none;">
                        Reset
                    </button>
                </div>
            </div>

            {{-- TABEL PENGGUNA --}}
            <div class="table-wrap usr-table-wrap">
                <table class="adm-table usr-table" id="users-table">
                    <thead>
                        <tr>
                            <th>Pengguna</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Autentikasi</th>
                            <th class="usr-th-actions">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $u)
                            @php
                                $parts = preg_split('/\s+/', trim((string) $u->name));
                                $initials = strtoupper(
                                    mb_substr($parts[0] ?? 'U', 0, 1) .
                                        (isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''),
                                );
                                $isSelf = (int) $u->id === (int) $admin->id;
                                $oauthStatus = !empty($u->google_id) ? 'connected' : 'manual';
                                $roleText = $roleLabels[$u->role] ?? ucfirst((string) $u->role);
                                $searchIndex = strtolower(
                                    '#' .
                                        $u->id .
                                        ' ' .
                                        $u->id .
                                        ' ' .
                                        $u->name .
                                        ' ' .
                                        $u->email .
                                        ' ' .
                                        $u->role .
                                        ' ' .
                                        $roleText,
                                );
                            @endphp
                            <tr data-id="{{ $u->id }}" data-name="{{ strtolower($u->name) }}"
                                data-role="{{ $u->role }}" data-oauth="{{ $oauthStatus }}"
                                data-search="{{ $searchIndex }}">
                                <td>
                                    <div class="usr-identity">
                                        <span class="usr-avatar role-av-{{ $u->role }}" aria-hidden="true">
                                            {{ $initials }}
                                        </span>
                                        <div class="usr-identity-text">
                                            <div class="usr-name-row">
                                                <strong class="usr-name">{{ $u->name }}</strong>
                                                @if ($isSelf)
                                                    <span class="usr-self-tag">Akun Anda</span>
                                                @endif
                                            </div>
                                            <span class="usr-id-sub">ID #{{ $u->id }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="usr-email-cell">
                                        <span class="usr-email-text">{{ $u->email }}</span>
                                        <button type="button" class="usr-copy-btn" title="Salin email"
                                            aria-label="Salin email {{ $u->email }}"
                                            onclick="copyUserEmail('{{ e($u->email) }}', this)">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                                stroke-linejoin="round" aria-hidden="true">
                                                <rect x="9" y="9" width="13" height="13" rx="2"
                                                    ry="2" />
                                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                                <td>
                                    <span class="role-badge role-{{ $u->role }}">
                                        <span class="role-dot"></span>
                                        {{ $roleText }}
                                    </span>
                                </td>
                                <td>
                                    @if (!empty($u->google_id))
                                        <span class="usr-oauth-badge is-connected">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2.6" stroke-linecap="round"
                                                stroke-linejoin="round" aria-hidden="true">
                                                <polyline points="20 6 9 17 4 12" />
                                            </svg>
                                            Google OAuth
                                        </span>
                                    @else
                                        <span class="usr-oauth-badge is-manual">Email &amp; Password</span>
                                    @endif
                                </td>
                                <td class="usr-td-actions">
                                    <div class="usr-action-group">
                                        <button type="button" class="btn-xs btn-edit usr-act-btn"
                                            onclick='openUserModal(@json($u, JSON_HEX_APOS | JSON_HEX_QUOT))'>
                                            ✏️ Edit
                                        </button>
                                        @if (!$isSelf)
                                            <button type="button" class="btn-xs btn-danger usr-act-btn"
                                                onclick="deleteRecord('users', {{ $u->id }})">
                                                Hapus
                                            </button>
                                        @else
                                            <span class="usr-protected-pill"
                                                title="Akun yang sedang aktif tidak dapat dihapus">
                                                🔒 Aktif
                                            </span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr class="usr-static-empty">
                                <td colspan="5">
                                    <div class="usr-empty-state">
                                        <div class="usr-empty-ic">👥</div>
                                        <h4>Belum Ada Data Pengguna</h4>
                                        <p>Tambahkan akun admin, mentor, atau peserta baru untuk mulai mengelola akses.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>

                {{-- EMPTY STATE SAAT HASIL FILTER KOSONG --}}
                <div class="usr-empty-state" id="usr-filter-empty" style="display:none;">
                    <div class="usr-empty-ic">🔍</div>
                    <h4>Pengguna Tidak Ditemukan</h4>
                    <p>Tidak ada akun yang cocok dengan kata kunci atau filter yang dipilih.</p>
                    <button type="button" class="usr-btn-reset-empty" onclick="resetUserFilters()">
                        Reset Semua Filter
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-user">
        <form action="{{ route('admin.users.save') }}" method="POST" class="usr-modal-form">
            @csrf
            <input type="hidden" name="id" id="usr_id">

            <div class="usr-modal-banner" id="usr_modal_banner">
                <span class="usr-modal-banner-ic" id="usr_modal_banner_ic">✨</span>
                <div class="usr-modal-banner-txt">
                    <strong id="usr_modal_banner_title">Akun Pengguna Baru</strong>
                    <small id="usr_modal_banner_sub">Jika password dikosongkan, sistem akan memakai default:
                        <code>password123</code></small>
                </div>
            </div>

            <div class="usr-field">
                <label class="adm-label" for="usr_name">
                    Nama Lengkap <span class="usr-req">*</span>
                </label>
                <input type="text" name="name" id="usr_name" class="adm-input"
                    placeholder="Contoh: Budi Santoso" autocomplete="name" required>
            </div>

            <div class="form-grid-2 usr-field-row">
                <div class="usr-field">
                    <label class="adm-label" for="usr_email">
                        Alamat Email <span class="usr-req">*</span>
                    </label>
                    <input type="email" name="email" id="usr_email" class="adm-input" placeholder="nama@domain.com"
                        autocomplete="email" required>
                </div>

                <div class="usr-field">
                    <label class="adm-label" for="usr_role">
                        Role &amp; Hak Akses <span class="usr-req">*</span>
                    </label>
                    <select name="role" id="usr_role" class="adm-input usr-modal-select2" required>
                        <option value="student" data-badge="student" data-desc="Akses dashboard tryout & materi">
                            Peserta (student)
                        </option>
                        <option value="instructor" data-badge="instructor" data-desc="Kelola tryout, bank soal & materi">
                            Mentor (instructor)
                        </option>
                        <option value="admin" data-badge="admin" data-desc="Kendali penuh seluruh panel admin">
                            Admin (admin)
                        </option>
                    </select>
                </div>
            </div>

            <div class="usr-field">
                <label class="adm-label" for="usr_password">
                    Password <span class="usr-opt" id="usr_pw_label_hint">(Opsional)</span>
                </label>
                <div class="usr-pw-wrap">
                    <input type="password" name="password" id="usr_password" class="adm-input usr-pw-input"
                        placeholder="Default user baru: password123" autocomplete="new-password">
                    <button type="button" class="usr-pw-toggle" onclick="toggleUserPassword(this)"
                        aria-label="Tampilkan atau sembunyikan password" title="Tampilkan / Sembunyikan">
                        👁️
                    </button>
                </div>
                <small class="usr-field-hint" id="usr_pw_hint">
                    Minimal 6 karakter. Kosongkan jika menggunakan password default.
                </small>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('assets-dashboard/admin/js/features/users.js') }}"></script>
@endpush

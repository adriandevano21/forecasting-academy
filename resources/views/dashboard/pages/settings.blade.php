@extends('dashboard.layouts.frame-peserta')

@section('title', 'Pengaturan Akun & Password')
@section('breadcrumb', 'Pengaturan')
@section('page_title', '🔐 Pengaturan Akun & Password')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/settings.css') }}">
@endpush

@section('content')
    <div class="fp-section-head">
        <span class="fp-section-tag">Keamanan &amp; Kredensial</span>
        <h2>Pengaturan Akun &amp; Password Login</h2>
        <p>Atur atau perbarui password agar Anda bisa login menggunakan Email &amp; Password selain Google.</p>
    </div>

    <div class="st-grid">
        <div class="fp-card">
            <h3 class="fp-card-title">
                {{ empty($user->password) ? '🔑 Buat Password Baru untuk Akun Google' : '🔐 Perbarui Password Login Anda' }}
            </h3>
            <p class="fp-card-sub" style="margin-bottom: 16px;">
                Email login aktif: <strong>{{ $user->email }}</strong>
            </p>

            <form action="{{ route('dashboard.password.update') }}" method="POST" id="st-pwd-form">
                @csrf
                <div class="st-field">
                    <label for="new_password">Password Baru (Minimal 6 Karakter)</label>
                    <div class="st-input-wrap">
                        <input type="password" id="new_password" name="new_password" placeholder="Masukkan password baru"
                            required minlength="6">
                        <button type="button" class="st-eye-btn" data-toggle-pwd="new_password"
                            aria-label="Lihat password">👁️</button>
                    </div>
                    <div class="st-strength" id="st-strength">
                        <div class="st-strength-bar"><span id="st-strength-fill"></span></div>
                        <small id="st-strength-lbl">Kekuatan password</small>
                    </div>
                </div>

                <div class="st-field">
                    <label for="new_password_confirmation">Konfirmasi Password Baru</label>
                    <div class="st-input-wrap">
                        <input type="password" id="new_password_confirmation" name="new_password_confirmation"
                            placeholder="Ulangi password baru" required minlength="6">
                        <button type="button" class="st-eye-btn" data-toggle-pwd="new_password_confirmation"
                            aria-label="Lihat konfirmasi">👁️</button>
                    </div>
                    <small class="st-match-msg" id="st-match-msg"></small>
                </div>

                <button type="submit" class="fp-btn fp-btn-primary">💾 Simpan Password</button>
            </form>
        </div>

        <div class="fp-card">
            <h3 class="fp-card-title" style="margin-bottom: 14px;">👤 Informasi Profil Akun</h3>
            <div class="st-info-list">
                <div class="st-info-row">
                    <small>Nama Lengkap</small>
                    <strong>{{ $user->name }}</strong>
                </div>
                <div class="st-info-row">
                    <small>Alamat Email</small>
                    <strong>{{ $user->email }}</strong>
                </div>
                <div class="st-info-row">
                    <small>Peran Akun (Role)</small>
                    <strong>{{ strtoupper($user->role ?? 'STUDENT') }}</strong>
                </div>
                <div class="st-info-row">
                    <small>Status Login Password</small>
                    <div>
                        @if (empty($user->password))
                            <span class="fp-pill fp-pill-cukup">Belum Diatur (Hanya Login Google)</span>
                        @else
                            <span class="fp-pill fp-pill-unggul">Aktif (Bisa Login Email &amp; Password)</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/js/pages/settings.js') }}"></script>
@endpush

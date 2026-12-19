@extends('admin.frame-admin')

@section('title', 'CMS Tampilan Beranda')
@section('breadcrumb', 'CMS Beranda')
@section('page_title', 'CMS Pengaturan Tampilan Beranda')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/cms.css') }}">
@endpush

@section('content')
    <div class="adm-card mb-14">
        <div class="adm-card-head">
            <div>
                <h3>1. Pengaturan Teks Hero, Judul Section & Kontak Footer (`site_settings`)</h3>
            </div>
            <button type="button" class="btn-primary" onclick="openSettingModal()">+ Tambah Setting</button>
        </div>
        <div class="table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Grup</th>
                        <th>Label & Key</th>
                        <th>Nilai</th>
                        <th>Tampil</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($siteSettings as $st)
                        <tr>
                            <td><span class="badge-tag">{{ $st->group }}</span></td>
                            <td><strong>{{ $st->label }}</strong><br><small
                                    class="text-muted">{{ $st->key }}</small></td>
                            <td class="cms-val-cell">{{ Str::limit($st->value, 85) }}</td>
                            <td><button type="button" class="toggle-btn {{ $st->is_displayed ? 'on' : 'off' }}"
                                    onclick="toggleStatus('site_settings', {{ $st->id }}, 'is_displayed')">{{ $st->is_displayed ? 'Tampil' : 'Sembunyi' }}</button>
                            </td>
                            <td>
                                <button type="button" class="btn-xs btn-edit"
                                    onclick='openSettingModal(@json($st))'>✏️ Edit</button>
                                <button type="button" class="btn-xs btn-danger"
                                    onclick="deleteRecord('site_settings', {{ $st->id }})">Hapus</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="adm-two-col">
        <div class="adm-card">
            <div class="adm-card-head">
                <h3>2. Menu Navigasi (`landing_menus`)</h3>
                <button type="button" class="btn-primary" onclick="openMenuModal()">+ Tambah Menu</button>
            </div>
            <div class="table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Menu</th>
                            <th>Lokasi</th>
                            <th>Tampil</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($landingMenus as $mn)
                            <tr>
                                <td><strong>{{ $mn->title }}</strong><br><small>{{ $mn->url }}</small></td>
                                <td><span class="badge-tag">{{ $mn->location }}</span></td>
                                <td><button type="button" class="toggle-btn {{ $mn->is_displayed ? 'on' : 'off' }}"
                                        onclick="toggleStatus('landing_menus', {{ $mn->id }}, 'is_displayed')">{{ $mn->is_displayed ? 'Tampil' : 'Off' }}</button>
                                </td>
                                <td>
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick='openMenuModal(@json($mn))'>✏️</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('landing_menus', {{ $mn->id }})">Hapus</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="adm-card">
            <div class="adm-card-head">
                <h3>3. Fitur Unggulan (`landing_features`)</h3>
                <button type="button" class="btn-primary" onclick="openFeatureModal()">+ Tambah Fitur</button>
            </div>
            <div class="table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Judul Fitur</th>
                            <th>Tampil</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($landingFeatures as $ft)
                            <tr>
                                <td><strong>{{ $ft->title }}</strong><br><small
                                        class="text-muted">{{ Str::limit($ft->description, 55) }}</small></td>
                                <td><button type="button" class="toggle-btn {{ $ft->is_displayed ? 'on' : 'off' }}"
                                        onclick="toggleStatus('landing_features', {{ $ft->id }}, 'is_displayed')">{{ $ft->is_displayed ? 'Tampil' : 'Off' }}</button>
                                </td>
                                <td>
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick='openFeatureModal(@json($ft))'>✏️</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('landing_features', {{ $ft->id }})">Hapus</button>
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
    <template id="tpl-modal-setting">
        <form action="{{ route('admin.settings.store') }}" method="POST">
            @csrf <input type="hidden" name="id" id="set_id">
            <div class="form-grid-2">
                <div><label class="adm-label">Key Pengaturan</label><input type="text" name="key" id="set_key"
                        class="adm-input" required></div>
                <div>
                    <label class="adm-label">Grup</label>
                    <select name="group" id="set_group" class="adm-input">
                        <option value="hero">hero</option>
                        <option value="section_headers">section_headers</option>
                        <option value="footer_contact">footer_contact</option>
                        <option value="footer_social">footer_social</option>
                        <option value="general">general</option>
                    </select>
                </div>
            </div>
            <div class="mt-10"><label class="adm-label">Label</label><input type="text" name="label" id="set_label"
                    class="adm-input" required></div>
            <div class="mt-10"><label class="adm-label">Isi / Nilai</label>
                <textarea name="value" id="set_value" rows="3" class="adm-input" required></textarea>
            </div>
            <div class="swal-checks-bar"><label class="chk-label"><input type="checkbox" name="is_displayed" id="set_disp"
                        checked> Tampilkan di Beranda</label></div>
        </form>
    </template>

    <template id="tpl-modal-menu">
        <form action="{{ route('admin.menus.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="menu_id">
            <label class="adm-label">Judul Menu</label><input type="text" name="title" id="menu_title"
                class="adm-input" required>
            <div class="form-grid-2 mt-10">
                <div><label class="adm-label">URL / Anchor</label><input type="text" name="url" id="menu_url"
                        class="adm-input" required></div>
                <div><label class="adm-label">Lokasi</label><select name="location" id="menu_location"
                        class="adm-input">
                        <option value="navbar">navbar</option>
                        <option value="footer_quicklink">footer_quicklink</option>
                    </select></div>
            </div>
            <div class="swal-checks-bar"><label class="chk-label"><input type="checkbox" name="is_displayed"
                        id="menu_disp" checked> Tampilkan Menu</label></div>
        </form>
    </template>

    <template id="tpl-modal-feature">
        <form action="{{ route('admin.features.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="feat_id">
            <label class="adm-label">Judul Fitur</label><input type="text" name="title" id="feat_title"
                class="adm-input" required>
            <div class="form-grid-2 mt-10">
                <div><label class="adm-label">Ikon</label><select name="icon_key" id="feat_icon" class="adm-input">
                        @foreach (['chart', 'clock', 'brain', 'video', 'layers', 'users'] as $ic)
                            <option value="{{ $ic }}">{{ $ic }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label class="adm-label">Warna Tema</label><select name="color_theme" id="feat_color"
                        class="adm-input">
                        @foreach (['blue', 'amber', 'emerald', 'purple', 'cyan', 'rose'] as $cl)
                            <option value="{{ $cl }}">{{ $cl }}</option>
                        @endforeach
                    </select></div>
            </div>
            <div class="mt-10"><label class="adm-label">Deskripsi Fitur</label>
                <textarea name="description" id="feat_desc" rows="3" class="adm-input" required></textarea>
            </div>
            <div class="swal-checks-bar"><label class="chk-label"><input type="checkbox" name="is_displayed"
                        id="feat_disp" checked> Tampilkan Fitur</label></div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/cms.js') }}"></script>
@endpush

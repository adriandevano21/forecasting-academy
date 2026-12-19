@extends('admin.frame-admin')

@section('title', 'Katalog Paket & Bundling')
@section('breadcrumb', 'Paket & Bundling')
@section('page_title', 'Katalog Paket Belajar & Isi Bundling')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/packages.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary" onclick="openPackageModal()">+ Buat Paket Bundling</button>
@endsection

@section('content')
    <div class="adm-card">
        <div class="adm-card-head">
            <div>
                <h3>📦 Daftar Paket Penjualan (`packages` & `package_items`)</h3>
                <p>Kelola harga, status tampil beranda, dan item bundling (Tryout, Video, Modul PDF, & Private 1-on-1).</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Urutan, Nama & Harga</th>
                        <th>Isi Bundling (`tryout`, `video`, `pdf`, `private_1on1`)</th>
                        <th>Beranda</th>
                        <th>Highlight</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($packages as $pkg)
                        <tr>
                            <td>
                                <span class="badge-tag">{{ $pkg->type }}</span>
                                <strong class="d-block mt-4">#{{ $pkg->sort_order }} - {{ $pkg->name }}</strong>
                                <div class="mt-4">
                                    @if ($pkg->discount_price)
                                        <s class="text-muted">Rp {{ number_format($pkg->price, 0, ',', '.') }}</s>
                                        <strong class="text-blue"> Rp
                                            {{ number_format($pkg->discount_price, 0, ',', '.') }}</strong>
                                    @else
                                        <strong>Rp {{ number_format($pkg->price, 0, ',', '.') }}</strong>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <div class="bundle-pills-wrap">
                                    @foreach ($pkg->bundled_tryouts as $bt)
                                        <span class="bundle-pill pill-to">🗂️ {{ $bt }}</span>
                                    @endforeach
                                    @foreach ($pkg->bundled_videos as $bv)
                                        <span class="bundle-pill pill-mat">🎬 {{ Str::limit($bv, 26) }}</span>
                                    @endforeach
                                    @foreach ($pkg->bundled_pdfs as $bp)
                                        <span class="bundle-pill pill-pdf">📄 {{ Str::limit($bp, 26) }}</span>
                                    @endforeach
                                    @if ($pkg->private_sessions_count > 0 || count($pkg->bundled_mentors) > 0)
                                        <span class="bundle-pill pill-priv">👨‍🏫 {{ $pkg->private_sessions_count }}x
                                            Private ({{ implode(', ', $pkg->bundled_mentors) ?: 'Mentor' }})</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                <button type="button" class="toggle-btn {{ $pkg->show_on_homepage ? 'on' : 'off' }}"
                                    onclick="toggleStatus('packages', {{ $pkg->id }}, 'show_on_homepage')">
                                    {{ $pkg->show_on_homepage ? 'Tampil' : 'Sembunyi' }}
                                </button>
                            </td>
                            <td>
                                <button type="button" class="toggle-btn {{ $pkg->is_featured ? 'on' : 'off' }}"
                                    onclick="toggleStatus('packages', {{ $pkg->id }}, 'is_featured')">
                                    {{ $pkg->is_featured ? 'Ya' : 'Tidak' }}
                                </button>
                            </td>
                            <td>
                                <button type="button" class="btn-xs btn-edit"
                                    onclick='openPackageModal(@json($pkg))'>✏️ Edit</button>
                                <button type="button" class="btn-xs btn-danger"
                                    onclick="deleteRecord('packages', {{ $pkg->id }})">Hapus</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-package">
        <form action="{{ route('admin.packages.save') }}" method="POST">
            @csrf
            <input type="hidden" name="id" id="pkg_id">
            <div class="form-grid-4">
                <div><label class="adm-label">Nama Paket</label><input type="text" name="name" id="pkg_name"
                        class="adm-input" required></div>
                <div>
                    <label class="adm-label">Tipe Paket</label>
                    <select name="type" id="pkg_type" class="adm-input">
                        <option value="bundling">Bundling Lengkap</option>
                        <option value="to_full">Paket Tryout Full</option>
                        <option value="to_materi">TO Per Materi</option>
                        <option value="custom">Custom</option>
                        <option value="private_1on1">Private 1-on-1</option>
                    </select>
                </div>
                <div><label class="adm-label">Badge Label</label><input type="text" name="badge_text" id="pkg_badge"
                        class="adm-input"></div>
                <div>
                    <label class="adm-label">Harga Normal & Diskon</label>
                    <div class="flex-gap">
                        <input type="number" name="price" id="pkg_price" class="adm-input" placeholder="Normal" required>
                        <input type="number" name="discount_price" id="pkg_disc" class="adm-input" placeholder="Diskon">
                    </div>
                </div>
            </div>

            <div class="bundling-grid-4 mt-10">
                <div class="bs-box">
                    <div class="bs-head">🗂️ 1. Tryout (`tryout`)</div>
                    <div class="bs-list">
                        @foreach ($tryouts as $to)
                            <label class="bs-item"><input type="checkbox" name="tryout_ids[]" value="{{ $to->id }}"
                                    class="chk-pkg-tryout"><span><strong>[{{ $to->code }}]</strong>
                                    {{ $to->title }}</span></label>
                        @endforeach
                    </div>
                </div>
                <div class="bs-box">
                    <div class="bs-head">🎬 2. Video (`video`)</div>
                    <div class="bs-list">
                        @foreach ($materials->where('type', 'video') as $mat)
                            <label class="bs-item"><input type="checkbox" name="video_ids[]" value="{{ $mat->id }}"
                                    class="chk-pkg-video"><span>{{ $mat->title }}</span></label>
                        @endforeach
                    </div>
                </div>
                <div class="bs-box">
                    <div class="bs-head">📄 3. Modul PDF (`pdf`)</div>
                    <div class="bs-list">
                        @foreach ($materials->whereIn('type', ['pdf', 'text']) as $mat)
                            <label class="bs-item"><input type="checkbox" name="pdf_ids[]" value="{{ $mat->id }}"
                                    class="chk-pkg-pdf"><span>{{ $mat->title }}</span></label>
                        @endforeach
                    </div>
                </div>
                <div class="bs-box">
                    <div class="bs-head">👨‍🏫 4. Private 1-on-1</div>
                    <div class="bs-list">
                        <label class="adm-label">Jumlah Sesi Live:</label>
                        <input type="number" name="private_sessions_count" id="pkg_priv_count" class="adm-input mb-8"
                            value="0" min="0">
                        @foreach ($mentors as $m)
                            <label class="bs-item"><input type="checkbox" name="mentor_ids[]"
                                    value="{{ $m->id }}" class="chk-pkg-mentor"><span>Mentor:
                                    <strong>{{ $m->name }}</strong></span></label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="form-grid-2 mt-10">
                <div>
                    <label class="adm-label">Deskripsi Singkat</label>
                    <textarea name="short_description" id="pkg_desc" rows="3" class="adm-input"></textarea>
                    <div class="flex-gap mt-6">
                        <input type="number" name="active_period_days" id="pkg_days" class="adm-input" value="365"
                            placeholder="Aktif (Hari)">
                        <input type="number" name="sort_order" id="pkg_sort" class="adm-input" value="1"
                            placeholder="Urutan">
                    </div>
                </div>
                <div>
                    <label class="adm-label">Checklist Fitur Etalase (1 Baris = 1 Poin)</label>
                    <textarea name="features_text" id="pkg_features" rows="4" class="adm-input"></textarea>
                </div>
            </div>

            <div class="swal-checks-bar">
                <label class="chk-label"><input type="checkbox" name="show_on_homepage" id="pkg_home" checked> Tampil
                    di Beranda</label>
                <label class="chk-label"><input type="checkbox" name="is_featured" id="pkg_feat"> Highlight
                    Terlaris</label>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/packages.js') }}"></script>
@endpush

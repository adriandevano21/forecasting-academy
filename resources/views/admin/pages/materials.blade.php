@extends('admin.frame-admin')

@section('title', 'Video Materi & Modul PDF')
@section('breadcrumb', 'Video & Modul')
@section('page_title', 'Manajemen Video Pembelajaran & Modul PDF')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/materials.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary" onclick="openMaterialModal()">+ Tambah Materi</button>
@endsection

@section('content')
    <div class="adm-card">
        <div class="adm-card-head">
            <div>
                <h3>🎬 Daftar Video, Modul PDF & Rangkuman (`materials`)</h3>
                <p>Konten di sini otomatis tersedia untuk dipilih pada Bundling Paket Belajar.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>ID & Judul Materi</th>
                        <th>Kategori, Bab & Sub-Bab</th>
                        <th>Mentor</th>
                        <th>Tipe & Durasi</th>
                        <th>Preview</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($materials as $mt)
                        <tr>
                            <td><strong>#{{ $mt->id }} - {{ $mt->title }}</strong><br><a
                                    href="{{ $mt->content_url }}" target="_blank"
                                    class="mat-url-link">{{ Str::limit($mt->content_url, 48) }}</a></td>
                            <td>
                                <span
                                    class="badge-cat cat-{{ strtolower($mt->category ?? 'tiu') }}">{{ $mt->category ?? 'TIU' }}</span>
                                <small class="text-muted d-block mt-4">{{ $mt->chapter }}</small>
                                <strong>{{ $mt->sub_chapter ?: $mt->topic_name }}</strong>
                            </td>
                            <td>{{ $mt->instructor_name ?? 'Tim Mentor' }}</td>
                            <td><span
                                    class="mat-type-pill type-{{ $mt->type }}">{{ strtoupper($mt->type) }}</span><small
                                    class="d-block mt-4">{{ ceil($mt->duration / 60) }} Menit</small></td>
                            <td>
                                <button type="button" class="toggle-btn {{ $mt->is_free_preview ? 'on' : 'off' }}"
                                    onclick="toggleStatus('materials', {{ $mt->id }}, 'is_free_preview')">
                                    {{ $mt->is_free_preview ? 'Gratis' : 'Berbayar' }}
                                </button>
                            </td>
                            <td>
                                <button type="button" class="btn-xs btn-edit"
                                    onclick='openMaterialModal(@json($mt))'>✏️ Edit</button>
                                <button type="button" class="btn-xs btn-danger"
                                    onclick="deleteRecord('materials', {{ $mt->id }})">Hapus</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-material">
        <form action="{{ route('admin.materials.save') }}" method="POST">
            @csrf
            <input type="hidden" name="id" id="mat_id">
            <div class="form-grid-2">
                <div>
                    <label class="adm-label">Sub-Bab (`topic_id`)</label>
                    <select name="topic_id" id="mat_topic" class="adm-input"
                        onchange="syncTopicMetadata(this, 'mat_category', 'mat_chapter', 'mat_sub_chapter')" required>
                        @foreach ($topics as $t)
                            <option value="{{ $t->id }}" data-category="{{ $t->category }}"
                                data-chapter="{{ $t->chapter }}" data-subchapter="{{ $t->name }}">
                                [{{ $t->category }}] {{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="adm-label">Mentor Pengajar</label>
                    <select name="instructor_id" id="mat_inst" class="adm-input">
                        @foreach ($instructors as $inst)
                            <option value="{{ $inst->id }}">{{ $inst->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-grid-3 mt-10">
                <div><label class="adm-label">Kategori</label><input type="text" name="category" id="mat_category"
                        class="adm-input" required></div>
                <div><label class="adm-label">Bab</label><input type="text" name="chapter" id="mat_chapter"
                        class="adm-input" required></div>
                <div><label class="adm-label">Sub-Bab</label><input type="text" name="sub_chapter" id="mat_sub_chapter"
                        class="adm-input" required></div>
            </div>
            <div class="mt-10"><label class="adm-label">Judul Materi</label><input type="text" name="title"
                    id="mat_title" class="adm-input" required></div>
            <div class="form-grid-2 mt-10">
                <div>
                    <label class="adm-label">Tipe Konten</label>
                    <select name="type" id="mat_type" class="adm-input">
                        <option value="video">Video Pembelajaran</option>
                        <option value="pdf">Modul PDF</option>
                        <option value="text">Rangkuman Teks</option>
                    </select>
                </div>
                <div><label class="adm-label">Durasi (Detik)</label><input type="number" name="duration" id="mat_dur"
                        class="adm-input" value="900"></div>
            </div>
            <div class="mt-10"><label class="adm-label">URL Video / File</label><input type="url" name="content_url"
                    id="mat_url" class="adm-input" required></div>
            <div class="swal-checks-bar">
                <label class="chk-label"><input type="checkbox" name="is_free_preview" id="mat_free"> Gratis Preview (Bisa
                    diakses tanpa berlangganan)</label>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/materials.js') }}"></script>
@endpush

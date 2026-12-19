@extends('admin.frame-admin')

@section('title', 'Kurikulum, Mapel & Bab')
@section('breadcrumb', 'Kurikulum')
@section('page_title', 'Manajemen Program, Mata Uji, Bab & Sub-Bab')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/curriculum.css') }}">
@endpush

@section('content')
    <div class="adm-card mb-14">
        <div class="adm-card-head">
            <h3>1. Program Utama (`programs`)</h3>
            <button type="button" class="btn-primary" onclick="openProgramModal()">+ Tambah Program</button>
        </div>
        <div class="table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Urutan & Program</th>
                        <th>Deskripsi & Statistik</th>
                        <th>Beranda</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($programs as $pr)
                        <tr>
                            <td><strong>#{{ $pr->sort_order }} - {{ $pr->name }}</strong><br><small
                                    class="text-muted">{{ $pr->badge_text }}</small></td>
                            <td>{{ $pr->description }} @if ($pr->custom_stat_label)
                                    <br><small class="text-blue">{{ $pr->custom_stat_label }}</small>
                                @endif
                            </td>
                            <td><button type="button" class="toggle-btn {{ $pr->show_on_homepage ? 'on' : 'off' }}"
                                    onclick="toggleStatus('programs', {{ $pr->id }}, 'show_on_homepage')">{{ $pr->show_on_homepage ? 'Tampil' : 'Sembunyi' }}</button>
                            </td>
                            <td>
                                <button type="button" class="btn-xs btn-edit"
                                    onclick='openProgramModal(@json($pr))'>✏️ Edit</button>
                                <button type="button" class="btn-xs btn-danger"
                                    onclick="deleteRecord('programs', {{ $pr->id }})">Hapus</button>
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
                <h3>2. Mata Uji (`subjects`)</h3>
                <button type="button" class="btn-primary" onclick="openSubjectModal()">+ Tambah Mapel</button>
            </div>
            <div class="table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Kode & Mata Uji</th>
                            <th>Program</th>
                            <th>PG</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subjects as $sb)
                            <tr>
                                <td><span
                                        class="badge-cat cat-{{ strtolower($sb->code ?? 'tiu') }}">{{ $sb->code }}</span><strong
                                        class="d-block mt-4">{{ $sb->name }}</strong></td>
                                <td><span class="badge-tag">{{ $sb->program_name }}</span></td>
                                <td><strong>{{ $sb->passing_grade }}</strong></td>
                                <td>
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick='openSubjectModal(@json($sb))'>✏️</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('subjects', {{ $sb->id }})">Hapus</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="adm-card">
            <div class="adm-card-head">
                <h3>3. Bab & Sub-Bab (`topics`)</h3>
                <button type="button" class="btn-primary" onclick="openTopicModal()">+ Tambah Sub-Bab</button>
            </div>
            <div class="table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr>
                            <th>Kategori & Bab</th>
                            <th>Sub-Bab</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($topics as $tp)
                            <tr>
                                <td><span
                                        class="badge-cat cat-{{ strtolower($tp->category ?? 'tiu') }}">{{ $tp->category }}</span><strong
                                        class="d-block mt-4">{{ $tp->chapter }}</strong></td>
                                <td><strong>{{ $tp->name }}</strong><br><small
                                        class="text-muted">{{ $tp->description }}</small></td>
                                <td>
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick='openTopicModal(@json($tp))'>✏️</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('topics', {{ $tp->id }})">Hapus</button>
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
    <template id="tpl-modal-program">
        <form action="{{ route('admin.programs.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="prog_id">
            <label class="adm-label">Nama Program</label>
            <input type="text" name="name" id="prog_name" class="adm-input" required>
            <div class="form-grid-3 mt-10">
                <div><label class="adm-label">Badge</label><input type="text" name="badge_text" id="prog_badge"
                        class="adm-input"></div>
                <div><label class="adm-label">Label Statistik</label><input type="text" name="custom_stat_label"
                        id="prog_stat" class="adm-input"></div>
                <div><label class="adm-label">Urutan</label><input type="number" name="sort_order" id="prog_sort"
                        class="adm-input" value="1"></div>
            </div>
            <div class="mt-10"><label class="adm-label">Deskripsi</label>
                <textarea name="description" id="prog_desc" rows="2" class="adm-input"></textarea>
            </div>
            <div class="swal-checks-bar"><label class="chk-label"><input type="checkbox" name="show_on_homepage"
                        id="prog_home" checked> Tampil di Beranda</label></div>
        </form>
    </template>

    <template id="tpl-modal-subject">
        <form action="{{ route('admin.subjects.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="subj_id">
            <div class="form-grid-2">
                <div><label class="adm-label">Program</label><select name="program_id" id="subj_prog" class="adm-input">
                        @foreach ($programs as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label class="adm-label">Kode Kategori</label><select name="code" id="subj_code"
                        class="adm-input">
                        @foreach (['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'] as $c)
                            <option value="{{ $c }}">{{ $c }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="mt-10"><label class="adm-label">Nama Mata Uji</label><input type="text" name="name"
                    id="subj_name" class="adm-input" required></div>
            <div class="mt-10"><label class="adm-label">Passing Grade</label><input type="number" name="passing_grade"
                    id="subj_pg" class="adm-input" value="65" required></div>
            <div class="swal-checks-bar"><label class="chk-label"><input type="checkbox" name="is_displayed"
                        id="subj_disp" checked> Tampilkan Mata Uji</label></div>
        </form>
    </template>

    <template id="tpl-modal-topic">
        <form action="{{ route('admin.topics.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="top_id">
            <div class="form-grid-2">
                <div><label class="adm-label">Mata Uji</label><select name="subject_id" id="top_subj"
                        class="adm-input">
                        @foreach ($subjects as $s)
                            <option value="{{ $s->id }}">[{{ $s->code }}] {{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label class="adm-label">Kategori</label><select name="category" id="top_cat" class="adm-input">
                        @foreach (['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'] as $c)
                            <option value="{{ $c }}">{{ $c }}</option>
                        @endforeach
                    </select></div>
            </div>
            <div class="mt-10"><label class="adm-label">Nama Bab (`chapter`)</label><input type="text"
                    name="chapter" id="top_chapter" class="adm-input" required></div>
            <div class="mt-10"><label class="adm-label">Nama Sub-Bab (`name`)</label><input type="text"
                    name="name" id="top_name" class="adm-input" required></div>
            <div class="mt-10"><label class="adm-label">Deskripsi Sub-Bab</label>
                <textarea name="description" id="top_desc" rows="2" class="adm-input"></textarea>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/curriculum.js') }}"></script>
@endpush

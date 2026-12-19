@extends('admin.frame-admin')

@section('title', 'Hasil & Competency Diagnostics')
@section('breadcrumb', 'Hasil & Diagnostik')
@section('page_title', 'Rapor Competency Diagnostics Siswa')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/results.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary" onclick="openDiagModal()">+ Tambah Diagnostik</button>
@endsection

@section('content')
    <div class="adm-card">
        <div class="adm-card-head">
            <div>
                <h3>🎯 Analisis Akurasi & Kecepatan per Sub-Bab (`competency_diagnostics`)</h3>
            </div>
        </div>
        <div class="table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Siswa</th>
                        <th>Kategori, Bab & Sub-Bab</th>
                        <th>Benar/Dijawab</th>
                        <th>Akurasi & Kecepatan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($diagnostics as $dg)
                        <tr>
                            <td><strong>{{ $dg->user_name }}</strong></td>
                            <td>
                                <span
                                    class="badge-cat cat-{{ strtolower($dg->category ?? 'tiu') }}">{{ $dg->category ?? 'TIU' }}</span>
                                <small class="text-muted d-block mt-4">{{ $dg->chapter }}</small>
                                <strong>{{ $dg->sub_chapter ?: $dg->topic_name }}</strong>
                            </td>
                            <td>{{ $dg->total_correct }} / {{ $dg->total_answered }}</td>
                            <td>
                                <div class="diag-bar-wrap">
                                    <div class="diag-bar-fill fill-{{ strtolower($dg->status_label) }}"
                                        style="width: {{ min(100, $dg->accuracy_percentage) }}%;"></div>
                                </div>
                                <small><strong>{{ $dg->accuracy_percentage }}%</strong> ({{ $dg->avg_time_seconds }}
                                    dtk/soal)</small>
                            </td>
                            <td><span
                                    class="diag-pill status-{{ strtolower($dg->status_label) }}">{{ $dg->status_label }}</span>
                            </td>
                            <td>
                                <button type="button" class="btn-xs btn-edit"
                                    onclick='openDiagModal(@json($dg))'>✏️ Edit</button>
                                <button type="button" class="btn-xs btn-danger"
                                    onclick="deleteRecord('competency_diagnostics', {{ $dg->id }})">Hapus</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-diag">
        <form action="{{ route('admin.diagnostics.save') }}" method="POST">
            @csrf <input type="hidden" name="id" id="diag_id">
            <div class="form-grid-2">
                <div><label class="adm-label">Siswa</label><select name="user_id" id="diag_user" class="adm-input">
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select></div>
                <div>
                    <label class="adm-label">Sub-Bab (`topic_id`)</label>
                    <select name="topic_id" id="diag_topic" class="adm-input"
                        onchange="syncTopicMetadata(this, 'diag_cat', 'diag_chap', 'diag_sub')">
                        @foreach ($topics as $tp)
                            <option value="{{ $tp->id }}" data-category="{{ $tp->category }}"
                                data-chapter="{{ $tp->chapter }}" data-subchapter="{{ $tp->name }}">
                                [{{ $tp->category }}] {{ $tp->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-grid-3 mt-10">
                <div><label class="adm-label">Kategori</label><input type="text" name="category" id="diag_cat"
                        class="adm-input" value="TIU"></div>
                <div><label class="adm-label">Bab</label><input type="text" name="chapter" id="diag_chap"
                        class="adm-input"></div>
                <div><label class="adm-label">Sub-Bab</label><input type="text" name="sub_chapter" id="diag_sub"
                        class="adm-input"></div>
            </div>
            <div class="form-grid-3 mt-10">
                <div><label class="adm-label">Total Dijawab</label><input type="number" name="total_answered"
                        id="diag_ans" class="adm-input" value="20" required></div>
                <div><label class="adm-label">Total Benar</label><input type="number" name="total_correct" id="diag_cor"
                        class="adm-input" value="15" required></div>
                <div><label class="adm-label">Total Waktu (Detik)</label><input type="number" name="total_time_seconds"
                        id="diag_time" class="adm-input" value="800" required></div>
            </div>
            <div class="mt-10">
                <label class="adm-label">Status Kompetensi</label>
                <select name="status_label" id="diag_status" class="adm-input">
                    <option value="Unggul">Unggul (&ge;75%)</option>
                    <option value="Cukup">Cukup (50-74%)</option>
                    <option value="Lemah">Lemah (&lt;50%)</option>
                </select>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/results.js') }}"></script>
@endpush

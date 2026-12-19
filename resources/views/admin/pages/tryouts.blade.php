@extends('admin.frame-admin')

@section('title', 'Master Tryout & Kuota Kategori')
@section('breadcrumb', 'Master Tryout')
@section('page_title', 'Master Paket Tryout, Kuota Kategori & Kolam Soal')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/tryouts.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary" onclick="openTryoutModal()">+ Tambah Tryout</button>
@endsection

@section('content')
    <div class="adm-card">
        <div class="adm-card-head">
            <div>
                <h3>🗂️ Daftar Master Paket Tryout (`tryouts`)</h3>
                <p>Atur urutan kategori ujian (`tryout_category_rules`) dan tarik soal dari Bank Soal ke kolam tryout
                    (`tryout_questions`).</p>
            </div>
        </div>
        <div class="table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Kode & Nama Tryout</th>
                        <th>Program & Durasi</th>
                        <th>Aturan Urutan & Kuota Kategori</th>
                        <th>Pool vs Tampil</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tryouts as $to)
                        <tr>
                            <td>
                                <span class="badge-tag">{{ $to->code }}</span>
                                <strong class="d-block mt-4">{{ $to->title }}</strong>
                                <small class="text-muted">{{ Str::limit($to->instruction, 65) }}</small>
                            </td>
                            <td>
                                <strong>{{ $to->program_name ?? 'Umum' }}</strong><br>
                                <small class="text-muted">{{ $to->type }} • {{ $to->duration_minutes }} Menit</small>
                            </td>
                            <td>
                                <div class="rule-pills-wrap">
                                    @forelse ($to->category_rules as $rl)
                                        <span class="rule-pill">
                                            <strong>{{ $rl->sort_order }}. {{ $rl->category }}</strong>: Pool
                                            {{ $rl->available_pool_count }} &rarr; Tampil
                                            <strong>{{ $rl->display_quota }}</strong> (PG:{{ $rl->passing_grade }})
                                            {{ $rl->is_randomized ? '🎲' : '🔒' }}
                                        </span>
                                    @empty
                                        <small class="text-muted">Belum ada aturan kategori</small>
                                    @endforelse
                                </div>
                            </td>
                            <td>
                                <a href="{{ route('admin.questions.index', ['tryout_id' => $to->id]) }}"
                                    class="btn-xs btn-outline">
                                    🗂️ Pool {{ $to->actual_questions_count }}/{{ $to->total_pool_questions }} | 🎯
                                    {{ $to->total_questions }}
                                </a>
                            </td>
                            <td>
                                <button type="button" class="toggle-btn {{ $to->is_active ? 'on' : 'off' }}"
                                    onclick="toggleStatus('tryouts', {{ $to->id }}, 'is_active')">
                                    {{ $to->is_active ? 'Aktif' : 'Nonaktif' }}
                                </button>
                            </td>
                            <td>
                                <button type="button" class="btn-xs btn-edit" data-edit-tryout="{{ $to->id }}"
                                    onclick='openTryoutModal(@json($to))'>✏️ Edit</button>
                                <button type="button" class="btn-xs btn-danger"
                                    onclick="deleteRecord('tryouts', {{ $to->id }})">Hapus</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-tryout">
        <form action="{{ route('admin.tryouts.save') }}" method="POST">
            @csrf
            <input type="hidden" name="id" id="to_id">
            <input type="hidden" name="sync_pool_questions" value="1">

            <div class="form-grid-4">
                <div>
                    <label class="adm-label">Kode Paket Tryout</label>
                    <input type="text" name="code" id="to_code" class="adm-input" placeholder="TO-SKD-01" required>
                </div>
                <div>
                    <label class="adm-label">Program Kurikulum</label>
                    <select name="program_id" id="to_prog" class="adm-input">
                        @foreach ($programs as $pr)
                            <option value="{{ $pr->id }}">{{ $pr->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="adm-label">Tipe Ujian</label>
                    <select name="type" id="to_type" class="adm-input">
                        <option value="full_skd">Full SKD / STIS</option>
                        <option value="per_materi">Spesialisasi Materi</option>
                        <option value="psikologi_koran">Psikotes Koran</option>
                        <option value="hafal_denah">Psikotes Hafal Denah</option>
                    </select>
                </div>
                <div>
                    <label class="adm-label">Durasi (Menit)</label>
                    <input type="number" name="duration_minutes" id="to_dur" class="adm-input" value="60"
                        min="1" required>
                </div>
            </div>

            <div class="form-grid-3 mt-10">
                <div>
                    <label class="adm-label">Nama Master Paket Tryout</label>
                    <input type="text" name="title" id="to_title" class="adm-input" required>
                </div>
                <div>
                    <label class="adm-label">Total Kolam Soal (`total_pool_questions`)</label>
                    <input type="number" name="total_pool_questions" id="to_pool_total" class="adm-input" value="45"
                        readonly>
                </div>
                <div>
                    <label class="adm-label">Total Tampil Peserta (`total_questions`)</label>
                    <input type="number" name="total_questions" id="to_total" class="adm-input" value="30" readonly>
                </div>
            </div>

            <div class="rules-builder-box mt-10">
                <div class="flex-between mb-8">
                    <div>
                        <label class="adm-label" style="margin:0;">🎲 Aturan Kuota Soal Acak & Urutan Kategori
                            (`tryout_category_rules`)</label>
                        <small class="text-muted">Urutan 1 muncul duluan saat ujian, diikuti Urutan 2, dst.</small>
                    </div>
                    <button type="button" class="btn-xs btn-primary" onclick="addCategoryRuleRow()">+ Tambah
                        Kategori</button>
                </div>
                <div class="table-wrap">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th style="width:85px;">Urutan</th>
                                <th>Kategori</th>
                                <th>Pool Tersedia</th>
                                <th>Kuota Tampil</th>
                                <th>Passing Grade</th>
                                <th>Acak?</th>
                                <th style="width:55px;">Hapus</th>
                            </tr>
                        </thead>
                        <tbody id="category-rules-tbody"></tbody>
                    </table>
                </div>
            </div>

            <div class="pool-selector-box mt-10">
                <div class="flex-between mb-8">
                    <label class="adm-label" style="margin:0;">📥 Tarik Soal dari Bank Soal ke Kolam Tryout
                        (`tryout_questions`)</label>
                    <div class="flex-gap">
                        <select id="pool-filter-cat" class="adm-input" style="width:140px;"
                            onchange="filterPoolQuestions()">
                            <option value="ALL">Semua Kategori</option>
                            <option value="TWK">TWK</option>
                            <option value="TIU">TIU</option>
                            <option value="TKP">TKP</option>
                            <option value="MTK">MTK</option>
                            <option value="PSIKOTES">PSIKOTES</option>
                        </select>
                        <button type="button" class="btn-xs btn-outline" onclick="toggleAllPoolQuestions(true)">Centang
                            Semua</button>
                        <button type="button" class="btn-xs btn-outline"
                            onclick="toggleAllPoolQuestions(false)">Reset</button>
                    </div>
                </div>
                <div class="pool-questions-list">
                    @foreach ($allQuestionsPool as $pq)
                        <label class="pool-q-item" data-cat="{{ strtoupper($pq->category ?? 'TIU') }}">
                            <input type="checkbox" name="pool_question_ids[]" value="{{ $pq->id }}"
                                class="chk-pool-question" data-tryout-owner="{{ $pq->tryout_id }}"
                                onchange="recalcPoolFromCheckboxes()">
                            <span
                                class="badge-cat cat-{{ strtolower($pq->category ?? 'tiu') }}">{{ $pq->category ?? 'TIU' }}</span>
                            <span><strong>#{{ $pq->id }}</strong> [{{ $pq->sub_chapter ?: $pq->chapter }}] —
                                {{ Str::limit($pq->question_text, 65) }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="mt-10">
                <label class="adm-label">Instruksi Pengerjaan</label>
                <textarea name="instruction" id="to_inst" rows="2" class="adm-input"></textarea>
            </div>

            <div class="swal-checks-bar">
                <label class="chk-label"><input type="checkbox" name="is_active" id="to_active" checked> Paket
                    Aktif</label>
                <label class="chk-label"><input type="checkbox" name="is_randomized_per_category" id="to_rand_cat"
                        checked> Acak Soal per Kategori</label>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/tryouts.js') }}"></script>
@endpush

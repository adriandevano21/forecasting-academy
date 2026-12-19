@extends('admin.frame-admin')

@section('title', 'Bank Soal Terpusat')
@section('breadcrumb', 'Bank Soal')
@section('page_title', 'Bank Soal Terpusat & Opsi Jawaban (A–E)')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/questions.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary"
        onclick="openQuestionModal(null, '{{ $selectedTryoutId !== 'all' ? (int) $selectedTryoutId : '' }}', {{ $nextQuestionNumber }})">
        + Tambah Soal (No. {{ $nextQuestionNumber }})
    </button>
@endsection

@section('content')
    <div class="adm-card mb-14">
        <form action="{{ route('admin.questions.index') }}" method="GET" class="q-filter-grid">
            <div>
                <label class="adm-label">Filter Paket Tryout</label>
                <select name="tryout_id" class="adm-input" onchange="this.form.submit()">
                    <option value="all" {{ $selectedTryoutId === 'all' ? 'selected' : '' }}>Semua Paket
                        ({{ $navCounts['questions'] }} Soal)</option>
                    @foreach ($tryouts as $t)
                        <option value="{{ $t->id }}"
                            {{ (string) $selectedTryoutId === (string) $t->id ? 'selected' : '' }}>[{{ $t->code }}]
                            {{ Str::limit($t->title, 26) }} ({{ $t->actual_questions_count }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="adm-label">Filter Kategori</label>
                <select name="category" class="adm-input" onchange="this.form.submit()">
                    <option value="all">Semua Kategori</option>
                    @foreach (['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'] as $cat)
                        <option value="{{ $cat }}" {{ $selectedCategory === $cat ? 'selected' : '' }}>
                            {{ $cat }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="adm-label">Filter Bab (`chapter`)</label>
                <select name="chapter" class="adm-input" onchange="this.form.submit()">
                    <option value="all">Semua Bab</option>
                    @foreach ($chapterList as $ch)
                        <option value="{{ $ch }}" {{ $selectedChapter === $ch ? 'selected' : '' }}>
                            {{ $ch }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="adm-label">Filter Sub-Bab (`topic_id`)</label>
                <select name="topic_id" class="adm-input" onchange="this.form.submit()">
                    <option value="all">Semua Sub-Bab</option>
                    @foreach ($topics as $tp)
                        <option value="{{ $tp->id }}"
                            {{ (string) $selectedTopicId === (string) $tp->id ? 'selected' : '' }}>[{{ $tp->category }}]
                            {{ $tp->name }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>

    <div class="adm-card">
        <div class="table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th style="width:72px;">No</th>
                        <th style="width:210px;">Kategori, Bab & Sub-Bab</th>
                        <th>Pertanyaan, Gambar & Opsi (A–E)</th>
                        <th style="width:240px;">Pembahasan & Media</th>
                        <th style="width:110px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($questions as $q)
                        <tr>
                            <td>
                                <span class="q-num-badge">No. {{ $q->question_number }}</span>
                                <small class="d-block text-muted mt-4">#{{ $q->id }} •
                                    ⏱️{{ $q->ideal_time_seconds }}s</small>
                            </td>
                            <td>
                                <div class="flex-gap">
                                    <span
                                        class="badge-cat cat-{{ strtolower($q->category ?? 'tiu') }}">{{ $q->category ?? 'TIU' }}</span>
                                    <span class="badge-tag">{{ $q->tryout_code }}</span>
                                </div>
                                <small class="text-muted d-block mt-4">{{ $q->chapter ?: '—' }}</small>
                                <strong class="text-blue">{{ $q->sub_chapter ?: $q->topic_name }}</strong>
                            </td>
                            <td>
                                <div class="q-preview">{{ $q->question_text }}</div>
                                @if ($q->question_image)
                                    <div class="img-preview-row">
                                        <img src="{{ $q->question_image }}" alt="Soal" class="adm-thumb">
                                        <a href="{{ $q->question_image }}" target="_blank" class="link-mini">🔗 Gambar
                                            Soal</a>
                                    </div>
                                @endif
                                <div class="opt-pills mt-6">
                                    @foreach ($q->options as $op)
                                        <div
                                            class="opt-pill {{ $op->score_weight >= 5 ? 'correct' : ($op->score_weight > 0 ? 'partial' : '') }}">
                                            <strong>{{ $op->option_label }}:</strong>
                                            {{ Str::limit($op->option_text, 22) }} ({{ $op->score_weight }})
                                            @if ($op->option_image)
                                                <a href="{{ $op->option_image }}" target="_blank">🖼️</a>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            <td>
                                <div class="disc-preview">{{ Str::limit($q->discussion_text, 90) ?: '—' }}</div>
                                @if ($q->discussion_image)
                                    <div class="img-preview-row mt-4">
                                        <img src="{{ $q->discussion_image }}" alt="Bahasan" class="adm-thumb">
                                        <a href="{{ $q->discussion_image }}" target="_blank" class="link-mini">🔗
                                            Gambar</a>
                                    </div>
                                @endif
                                @if ($q->discussion_video_url)
                                    <div class="mt-4"><a href="{{ $q->discussion_video_url }}" target="_blank"
                                            class="link-mini">🎬 Video</a></div>
                                @endif
                            </td>
                            <td>
                                <button type="button" class="btn-xs btn-edit"
                                    onclick='openQuestionModal(@json($q))'>✏️ Edit</button>
                                <button type="button" class="btn-xs btn-danger"
                                    onclick="deleteRecord('questions', {{ $q->id }})">Hapus</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-muted" style="text-align:center; padding:24px;">Tidak ada soal
                                yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-question">
        <form action="{{ route('admin.questions.save') }}" method="POST">
            @csrf
            <input type="hidden" name="id" id="q_id">
            <div class="form-grid-4">
                <div>
                    <label class="adm-label">Paket Tryout</label>
                    <select name="tryout_id" id="q_tryout" class="adm-input">
                        <option value="">-- Bank Soal Umum --</option>
                        @foreach ($tryouts as $t)
                            <option value="{{ $t->id }}">[{{ $t->code }}] {{ Str::limit($t->title, 28) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="adm-label">Pilih Sub-Bab (`topic_id`)</label>
                    <select name="topic_id" id="q_topic" class="adm-input"
                        onchange="syncTopicMetadata(this, 'q_category', 'q_chapter', 'q_sub_chapter')" required>
                        @foreach ($topics as $tp)
                            <option value="{{ $tp->id }}" data-category="{{ $tp->category }}"
                                data-chapter="{{ $tp->chapter }}" data-subchapter="{{ $tp->name }}">
                                [{{ $tp->category }}] {{ $tp->chapter }} &rarr; {{ $tp->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="adm-label">Nomor Urut</label>
                    <input type="number" name="question_number" id="q_number" class="adm-input"
                        value="{{ $nextQuestionNumber }}" min="1" required>
                </div>
                <div>
                    <label class="adm-label">Waktu Ideal (Detik)</label>
                    <input type="number" name="ideal_time_seconds" id="q_ideal" class="adm-input" value="50"
                        required>
                </div>
            </div>

            <div class="form-grid-3 mt-10">
                <div>
                    <label class="adm-label">Kategori</label>
                    <select name="category" id="q_category" class="adm-input" required>
                        @foreach (['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'] as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="adm-label">Bab (`chapter`)</label>
                    <input type="text" name="chapter" id="q_chapter" class="adm-input" required>
                </div>
                <div>
                    <label class="adm-label">Sub-Bab (`sub_chapter`)</label>
                    <input type="text" name="sub_chapter" id="q_sub_chapter" class="adm-input" required>
                </div>
            </div>

            <div class="form-grid-2 mt-10">
                <div>
                    <label class="adm-label">Teks Pertanyaan Soal</label>
                    <textarea name="question_text" id="q_text" rows="3" class="adm-input" required></textarea>
                    <div class="mt-6">
                        <label class="adm-label">🖼️ Link Gambar Soal (`question_image`)</label>
                        <input type="url" name="question_image" id="q_img" class="adm-input">
                    </div>
                </div>
                <div>
                    <label class="adm-label">💡 Pembahasan (`discussion_text`)</label>
                    <textarea name="discussion_text" id="q_disc" rows="3" class="adm-input"></textarea>
                    <div class="form-grid-2 mt-6">
                        <div><label class="adm-label">🖼️ Gambar Bahasan</label><input type="url"
                                name="discussion_image" id="q_disc_img" class="adm-input"></div>
                        <div><label class="adm-label">🎬 Video Bahasan</label><input type="url"
                                name="discussion_video_url" id="q_vid" class="adm-input"></div>
                    </div>
                </div>
            </div>

            <div class="options-builder mt-10">
                <label class="adm-label">Pilihan Jawaban A–E (Teks, Link Gambar Opsi, & Bobot Skor 0–5):</label>
                <div class="options-grid-5">
                    @foreach (['A', 'B', 'C', 'D', 'E'] as $lbl)
                        <div class="opt-item">
                            <span class="opt-badge">Opsi {{ $lbl }}</span>
                            <input type="text" name="option_text_{{ $lbl }}"
                                id="opt_text_{{ $lbl }}" class="adm-input"
                                placeholder="Teks {{ $lbl }}">
                            <input type="url" name="option_image_{{ $lbl }}"
                                id="opt_img_{{ $lbl }}" class="adm-input"
                                placeholder="URL Gambar {{ $lbl }}">
                            <input type="number" name="score_weight_{{ $lbl }}"
                                id="opt_weight_{{ $lbl }}" class="adm-input"
                                value="{{ $lbl === 'B' ? 5 : 0 }}" min="0" max="5">
                        </div>
                    @endforeach
                </div>
                <small class="text-muted d-block mt-6">Tips: TWK/TIU/MTK isi skor 5 pada jawaban benar; TKP isi bobot 1 s.d
                    5.</small>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/questions.js') }}"></script>
@endpush

@extends('pengajar.frame-pengajar')

@section('title', 'Detail Hasil — ' . $attempt->student_name)
@section('page_title', 'Analisis Hasil Siswa')
@section('page_subtitle', $attempt->student_name . ' • ' . $attempt->tryout_title)

@section('topbar_actions')
    <a href="{{ route('pengajar.hasil-siswa') }}" class="pg-btn pg-btn-outline">
        <i class="fa-solid fa-arrow-left"></i> Kembali
    </a>
@endsection

@section('content')
    {{-- BANNER RINGKASAN SISWA --}}
    <section class="pg-hero-student mb-20">
        <div class="pg-hero-left">
            <div class="pg-hero-avatar">{{ strtoupper(substr($attempt->student_name, 0, 2)) }}</div>
            <div>
                <div class="pg-hero-badges">
                    <span class="pg-badge badge-soft-blue">{{ $attempt->tryout_code ?? 'TRYOUT' }}</span>
                    @if (is_null($attempt->finished_at))
                        <span class="pg-badge badge-amber">Sedang Berlangsung</span>
                    @elseif ($attempt->is_passed)
                        <span class="pg-badge badge-emerald"><i class="fa-solid fa-circle-check"></i> Lulus Passing
                            Grade</span>
                    @else
                        <span class="pg-badge badge-rose"><i class="fa-solid fa-circle-xmark"></i> Belum Lulus</span>
                    @endif
                </div>
                <h2>{{ $attempt->student_name }}</h2>
                <p>{{ $attempt->student_email }} • Mulai:
                    {{ \Carbon\Carbon::parse($attempt->started_at)->format('d M Y H:i') }}</p>
            </div>
        </div>

        <div class="pg-hero-score">
            <span>TOTAL SKOR</span>
            <strong>{{ $attempt->total_score }}</strong>
            <small>Akurasi {{ $metrics['accuracy'] }}% • {{ $metrics['total_time_minutes'] }} mnt</small>
        </div>
    </section>

    {{-- BREAKDOWN SKOR PER KATEGORI --}}
    <section class="pg-cat-breakdown-grid mb-20">
        @foreach ($categoryBreakdown as $cb)
            <div class="pg-card pg-cb-card">
                <div class="pg-cb-top">
                    <span class="pg-cat-badge cat-{{ strtolower($cb->category) }}">{{ $cb->category }}</span>
                    <span class="pg-badge {{ $cb->is_passed ? 'badge-emerald' : 'badge-rose' }}">
                        {{ $cb->is_passed ? 'Lulus PG' : 'Di bawah PG' }}
                    </span>
                </div>
                <div class="pg-cb-score">
                    <strong>{{ $cb->score_earned }}</strong>
                    <span>/ {{ $cb->max_score }} (PG: {{ $cb->passing_grade }})</span>
                </div>
                <div class="pg-progress-track mt-8">
                    <div class="pg-progress-fill {{ $cb->is_passed ? 'fill-emerald' : 'fill-rose' }}"
                        style="width: {{ $cb->percentage }}%"></div>
                </div>
                <div class="pg-cb-foot">
                    <span>Benar penuh: {{ $cb->correct_count }}/{{ $cb->total_questions }}</span>
                    <span>Rata-rata: {{ $cb->avg_time }} dtk</span>
                </div>
            </div>
        @endforeach
    </section>

    {{-- METRIK CEPAT --}}
    <section class="pg-mini-stats mb-20">
        <div class="pg-mini-stat stat-emerald"><span>Benar Penuh</span><strong>{{ $metrics['total_correct'] }}</strong>
        </div>
        <div class="pg-mini-stat stat-blue"><span>Poin Parsial (TKP)</span><strong>{{ $metrics['total_partial'] }}</strong>
        </div>
        <div class="pg-mini-stat stat-rose"><span>Salah</span><strong>{{ $metrics['total_wrong'] }}</strong></div>
        <div class="pg-mini-stat"><span>Kosong</span><strong>{{ $metrics['total_empty'] }}</strong></div>
        <div class="pg-mini-stat stat-amber"><span>Overtime / Ragu</span><strong>{{ $metrics['overtime_count'] }} /
                {{ $metrics['doubtful_count'] }}</strong></div>
    </section>

    {{-- FILTER CLIENT-SIDE LEMBAR JAWABAN --}}
    <section class="pg-card mb-20">
        <div class="pg-card-header">
            <div>
                <h3 class="pg-card-title"><i class="fa-solid fa-clipboard-check text-blue"></i> Lembar Jawaban Per Butir
                    Soal</h3>
                <p class="pg-card-desc">Periksa jawaban siswa, durasi per soal, atau klik <strong>Edit Soal</strong> bila
                    menemukan kesalahan pada butir soal.</p>
            </div>
            <div class="pg-pill-filters" id="detail-status-filters">
                <button type="button" class="pg-pill active" data-filter="all">Semua
                    ({{ $questionLogs->count() }})</button>
                <button type="button" class="pg-pill" data-filter="wrong">Salah ({{ $metrics['total_wrong'] }})</button>
                <button type="button" class="pg-pill" data-filter="correct">Benar
                    ({{ $metrics['total_correct'] }})</button>
                <button type="button" class="pg-pill" data-filter="overtime">Overtime
                    ({{ $metrics['overtime_count'] }})</button>
                <button type="button" class="pg-pill" data-filter="doubtful">Ragu
                    ({{ $metrics['doubtful_count'] }})</button>
            </div>
        </div>

        <div class="pg-answer-list">
            @forelse ($questionLogs as $item)
                <article class="pg-answer-card" data-status="{{ $item->answer_status }}"
                    data-overtime="{{ $item->is_overtime ? '1' : '0' }}"
                    data-doubtful="{{ $item->is_doubtful ? '1' : '0' }}">
                    <div class="pg-answer-head">
                        <div class="pg-answer-head-left">
                            <span class="pg-q-num">#{{ $item->display_number }}</span>
                            <span class="pg-cat-badge cat-{{ strtolower($item->category) }}">{{ $item->category }}</span>
                            <span class="pg-topic-pill">{{ $item->sub_chapter }}</span>
                        </div>
                        <div class="pg-answer-head-right">
                            <span class="pg-time-badge {{ $item->is_overtime ? 'overtime' : '' }}">
                                <i class="fa-regular fa-clock"></i> {{ $item->time_spent_seconds }}d /
                                {{ $item->ideal_time_seconds }}d
                            </span>
                            @if ($item->is_doubtful)
                                <span class="pg-badge badge-amber"><i class="fa-solid fa-flag"></i> Ragu</span>
                            @endif
                            <span
                                class="pg-badge {{ $item->answer_status === 'correct' ? 'badge-emerald' : ($item->answer_status === 'partial' ? 'badge-soft-blue' : 'badge-rose') }}">
                                +{{ $item->score_earned }} Poin
                            </span>
                            <button type="button" class="pg-btn pg-btn-outline pg-btn-xs"
                                onclick="openEditQuestionModal({{ $item->question_id }})">
                                <i class="fa-solid fa-pen"></i> Edit Soal
                            </button>
                        </div>
                    </div>

                    <div class="pg-q-text">{!! nl2br(e($item->question_text)) !!}</div>

                    @if (!empty($item->question_image))
                        <div class="pg-q-media">
                            <img src="{{ $item->question_image }}" alt="Gambar Soal #{{ $item->display_number }}">
                        </div>
                    @endif

                    <div class="pg-options-review">
                        @foreach ($item->options as $opt)
                            @php
                                $isSelected = $item->selected_option_id == $opt->id;
                                $isBest = $item->correct_option && $item->correct_option->id == $opt->id;
                            @endphp
                            <div
                                class="pg-opt-row {{ $isBest ? 'opt-best' : '' }} {{ $isSelected && !$isBest ? 'opt-wrong' : '' }} {{ $isSelected && $isBest ? 'opt-selected-best' : '' }}">
                                <span class="pg-opt-lbl">{{ $opt->option_label }}</span>
                                <div class="pg-opt-body">
                                    <span>{{ $opt->option_text }}</span>
                                    @if (!empty($opt->option_image))
                                        <img src="{{ $opt->option_image }}" alt="Opsi {{ $opt->option_label }}"
                                            class="pg-opt-img">
                                    @endif
                                </div>
                                <div class="pg-opt-tags">
                                    <span class="pg-weight-tag">Bobot: {{ $opt->score_weight }}</span>
                                    @if ($isSelected)
                                        <span class="pg-badge badge-soft-blue">Pilihan Siswa</span>
                                    @endif
                                    @if ($isBest)
                                        <span class="pg-badge badge-emerald">Kunci</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if (!empty($item->discussion_text))
                        <div class="pg-discussion-box">
                            <strong><i class="fa-solid fa-lightbulb"></i> Pembahasan:</strong>
                            <p>{!! nl2br(e($item->discussion_text)) !!}</p>
                        </div>
                    @endif
                </article>
            @empty
                <div class="pg-empty-cell">Belum ada rekaman jawaban pada sesi ini.</div>
            @endforelse
        </div>
    </section>

    {{-- Data Tryout & Topik untuk Modal Edit Soal SweetAlert2 + Select2 --}}
    @php
        $pengajarMasterData = [
            'tryouts' => $tryouts
                ->map(function ($t) {
                    return [
                        'id' => $t->id,
                        'code' => $t->code ?? 'TO-' . $t->id,
                        'title' => $t->title,
                    ];
                })
                ->values()
                ->all(),
            'topics' => $topics
                ->map(function ($tp) {
                    return [
                        'id' => $tp->id,
                        'name' => $tp->name,
                        'category' => strtoupper($tp->category ?? ($tp->subject_code ?? 'TIU')),
                        'chapter' => $tp->chapter ?? ($tp->subject_name ?? 'Materi Utama'),
                    ];
                })
                ->values()
                ->all(),
            'nextQuestionNumber' => 1,
        ];
    @endphp
    <script>
        window.PENGAJAR_MASTER_DATA = @json($pengajarMasterData);
    </script>
@endsection

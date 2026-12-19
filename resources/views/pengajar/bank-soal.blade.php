@extends('pengajar.frame-pengajar')

@section('title', 'Bank Soal & Edit Soal Tryout')
@section('page_title', 'Bank Soal & Edit Tryout')
@section('page_subtitle', 'Lihat, periksa kunci jawaban, tambah, atau perbarui butir soal tryout beserta pembahasan.')

@section('topbar_actions')
    <button type="button" class="pg-btn pg-btn-primary" onclick="openCreateQuestionModal()">
        <i class="fa-solid fa-plus"></i> Tambah Soal Baru
    </button>
@endsection

@section('content')
    {{-- FILTER BANK SOAL DENGAN SELECT2 --}}
    <section class="pg-card mb-20">
        <form action="{{ route('pengajar.bank-soal') }}" method="GET" class="pg-filter-form">
            <div class="pg-filter-grid">
                <div class="pg-field">
                    <label class="pg-label">Paket Tryout</label>
                    <select name="tryout_id" class="pg-select2" data-placeholder="Semua Paket Tryout">
                        <option value="all" {{ $selectedTryoutId === 'all' ? 'selected' : '' }}>Semua Paket Tryout
                        </option>
                        @foreach ($tryouts as $to)
                            <option value="{{ $to->id }}"
                                {{ (string) $selectedTryoutId === (string) $to->id ? 'selected' : '' }}>
                                [{{ $to->code ?? 'TO-' . $to->id }}] {{ $to->title }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="pg-field">
                    <label class="pg-label">Kategori</label>
                    <select name="category" class="pg-select2" data-placeholder="Semua Kategori">
                        <option value="all" {{ $selectedCategory === 'all' ? 'selected' : '' }}>Semua Kategori</option>
                        @foreach (['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'] as $cat)
                            <option value="{{ $cat }}" {{ $selectedCategory === $cat ? 'selected' : '' }}>
                                {{ $cat }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="pg-field">
                    <label class="pg-label">Sub-Bab / Topik</label>
                    <select name="topic_id" class="pg-select2" data-placeholder="Semua Topik">
                        <option value="all" {{ $selectedTopicId === 'all' ? 'selected' : '' }}>Semua Sub-Bab / Topik
                        </option>
                        @foreach ($topics as $tp)
                            <option value="{{ $tp->id }}"
                                {{ (string) $selectedTopicId === (string) $tp->id ? 'selected' : '' }}>
                                [{{ strtoupper($tp->category ?? ($tp->subject_code ?? 'UMUM')) }}] {{ $tp->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="pg-field">
                    <label class="pg-label">Kata Kunci Soal</label>
                    <div class="pg-search-input">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" name="q" value="{{ $search }}"
                            placeholder="Cari teks soal / pembahasan..." class="pg-input">
                    </div>
                </div>
            </div>

            <div class="pg-filter-actions">
                <button type="submit" class="pg-btn pg-btn-primary">
                    <i class="fa-solid fa-filter"></i> Filter Soal
                </button>
                <a href="{{ route('pengajar.bank-soal') }}" class="pg-btn pg-btn-outline">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
                <span class="pg-result-counter">Menampilkan <strong>{{ $questions->count() }}</strong> soal</span>
            </div>
        </form>
    </section>

    {{-- DAFTAR SOAL RESPONSIF (CARD LIST + TABLE READY) --}}
    <section class="pg-question-grid">
        @forelse ($questions as $q)
            <article class="pg-q-card">
                <div class="pg-q-card-head">
                    <div class="pg-q-badges">
                        <span class="pg-q-num">#{{ $q->question_number ?? $q->id }}</span>
                        <span
                            class="pg-cat-badge cat-{{ strtolower($q->display_category) }}">{{ $q->display_category }}</span>
                        @foreach ($q->tryout_badges as $tb)
                            <span class="pg-badge badge-soft-blue">{{ $tb }}</span>
                        @endforeach
                        @if (empty($q->tryout_badges))
                            <span class="pg-badge badge-slate">BANK UMUM</span>
                        @endif
                    </div>
                    <div class="pg-q-meta-right">
                        <span class="pg-time-badge"><i class="fa-regular fa-clock"></i> {{ $q->ideal_time_seconds ?? 54 }}
                            dtk</span>
                    </div>
                </div>

                <div class="pg-q-taxonomy">
                    <i class="fa-solid fa-sitemap"></i>
                    <span>{{ $q->display_chapter }}</span>
                    <i class="fa-solid fa-chevron-right"></i>
                    <strong>{{ $q->display_sub_chapter }}</strong>
                </div>

                <div class="pg-q-excerpt">
                    {{ \Illuminate\Support\Str::limit(strip_tags($q->question_text), 190) }}
                </div>

                @if (!empty($q->question_image))
                    <div class="pg-has-media-tag">
                        <i class="fa-regular fa-image"></i> Soal dilengkapi gambar
                    </div>
                @endif

                <div class="pg-q-options-preview">
                    @foreach ($q->options as $opt)
                        @php $isTop = $q->best_option && $q->best_option->id === $opt->id && $opt->score_weight > 0; @endphp
                        <span class="pg-mini-opt {{ $isTop ? 'is-key' : '' }}" title="{{ $opt->option_text }}">
                            <strong>{{ $opt->option_label }}</strong> ({{ $opt->score_weight }})
                        </span>
                    @endforeach
                </div>

                <div class="pg-q-card-footer">
                    <div class="pg-q-foot-info">
                        @if (!empty($q->discussion_text))
                            <span class="text-emerald"><i class="fa-solid fa-circle-check"></i> Ada Pembahasan</span>
                        @else
                            <span class="text-amber"><i class="fa-solid fa-circle-exclamation"></i> Belum Ada
                                Pembahasan</span>
                        @endif
                    </div>
                    <div class="pg-action-group">
                        <button type="button" class="pg-btn pg-btn-soft-cyan pg-btn-xs"
                            onclick="openPreviewQuestionModal({{ $q->id }})">
                            <i class="fa-solid fa-eye"></i> Preview
                        </button>
                        <button type="button" class="pg-btn pg-btn-primary pg-btn-xs"
                            onclick="openEditQuestionModal({{ $q->id }})">
                            <i class="fa-solid fa-pen-to-square"></i> Edit Soal
                        </button>
                        <button type="button" class="pg-btn pg-btn-soft-rose pg-btn-xs"
                            onclick="confirmDeleteQuestion({{ $q->id }})" title="Hapus Soal">
                            <i class="fa-solid fa-trash"></i>
                        </button>
                    </div>
                </div>
            </article>
        @empty
            <div class="pg-card pg-empty-cell" style="grid-column: 1 / -1;">
                <i class="fa-regular fa-file-lines"></i>
                <p>Belum ada soal tryout untuk filter yang dipilih.</p>
                <button type="button" class="pg-btn pg-btn-primary mt-10" onclick="openCreateQuestionModal()">
                    <i class="fa-solid fa-plus"></i> Tambah Soal Pertama
                </button>
            </div>
        @endforelse
    </section>

    {{-- Data Master untuk Modal SweetAlert2 + Select2 --}}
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
            'nextQuestionNumber' => (int) $nextNumber,
        ];
    @endphp
    <script>
        window.PENGAJAR_MASTER_DATA = @json($pengajarMasterData);
    </script>
@endsection

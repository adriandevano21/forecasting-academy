@extends('admin.frame-admin')

@section('title', 'Bank Soal Terpusat')
@section('breadcrumb', 'Bank Soal')
@section('page_title', 'Bank Soal Terpusat & Opsi Jawaban (A–E)')

@php
    $qCssPath = public_path('assets-dashboard/admin/css/features/questions.css');
    $qJsPath = public_path('assets-dashboard/admin/js/features/questions.js');
    $qCssVer = file_exists($qCssPath) ? filemtime($qCssPath) : '20261227-v4';
    $qJsVer = file_exists($qJsPath) ? filemtime($qJsPath) : '20261227-v4';
@endphp

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/questions.css') }}?v={{ $qCssVer }}">
@endpush

@section('header_actions')
    <div class="q-header-actions">
        <button type="button" class="btn-import-excel"
            onclick="openBulkImportModal('{{ $selectedTryoutId !== 'all' ? (int) $selectedTryoutId : '' }}')">
            📥 Import Spreadsheet
        </button>
        <button type="button" class="btn-primary"
            onclick="openQuestionModal(null, '{{ $selectedTryoutId !== 'all' ? (int) $selectedTryoutId : '' }}', {{ $nextQuestionNumber }})">
            + Tambah Soal (No. {{ $nextQuestionNumber }})
        </button>
    </div>
@endsection

@section('content')
    {{-- 1. RINGKASAN STATISTIK BANK SOAL --}}
    <div class="q-stats-strip mb-14">
        <div class="q-stat-box q-stat-total">
            <div class="q-stat-top">
                <span class="q-stat-lbl">Soal Ditampilkan</span>
                <span class="q-stat-ic ic-blue">📚</span>
            </div>
            <strong class="q-stat-val text-blue">{{ $questionStats['total'] }}</strong>
            <small class="text-muted">dari {{ $navCounts['questions'] ?? $questionStats['total'] }} total bank soal</small>
        </div>

        <div class="q-stat-box q-stat-used">
            <div class="q-stat-top">
                <span class="q-stat-lbl">Sudah Masuk Tryout</span>
                <span class="q-stat-ic ic-emerald">✅</span>
            </div>
            <strong class="q-stat-val text-emerald">{{ $questionStats['used'] }}</strong>
            <small class="text-muted">Tertaut di ≥1 paket Tryout</small>
        </div>

        <div class="q-stat-box q-stat-unused">
            <div class="q-stat-top">
                <span class="q-stat-lbl">Bank Umum</span>
                <span class="q-stat-ic ic-amber">📦</span>
            </div>
            <strong class="q-stat-val text-amber">{{ $questionStats['unused'] }}</strong>
            <small class="text-muted">Siap ditarik ke Tryout</small>
        </div>

        <div class="q-stat-box q-stat-cats">
            <span class="q-stat-lbl">Sebaran Kategori</span>
            <div class="q-cat-chips">
                @foreach (['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'] as $catKey)
                    @php $cnt = $questionStats['by_category'][$catKey] ?? 0; @endphp
                    <span class="badge-cat cat-{{ strtolower($catKey) }} {{ $cnt === 0 ? 'is-zero' : '' }}">
                        {{ $catKey }}: <strong>{{ $cnt }}</strong>
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    {{-- 2. FILTER TERPADU (SELECT2) & KONTROL TAMPILAN --}}
    <div class="adm-card q-filter-card mb-14">
        <form id="q-filter-form" action="{{ route('admin.questions.index') }}" method="GET" class="q-filter-grid">
            <div class="q-filter-item">
                <label class="adm-label">Paket Tryout</label>
                <select name="tryout_id" class="adm-input js-select2" data-auto-submit="1"
                    data-placeholder="Pilih Paket Tryout">
                    <option value="all" {{ $selectedTryoutId === 'all' ? 'selected' : '' }}>
                        Semua Paket ({{ $navCounts['questions'] ?? $questionStats['total'] }} Soal)
                    </option>
                    @foreach ($tryouts as $t)
                        <option value="{{ $t->id }}"
                            {{ (string) $selectedTryoutId === (string) $t->id ? 'selected' : '' }}>
                            [{{ $t->code }}] {{ Str::limit($t->title, 34) }} ({{ $t->actual_questions_count }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="q-filter-item">
                <label class="adm-label">Kategori</label>
                <select name="category" class="adm-input js-select2" data-auto-submit="1" data-placeholder="Semua Kategori">
                    <option value="all" {{ $selectedCategory === 'all' ? 'selected' : '' }}>Semua Kategori</option>
                    @foreach (['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'] as $cat)
                        <option value="{{ $cat }}" {{ $selectedCategory === $cat ? 'selected' : '' }}>
                            {{ $cat }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="q-filter-item">
                <label class="adm-label">Bab</label>
                <select name="chapter" class="adm-input js-select2" data-auto-submit="1" data-placeholder="Semua Bab">
                    <option value="all" {{ $selectedChapter === 'all' ? 'selected' : '' }}>Semua Bab</option>
                    @foreach ($chapterList as $ch)
                        <option value="{{ $ch }}" {{ $selectedChapter === $ch ? 'selected' : '' }}>
                            {{ $ch }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="q-filter-item">
                <label class="adm-label">Sub-Bab</label>
                <select name="topic_id" class="adm-input js-select2" data-auto-submit="1" data-placeholder="Semua Sub-Bab">
                    <option value="all" {{ $selectedTopicId === 'all' ? 'selected' : '' }}>Semua Sub-Bab</option>
                    @foreach ($topics as $tp)
                        <option value="{{ $tp->id }}"
                            {{ (string) $selectedTopicId === (string) $tp->id ? 'selected' : '' }}>
                            [{{ $tp->category }}] {{ $tp->chapter }} › {{ $tp->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="q-filter-item">
                <label class="adm-label">Status Pemakaian</label>
                <select name="usage_status" class="adm-input js-select2" data-auto-submit="1"
                    data-minimum-results-for-search="Infinity">
                    <option value="all" {{ $selectedUsage === 'all' ? 'selected' : '' }}>Semua Status</option>
                    <option value="used" {{ $selectedUsage === 'used' ? 'selected' : '' }}>✅ Sudah Dipakai Tryout
                    </option>
                    <option value="unused" {{ $selectedUsage === 'unused' ? 'selected' : '' }}>📦 Belum Dipakai (Bank Umum)
                    </option>
                </select>
            </div>

            <div class="q-filter-item">
                <label class="adm-label">Pengelompokan</label>
                <select name="group_by" class="adm-input js-select2" data-auto-submit="1"
                    data-minimum-results-for-search="Infinity">
                    <option value="category_chapter" {{ $selectedGroupBy === 'category_chapter' ? 'selected' : '' }}>
                        📂 Kategori &amp; Bab
                    </option>
                    <option value="sub_chapter" {{ $selectedGroupBy === 'sub_chapter' ? 'selected' : '' }}>
                        📑 Per Sub-Bab
                    </option>
                    <option value="flat" {{ $selectedGroupBy === 'flat' ? 'selected' : '' }}>
                        📋 Daftar Datar
                    </option>
                </select>
            </div>
        </form>

        {{-- Bar Pencarian Instan, Mode Densitas & Kontrol Accordion --}}
        <div class="q-toolbar-row mt-10">
            <div class="q-search-wrap">
                <input type="text" id="q-live-search" class="adm-input"
                    placeholder="🔍 Cari cepat isi pertanyaan, pembahasan, bab/sub-bab, nomor, atau kode tryout...">
                <span id="q-search-counter" class="q-search-counter"></span>
            </div>
            <div class="q-toolbar-btns">
                <div class="q-density-switch" role="group" aria-label="Mode Tampilan Kartu">
                    <button type="button" class="q-dens-btn is-active" data-density="full"
                        onclick="setQuestionDensity('full', this)">
                        📄 Lengkap
                    </button>
                    <button type="button" class="q-dens-btn" data-density="compact"
                        onclick="setQuestionDensity('compact', this)">
                        ⚡ Ringkas
                    </button>
                </div>

                @if ($selectedGroupBy !== 'flat')
                    <button type="button" class="q-tool-btn btn-outline-soft" onclick="toggleAllQuestionGroups(true)">
                        ▾ Buka Semua
                    </button>
                    <button type="button" class="q-tool-btn btn-outline-soft" onclick="toggleAllQuestionGroups(false)">
                        ▸ Lipat Semua
                    </button>
                @endif
                <a href="{{ route('admin.questions.index') }}" class="q-tool-btn btn-outline-soft">↺ Reset</a>
            </div>
        </div>
    </div>

    {{-- 3. BAR AKSI PILIH BANYAK & HAPUS MASSAL --}}
    @if ($questions->isNotEmpty())
        <div class="q-bulk-bar mb-14" id="q-bulk-bar">
            <div class="q-bulk-bar-left">
                <label class="q-check-pill" title="Pilih atau batal pilih semua soal yang sedang tampil">
                    <input type="checkbox" id="q-select-all-chk">
                    <span>Pilih Semua</span>
                </label>
                <button type="button" class="q-bulk-link-btn" id="q-clear-selection-btn" hidden>
                    Batal Pilihan
                </button>
                <span class="q-bulk-count-text" id="q-bulk-count-text">
                    Belum ada soal dipilih
                </span>
            </div>
            <div class="q-bulk-bar-right">
                <button type="button" class="q-bulk-delete-btn" id="q-bulk-delete-btn" disabled
                    onclick="confirmBulkDeleteQuestions()">
                    🗑️ Hapus Terpilih (<span id="q-bulk-delete-cnt">0</span>)
                </button>
            </div>
        </div>

        <form id="form-bulk-delete-questions" action="{{ route('admin.questions.bulk-delete') }}" method="POST" hidden>
            @csrf
            <input type="hidden" name="question_ids_json" id="bulk-delete-ids-json">
        </form>
    @endif

    {{-- 4. DAFTAR SOAL (TERSTRUKTUR, BERSIH & MUDAH DIPINDAI) --}}
    @if ($questions->isEmpty())
        <div class="adm-card q-empty-state">
            <div class="q-empty-icon">📭</div>
            <h4>Belum ada soal yang sesuai filter</h4>
            <p class="text-muted">Ubah filter di atas, tambah soal baru, atau gunakan fitur <strong>Import
                    Spreadsheet</strong>.</p>
        </div>
    @else
        @php
            $displaySections =
                $selectedGroupBy === 'flat'
                    ? collect([
                        (object) [
                            'is_flat' => true,
                            'key' => 'flat',
                            'category' => null,
                            'title' => null,
                            'subtitle' => null,
                            'count' => $questions->count(),
                            'used_cnt' => $questions->where('is_used_in_tryout', true)->count(),
                            'items' => $questions,
                        ],
                    ])
                    : $groupedQuestions->map(function ($g) {
                        $g->is_flat = false;
                        return $g;
                    });
        @endphp

        <div class="{{ $selectedGroupBy === 'flat' ? 'q-cards-stack' : 'q-groups-stack' }}" id="q-list-container">
            @foreach ($displaySections as $section)
                @if (!$section->is_flat)
                    <section class="q-group-card is-open cat-accent-{{ strtolower($section->category ?? 'tiu') }}"
                        data-group-key="{{ $section->key }}">
                        <header class="q-group-header" onclick="toggleQuestionGroup(this)">
                            <div class="q-group-head-left">
                                <label class="q-group-check-wrap" onclick="event.stopPropagation()"
                                    title="Pilih semua soal dalam grup ini">
                                    <input type="checkbox" class="q-group-select-chk"
                                        data-group-key="{{ $section->key }}">
                                </label>
                                <span class="q-group-caret">▾</span>
                                <span
                                    class="badge-cat cat-{{ strtolower($section->category ?? 'tiu') }}">{{ $section->category }}</span>
                                <div class="q-group-title-wrap">
                                    <h4 class="q-group-title">{{ $section->title }}</h4>
                                    <small class="q-group-sub">{{ $section->subtitle }}</small>
                                </div>
                            </div>
                            <div class="q-group-head-right">
                                <span class="q-group-stat-pill">{{ $section->count }} Soal</span>
                                <span class="q-group-stat-pill is-used" title="Jumlah soal yang sudah masuk Tryout">
                                    ✅ {{ $section->used_cnt }}/{{ $section->count }} di Tryout
                                </span>
                            </div>
                        </header>
                        <div class="q-group-body">
                @endif

                @foreach ($section->items as $q)
                    @php
                        $catSlug = strtolower($q->category ?? 'tiu');
                        $maxScore = (int) ($q->options->max('score_weight') ?? 0);
                        $bestOpts = $q->options->where('score_weight', $maxScore)->where('score_weight', '>', 0);
                        $keyLabels = $bestOpts->pluck('option_label')->implode(', ');
                        $isTkpMode = $q->category === 'TKP' || $q->options->where('score_weight', '>', 0)->count() > 1;
                        $hasOptionMedia = $q->options->contains(fn($op) => !empty($op->option_image));
                        $hasMedia =
                            !empty($q->question_image) ||
                            !empty($q->discussion_image) ||
                            !empty($q->discussion_video_url) ||
                            $hasOptionMedia;

                        $qImgDisplay = $q->question_image_url ?? $q->question_image;
                        $dImgDisplay = $q->discussion_image_url ?? $q->discussion_image;

                        $usedTryoutKeywords = !empty($q->used_tryouts)
                            ? collect($q->used_tryouts)
                                ->map(fn($ut) => ($ut->code ?? '') . ' ' . ($ut->title ?? ''))
                                ->implode(' ')
                            : '';

                        $searchHaystack = strtolower(
                            $q->question_text .
                                ' ' .
                                ($q->discussion_text ?? '') .
                                ' ' .
                                $q->category .
                                ' ' .
                                $q->chapter .
                                ' ' .
                                $q->sub_chapter .
                                ' ' .
                                $q->tryout_code .
                                ' ' .
                                $usedTryoutKeywords .
                                ' ' .
                                'no.' .
                                $q->question_number .
                                ' #' .
                                $q->id,
                        );
                    @endphp

                    <article class="q-item-card cat-edge-{{ $catSlug }}" data-question-id="{{ $q->id }}"
                        data-search="{{ $searchHaystack }}">
                        {{-- HEADER KARTU SOAL --}}
                        <div class="q-item-head">
                            <div class="q-item-meta-left">
                                <label class="q-card-check-wrap" title="Pilih soal #{{ $q->id }}">
                                    <input type="checkbox" class="q-item-chk" value="{{ $q->id }}">
                                </label>
                                <span class="q-num-badge">No. {{ $q->question_number }}</span>
                                <span class="q-id-pill">#{{ $q->id }}</span>
                                <span class="badge-cat cat-{{ $catSlug }}">{{ $q->category }}</span>
                                <span class="q-breadcrumb">
                                    @if ($section->is_flat)
                                        <span class="q-chap-txt">{{ $q->chapter }}</span>
                                        <span class="q-sep">›</span>
                                    @endif
                                    <strong>{{ $q->sub_chapter }}</strong>
                                </span>
                            </div>

                            <div class="q-item-head-right">
                                <div class="q-meta-pills">
                                    @if ($keyLabels !== '')
                                        <span class="q-key-pill" title="Kunci Jawaban Skor Tertinggi">
                                            🔑
                                            {{ $isTkpMode ? "Maks: {$keyLabels} ({$maxScore}pt)" : "Kunci: {$keyLabels}" }}
                                        </span>
                                    @endif
                                    <span class="q-time-pill" title="Target Waktu Ideal">⏱️
                                        {{ $q->ideal_time_seconds }}s</span>
                                    @if ($hasMedia)
                                        <span class="q-media-pill" title="Memiliki Lampiran Gambar / Video">🖼️
                                            Media</span>
                                    @endif
                                </div>

                                <div class="q-item-actions">
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick="openQuestionModalById({{ $q->id }})">✏️ Edit</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('questions', {{ $q->id }})">Hapus</button>
                                </div>
                            </div>
                        </div>

                        {{-- BAR STATUS PEMAKAIAN TRYOUT --}}
                        <div class="q-usage-bar {{ $q->is_used_in_tryout ? 'is-used-bar' : 'is-unused-bar' }}">
                            @if ($q->is_used_in_tryout)
                                <span class="q-usage-label is-used">✅ Dipakai di {{ $q->used_tryouts_count }}
                                    Tryout:</span>
                                <div class="q-tryout-chips">
                                    @foreach ($q->used_tryouts as $ut)
                                        <a href="{{ route('admin.questions.index', ['tryout_id' => $ut->id]) }}"
                                            class="q-tryout-chip"
                                            title="{{ $ut->title }} (No. Urut {{ $ut->question_number }})">
                                            <strong>[{{ $ut->code }}]</strong> {{ Str::limit($ut->title, 34) }}
                                        </a>
                                    @endforeach
                                </div>
                            @else
                                <span class="q-usage-label is-unused">📦 Bank Soal Umum — Belum terpasang di paket
                                    Tryout</span>
                            @endif
                        </div>

                        {{-- BODY PERTANYAAN, OPSI A-E & PEMBAHASAN --}}
                        <div class="q-item-body">
                            {{-- KOLOM KIRI: PERTANYAAN & OPSI --}}
                            <div class="q-question-col">
                                <div class="q-block-box">
                                    <div class="q-block-label">📝 Pertanyaan</div>
                                    <div class="q-question-text js-math-render">{{ $q->question_text }}</div>

                                    @if ($q->question_image)
                                        <div class="img-preview-row mt-8">
                                            <img src="{{ $qImgDisplay }}" data-raw-src="{{ $q->question_image }}"
                                                alt="Gambar Soal #{{ $q->id }}"
                                                class="adm-thumb js-gdrive-img q-zoomable-img"
                                                referrerpolicy="no-referrer" loading="lazy"
                                                data-img-title="Gambar Soal #{{ $q->id }} (No. {{ $q->question_number }})">
                                            <div class="img-preview-meta">
                                                <span class="img-preview-hint">Klik gambar untuk perbesar</span>
                                                <a href="{{ $q->question_image }}" target="_blank"
                                                    rel="noopener noreferrer" class="link-mini">🔗 Buka Link Asli</a>
                                            </div>
                                        </div>
                                    @endif
                                </div>

                                @php
                                    $allShortOpts =
                                        $q->options->isNotEmpty() &&
                                        $q->options->every(
                                            fn($op) => mb_strlen((string) $op->option_text) <= 40 &&
                                                empty($op->option_image),
                                        );
                                @endphp
                                <div class="q-options-wrap mt-10">
                                    <div class="q-block-label mb-6">🎯 Pilihan Jawaban</div>
                                    <div class="q-options-list {{ $allShortOpts ? 'is-grid-2' : '' }}">
                                        @foreach ($q->options as $op)
                                            @php
                                                $isTopOpt = $maxScore > 0 && (int) $op->score_weight === $maxScore;
                                                $optCls = $isTopOpt
                                                    ? 'correct'
                                                    : ($op->score_weight > 0
                                                        ? 'partial'
                                                        : '');
                                                $optImgDisplay = $op->option_image_url ?? $op->option_image;
                                            @endphp
                                            <div class="q-opt-row {{ $optCls }}">
                                                <span class="q-opt-lbl">{{ $op->option_label }}</span>
                                                <div class="q-opt-content">
                                                    @if ($op->option_text !== null && trim((string) $op->option_text) !== '')
                                                        <span
                                                            class="q-opt-txt js-math-render">{{ $op->option_text }}</span>
                                                    @elseif (empty($op->option_image))
                                                        <span class="q-opt-empty">—</span>
                                                    @endif
                                                    @if ($op->option_image)
                                                        <div class="q-opt-img-inline">
                                                            <img src="{{ $optImgDisplay }}"
                                                                data-raw-src="{{ $op->option_image }}"
                                                                alt="Opsi {{ $op->option_label }}"
                                                                class="adm-thumb-opt js-gdrive-img q-zoomable-img"
                                                                referrerpolicy="no-referrer" loading="lazy"
                                                                data-img-title="Soal #{{ $q->id }} — Gambar Opsi {{ $op->option_label }}">
                                                            <a href="{{ $op->option_image }}" target="_blank"
                                                                rel="noopener noreferrer" class="link-mini"
                                                                title="Buka link gambar Opsi {{ $op->option_label }}">🔗
                                                                Link</a>
                                                        </div>
                                                    @endif
                                                </div>
                                                <span class="q-opt-right">
                                                    @if ($isTopOpt)
                                                        <span class="q-opt-best-tag">✓</span>
                                                    @endif
                                                    <span class="q-opt-score">{{ $op->score_weight }} pt</span>
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            {{-- KOLOM KANAN: PEMBAHASAN --}}
                            <div class="q-discussion-col">
                                <div class="q-disc-box">
                                    <div class="q-disc-head">
                                        <span class="q-disc-title">💡 Pembahasan</span>
                                        @if ($q->discussion_video_url)
                                            <a href="{{ $q->discussion_video_url }}" target="_blank"
                                                rel="noopener noreferrer" class="q-vid-pill">
                                                🎬 Video
                                            </a>
                                        @endif
                                    </div>

                                    @if ($q->discussion_text)
                                        <div class="q-disc-text js-math-render">{{ $q->discussion_text }}</div>
                                    @else
                                        <div class="q-disc-text q-disc-empty">Belum ada pembahasan tertulis.</div>
                                    @endif

                                    @if ($q->discussion_image)
                                        <div class="q-disc-media mt-8">
                                            <div class="img-preview-row">
                                                <img src="{{ $dImgDisplay }}" data-raw-src="{{ $q->discussion_image }}"
                                                    alt="Gambar Pembahasan #{{ $q->id }}"
                                                    class="adm-thumb js-gdrive-img q-zoomable-img"
                                                    referrerpolicy="no-referrer" loading="lazy"
                                                    data-img-title="Gambar Pembahasan Soal #{{ $q->id }} (No. {{ $q->question_number }})">
                                                <div class="img-preview-meta">
                                                    <span class="img-preview-hint">Klik gambar untuk perbesar</span>
                                                    <a href="{{ $q->discussion_image }}" target="_blank"
                                                        rel="noopener noreferrer" class="link-mini">🔗 Gambar Bahasan</a>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </article>
                @endforeach

                @if (!$section->is_flat)
        </div>
        </section>
    @endif
    @endforeach
    </div>
    @endif
@endsection

@section('modals')
    {{-- MODAL 1: TAMBAH / EDIT SOAL SATUAN (SELECT2 + LIVE MATH + LIVE IMAGE PREVIEW) --}}
    <template id="tpl-modal-question">
        <form action="{{ route('admin.questions.save') }}" method="POST">
            @csrf
            <input type="hidden" name="id" id="q_id">
            <div class="form-grid-4">
                <div>
                    <label class="adm-label">Paket Tryout</label>
                    <select name="tryout_id" id="q_tryout" class="adm-input js-select2-modal">
                        <option value="">-- Bank Soal Umum --</option>
                        @foreach ($tryouts as $t)
                            <option value="{{ $t->id }}">[{{ $t->code }}] {{ Str::limit($t->title, 32) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="adm-label">Pilih Sub-Bab (`topic_id`)</label>
                    <select name="topic_id" id="q_topic" class="adm-input js-select2-modal" required>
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
                    <select name="category" id="q_category" class="adm-input js-select2-modal"
                        data-minimum-results-for-search="Infinity" required>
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
                    <label class="adm-label">Teks Pertanyaan Soal <small class="text-muted">(Pecahan <code>3/4</code>,
                            <code>1 1/2</code>, <code>2^3</code> otomatis rapi)</small></label>
                    <textarea name="question_text" id="q_text" rows="3" class="adm-input" required></textarea>
                    <div id="q_text_math_preview" class="q-live-math-box" hidden>
                        <span class="q-lm-tag">Pratinjau Matematika:</span>
                        <div class="q-lm-body"></div>
                    </div>
                    <div class="mt-6">
                        <label class="adm-label">🖼️ Link Gambar Soal (`question_image` — isi <code>-</code> jika
                            kosong)</label>
                        <input type="text" name="question_image" id="q_img" class="adm-input"
                            placeholder="https://drive.google.com/file/d/.../view atau -">
                        <div id="q_img_live_preview" class="q-live-img-box" hidden>
                            <span class="q-lm-tag">Pratinjau Gambar Soal:</span>
                            <img src="" alt="Preview Gambar Soal" class="q-live-img-el"
                                referrerpolicy="no-referrer">
                            <small class="q-live-img-err" hidden>⚠️ Gambar gagal dimuat. Pastikan akses Google Drive diset
                                ke "Siapa saja yang memiliki link".</small>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="adm-label">💡 Pembahasan (`discussion_text` — isi <code>-</code> jika kosong)</label>
                    <textarea name="discussion_text" id="q_disc" rows="3" class="adm-input"></textarea>
                    <div id="q_disc_math_preview" class="q-live-math-box" hidden>
                        <span class="q-lm-tag">Pratinjau Pembahasan:</span>
                        <div class="q-lm-body"></div>
                    </div>
                    <div class="form-grid-2 mt-6">
                        <div>
                            <label class="adm-label">🖼️ Gambar Bahasan (URL / GDrive / <code>-</code>)</label>
                            <input type="text" name="discussion_image" id="q_disc_img" class="adm-input"
                                placeholder="https://drive.google.com/file/d/.../view atau -">
                        </div>
                        <div>
                            <label class="adm-label">🎬 Video Bahasan (URL / <code>-</code>)</label>
                            <input type="text" name="discussion_video_url" id="q_vid" class="adm-input"
                                placeholder="https://... atau -">
                        </div>
                    </div>
                    <div id="q_disc_img_live_preview" class="q-live-img-box" hidden>
                        <span class="q-lm-tag">Pratinjau Gambar Pembahasan:</span>
                        <img src="" alt="Preview Gambar Pembahasan" class="q-live-img-el"
                            referrerpolicy="no-referrer">
                        <small class="q-live-img-err" hidden>⚠️ Gambar gagal dimuat. Pastikan akses Google Drive diset ke
                            "Siapa saja yang memiliki link".</small>
                    </div>
                </div>
            </div>

            <div class="options-builder mt-10">
                <label class="adm-label">Pilihan Jawaban A–E (Teks, Link Gambar Opsi, &amp; Bobot Skor 0–5):</label>
                <div class="options-grid-5">
                    @foreach (['A', 'B', 'C', 'D', 'E'] as $lbl)
                        <div class="opt-item">
                            <span class="opt-badge">Opsi {{ $lbl }}</span>
                            <input type="text" name="option_text_{{ $lbl }}"
                                id="opt_text_{{ $lbl }}" class="adm-input"
                                placeholder="Teks {{ $lbl }}">
                            <input type="text" name="option_image_{{ $lbl }}"
                                id="opt_img_{{ $lbl }}" class="adm-input"
                                placeholder="URL / GDrive {{ $lbl }}">
                            <div id="opt_img_preview_{{ $lbl }}" class="q-opt-live-preview" hidden>
                                <img src="" alt="Preview Opsi {{ $lbl }}"
                                    referrerpolicy="no-referrer">
                                <small class="q-live-img-err" hidden>⚠️ Gagal dimuat</small>
                            </div>
                            <input type="number" name="score_weight_{{ $lbl }}"
                                id="opt_weight_{{ $lbl }}" class="adm-input"
                                value="{{ $lbl === 'B' ? 5 : 0 }}" min="0" max="5">
                        </div>
                    @endforeach
                </div>
                <small class="text-muted d-block mt-6">Tips: TWK/TIU/MTK isi skor 5 pada jawaban benar; TKP isi bobot 1 s.d
                    5. Isian <code>-</code> otomatis disimpan sebagai NULL.</small>
            </div>
        </form>
    </template>

    {{-- MODAL 2: IMPORT MASSAL DARI COPY-PASTE SPREADSHEET (17 KOLOM) --}}
    <template id="tpl-modal-bulk-import">
        <form class="bi-form" data-bulk-form action="{{ route('admin.questions.bulk-import') }}" method="POST">
            @csrf
            <input type="hidden" name="rows_json" data-bulk-json>

            {{-- BAGIAN 1: PENGATURAN TUJUAN & FORMAT 17 KOLOM --}}
            <section class="bi-card">
                <div class="bi-card-head">
                    <div class="bi-head-left">
                        <span class="bi-step-badge">1</span>
                        <div>
                            <div class="bi-card-title">Pengaturan Tujuan &amp; Format 17 Kolom</div>
                            <div class="bi-card-sub">Isian <code>-</code> pada kolom opsional otomatis disimpan sebagai
                                <strong>NULL</strong>.</div>
                        </div>
                    </div>
                    <div class="bi-head-actions">
                        <button type="button" class="bi-btn bi-btn-blue" data-bulk-action="copy-header">
                            📑 Salin Header 17 Kolom
                        </button>
                        <button type="button" class="bi-btn bi-btn-soft" data-bulk-action="toggle-guide">
                            Urutan Kolom ▾
                        </button>
                    </div>
                </div>

                <div class="bi-col-map">
                    <span class="bi-map-tag t-blue"><b>1</b> Pertanyaan</span>
                    <span class="bi-map-tag t-cyan"><b>2–6</b> Opsi A–E</span>
                    <span class="bi-map-tag t-emerald"><b>7–11</b> Skor A–E (0–5)</span>
                    <span class="bi-map-tag t-amber"><b>12</b> Pembahasan</span>
                    <span class="bi-map-tag t-indigo"><b>13–15</b> Kategori, Bab, Sub-Bab</span>
                    <span class="bi-map-tag t-rose"><b>16–17</b> Gambar Soal &amp; Bahasan</span>
                </div>

                <div class="bi-guide-drawer" data-bulk-guide hidden>
                    <div class="bi-guide-grid">
                        <span><b>Kol 1</b> question_text</span>
                        <span><b>Kol 2</b> Opsi A</span>
                        <span><b>Kol 3</b> Opsi B</span>
                        <span><b>Kol 4</b> Opsi C</span>
                        <span><b>Kol 5</b> Opsi D</span>
                        <span><b>Kol 6</b> Opsi E</span>
                        <span><b>Kol 7</b> Skor A</span>
                        <span><b>Kol 8</b> Skor B</span>
                        <span><b>Kol 9</b> Skor C</span>
                        <span><b>Kol 10</b> Skor D</span>
                        <span><b>Kol 11</b> Skor E</span>
                        <span><b>Kol 12</b> discussion_text</span>
                        <span><b>Kol 13</b> category</span>
                        <span><b>Kol 14</b> chapter</span>
                        <span><b>Kol 15</b> sub_chapter</span>
                        <span><b>Kol 16</b> question_image</span>
                        <span><b>Kol 17</b> discussion_image</span>
                    </div>
                </div>

                <div class="bi-config-grid">
                    <div class="bi-field">
                        <label class="bi-label">Masukkan ke Paket Tryout</label>
                        <select name="tryout_id" class="adm-input js-select2-modal" data-bulk-tryout>
                            <option value="">📦 Bank Soal Umum (Belum Masuk Tryout)</option>
                            @foreach ($tryouts as $t)
                                <option value="{{ $t->id }}">[{{ $t->code }}]
                                    {{ Str::limit($t->title, 34) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="bi-field">
                        <label class="bi-label">Sub-Bab Cadangan (`default_topic_id`)</label>
                        <select name="default_topic_id" class="adm-input js-select2-modal">
                            @foreach ($topics as $tp)
                                <option value="{{ $tp->id }}">[{{ $tp->category }}] {{ $tp->chapter }} &rarr;
                                    {{ $tp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="bi-field">
                        <label class="bi-label">Waktu Ideal / Soal</label>
                        <div class="bi-suffix-wrap">
                            <input type="number" name="ideal_time_seconds" class="adm-input" value="50"
                                min="5" max="600">
                            <span class="bi-suffix-unit">detik</span>
                        </div>
                    </div>
                </div>
            </section>

            {{-- BAGIAN 2: ZONA TEMPEL DATA SPREADSHEET --}}
            <section class="bi-card">
                <div class="bi-card-head">
                    <div class="bi-head-left">
                        <span class="bi-step-badge">2</span>
                        <div>
                            <div class="bi-card-title">Tempel (Paste) Baris Spreadsheet</div>
                            <div class="bi-card-sub">Mendukung <code>Ctrl+V</code> 17 kolom (kolom 16–17 gambar opsional,
                                isi <code>-</code> untuk NULL).</div>
                        </div>
                    </div>
                    <div class="bi-head-actions">
                        <button type="button" class="bi-btn bi-btn-emerald" data-bulk-action="paste-clipboard">
                            📋 Tempel Clipboard
                        </button>
                        <button type="button" class="bi-btn bi-btn-soft" data-bulk-action="fill-sample">
                            ✨ Isi Contoh
                        </button>
                        <button type="button" class="bi-btn bi-btn-danger" data-bulk-action="clear">
                            ✕ Bersihkan
                        </button>
                    </div>
                </div>

                <div class="bi-editor-box">
                    <textarea class="bi-textarea" rows="4" data-bulk-input
                        placeholder="Blok 17 kolom × N baris di Excel / Google Sheets → Ctrl+C → klik di sini lalu tekan Ctrl+V (isi '-' untuk nilai NULL)..."></textarea>

                    <div class="bi-editor-footer">
                        <div class="bi-toggles">
                            <label class="bi-toggle">
                                <input type="checkbox" data-bulk-skip-header>
                                <span class="bi-toggle-track"></span>
                                <span>Lewati baris ke-1 (Header)</span>
                            </label>
                            <label class="bi-toggle">
                                <input type="checkbox" name="auto_create_topic" value="1" checked>
                                <span class="bi-toggle-track"></span>
                                <span>Auto-buat Sub-Bab (<code>topics</code>) jika baru</span>
                            </label>
                        </div>
                        <span class="bi-detect-pill" data-bulk-detect-pill>Menunggu data…</span>
                    </div>
                </div>
            </section>

            {{-- BAGIAN 3: LIVE PREVIEW & VALIDASI --}}
            <section class="bi-card bi-preview-section" data-bulk-preview-section>
                <div class="bi-card-head">
                    <div class="bi-head-left">
                        <span class="bi-step-badge is-emerald">3</span>
                        <div>
                            <div class="bi-card-title">Pratinjau &amp; Validasi Langsung</div>
                            <div class="bi-card-sub">Klik baris mana saja untuk melihat detail pertanyaan, opsi A–E,
                                pembahasan, &amp; gambar.</div>
                        </div>
                    </div>
                    <div class="bi-tabs" data-bulk-tabs>
                        <button type="button" class="bi-tab is-active" data-bulk-filter="all">
                            Semua <span data-cnt-all>0</span>
                        </button>
                        <button type="button" class="bi-tab tab-ok" data-bulk-filter="valid">
                            Siap <span data-cnt-valid>0</span>
                        </button>
                        <button type="button" class="bi-tab tab-err" data-bulk-filter="error">
                            Bermasalah <span data-cnt-err>0</span>
                        </button>
                    </div>
                </div>

                <div class="bi-kpi-row">
                    <div class="bi-kpi-box">
                        <small>Terbaca</small>
                        <strong data-kpi-total>0</strong>
                    </div>
                    <div class="bi-kpi-box is-ok">
                        <small>Siap Simpan</small>
                        <strong data-kpi-valid>0</strong>
                    </div>
                    <div class="bi-kpi-box is-err">
                        <small>Bermasalah</small>
                        <strong data-kpi-err>0</strong>
                    </div>
                    <div class="bi-kpi-box is-cats">
                        <small>Sebaran Kategori</small>
                        <div class="bi-kpi-cats" data-kpi-cats>
                            <span class="bi-muted-dash">—</span>
                        </div>
                    </div>
                </div>

                <div class="bi-empty-preview" data-bulk-empty>
                    <div class="bi-empty-icon">📊</div>
                    <div>
                        <strong>Belum ada data yang ditempel</strong>
                        <p>Tempel baris dari Excel / Google Sheets pada kotak Langkah 2 di atas, atau klik <strong>✨ Isi
                                Contoh</strong> untuk mencoba preview.</p>
                    </div>
                </div>

                <div class="bi-table-shell" data-bulk-table-shell hidden>
                    <table class="bi-table">
                        <thead>
                            <tr>
                                <th class="col-no">#</th>
                                <th class="col-q">Pertanyaan &amp; Opsi A–E</th>
                                <th class="col-sc">Skor (A–E)</th>
                                <th class="col-disc">Pembahasan &amp; Media</th>
                                <th class="col-meta">Kategori / Bab / Sub-Bab</th>
                                <th class="col-st">Status</th>
                                <th class="col-act"></th>
                            </tr>
                        </thead>
                        <tbody data-bulk-tbody></tbody>
                    </table>
                </div>
            </section>
        </form>
    </template>
@endsection

@push('scripts')
    <script>
        window.__QUESTIONS_MAP__ = @json($questions->keyBy('id')->toArray());
    </script>
    <script>
        if (typeof window.jQuery === 'undefined') {
            document.write('<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"><\/script>');
        }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('assets-dashboard/admin/js/features/questions.js') }}?v={{ $qJsVer }}"></script>
@endpush

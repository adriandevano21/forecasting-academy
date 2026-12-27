@extends('admin.frame-admin')

@section('title', 'Studio Penyusunan Tryout & Kuota Kategori')
@section('breadcrumb', 'Master Tryout')
@section('page_title', 'Studio Penyusunan Tryout, Kuota Kategori & Kolam Soal')

@push('styles')
    @php
        $mathCssRel = 'assets-dashboard/css/math-formatter.css';
        $mathCssPath = public_path($mathCssRel);
        $mathCssVer = is_file($mathCssPath) ? (filemtime($mathCssPath) ?: '20261223-1') : '20261223-1';

        $tryoutCssRel = 'assets-dashboard/admin/css/features/tryouts.css';
        $tryoutCssPath = public_path($tryoutCssRel);
        $tryoutCssVer = is_file($tryoutCssPath) ? (filemtime($tryoutCssPath) ?: '20261223-1') : '20261223-1';
    @endphp
    <link rel="stylesheet" href="{{ asset($mathCssRel) }}?v={{ $mathCssVer }}">
    <link rel="stylesheet" href="{{ asset($tryoutCssRel) }}?v={{ $tryoutCssVer }}">
@endpush

@section('header_actions')
    <div class="to-header-actions">
        <a href="{{ route('admin.questions.index') }}" class="btn-outline-soft">
            📚 Buka Bank Soal ({{ $tryoutStats['total_bank_questions'] }})
        </a>
        <button type="button" class="btn-primary" onclick="openTryoutModal()">
            + Buat Paket Tryout
        </button>
    </div>
@endsection

@section('content')
    {{-- 1. RINGKASAN STATISTIK PENYUSUNAN TRYOUT --}}
    <div class="to-stats-strip mb-14">
        <div class="to-stat-card stat-blue">
            <div class="to-stat-head">
                <span>Total Paket Tryout</span>
                <span class="to-stat-ic ic-blue">🗂️</span>
            </div>
            <strong class="to-stat-val text-blue">{{ $tryoutStats['total_tryouts'] }}</strong>
            <small class="text-muted">{{ $tryoutStats['active_tryouts'] }} paket berstatus Aktif</small>
        </div>

        <div class="to-stat-card stat-emerald">
            <div class="to-stat-head">
                <span>Siap Diujikan</span>
                <span class="to-stat-ic ic-emerald">✅</span>
            </div>
            <strong class="to-stat-val text-emerald">{{ $tryoutStats['ready_tryouts'] }}</strong>
            <small class="text-muted">Seluruh kuota kategori terpenuhi</small>
        </div>

        <div class="to-stat-card stat-amber">
            <div class="to-stat-head">
                <span>Perlu Tambahan Soal</span>
                <span class="to-stat-ic ic-amber">⚠️</span>
            </div>
            <strong class="to-stat-val text-amber">{{ $tryoutStats['incomplete_tryouts'] }}</strong>
            <small class="text-muted">Kolam soal belum memenuhi kuota</small>
        </div>

        <div class="to-stat-card stat-indigo">
            <div class="to-stat-head">
                <span>Ketersediaan Bank Soal</span>
                <span class="to-stat-ic ic-indigo">📦</span>
            </div>
            <strong class="to-stat-val text-indigo">{{ $tryoutStats['total_bank_questions'] }}</strong>
            <small class="text-muted">{{ $tryoutStats['unused_bank_questions'] }} soal belum dipakai tryout</small>
        </div>
    </div>

    {{-- 2. TOOLBAR FILTER, PENCARIAN & KONTROL ACCORDION TRYOUT --}}
    <div class="adm-card to-toolbar-card mb-14">
        <div class="to-toolbar-grid">
            <div class="to-search-wrap">
                <input type="text" id="to-live-search" class="adm-input"
                    placeholder="🔍 Cari kode tryout, nama paket, program, kategori, atau isi soal di dalam tryout...">
                <span id="to-search-count" class="to-search-count"></span>
            </div>

            <div class="to-filter-controls">
                <select id="to-filter-program" class="adm-input" onchange="applyTryoutFilters()">
                    <option value="ALL">Semua Program</option>
                    @foreach ($programs as $pr)
                        <option value="{{ $pr->id }}">{{ $pr->name }}</option>
                    @endforeach
                </select>

                <select id="to-filter-readiness" class="adm-input" onchange="applyTryoutFilters()">
                    <option value="ALL">Semua Kesiapan</option>
                    <option value="ready">✅ Siap Diujikan</option>
                    <option value="incomplete">⚠️ Kurang Soal</option>
                    <option value="empty">📭 Belum Ada Soal</option>
                </select>

                <div class="to-toolbar-btns">
                    <button type="button" class="btn-xs btn-outline-soft" onclick="toggleAllTryoutCards(true)">
                        ▾ Buka Semua
                    </button>
                    <button type="button" class="btn-xs btn-outline-soft" onclick="toggleAllTryoutCards(false)">
                        ▸ Lipat Semua
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- 3. DAFTAR MASTER TRYOUT TERKELOMPOK (LEVEL 1: TRYOUT -> LEVEL 2: KATEGORI) --}}
    @if ($tryouts->isEmpty())
        <div class="adm-card to-empty-state">
            <div class="to-empty-ic">🗂️</div>
            <h4>Belum Ada Master Paket Tryout</h4>
            <p class="text-muted">Klik tombol <strong>+ Buat Paket Tryout</strong> untuk mulai menyusun paket ujian dan
                menarik soal dari Bank Soal.</p>
            <button type="button" class="btn-primary mt-10" onclick="openTryoutModal()">+ Buat Paket Tryout
                Pertama</button>
        </div>
    @else
        <div class="to-cards-stack" id="to-cards-container">
            @foreach ($tryouts as $idx => $to)
                @php
                    $isFocused = $focusTryoutId ? (string) $focusTryoutId === (string) $to->id : $idx === 0;

                    $statusBadgeClass = match ($to->readiness_status) {
                        'ready' => 'st-ready',
                        'empty' => 'st-empty',
                        default => 'st-warn',
                    };
                    $statusLabel = match ($to->readiness_status) {
                        'ready' => '✅ Siap Ujian',
                        'empty' => '📭 Belum Ada Soal',
                        default => '⚠️ Kurang ' . $to->total_shortage . ' Soal',
                    };

                    $searchHaystack = strtolower(
                        $to->code .
                            ' ' .
                            $to->title .
                            ' ' .
                            ($to->program_name ?? 'Umum') .
                            ' ' .
                            $to->type .
                            ' ' .
                            collect($to->category_groups)->pluck('category')->implode(' '),
                    );
                @endphp

                <section class="to-group-card {{ $isFocused ? 'is-open' : '' }} readiness-{{ $to->readiness_status }}"
                    id="tryout-card-{{ $to->id }}" data-tryout-id="{{ $to->id }}"
                    data-program-id="{{ $to->program_id }}" data-readiness="{{ $to->readiness_status }}"
                    data-search="{{ $searchHaystack }}">

                    {{-- HEADER KARTU TRYOUT --}}
                    <header class="to-card-header">
                        <div class="to-head-main" onclick="toggleTryoutCard({{ $to->id }})">
                            <span class="to-caret" aria-hidden="true">▾</span>

                            <div class="to-head-info">
                                <div class="to-head-top-row">
                                    <span class="to-code-badge">{{ $to->code }}</span>
                                    <span class="to-status-chip {{ $statusBadgeClass }}">{{ $statusLabel }}</span>
                                    <span class="to-meta-chip">📘 {{ $to->program_name ?? 'Umum' }}</span>
                                    <span class="to-meta-chip">⏱️ {{ $to->duration_minutes }} Menit</span>
                                    <span class="to-meta-chip">🎯 {{ strtoupper(str_replace('_', ' ', $to->type)) }}</span>
                                </div>

                                <h3 class="to-title">{{ $to->title }}</h3>

                                @if (!empty($to->instruction))
                                    <p class="to-inst-preview">{{ Str::limit($to->instruction, 125) }}</p>
                                @endif

                                {{-- Ringkasan Cepat per Kategori pada Header --}}
                                <div class="to-head-cat-summary">
                                    @forelse ($to->category_groups as $cg)
                                        <span class="to-mini-cat-pill {{ $cg->is_fulfilled ? 'is-ok' : 'is-short' }}">
                                            <b>{{ $cg->sort_order }}. {{ $cg->category }}</b>
                                            <span>{{ $cg->pool_count }}/{{ $cg->display_quota }}</span>
                                        </span>
                                    @empty
                                        <span class="to-mini-cat-pill is-short">Belum ada aturan kategori</span>
                                    @endforelse
                                    <span class="to-pool-ratio">
                                        Total Kolam: <strong>{{ $to->actual_questions_count }}</strong> soal • Tampil
                                        Peserta: <strong>{{ $to->total_quota_sum }}</strong> soal
                                    </span>
                                </div>
                            </div>
                        </div>

                        {{-- AKSI CEPAT TRYOUT --}}
                        <div class="to-head-actions">
                            <button type="button" class="btn-composer-launch"
                                onclick="openTryoutComposer({{ $to->id }})">
                                🧩 Susun Soal
                            </button>

                            <button type="button" class="btn-xs btn-edit" data-edit-tryout="{{ $to->id }}"
                                onclick="openTryoutModalById({{ $to->id }})">
                                ⚙️ Aturan &amp; Edit
                            </button>

                            <button type="button" class="toggle-btn {{ $to->is_active ? 'on' : 'off' }}"
                                onclick="toggleStatus('tryouts', {{ $to->id }}, 'is_active')">
                                {{ $to->is_active ? 'Aktif' : 'Nonaktif' }}
                            </button>

                            <button type="button" class="btn-xs btn-danger"
                                onclick="deleteRecord('tryouts', {{ $to->id }})">
                                Hapus
                            </button>
                        </div>
                    </header>

                    {{-- BODY TRYOUT: PENGELOMPOKAN BERDASARKAN KATEGORI --}}
                    <div class="to-card-body">
                        @if (empty($to->category_groups))
                            <div class="to-cat-empty-box">
                                <div>
                                    <strong>Belum ada aturan kategori &amp; soal di tryout ini.</strong>
                                    <p class="text-muted">Atur kategori ujian (TWK, TIU, TKP, MTK, dll.) terlebih dahulu
                                        atau langsung tarik soal dari Bank Soal.</p>
                                </div>
                                <div class="flex-gap">
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick="openTryoutModalById({{ $to->id }})">
                                        ⚙️ Atur Kategori
                                    </button>
                                    <button type="button" class="btn-xs btn-primary"
                                        onclick="openTryoutComposer({{ $to->id }})">
                                        🧩 Susun Soal
                                    </button>
                                </div>
                            </div>
                        @else
                            @php
                                $activeCatKey =
                                    $isFocused &&
                                    $focusCategory !== '' &&
                                    collect($to->category_groups)->contains('category', $focusCategory)
                                        ? $focusCategory
                                        : $to->category_groups[0]->category;
                            @endphp

                            {{-- BAR TAB KATEGORI DI DALAM TRYOUT --}}
                            <div class="to-cat-tabs-bar" role="tablist">
                                @foreach ($to->category_groups as $cg)
                                    @php
                                        $catSlug = strtolower($cg->category);
                                        $isCatAct = $cg->category === $activeCatKey;
                                    @endphp
                                    <button type="button"
                                        class="to-cat-tab cat-tab-{{ $catSlug }} {{ $isCatAct ? 'is-active' : '' }}"
                                        data-to-id="{{ $to->id }}" data-cat-target="{{ $cg->category }}"
                                        onclick="switchTryoutCategoryTab({{ $to->id }}, '{{ $cg->category }}', this)">
                                        <span class="to-cat-ord">#{{ $cg->sort_order }}</span>
                                        <span class="badge-cat cat-{{ $catSlug }}">{{ $cg->category }}</span>
                                        <span class="to-cat-cnt {{ $cg->is_fulfilled ? 'is-ok' : 'is-short' }}">
                                            {{ $cg->pool_count }} / {{ $cg->display_quota }}
                                        </span>
                                        @if (!$cg->is_fulfilled && $cg->display_quota > 0)
                                            <span class="to-cat-dot-warn" title="Kurang {{ $cg->shortage }} soal"></span>
                                        @endif
                                    </button>
                                @endforeach

                                <div class="to-cat-tabs-spacer"></div>

                                <a href="{{ route('admin.questions.index', ['tryout_id' => $to->id]) }}"
                                    class="to-bank-link-mini" title="Buka daftar soal tryout ini di halaman Bank Soal">
                                    🔗 Kelola di Bank Soal &rarr;
                                </a>
                            </div>

                            {{-- PANEL ISI SETIAP KATEGORI --}}
                            <div class="to-cat-panels-wrap">
                                @foreach ($to->category_groups as $cg)
                                    @php
                                        $catSlug = strtolower($cg->category);
                                        $isCatAct = $cg->category === $activeCatKey;
                                    @endphp

                                    <div class="to-cat-panel {{ $isCatAct ? 'is-active' : '' }}"
                                        data-to-panel="{{ $to->id }}" data-cat-panel="{{ $cg->category }}">

                                        {{-- RINGKASAN KUOTA & PROGRESS KATEGORI --}}
                                        <div class="to-cat-summary-bar cat-accent-{{ $catSlug }}">
                                            <div class="to-cs-left">
                                                <div class="to-cs-title-row">
                                                    <span
                                                        class="badge-cat cat-{{ $catSlug }}">{{ $cg->category }}</span>
                                                    <strong>Urutan Tampil ke-{{ $cg->sort_order }}</strong>
                                                    @if ($cg->has_rule)
                                                        <span class="to-cs-pill">PG:
                                                            <b>{{ $cg->passing_grade }}</b></span>
                                                        <span
                                                            class="to-cs-pill">{{ $cg->is_randomized ? '🎲 Acak Soal' : '🔒 Urut Tetap' }}</span>
                                                    @else
                                                        <span class="to-cs-pill is-warn">⚠️ Di luar aturan kategori</span>
                                                    @endif
                                                </div>

                                                <div class="to-cs-progress-row">
                                                    <div class="to-progress-track">
                                                        <div class="to-progress-fill {{ $cg->is_fulfilled ? 'is-ok' : 'is-warn' }}"
                                                            style="width: {{ $cg->progress_pct }}%"></div>
                                                    </div>
                                                    <span class="to-cs-progress-txt">
                                                        Terpasang <strong>{{ $cg->pool_count }}</strong> soal dari kuota
                                                        tampil <strong>{{ $cg->display_quota }}</strong> soal
                                                        @if ($cg->shortage > 0)
                                                            <em class="text-amber">(Kurang {{ $cg->shortage }} soal
                                                                lagi)</em>
                                                        @elseif ($cg->display_quota > 0 && $cg->pool_count > $cg->display_quota)
                                                            <em class="text-emerald">(+{{ $cg->pool_count - $cg->display_quota }}
                                                                cadangan acak)</em>
                                                        @elseif ($cg->display_quota > 0)
                                                            <em class="text-emerald">(Kuota pas ✓)</em>
                                                        @endif
                                                    </span>
                                                </div>
                                            </div>

                                            <div class="to-cs-actions">
                                                <button type="button" class="btn-xs btn-primary"
                                                    onclick="openTryoutComposer({{ $to->id }}, '{{ $cg->category }}')">
                                                    + Tarik / Susun Soal {{ $cg->category }}
                                                </button>
                                            </div>
                                        </div>

                                        {{-- DAFTAR SOAL TERPASANG DI KATEGORI INI --}}
                                        @if ($cg->questions->isEmpty())
                                            <div class="to-q-empty">
                                                <p>Belum ada soal kategori <strong>{{ $cg->category }}</strong> yang
                                                    dimasukkan ke tryout ini.</p>
                                                <button type="button" class="btn-xs btn-primary"
                                                    onclick="openTryoutComposer({{ $to->id }}, '{{ $cg->category }}')">
                                                    🧩 Pilih Soal {{ $cg->category }} dari Bank Soal
                                                </button>
                                            </div>
                                        @else
                                            <div class="to-q-grid">
                                                @foreach ($cg->questions as $qIdx => $qItem)
                                                    @php
                                                        $otherCodes = array_values(
                                                            array_filter(
                                                                $qItem->used_tryout_codes ?? [],
                                                                fn($c) => $c !== $to->code,
                                                            ),
                                                        );
                                                    @endphp

                                                    <article class="to-q-card cat-edge-{{ $catSlug }}">
                                                        <div class="to-qc-head">
                                                            <div class="to-qc-left">
                                                                <span class="to-q-num">#{{ $qIdx + 1 }}</span>
                                                                <span class="to-q-id">ID {{ $qItem->id }}</span>
                                                                <span class="to-q-topic"
                                                                    title="{{ $qItem->chapter }} › {{ $qItem->sub_chapter }}">
                                                                    {{ $qItem->chapter }} <span>›</span>
                                                                    <b>{{ $qItem->sub_chapter }}</b>
                                                                </span>
                                                            </div>
                                                            <div class="to-qc-right">
                                                                <span class="to-q-meta">⏱️
                                                                    {{ $qItem->ideal_time_seconds }}s</span>
                                                                @if (!empty($qItem->key_labels))
                                                                    <span class="to-q-key">🔑
                                                                        {{ $qItem->key_labels }}</span>
                                                                @endif
                                                                @if (!empty($qItem->question_image))
                                                                    <span class="to-q-media"
                                                                        title="Soal bergambar">🖼️</span>
                                                                @endif
                                                            </div>
                                                        </div>

                                                        <div class="to-qc-text js-math-render">{{ $qItem->question_text }}
                                                        </div>

                                                        @if (!empty($qItem->options))
                                                            <div class="to-qc-opts">
                                                                @foreach ($qItem->options as $op)
                                                                    @php
                                                                        $isTop =
                                                                            ($qItem->max_weight ?? 0) > 0 &&
                                                                            (int) $op['score_weight'] ===
                                                                                (int) $qItem->max_weight;
                                                                    @endphp
                                                                    <span class="to-qc-opt {{ $isTop ? 'is-key' : '' }}">
                                                                        <b>{{ $op['label'] }}.</b>
                                                                        <span
                                                                            class="js-math-render">{{ Str::limit($op['text'], 38) }}</span>
                                                                    </span>
                                                                @endforeach
                                                            </div>
                                                        @endif

                                                        <div class="to-qc-foot">
                                                            <div class="to-qc-usage">
                                                                @if (!empty($otherCodes))
                                                                    <span class="to-shared-pill"
                                                                        title="Dipakai juga di tryout lain">
                                                                        🔗 Juga di:
                                                                        {{ implode(', ', array_slice($otherCodes, 0, 3)) }}{{ count($otherCodes) > 3 ? ' +' . (count($otherCodes) - 3) : '' }}
                                                                    </span>
                                                                @else
                                                                    <span class="to-unique-pill">✨ Eksklusif di paket
                                                                        ini</span>
                                                                @endif
                                                            </div>

                                                            <div class="to-qc-btns">
                                                                <button type="button" class="btn-xs btn-outline-soft"
                                                                    onclick="openQuestionPreviewModal({{ $qItem->id }})">
                                                                    👁️ Detail
                                                                </button>
                                                                <button type="button" class="btn-xs btn-detach"
                                                                    onclick="confirmDetachQuestion({{ $to->id }}, {{ $qItem->id }}, '{{ $cg->category }}', '{{ addslashes($to->code) }}')">
                                                                    ✕ Lepas
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </article>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>

        <div class="adm-card to-empty-state" id="to-filter-empty" style="display:none;">
            <div class="to-empty-ic">🔍</div>
            <h4>Tidak ada paket Tryout yang cocok dengan pencarian</h4>
            <p class="text-muted">Ubah kata kunci pencarian atau reset filter program dan kesiapan di atas.</p>
            <button type="button" class="btn-xs btn-primary mt-8" onclick="resetTryoutFilters()">↺ Reset Filter</button>
        </div>
    @endif

    {{-- Form Tersembunyi untuk Lepas 1 Soal Cepat --}}
    <form id="detach-question-form" method="POST" style="display:none;">
        @csrf
        <input type="hidden" name="focus_category" id="detach-focus-category">
    </form>
@endsection

@section('modals')
    {{-- =====================================================================
         MODAL 1: TAMBAH / EDIT METADATA TRYOUT & ATURAN KUOTA KATEGORI
         ===================================================================== --}}
    <template id="tpl-modal-tryout">
        <form action="{{ route('admin.tryouts.save') }}" method="POST">
            @csrf
            <input type="hidden" name="id" id="to_id">

            <div class="form-grid-4">
                <div>
                    <label class="adm-label">Kode Paket Tryout</label>
                    <input type="text" name="code" id="to_code" class="adm-input" placeholder="TO-SKD-01"
                        required>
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
                    <input type="number" name="duration_minutes" id="to_dur" class="adm-input" value="100"
                        min="1" required>
                </div>
            </div>

            <div class="form-grid-3 mt-10">
                <div>
                    <label class="adm-label">Nama Master Paket Tryout</label>
                    <input type="text" name="title" id="to_title" class="adm-input"
                        placeholder="Tryout SKD Nasional #01" required>
                </div>
                <div>
                    <label class="adm-label">Kolam Soal Terpasang (Otomatis)</label>
                    <input type="number" name="total_pool_questions" id="to_pool_total" class="adm-input"
                        value="0" readonly>
                </div>
                <div>
                    <label class="adm-label">Total Tampil ke Peserta (`total_questions`)</label>
                    <input type="number" name="total_questions" id="to_total" class="adm-input" value="30"
                        readonly>
                </div>
            </div>

            <div class="rules-builder-box mt-10">
                <div class="rules-builder-head mb-8">
                    <div>
                        <label class="adm-label" style="margin:0;">🎲 Aturan Urutan &amp; Kuota Kategori
                            (`tryout_category_rules`)</label>
                        <small class="text-muted">Urutan 1 tampil paling awal di ujian CAT. Soal dapat disusun per kategori
                            lewat tombol <strong>🧩 Susun Soal</strong>.</small>
                    </div>
                    <div class="rules-preset-bar">
                        <button type="button" class="btn-xs btn-outline-soft"
                            onclick="applyRulePreset('skd_full')">Preset SKD BKN (110)</button>
                        <button type="button" class="btn-xs btn-outline-soft"
                            onclick="applyRulePreset('skd_mini')">Preset Mini (30)</button>
                        <button type="button" class="btn-xs btn-outline-soft"
                            onclick="applyRulePreset('mtk_stis')">Preset MTK STIS</button>
                        <button type="button" class="btn-xs btn-primary" onclick="addCategoryRuleRow()">+ Tambah
                            Kategori</button>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th style="width:78px;">Urutan</th>
                                <th style="width:130px;">Kategori</th>
                                <th style="width:110px;">Pool Saat Ini</th>
                                <th style="width:120px;">Kuota Tampil</th>
                                <th style="width:120px;">Passing Grade</th>
                                <th style="width:125px;">Mode Urutan</th>
                                <th style="width:55px;">Hapus</th>
                            </tr>
                        </thead>
                        <tbody id="category-rules-tbody"></tbody>
                    </table>
                </div>
            </div>

            <div class="mt-10">
                <label class="adm-label">Instruksi Pengerjaan</label>
                <textarea name="instruction" id="to_inst" rows="2" class="adm-input"
                    placeholder="Petunjuk pengerjaan, aturan passing grade, dan catatan peserta..."></textarea>
            </div>

            <div class="swal-checks-bar">
                <label class="chk-label"><input type="checkbox" name="is_active" id="to_active" checked> Paket
                    Aktif</label>
                <label class="chk-label"><input type="checkbox" name="is_randomized_per_category" id="to_rand_cat"
                        checked> Acak Soal per Kategori</label>
            </div>
        </form>
    </template>

    {{-- =====================================================================
         MODAL 2: TRYOUT COMPOSER (SPLIT-SCREEN PENYUSUN SOAL DARI BANK SOAL)
         ===================================================================== --}}
    <div class="tc-modal-backdrop" id="tc-composer-modal" aria-hidden="true">
        <div class="tc-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="tc-modal-title">
            <header class="tc-modal-head">
                <div>
                    <div class="tc-head-eyebrow">
                        <span class="to-code-badge" id="tc-tryout-code">TO</span>
                        <span class="tc-head-sub" id="tc-tryout-meta">Program • Durasi</span>
                    </div>
                    <h3 id="tc-modal-title">🧩 Susun Soal Tryout dari Bank Soal</h3>
                </div>
                <button type="button" class="tc-close-btn" onclick="closeTryoutComposer()"
                    aria-label="Tutup">&times;</button>
            </header>

            {{-- BAR RINGKASAN KUOTA PER KATEGORI (REAL-TIME) --}}
            <div class="tc-quota-strip" id="tc-quota-strip"></div>

            {{-- BODY SPLIT-SCREEN: KIRI = BANK SOAL | KANAN = TERPILIH DI TRYOUT --}}
            <div class="tc-split-body">
                {{-- PANEL KIRI: BANK SOAL TERSEDIA --}}
                <section class="tc-pane tc-pane-bank">
                    <div class="tc-pane-head">
                        <div>
                            <h4>📚 Bank Soal Tersedia</h4>
                            <small class="text-muted" id="tc-bank-counter">0 soal ditampilkan</small>
                        </div>
                        <div class="tc-pane-head-actions">
                            <button type="button" class="btn-xs btn-autofill" id="tc-btn-autofill"
                                onclick="autoFillShortageForActiveCat()">
                                ✨ Auto-Tarik Kekurangan Kuota
                            </button>
                            <button type="button" class="btn-xs btn-outline-soft"
                                onclick="selectAllFilteredBankQuestions()">
                                + Tambah Semua Terfilter
                            </button>
                        </div>
                    </div>

                    <div class="tc-bank-filters">
                        <input type="text" id="tc-bank-search" class="adm-input"
                            placeholder="🔍 Cari teks soal, bab, sub-bab, atau ID (#12)..."
                            oninput="renderComposerBankList()">

                        <div class="tc-bank-filter-row">
                            <select id="tc-bank-cat" class="adm-input" onchange="onComposerCatFilterChange()">
                                <option value="ALL">Semua Kategori</option>
                                <option value="TWK">TWK</option>
                                <option value="TIU">TIU</option>
                                <option value="TKP">TKP</option>
                                <option value="MTK">MTK</option>
                                <option value="PSIKOTES">PSIKOTES</option>
                            </select>

                            <select id="tc-bank-chapter" class="adm-input" onchange="renderComposerBankList()">
                                <option value="ALL">Semua Bab</option>
                                @foreach ($poolChapters as $chap)
                                    <option value="{{ $chap }}">{{ $chap }}</option>
                                @endforeach
                            </select>

                            <select id="tc-bank-usage" class="adm-input" onchange="renderComposerBankList()">
                                <option value="not_in_this">Belum Masuk Tryout Ini</option>
                                <option value="unused_all">Bank Umum (Belum Dipakai)</option>
                                <option value="all">Semua Soal di Bank</option>
                            </select>
                        </div>
                    </div>

                    <div class="tc-list-scroll" id="tc-bank-list"></div>
                </section>

                {{-- PANEL KANAN: KERANJANG SOAL TERPILIH (TERKELOMPOK PER KATEGORI) --}}
                <section class="tc-pane tc-pane-selected">
                    <div class="tc-pane-head">
                        <div>
                            <h4>✅ Soal Terpilih di Tryout Ini</h4>
                            <small class="text-muted" id="tc-selected-counter">0 soal terpasang</small>
                        </div>
                        <div class="tc-pane-head-actions">
                            <button type="button" class="btn-xs btn-detach" onclick="clearSelectedForActiveCategory()">
                                🗑️ Kosongkan Kategori Aktif
                            </button>
                        </div>
                    </div>

                    <div class="tc-sel-cat-tabs" id="tc-selected-cat-tabs"></div>

                    <div class="tc-list-scroll" id="tc-selected-list"></div>
                </section>
            </div>

            <footer class="tc-modal-foot">
                <div class="tc-foot-summary" id="tc-foot-summary"></div>
                <form id="tc-sync-form" method="POST" class="tc-foot-actions">
                    @csrf
                    <input type="hidden" name="question_ids_json" id="tc-question-ids-json">
                    <input type="hidden" name="focus_category" id="tc-focus-category-input">
                    <button type="button" class="btn-outline-soft" onclick="closeTryoutComposer()">Batal</button>
                    <button type="submit" class="btn-primary" id="tc-btn-save">
                        💾 Simpan Susunan Soal Tryout
                    </button>
                </form>
            </footer>
        </div>
    </div>

    {{-- =====================================================================
         MODAL 3: PRATINJAU DETAIL SOAL (DENGAN MATH FORMATTER)
         ===================================================================== --}}
    <div class="tc-modal-backdrop" id="tc-preview-modal" aria-hidden="true">
        <div class="tc-preview-dialog" role="dialog" aria-modal="true">
            <header class="tc-modal-head">
                <div>
                    <h3 id="tc-prev-title">👁️ Pratinjau Butir Soal</h3>
                    <small class="text-muted" id="tc-prev-meta"></small>
                </div>
                <button type="button" class="tc-close-btn" onclick="closeQuestionPreviewModal()"
                    aria-label="Tutup">&times;</button>
            </header>
            <div class="tc-preview-body" id="tc-prev-body"></div>
            <footer class="tc-modal-foot">
                <span></span>
                <button type="button" class="btn-primary" onclick="closeQuestionPreviewModal()">Tutup Pratinjau</button>
            </footer>
        </div>
    </div>
@endsection

@push('scripts')
    @php
        $mathJsRel = 'assets-dashboard/js/math-formatter.js';
        $mathJsPath = public_path($mathJsRel);
        $mathJsVer = is_file($mathJsPath) ? (filemtime($mathJsPath) ?: '20261223-1') : '20261223-1';

        $tryoutJsRel = 'assets-dashboard/admin/js/features/tryouts.js';
        $tryoutJsPath = public_path($tryoutJsRel);
        $tryoutJsVer = is_file($tryoutJsPath) ? (filemtime($tryoutJsPath) ?: '20261223-1') : '20261223-1';
    @endphp
    <script>
        window.__TRYOUTS_COMPOSER_MAP__ = @json($composerTryoutsPayload);
        window.__BANK_QUESTIONS_POOL__ = @json($composerBankPayload);
        window.__DETACH_URL_TEMPLATE__ =
            "{{ route('admin.tryouts.detach-question', ['tryoutId' => '__TID__', 'questionId' => '__QID__']) }}";
    </script>
    <script src="{{ asset($mathJsRel) }}?v={{ $mathJsVer }}"></script>
    <script src="{{ asset($tryoutJsRel) }}?v={{ $tryoutJsVer }}"></script>
@endpush

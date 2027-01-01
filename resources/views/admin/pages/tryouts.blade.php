@extends('admin.frame-admin')

@section('title', 'Studio Penyusunan Tryout & Latihan Soal')
@section('breadcrumb', 'Master Tryout & Latihan')
@section('page_title', 'Studio Penyusunan Tryout, Latihan Sub-Bab & Kolam Soal')

@push('styles')
    @php
        $mathCssRel = 'assets-dashboard/css/math-formatter.css';
        $mathCssPath = public_path($mathCssRel);
        $mathCssVer = is_file($mathCssPath) ? (filemtime($mathCssPath) ?: '20261231-3') : '20261231-3';

        $tryoutCssRel = 'assets-dashboard/admin/css/features/tryouts.css';
        $tryoutCssPath = public_path($tryoutCssRel);
        $tryoutCssVer = is_file($tryoutCssPath) ? (filemtime($tryoutCssPath) ?: '20261231-3') : '20261231-3';
    @endphp
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <link rel="stylesheet" href="{{ asset($mathCssRel) }}?v={{ $mathCssVer }}">
    <link rel="stylesheet" href="{{ asset($tryoutCssRel) }}?v={{ $tryoutCssVer }}">
@endpush

@section('content')
    {{-- 0. BAR AKSI UTAMA (DI ATAS STAT CARDS) --}}
    <div class="adm-card to-action-bar mb-14">
        <div class="to-action-bar-info">
            <strong>⚡ Aksi Cepat Penyusunan</strong>
            <small class="text-muted">Buat satuan atau buat banyak paket Tryout &amp; Latihan Sub-Bab sekaligus dalam satu
                modal.</small>
        </div>

        <div class="to-header-actions">
            <a href="{{ route('admin.questions.index') }}" class="btn-outline-soft">
                📚 Bank Soal (<span id="hdr-bank-count">{{ $tryoutStats['total_bank_questions'] }}</span>)
            </a>
            <button type="button" class="btn-bulk-launch" onclick="openBulkCreateModal('latihan')">
                📦 + Buat Banyak Sekaligus
            </button>
            <button type="button" class="btn-outline-soft" onclick="openTryoutModal(null, 'latihan')">
                📝 + Buat Latihan
            </button>
            <button type="button" class="btn-primary" onclick="openTryoutModal(null, 'tryout')">
                🎯 + Buat Tryout
            </button>
        </div>
    </div>

    {{-- 1. RINGKASAN STATISTIK (UPDATE REAL-TIME VIA AJAX) --}}
    <div class="to-stats-strip mb-14">
        <div class="to-stat-card stat-blue">
            <div class="to-stat-head">
                <span>Total Paket &amp; Latihan</span>
                <span class="to-stat-ic ic-blue">🗂️</span>
            </div>
            <strong class="to-stat-val text-blue" id="stat-total-tryouts">{{ $tryoutStats['total_tryouts'] }}</strong>
            <small class="text-muted">
                <span id="stat-tryout-count">{{ $tryoutStats['tryout_only_count'] }}</span> Tryout •
                <span id="stat-latihan-count">{{ $tryoutStats['latihan_only_count'] }}</span> Latihan •
                <span id="stat-active-tryouts">{{ $tryoutStats['active_tryouts'] }}</span> Aktif
            </small>
        </div>

        <div class="to-stat-card stat-emerald">
            <div class="to-stat-head">
                <span>Siap Diujikan</span>
                <span class="to-stat-ic ic-emerald">✅</span>
            </div>
            <strong class="to-stat-val text-emerald" id="stat-ready-tryouts">{{ $tryoutStats['ready_tryouts'] }}</strong>
            <small class="text-muted">Seluruh kuota kategori terpenuhi</small>
        </div>

        <div class="to-stat-card stat-amber">
            <div class="to-stat-head">
                <span>Perlu Tambahan Soal</span>
                <span class="to-stat-ic ic-amber">⚠️</span>
            </div>
            <strong class="to-stat-val text-amber"
                id="stat-incomplete-tryouts">{{ $tryoutStats['incomplete_tryouts'] }}</strong>
            <small class="text-muted">Kolam soal belum memenuhi kuota</small>
        </div>

        <div class="to-stat-card stat-indigo">
            <div class="to-stat-head">
                <span>Ketersediaan Bank Soal</span>
                <span class="to-stat-ic ic-indigo">📦</span>
            </div>
            <strong class="to-stat-val text-indigo"
                id="stat-bank-questions">{{ $tryoutStats['total_bank_questions'] }}</strong>
            <small class="text-muted">
                <span id="stat-unused-questions">{{ $tryoutStats['unused_bank_questions'] }}</span> soal belum dipakai
                paket
            </small>
        </div>
    </div>

    {{-- 2. TOOLBAR TAB PENGELOMPOKAN (TRYOUT VS LATIHAN) & FILTER SELECT2 + SUB-BAB --}}
    <div class="adm-card to-toolbar-card mb-14">
        <div class="to-group-tabs-row">
            <div class="to-segmented-tabs" role="tablist" aria-label="Kelompok Paket">
                <button type="button" class="to-seg-btn is-active" data-group-filter="ALL"
                    onclick="setPackageGroupTab('ALL', this)">
                    🗂️ Semua
                    <span class="to-seg-cnt" id="tab-cnt-all">{{ $tryoutStats['total_tryouts'] }}</span>
                </button>
                <button type="button" class="to-seg-btn" data-group-filter="tryout"
                    onclick="setPackageGroupTab('tryout', this)">
                    🎯 Paket Tryout
                    <span class="to-seg-cnt" id="tab-cnt-tryout">{{ $tryoutStats['tryout_only_count'] }}</span>
                </button>
                <button type="button" class="to-seg-btn" data-group-filter="latihan"
                    onclick="setPackageGroupTab('latihan', this)">
                    📝 Latihan Soal
                    <span class="to-seg-cnt" id="tab-cnt-latihan">{{ $tryoutStats['latihan_only_count'] }}</span>
                </button>
            </div>

            <div class="to-toolbar-btns">
                <button type="button" class="btn-xs btn-outline-soft" onclick="refreshTryoutStudioAjax()"
                    title="Muat ulang data tanpa reload halaman">
                    🔄 Segarkan
                </button>
                <button type="button" class="btn-xs btn-outline-soft" onclick="toggleAllTryoutCards(true)">
                    ▾ Buka Semua
                </button>
                <button type="button" class="btn-xs btn-outline-soft" onclick="toggleAllTryoutCards(false)">
                    ▸ Lipat Semua
                </button>
                <button type="button" class="btn-xs btn-outline-soft" onclick="resetTryoutFilters()">
                    ↺ Reset
                </button>
            </div>
        </div>

        <div class="to-toolbar-grid mt-10">
            <div class="to-search-wrap">
                <input type="text" id="to-live-search" class="adm-input"
                    placeholder="🔍 Cari kode, nama paket/latihan, sub-bab, atau isi soal...">
                <span id="to-search-count" class="to-search-count"></span>
            </div>

            <div class="to-filter-controls">
                <div class="to-s2-wrap">
                    <select id="to-filter-program" class="adm-input js-select2-main" data-placeholder="Semua Program">
                        <option value="ALL">Semua Program</option>
                        @foreach ($programs as $pr)
                            <option value="{{ $pr->id }}">{{ $pr->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="to-s2-wrap">
                    <select id="to-filter-category" class="adm-input js-select2-main" data-placeholder="Semua Kategori">
                        <option value="ALL">Semua Kategori</option>
                        <option value="TWK">TWK</option>
                        <option value="TIU">TIU</option>
                        <option value="TKP">TKP</option>
                        <option value="MTK">MTK</option>
                        <option value="PSIKOTES">PSIKOTES</option>
                    </select>
                </div>

                <div class="to-s2-wrap to-s2-wide">
                    <select id="to-filter-subchapter" class="adm-input js-select2-main"
                        data-placeholder="Filter Sub-Bab...">
                        <option value="ALL">Semua Sub-Bab</option>
                        @foreach ($poolSubChaptersByCat as $catName => $subs)
                            <optgroup label="Kategori {{ $catName }}">
                                @foreach ($subs as $sub)
                                    <option value="{{ $sub }}">{{ $sub }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>

                <div class="to-s2-wrap">
                    <select id="to-filter-readiness" class="adm-input js-select2-main" data-placeholder="Semua Kesiapan">
                        <option value="ALL">Semua Kesiapan</option>
                        <option value="ready">✅ Siap Diujikan</option>
                        <option value="incomplete">⚠️ Kurang Soal</option>
                        <option value="empty">📭 Belum Ada Soal</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    {{-- 3. KONTAINER DINAMIS DAFTAR TRYOUT & LATIHAN (DI-UPDATE VIA AJAX) --}}
    <div id="to-dynamic-list-wrap">
        @include('admin.pages.partials.tryouts-list', [
            'tryouts' => $tryouts,
            'groupedSections' => $groupedSections,
            'focusTryoutId' => $focusTryoutId,
            'focusCategory' => $focusCategory,
        ])
    </div>
@endsection

@section('modals')
    {{-- =====================================================================
         MODAL 1: TAMBAH / EDIT SATUAN + TEMPLATE GENERATOR (AJAX)
         ===================================================================== --}}
    <template id="tpl-modal-tryout">
        <form id="to-modal-form" action="{{ route('admin.tryouts.save') }}" method="POST">
            @csrf
            <input type="hidden" name="id" id="to_id">

            {{-- PANEL TEMPLATE & PRESET CEPAT --}}
            <div class="tpl-generator-box mb-12" id="to-tpl-box">
                <div class="tpl-gen-head">
                    <div>
                        <strong class="tpl-gen-title">⚡ Template &amp; Preset Cepat</strong>
                        <small class="text-muted">Otomatis mengisi nama paket, kode, durasi, instruksi &amp; aturan
                            kategori.</small>
                    </div>
                    <div class="tpl-mode-switch" role="group">
                        <button type="button" class="tpl-mode-btn is-active" data-tpl-mode="tryout"
                            onclick="switchModalTemplateMode('tryout')">
                            🎯 Template Tryout
                        </button>
                        <button type="button" class="tpl-mode-btn" data-tpl-mode="latihan"
                            onclick="switchModalTemplateMode('latihan')">
                            📝 Template Latihan Sub-Bab
                        </button>
                    </div>
                </div>

                {{-- SUB-PANEL A: PRESET TRYOUT --}}
                <div class="tpl-mode-pane is-active" id="tpl-pane-tryout">
                    <div class="tpl-grid-tryout">
                        <div>
                            <label class="adm-label">Pilih Template Tryout</label>
                            <select id="to_tpl_tryout_preset" class="adm-input js-select2-modal">
                                <option value="skd_cpns_full">Tryout SKD CPNS Full BKN (110 Soal • 100 Menit)</option>
                                <option value="skd_cpns_mini">Tryout SKD CPNS Mini (30 Soal • 45 Menit)</option>
                                <option value="mtk_stis">Tryout MTK STIS (40 Soal • 90 Menit)</option>
                                <option value="psikotes_full">Tryout Psikotes (60 Soal • 60 Menit)</option>
                            </select>
                        </div>
                        <div>
                            <label class="adm-label">Nomor Paket</label>
                            <input type="number" id="to_tpl_pkg_num" class="adm-input" value="1" min="1">
                        </div>
                        <div class="tpl-apply-col">
                            <button type="button" class="btn-primary tpl-apply-btn" onclick="applyTryoutTemplateNow()">
                                ⚡ Terapkan Template Tryout
                            </button>
                        </div>
                    </div>
                    <small class="tpl-preview-hint" id="tpl-tryout-preview">
                        Preview: <strong>Tryout SKD CPNS Paket 1</strong>
                    </small>
                </div>

                {{-- SUB-PANEL B: PRESET LATIHAN PER SUB-BAB --}}
                <div class="tpl-mode-pane" id="tpl-pane-latihan">
                    <div class="tpl-grid-latihan">
                        <div>
                            <label class="adm-label">Pilih Sub-Bab Latihan (Bisa ketik sub-bab baru)</label>
                            <select id="to_tpl_latihan_topic" class="adm-input js-select2-modal-tags"
                                data-placeholder="Cari atau ketik sub-bab...">
                                <option value=""></option>
                            </select>
                        </div>
                        <div>
                            <label class="adm-label">Preset Kuota &amp; Durasi</label>
                            <select id="to_tpl_latihan_size" class="adm-input js-select2-modal">
                                <option value="10|15">Drill Cepat (10 Soal • 15 Menit)</option>
                                <option value="15|20" selected>Latihan Standar (15 Soal • 20 Menit)</option>
                                <option value="20|25">Latihan Intensif (20 Soal • 25 Menit)</option>
                                <option value="25|30">Latihan Mendalam (25 Soal • 30 Menit)</option>
                            </select>
                        </div>
                        <div class="tpl-apply-col">
                            <button type="button" class="btn-primary tpl-apply-btn" onclick="applyLatihanTemplateNow()">
                                ⚡ Terapkan Template Latihan
                            </button>
                        </div>
                    </div>
                    <small class="tpl-preview-hint" id="tpl-latihan-preview">
                        Contoh hasil: <strong>Latihan Soal SKD CPNS - [Hitung Cepat &amp; Kesetaraan Bilangan]</strong>
                    </small>
                </div>
            </div>

            {{-- FORM UTAMA METADATA --}}
            <div class="form-grid-4">
                <div>
                    <label class="adm-label">Kode Paket</label>
                    <input type="text" name="code" id="to_code" class="adm-input"
                        placeholder="TO-SKD-01 / LAT-TIU-01" required>
                </div>
                <div>
                    <label class="adm-label">Program Kurikulum</label>
                    <select name="program_id" id="to_prog" class="adm-input js-select2-modal">
                        @foreach ($programs as $pr)
                            <option value="{{ $pr->id }}">{{ $pr->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="adm-label">Tipe Ujian</label>
                    <select name="type" id="to_type" class="adm-input js-select2-modal">
                        <option value="full_skd">🎯 Full SKD / STIS (Tryout)</option>
                        <option value="per_materi">📝 Spesialisasi Materi (Latihan Sub-Bab)</option>
                        <option value="psikologi_koran">🎯 Psikotes Koran</option>
                        <option value="hafal_denah">🎯 Psikotes Hafal Denah</option>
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
                    <label class="adm-label">Nama Paket Tryout / Latihan</label>
                    <input type="text" name="title" id="to_title" class="adm-input"
                        placeholder="Tryout SKD CPNS Paket 3 / Latihan Soal SKD CPNS - [Sub-Bab]" required>
                </div>
                <div>
                    <label class="adm-label">Kolam Soal Terpasang (Otomatis)</label>
                    <input type="number" name="total_pool_questions" id="to_pool_total" class="adm-input"
                        value="0" readonly>
                </div>
                <div>
                    <label class="adm-label">Total Tampil ke Peserta</label>
                    <input type="number" name="total_questions" id="to_total" class="adm-input" value="30"
                        readonly>
                </div>
            </div>

            <div class="rules-builder-box mt-10">
                <div class="rules-builder-head mb-8">
                    <div>
                        <label class="adm-label" style="margin:0;">🎲 Aturan Urutan &amp; Kuota Kategori</label>
                        <small class="text-muted">Urutan 1 tampil paling awal di CAT. Pilih soal per kategori/sub-bab lewat
                            <strong>🧩 Susun Soal</strong>.</small>
                    </div>
                    <div class="rules-preset-bar">
                        <button type="button" class="btn-xs btn-outline-soft" onclick="applyRulePreset('skd_full')">SKD
                            BKN (110)</button>
                        <button type="button" class="btn-xs btn-outline-soft" onclick="applyRulePreset('skd_mini')">SKD
                            Mini (30)</button>
                        <button type="button" class="btn-xs btn-outline-soft" onclick="applyRulePreset('mtk_stis')">MTK
                            STIS (40)</button>
                        <button type="button" class="btn-xs btn-primary" onclick="addCategoryRuleRow()">+ Tambah
                            Kategori</button>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th style="width:74px;">Urutan</th>
                                <th style="width:145px;">Kategori</th>
                                <th style="width:100px;">Pool</th>
                                <th style="width:115px;">Kuota Tampil</th>
                                <th style="width:115px;">Passing Grade</th>
                                <th style="width:135px;">Mode Urutan</th>
                                <th style="width:52px;">Hapus</th>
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
         MODAL 2: BUAT BANYAK TRYOUT / LATIHAN SEKALIGUS (BULK GENERATOR + AJAX)
         ===================================================================== --}}
    <div class="tc-modal-backdrop" id="tc-bulk-modal" aria-hidden="true">
        <div class="tc-modal-dialog bk-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="bk-modal-title">
            <header class="tc-modal-head">
                <div>
                    <div class="tc-head-eyebrow">
                        <span class="to-code-badge">BULK STUDIO</span>
                        <span class="tc-head-sub">Buat banyak Latihan Sub-Bab atau Paket Tryout dalam sekali simpan
                            (AJAX)</span>
                    </div>
                    <h3 id="bk-modal-title">📦 Buat Banyak Tryout &amp; Latihan Sekaligus</h3>
                </div>
                <button type="button" class="tc-close-btn" onclick="closeBulkCreateModal()"
                    aria-label="Tutup">&times;</button>
            </header>

            <div class="bk-modal-body">
                {{-- BAGIAN ATAS: GENERATOR CEPAT (TAB LATIHAN VS TAB TRYOUT) --}}
                <section class="bk-generator-card">
                    <div class="bk-gen-top">
                        <div class="bk-gen-tabs" role="tablist">
                            <button type="button" class="bk-tab-btn is-active" data-bk-tab="latihan"
                                onclick="switchBulkGeneratorTab('latihan')">
                                📝 Generate Banyak Latihan Sub-Bab
                            </button>
                            <button type="button" class="bk-tab-btn" data-bk-tab="tryout"
                                onclick="switchBulkGeneratorTab('tryout')">
                                🎯 Generate Banyak Paket Tryout
                            </button>
                        </div>
                        <small class="text-muted">Anda bisa menambahkan beberapa batch Latihan &amp; Tryout ke daftar
                            antrean di bawah lalu menyimpannya sekaligus.</small>
                    </div>

                    {{-- PANE A: GENERATOR BANYAK LATIHAN SUB-BAB --}}
                    <div class="bk-gen-pane is-active" id="bk-pane-latihan">
                        <div class="bk-form-grid-3">
                            <div>
                                <label class="adm-label">Program Kurikulum</label>
                                <select id="bk-lat-program" class="adm-input js-select2-bulk">
                                    @foreach ($programs as $pr)
                                        <option value="{{ $pr->id }}">{{ $pr->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="adm-label">Filter Kategori Cepat (Untuk Pilih Semua)</label>
                                <div class="bk-inline-group">
                                    <select id="bk-lat-cat-quick" class="adm-input js-select2-bulk">
                                        <option value="ALL">Semua Kategori</option>
                                        <option value="TWK">TWK</option>
                                        <option value="TIU">TIU</option>
                                        <option value="TKP">TKP</option>
                                        <option value="MTK">MTK</option>
                                        <option value="PSIKOTES">PSIKOTES</option>
                                    </select>
                                    <button type="button" class="btn-xs btn-outline-soft bk-nowrap"
                                        onclick="bulkSelectAllSubChaptersByCat()">
                                        ✓ Pilih Semua
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="adm-label">Prefix Kode &amp; Pola Judul</label>
                                <div class="bk-inline-group">
                                    <input type="text" id="bk-lat-code-prefix" class="adm-input"
                                        style="max-width:95px;" value="LAT" placeholder="LAT">
                                    <input type="text" id="bk-lat-title-pattern" class="adm-input"
                                        value="Latihan Soal SKD CPNS - [{sub_bab}]" placeholder="Gunakan {sub_bab}">
                                </div>
                            </div>
                        </div>

                        <div class="mt-10">
                            <label class="adm-label">
                                Pilih Beberapa Sub-Bab Sekaligus
                                <small class="text-muted">(Bisa pilih banyak dari daftar atau ketik nama sub-bab baru lalu
                                    Enter)</small>
                            </label>
                            <select id="bk-lat-topics" class="adm-input js-select2-bulk-multi" multiple
                                data-placeholder="Cari & pilih beberapa Sub-Bab sekaligus..."></select>
                        </div>

                        <div class="bk-form-grid-4 mt-10">
                            <div>
                                <label class="adm-label">Kuota Soal / Latihan</label>
                                <input type="number" id="bk-lat-quota" class="adm-input" value="15"
                                    min="1">
                            </div>
                            <div>
                                <label class="adm-label">Durasi (Menit)</label>
                                <input type="number" id="bk-lat-duration" class="adm-input" value="20"
                                    min="1">
                            </div>
                            <div>
                                <label class="adm-label">Passing Grade</label>
                                <input type="number" id="bk-lat-pg" class="adm-input" value="0" min="0">
                            </div>
                            <div>
                                <label class="adm-label">Instruksi Default (Gunakan {sub_bab})</label>
                                <input type="text" id="bk-lat-instruction" class="adm-input"
                                    value="Latihan terfokus sub-bab {sub_bab}. Kerjakan dengan teliti dan pelajari pembahasan.">
                            </div>
                        </div>

                        <div class="bk-gen-foot mt-10">
                            <label class="chk-label">
                                <input type="checkbox" id="bk-lat-auto-attach" checked>
                                ⚡ Otomatis tarik soal dari Bank Soal yang cocok dengan Sub-Bab masing-masing
                            </label>
                            <button type="button" class="btn-primary" onclick="generateBulkLatihanRows()">
                                ➕ Tambahkan Latihan ke Daftar Antrean
                            </button>
                        </div>
                    </div>

                    {{-- PANE B: GENERATOR BANYAK PAKET TRYOUT --}}
                    <div class="bk-gen-pane" id="bk-pane-tryout">
                        <div class="bk-form-grid-4">
                            <div>
                                <label class="adm-label">Program Kurikulum</label>
                                <select id="bk-to-program" class="adm-input js-select2-bulk">
                                    @foreach ($programs as $pr)
                                        <option value="{{ $pr->id }}">{{ $pr->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="adm-label">Template Preset Tryout</label>
                                <select id="bk-to-preset" class="adm-input js-select2-bulk">
                                    <option value="skd_cpns_full">SKD CPNS Full BKN (TWK 30, TIU 35, TKP 45)</option>
                                    <option value="skd_cpns_mini">SKD CPNS Mini (TWK 10, TIU 10, TKP 10)</option>
                                    <option value="mtk_stis">MTK STIS (MTK 40)</option>
                                    <option value="psikotes_full">Psikotes Full (PSIKOTES 60)</option>
                                </select>
                            </div>
                            <div>
                                <label class="adm-label">Mulai Dari Paket Ke</label>
                                <input type="number" id="bk-to-start-num" class="adm-input"
                                    value="{{ $nextTryoutPackageNum }}" min="1">
                            </div>
                            <div>
                                <label class="adm-label">Jumlah Paket Dibuat</label>
                                <input type="number" id="bk-to-count" class="adm-input" value="3" min="1"
                                    max="30">
                            </div>
                        </div>

                        <div class="bk-form-grid-3 mt-10">
                            <div>
                                <label class="adm-label">Prefix Kode &amp; Pola Judul (Gunakan {n})</label>
                                <div class="bk-inline-group">
                                    <input type="text" id="bk-to-code-prefix" class="adm-input"
                                        style="max-width:110px;" value="TO-SKD" placeholder="TO-SKD">
                                    <input type="text" id="bk-to-title-pattern" class="adm-input"
                                        value="Tryout SKD CPNS Paket {n}" placeholder="Tryout SKD CPNS Paket {n}">
                                </div>
                            </div>
                            <div>
                                <label class="adm-label">Durasi (Menit)</label>
                                <input type="number" id="bk-to-duration" class="adm-input" value="100"
                                    min="1">
                            </div>
                            <div>
                                <label class="adm-label">Instruksi Default</label>
                                <input type="text" id="bk-to-instruction" class="adm-input"
                                    value="Simulasi CAT SKD standar BKN. Penuhi ambang batas TWK, TIU, dan TKP.">
                            </div>
                        </div>

                        <div class="bk-gen-foot mt-10">
                            <label class="chk-label">
                                <input type="checkbox" id="bk-to-auto-attach">
                                ⚡ Otomatis tarik soal Bank Umum sesuai kuota tiap kategori
                            </label>
                            <button type="button" class="btn-primary" onclick="generateBulkTryoutRows()">
                                ➕ Tambahkan Paket Tryout ke Daftar Antrean
                            </button>
                        </div>
                    </div>
                </section>

                {{-- BAGIAN BAWAH: TABEL ANTREAN YANG BISA DIEDIT PER BARIS --}}
                <section class="bk-queue-card">
                    <div class="bk-queue-head">
                        <div>
                            <h4>📋 Daftar Antrean yang Akan Dibuat <span class="bk-count-pill" id="bk-queue-count">0
                                    item</span></h4>
                            <small class="text-muted">Semua kolom di bawah masih bisa Anda ubah sebelum disimpan
                                sekaligus.</small>
                        </div>
                        <div class="bk-queue-actions">
                            <button type="button" class="btn-xs btn-outline-soft" onclick="addManualBulkRow('latihan')">
                                + Baris Latihan Manual
                            </button>
                            <button type="button" class="btn-xs btn-outline-soft" onclick="addManualBulkRow('tryout')">
                                + Baris Tryout Manual
                            </button>
                            <button type="button" class="btn-xs btn-detach" onclick="clearBulkQueue()">
                                🗑️ Kosongkan
                            </button>
                        </div>
                    </div>

                    <div class="bk-table-scroll">
                        <table class="adm-table bk-queue-table" id="bk-queue-table">
                            <thead>
                                <tr>
                                    <th style="width:42px;">#</th>
                                    <th style="width:170px;">Jenis &amp; Program</th>
                                    <th style="width:140px;">Kode Paket</th>
                                    <th style="min-width:250px;">Judul Paket / Latihan</th>
                                    <th style="min-width:210px;">Kategori, Kuota &amp; PG</th>
                                    <th style="width:92px;">Durasi</th>
                                    <th style="width:90px;">Auto-Soal</th>
                                    <th style="width:52px;">Hapus</th>
                                </tr>
                            </thead>
                            <tbody id="bk-queue-tbody">
                                <tr class="bk-empty-row">
                                    <td colspan="8">
                                        Belum ada antrean. Pilih Sub-Bab atau Preset Tryout di atas lalu klik <strong>➕
                                            Tambahkan ke Daftar Antrean</strong>.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <footer class="tc-modal-foot">
                <div class="bk-foot-left">
                    <span class="tc-foot-summary" id="bk-foot-summary">0 paket siap dibuat.</span>
                    <div class="bk-global-checks">
                        <label class="chk-label">
                            <input type="checkbox" id="bk-all-active" checked> Aktifkan Semua
                        </label>
                        <label class="chk-label">
                            <input type="checkbox" id="bk-all-random" checked> Acak Soal per Kategori
                        </label>
                    </div>
                </div>

                <form id="bk-bulk-form" action="{{ route('admin.tryouts.save') }}" method="POST"
                    class="tc-foot-actions">
                    @csrf
                    <input type="hidden" name="bulk_mode" value="1">
                    <input type="hidden" name="all_active" id="bk-input-all-active" value="1">
                    <input type="hidden" name="all_randomized" id="bk-input-all-random" value="1">
                    <input type="hidden" name="items_json" id="bk-items-json">
                    <button type="button" class="btn-outline-soft" onclick="closeBulkCreateModal()">Batal</button>
                    <button type="submit" class="btn-primary" id="bk-btn-submit" disabled>
                        💾 Simpan Semua Sekaligus
                    </button>
                </form>
            </footer>
        </div>
    </div>

    {{-- =====================================================================
         MODAL 3: TRYOUT COMPOSER (SPLIT-SCREEN + FILTER SUB-BAB SELECT2 + AJAX)
         ===================================================================== --}}
    <div class="tc-modal-backdrop" id="tc-composer-modal" aria-hidden="true">
        <div class="tc-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="tc-modal-title">
            <header class="tc-modal-head">
                <div>
                    <div class="tc-head-eyebrow">
                        <span class="to-code-badge" id="tc-tryout-code">TO</span>
                        <span class="to-kind-chip" id="tc-tryout-kind">🎯 TRYOUT</span>
                        <span class="tc-head-sub" id="tc-tryout-meta">Program • Durasi</span>
                    </div>
                    <h3 id="tc-modal-title">🧩 Susun Soal dari Bank Soal</h3>
                </div>
                <button type="button" class="tc-close-btn" onclick="closeTryoutComposer()"
                    aria-label="Tutup">&times;</button>
            </header>

            <div class="tc-quota-strip" id="tc-quota-strip"></div>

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

                        <div class="tc-bank-filter-grid">
                            <select id="tc-bank-cat" class="adm-input js-select2-composer">
                                <option value="ALL">Semua Kategori</option>
                                <option value="TWK">TWK</option>
                                <option value="TIU">TIU</option>
                                <option value="TKP">TKP</option>
                                <option value="MTK">MTK</option>
                                <option value="PSIKOTES">PSIKOTES</option>
                            </select>

                            <select id="tc-bank-chapter" class="adm-input js-select2-composer">
                                <option value="ALL">Semua Bab</option>
                                @foreach ($poolChapters as $chap)
                                    <option value="{{ $chap }}">{{ $chap }}</option>
                                @endforeach
                            </select>

                            <select id="tc-bank-subchapter" class="adm-input js-select2-composer">
                                <option value="ALL">Semua Sub-Bab</option>
                            </select>

                            <select id="tc-bank-usage" class="adm-input js-select2-composer">
                                <option value="not_in_this">Belum Masuk Paket Ini</option>
                                <option value="unused_all">Bank Umum (Belum Dipakai)</option>
                                <option value="all">Semua Soal di Bank</option>
                            </select>
                        </div>
                    </div>

                    <div class="tc-list-scroll" id="tc-bank-list"></div>
                </section>

                {{-- PANEL KANAN: KERANJANG SOAL TERPILIH --}}
                <section class="tc-pane tc-pane-selected">
                    <div class="tc-pane-head">
                        <div>
                            <h4>✅ Soal Terpilih di Paket Ini</h4>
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
                        💾 Simpan Susunan Soal
                    </button>
                </form>
            </footer>
        </div>
    </div>

    {{-- =====================================================================
         MODAL 4: PRATINJAU DETAIL SOAL (DENGAN MATH FORMATTER)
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
        $mathJsVer = is_file($mathJsPath) ? (filemtime($mathJsPath) ?: '20261231-3') : '20261231-3';

        $tryoutJsRel = 'assets-dashboard/admin/js/features/tryouts.js';
        $tryoutJsPath = public_path($tryoutJsRel);
        $tryoutJsVer = is_file($tryoutJsPath) ? (filemtime($tryoutJsPath) ?: '20261231-3') : '20261231-3';
    @endphp
    <script>
        window.__TRYOUTS_COMPOSER_MAP__ = @json($composerTryoutsPayload);
        window.__BANK_QUESTIONS_POOL__ = @json($composerBankPayload);
        window.__TEMPLATE_TOPICS__ = @json($templateTopics);
        window.__PROGRAMS_LIST__ = @json($programs);
        window.__NEXT_PACKAGE_NUM__ = {{ (int) $nextTryoutPackageNum }};
        window.__TRYOUTS_PARTIAL_URL__ = "{{ route('admin.tryouts.index', ['partial' => 1]) }}";
        window.__DETACH_URL_TEMPLATE__ =
            "{{ route('admin.tryouts.detach-question', ['tryoutId' => '__TID__', 'questionId' => '__QID__']) }}";
        window.__CSRF_TOKEN__ = "{{ csrf_token() }}";
    </script>
    <script src="{{ asset($mathJsRel) }}?v={{ $mathJsVer }}"></script>
    <script src="{{ asset($tryoutJsRel) }}?v={{ $tryoutJsVer }}"></script>
@endpush

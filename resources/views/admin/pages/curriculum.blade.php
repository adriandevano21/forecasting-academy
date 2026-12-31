@extends('admin.frame-admin')

@section('title', 'Kurikulum, Mapel & Bab')
@section('breadcrumb', 'Kurikulum')
@section('page_title', 'Manajemen Kurikulum (Program, Mata Uji, Bab & Sub-Bab)')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @php
        $currCssPath = public_path('assets-dashboard/admin/css/features/curriculum.css');
        $currCssVer = file_exists($currCssPath) ? filemtime($currCssPath) : time();
    @endphp
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/curriculum.css') }}?v={{ $currCssVer }}">
@endpush

@section('header_actions')
    <div class="cur-head-actions">
        <button type="button" class="cur-btn cur-btn-ghost" id="btn-cur-refresh" title="Sinkronkan ulang data dari server">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="23 4 23 10 17 10"></polyline>
                <polyline points="1 20 1 14 7 14"></polyline>
                <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
            </svg>
            <span>Sinkron</span>
        </button>
        <button type="button" class="cur-btn cur-btn-indigo" onclick="openBulkModal('topics')">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
            </svg>
            <span>Input Multi-Row</span>
        </button>
    </div>
@endsection

@section('content')
    <div class="cur-workspace" id="curriculum-workspace">
        {{-- 1. RINGKASAN STATISTIK KURIKULUM (KPI CARDS) --}}
        <div class="cur-kpi-grid">
            <div class="cur-kpi-card is-blue" onclick="switchCurriculumTab('programs')" role="button" tabindex="0">
                <div class="cur-kpi-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 10v6M2 10l10-5 10 5-10 5z" />
                        <path d="M6 12v5c3 3 9 3 12 0v-5" />
                    </svg>
                </div>
                <div class="cur-kpi-body">
                    <span class="cur-kpi-label">Program Utama</span>
                    <strong class="cur-kpi-val" id="stat-total-programs">{{ $stats['total_programs'] ?? 0 }}</strong>
                    <small class="cur-kpi-sub" id="stat-home-programs">{{ $stats['homepage_programs'] ?? 0 }} tampil di
                        beranda</small>
                </div>
            </div>

            <div class="cur-kpi-card is-indigo" onclick="switchCurriculumTab('subjects')" role="button" tabindex="0">
                <div class="cur-kpi-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                        <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" />
                    </svg>
                </div>
                <div class="cur-kpi-body">
                    <span class="cur-kpi-label">Mata Uji</span>
                    <strong class="cur-kpi-val" id="stat-total-subjects">{{ $stats['total_subjects'] ?? 0 }}</strong>
                    <small class="cur-kpi-sub" id="stat-disp-subjects">{{ $stats['displayed_subjects'] ?? 0 }} mata uji
                        aktif</small>
                </div>
            </div>

            <div class="cur-kpi-card is-emerald" onclick="switchCurriculumTab('topics')" role="button" tabindex="0">
                <div class="cur-kpi-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="8" y1="6" x2="21" y2="6" />
                        <line x1="8" y1="12" x2="21" y2="12" />
                        <line x1="8" y1="18" x2="21" y2="18" />
                        <line x1="3" y1="6" x2="3.01" y2="6" />
                        <line x1="3" y1="12" x2="3.01" y2="12" />
                        <line x1="3" y1="18" x2="3.01" y2="18" />
                    </svg>
                </div>
                <div class="cur-kpi-body">
                    <span class="cur-kpi-label">Bab &amp; Sub-Bab</span>
                    <strong class="cur-kpi-val" id="stat-total-topics">{{ $stats['total_topics'] ?? 0 }}</strong>
                    <small class="cur-kpi-sub" id="stat-total-chapters">Tersebar di {{ $stats['total_chapters'] ?? 0 }}
                        bab</small>
                </div>
            </div>

            <div class="cur-kpi-card is-amber">
                <div class="cur-kpi-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 6v6l4 2" />
                    </svg>
                </div>
                <div class="cur-kpi-body">
                    <span class="cur-kpi-label">Keterhubungan Konten</span>
                    <strong class="cur-kpi-val" id="stat-total-questions">{{ $stats['total_questions'] ?? 0 }}
                        Soal</strong>
                    <small class="cur-kpi-sub" id="stat-total-materials">&amp; {{ $stats['total_materials'] ?? 0 }} materi
                        terhubung</small>
                </div>
            </div>
        </div>

        {{-- 2. NAVIGASI TAB HIERARKI KURIKULUM --}}
        <div class="cur-tabs-shell">
            <div class="cur-tabs-nav" role="tablist">
                <button type="button" class="cur-tab-btn is-active" data-cur-tab="programs" role="tab"
                    aria-selected="true">
                    <span class="cur-tab-step">1</span>
                    <span>Program Utama</span>
                    <span class="cur-tab-pill" id="tab-count-programs">{{ $stats['total_programs'] ?? 0 }}</span>
                </button>
                <button type="button" class="cur-tab-btn" data-cur-tab="subjects" role="tab"
                    aria-selected="false">
                    <span class="cur-tab-step">2</span>
                    <span>Mata Uji</span>
                    <span class="cur-tab-pill" id="tab-count-subjects">{{ $stats['total_subjects'] ?? 0 }}</span>
                </button>
                <button type="button" class="cur-tab-btn" data-cur-tab="topics" role="tab" aria-selected="false">
                    <span class="cur-tab-step">3</span>
                    <span>Bab &amp; Sub-Bab</span>
                    <span class="cur-tab-pill" id="tab-count-topics">{{ $stats['total_topics'] ?? 0 }}</span>
                </button>
            </div>
            <div class="cur-live-badge" id="cur-sync-indicator">
                <span class="cur-live-dot"></span>
                <span>AJAX Aktif</span>
            </div>
        </div>

        {{-- =====================================================================
             PANEL 1: PROGRAM UTAMA (`programs`)
             ===================================================================== --}}
        <section class="cur-pane is-active" id="cur-pane-programs">
            <div class="cur-card">
                <div class="cur-card-head">
                    <div class="cur-card-title-wrap">
                        <h3>1. Daftar Program Utama</h3>
                        <p>Kelola jalur persiapan ujian utama beserta visibilitasnya di halaman beranda.</p>
                    </div>
                    <div class="cur-card-actions">
                        <button type="button" class="cur-btn cur-btn-soft-indigo" onclick="openBulkModal('programs')">
                            ⚡ Tambah Multi-Row
                        </button>
                        <button type="button" class="cur-btn cur-btn-primary" onclick="openProgramModal()">
                            + Tambah Program
                        </button>
                    </div>
                </div>

                {{-- Filter Bar Program --}}
                <div class="cur-toolbar">
                    <div class="cur-search-wrap">
                        <svg class="cur-search-ic" width="15" height="15" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="text" id="filter-prog-search" class="cur-input cur-search-input"
                            placeholder="Cari nama program, badge, atau deskripsi...">
                    </div>
                    <div class="cur-filter-group">
                        <div class="cur-s2-wrap">
                            <select id="filter-prog-home" class="cur-select2" data-placeholder="Status Beranda">
                                <option value="all">Semua Status Beranda</option>
                                <option value="1">Tampil di Beranda</option>
                                <option value="0">Disembunyikan</option>
                            </select>
                        </div>
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-sm" id="btn-reset-prog-filter">
                            Reset
                        </button>
                    </div>
                </div>

                {{-- Bulk Action Bar --}}
                <div class="cur-bulk-bar" id="bulk-bar-programs" hidden>
                    <div class="cur-bulk-bar-left">
                        <span class="cur-bulk-count" id="bulk-count-programs">0</span>
                        <span>program dipilih</span>
                    </div>
                    <div class="cur-bulk-bar-right">
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-sm"
                            onclick="clearSelection('programs')">Batal</button>
                        <button type="button" class="cur-btn cur-btn-danger cur-btn-sm"
                            onclick="bulkDeleteItems('programs')">
                            🗑️ Hapus Terpilih
                        </button>
                    </div>
                </div>

                <div class="cur-table-wrap">
                    <table class="cur-table cur-responsive-table">
                        <thead>
                            <tr>
                                <th class="col-chk">
                                    <input type="checkbox" class="cur-chk" id="chk-all-programs"
                                        onchange="toggleSelectAll('programs', this.checked)">
                                </th>
                                <th class="col-sort">Urutan</th>
                                <th>Program &amp; Badge</th>
                                <th>Deskripsi &amp; Statistik</th>
                                <th>Relasi</th>
                                <th>Beranda</th>
                                <th class="col-act">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-programs">
                            {{-- Dirender dinamis oleh curriculum.js --}}
                        </tbody>
                    </table>
                </div>
                <div class="cur-table-foot">
                    <span id="foot-info-programs">Menampilkan 0 program</span>
                </div>
            </div>
        </section>

        {{-- =====================================================================
             PANEL 2: MATA UJI (`subjects`)
             ===================================================================== --}}
        <section class="cur-pane" id="cur-pane-subjects">
            <div class="cur-card">
                <div class="cur-card-head">
                    <div class="cur-card-title-wrap">
                        <h3>2. Daftar Mata Uji</h3>
                        <p>Atur mata uji per program, kode kategori (TWK/TIU/TKP/dll), serta standar Passing Grade.</p>
                    </div>
                    <div class="cur-card-actions">
                        <button type="button" class="cur-btn cur-btn-soft-indigo" onclick="openBulkModal('subjects')">
                            ⚡ Tambah Multi-Row
                        </button>
                        <button type="button" class="cur-btn cur-btn-primary" onclick="openSubjectModal()">
                            + Tambah Mata Uji
                        </button>
                    </div>
                </div>

                {{-- Filter Bar Mata Uji --}}
                <div class="cur-toolbar">
                    <div class="cur-search-wrap">
                        <svg class="cur-search-ic" width="15" height="15" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="text" id="filter-subj-search" class="cur-input cur-search-input"
                            placeholder="Cari nama mata uji atau kode...">
                    </div>
                    <div class="cur-filter-group">
                        <div class="cur-s2-wrap">
                            <select id="filter-subj-program" class="cur-select2" data-placeholder="Filter Program">
                                <option value="all">Semua Program</option>
                            </select>
                        </div>
                        <div class="cur-s2-wrap cur-s2-sm">
                            <select id="filter-subj-code" class="cur-select2" data-placeholder="Filter Kategori">
                                <option value="all">Semua Kode</option>
                            </select>
                        </div>
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-sm" id="btn-reset-subj-filter">
                            Reset
                        </button>
                    </div>
                </div>

                {{-- Bulk Action Bar --}}
                <div class="cur-bulk-bar" id="bulk-bar-subjects" hidden>
                    <div class="cur-bulk-bar-left">
                        <span class="cur-bulk-count" id="bulk-count-subjects">0</span>
                        <span>mata uji dipilih</span>
                    </div>
                    <div class="cur-bulk-bar-right">
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-sm"
                            onclick="clearSelection('subjects')">Batal</button>
                        <button type="button" class="cur-btn cur-btn-danger cur-btn-sm"
                            onclick="bulkDeleteItems('subjects')">
                            🗑️ Hapus Terpilih
                        </button>
                    </div>
                </div>

                <div class="cur-table-wrap">
                    <table class="cur-table cur-responsive-table">
                        <thead>
                            <tr>
                                <th class="col-chk">
                                    <input type="checkbox" class="cur-chk" id="chk-all-subjects"
                                        onchange="toggleSelectAll('subjects', this.checked)">
                                </th>
                                <th>Kode &amp; Mata Uji</th>
                                <th>Program</th>
                                <th>Passing Grade</th>
                                <th>Sub-Bab</th>
                                <th>Status</th>
                                <th class="col-act">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-subjects">
                            {{-- Dirender dinamis oleh curriculum.js --}}
                        </tbody>
                    </table>
                </div>
                <div class="cur-table-foot">
                    <span id="foot-info-subjects">Menampilkan 0 mata uji</span>
                </div>
            </div>
        </section>

        {{-- =====================================================================
             PANEL 3: BAB & SUB-BAB (`topics`)
             ===================================================================== --}}
        <section class="cur-pane" id="cur-pane-topics">
            <div class="cur-card">
                <div class="cur-card-head">
                    <div class="cur-card-title-wrap">
                        <h3>3. Daftar Bab &amp; Sub-Bab</h3>
                        <p>Struktur silabus untuk pemetaan Bank Soal, Video Materi, Modul PDF, dan Diagnostik Kompetensi.
                        </p>
                    </div>
                    <div class="cur-card-actions">
                        <button type="button" class="cur-btn cur-btn-soft-indigo" onclick="openBulkModal('topics')">
                            ⚡ Tambah Multi-Row
                        </button>
                        <button type="button" class="cur-btn cur-btn-primary" onclick="openTopicModal()">
                            + Tambah Sub-Bab
                        </button>
                    </div>
                </div>

                {{-- Filter Bar Bab & Sub-Bab --}}
                <div class="cur-toolbar cur-toolbar-topics">
                    <div class="cur-search-wrap">
                        <svg class="cur-search-ic" width="15" height="15" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2.2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="text" id="filter-topic-search" class="cur-input cur-search-input"
                            placeholder="Cari nama bab, sub-bab, atau deskripsi...">
                    </div>
                    <div class="cur-filter-group">
                        <div class="cur-s2-wrap">
                            <select id="filter-topic-subject" class="cur-select2" data-placeholder="Filter Mata Uji">
                                <option value="all">Semua Mata Uji</option>
                            </select>
                        </div>
                        <div class="cur-s2-wrap cur-s2-sm">
                            <select id="filter-topic-category" class="cur-select2" data-placeholder="Kategori">
                                <option value="all">Semua Kategori</option>
                            </select>
                        </div>
                        <div class="cur-s2-wrap">
                            <select id="filter-topic-chapter" class="cur-select2" data-placeholder="Filter Bab">
                                <option value="all">Semua Bab</option>
                            </select>
                        </div>
                        <div class="cur-view-switch" role="group" aria-label="Mode tampilan">
                            <button type="button" class="cur-vs-btn is-active" data-topic-view="grouped"
                                title="Kelompok per Bab">
                                🗂️ Per Bab
                            </button>
                            <button type="button" class="cur-vs-btn" data-topic-view="table" title="Tabel Datar">
                                📋 Tabel
                            </button>
                        </div>
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-sm" id="btn-reset-topic-filter">
                            Reset
                        </button>
                    </div>
                </div>

                {{-- Bulk Action Bar --}}
                <div class="cur-bulk-bar" id="bulk-bar-topics" hidden>
                    <div class="cur-bulk-bar-left">
                        <span class="cur-bulk-count" id="bulk-count-topics">0</span>
                        <span>sub-bab dipilih</span>
                    </div>
                    <div class="cur-bulk-bar-right">
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-sm"
                            onclick="clearSelection('topics')">Batal</button>
                        <button type="button" class="cur-btn cur-btn-danger cur-btn-sm"
                            onclick="bulkDeleteItems('topics')">
                            🗑️ Hapus Terpilih
                        </button>
                    </div>
                </div>

                {{-- Mode 1: Tampilan Kelompok per Bab (Accordion Cards) --}}
                <div id="topics-grouped-container" class="cur-topic-groups"></div>

                {{-- Mode 2: Tampilan Tabel Datar --}}
                <div id="topics-table-container" class="cur-table-wrap" hidden>
                    <table class="cur-table cur-responsive-table">
                        <thead>
                            <tr>
                                <th class="col-chk">
                                    <input type="checkbox" class="cur-chk" id="chk-all-topics"
                                        onchange="toggleSelectAll('topics', this.checked)">
                                </th>
                                <th>Kategori &amp; Mata Uji</th>
                                <th>Bab (`chapter`)</th>
                                <th>Sub-Bab (`name`)</th>
                                <th>Konten</th>
                                <th class="col-act">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tbody-topics"></tbody>
                    </table>
                </div>

                <div class="cur-table-foot">
                    <span id="foot-info-topics">Menampilkan 0 sub-bab</span>
                </div>
            </div>
        </section>
    </div>

    {{-- Toast Notification Container (Fallback ringan + selalu responsif) --}}
    <div id="cur-toast-stack" class="cur-toast-stack" aria-live="polite"></div>
@endsection

@section('modals')
    {{-- =========================================================================
         MODAL 1: TAMBAH / EDIT SATUAN (PROGRAM)
         ========================================================================= --}}
    <div class="cur-modal-backdrop" id="modal-program" aria-hidden="true">
        <div class="cur-modal-dialog cur-modal-md" role="dialog" aria-modal="true"
            aria-labelledby="modal-program-title">
            <div class="cur-modal-head">
                <div>
                    <span class="cur-modal-eyebrow">Master Program Utama</span>
                    <h3 id="modal-program-title">Tambah Program Utama</h3>
                </div>
                <button type="button" class="cur-modal-close" onclick="closeCurModal('modal-program')"
                    aria-label="Tutup">&times;</button>
            </div>
            <form id="form-single-program" onsubmit="submitSingleForm(event, 'programs')">
                <input type="hidden" name="id" id="prog_id">
                <div class="cur-modal-body">
                    <div class="cur-field">
                        <label class="cur-label" for="prog_name">Nama Program <span class="req">*</span></label>
                        <input type="text" name="name" id="prog_name" class="cur-input"
                            placeholder="Contoh: SKD Sekolah Kedinasan 2026" required>
                    </div>
                    <div class="cur-form-grid-3">
                        <div class="cur-field">
                            <label class="cur-label" for="prog_badge">Badge Program</label>
                            <input type="text" name="badge_text" id="prog_badge" class="cur-input"
                                placeholder="Contoh: Paling Populer">
                        </div>
                        <div class="cur-field">
                            <label class="cur-label" for="prog_stat">Label Statistik</label>
                            <input type="text" name="custom_stat_label" id="prog_stat" class="cur-input"
                                placeholder="Contoh: 110 Soal • 100 Menit">
                        </div>
                        <div class="cur-field">
                            <label class="cur-label" for="prog_sort">Urutan Tampil</label>
                            <input type="number" name="sort_order" id="prog_sort" class="cur-input" value="1"
                                min="1">
                        </div>
                    </div>
                    <div class="cur-field">
                        <label class="cur-label" for="prog_desc">Deskripsi Singkat</label>
                        <textarea name="description" id="prog_desc" rows="3" class="cur-input cur-textarea"
                            placeholder="Ringkasan target peserta dan cakupan program..."></textarea>
                    </div>
                    <label class="cur-switch-row">
                        <input type="checkbox" name="show_on_homepage" id="prog_home" value="1" checked>
                        <span>
                            <strong>Tampilkan di Halaman Beranda</strong>
                            <small>Program akan muncul pada katalog program utama di halaman depan.</small>
                        </span>
                    </label>
                </div>
                <div class="cur-modal-foot">
                    <button type="button" class="cur-btn cur-btn-ghost"
                        onclick="closeCurModal('modal-program')">Batal</button>
                    <button type="submit" class="cur-btn cur-btn-primary" id="btn-save-program">
                        💾 Simpan Program
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- =========================================================================
         MODAL 2: TAMBAH / EDIT SATUAN (MATA UJI / SUBJECT)
         ========================================================================= --}}
    <div class="cur-modal-backdrop" id="modal-subject" aria-hidden="true">
        <div class="cur-modal-dialog cur-modal-md" role="dialog" aria-modal="true"
            aria-labelledby="modal-subject-title">
            <div class="cur-modal-head">
                <div>
                    <span class="cur-modal-eyebrow">Master Mata Uji</span>
                    <h3 id="modal-subject-title">Tambah Mata Uji</h3>
                </div>
                <button type="button" class="cur-modal-close" onclick="closeCurModal('modal-subject')"
                    aria-label="Tutup">&times;</button>
            </div>
            <form id="form-single-subject" onsubmit="submitSingleForm(event, 'subjects')">
                <input type="hidden" name="id" id="subj_id">
                <div class="cur-modal-body">
                    <div class="cur-form-grid-2">
                        <div class="cur-field">
                            <label class="cur-label" for="subj_prog">Program Utama <span class="req">*</span></label>
                            <select name="program_id" id="subj_prog" class="cur-input" required></select>
                        </div>
                        <div class="cur-field">
                            <label class="cur-label" for="subj_code">Kode Kategori <span class="req">*</span></label>
                            <select name="code" id="subj_code" class="cur-input" required></select>
                            <small class="cur-hint">Pilih dari daftar atau ketik kode kategori baru.</small>
                        </div>
                    </div>
                    <div class="cur-form-grid-2">
                        <div class="cur-field">
                            <label class="cur-label" for="subj_name">Nama Mata Uji <span class="req">*</span></label>
                            <input type="text" name="name" id="subj_name" class="cur-input"
                                placeholder="Contoh: Tes Intelegensia Umum" required>
                        </div>
                        <div class="cur-field">
                            <label class="cur-label" for="subj_pg">Passing Grade <span class="req">*</span></label>
                            <input type="number" name="passing_grade" id="subj_pg" class="cur-input" value="65"
                                min="0" required>
                        </div>
                    </div>
                    <label class="cur-switch-row">
                        <input type="checkbox" name="is_displayed" id="subj_disp" value="1" checked>
                        <span>
                            <strong>Tampilkan Mata Uji</strong>
                            <small>Aktifkan agar mata uji muncul pada silabus program dan modul terkait.</small>
                        </span>
                    </label>
                </div>
                <div class="cur-modal-foot">
                    <button type="button" class="cur-btn cur-btn-ghost"
                        onclick="closeCurModal('modal-subject')">Batal</button>
                    <button type="submit" class="cur-btn cur-btn-primary" id="btn-save-subject">
                        💾 Simpan Mata Uji
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- =========================================================================
         MODAL 3: TAMBAH / EDIT SATUAN (BAB & SUB-BAB / TOPIC)
         ========================================================================= --}}
    <div class="cur-modal-backdrop" id="modal-topic" aria-hidden="true">
        <div class="cur-modal-dialog cur-modal-md" role="dialog" aria-modal="true" aria-labelledby="modal-topic-title">
            <div class="cur-modal-head">
                <div>
                    <span class="cur-modal-eyebrow">Master Bab &amp; Sub-Bab</span>
                    <h3 id="modal-topic-title">Tambah Bab &amp; Sub-Bab</h3>
                </div>
                <button type="button" class="cur-modal-close" onclick="closeCurModal('modal-topic')"
                    aria-label="Tutup">&times;</button>
            </div>
            <form id="form-single-topic" onsubmit="submitSingleForm(event, 'topics')">
                <input type="hidden" name="id" id="top_id">
                <div class="cur-modal-body">
                    <div class="cur-form-grid-2">
                        <div class="cur-field">
                            <label class="cur-label" for="top_subj">Mata Uji <span class="req">*</span></label>
                            <select name="subject_id" id="top_subj" class="cur-input" required></select>
                        </div>
                        <div class="cur-field">
                            <label class="cur-label" for="top_cat">Kategori <span class="req">*</span></label>
                            <select name="category" id="top_cat" class="cur-input" required></select>
                        </div>
                    </div>
                    <div class="cur-field">
                        <label class="cur-label" for="top_chapter">Nama Bab (`chapter`) <span
                                class="req">*</span></label>
                        <select name="chapter" id="top_chapter" class="cur-input" required></select>
                        <small class="cur-hint">Pilih bab yang sudah ada atau ketik langsung untuk membuat bab
                            baru.</small>
                    </div>
                    <div class="cur-field">
                        <label class="cur-label" for="top_name">Nama Sub-Bab (`name`) <span
                                class="req">*</span></label>
                        <input type="text" name="name" id="top_name" class="cur-input"
                            placeholder="Contoh: Silogisme & Penarikan Kesimpulan" required>
                    </div>
                    <div class="cur-field">
                        <label class="cur-label" for="top_desc">Deskripsi Sub-Bab</label>
                        <textarea name="description" id="top_desc" rows="2" class="cur-input cur-textarea"
                            placeholder="Penjelasan singkat ruang lingkup sub-bab (opsional)..."></textarea>
                    </div>
                </div>
                <div class="cur-modal-foot">
                    <button type="button" class="cur-btn cur-btn-ghost"
                        onclick="closeCurModal('modal-topic')">Batal</button>
                    <button type="submit" class="cur-btn cur-btn-primary" id="btn-save-topic">
                        💾 Simpan Sub-Bab
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- =========================================================================
         MODAL 4: STUDIO MULTI-ROW BULK INSERT (PROGRAM / MATA UJI / BAB & SUB-BAB)
         ========================================================================= --}}
    <div class="cur-modal-backdrop" id="modal-bulk-builder" aria-hidden="true">
        <div class="cur-modal-dialog cur-modal-xl" role="dialog" aria-modal="true" aria-labelledby="bulk-modal-title">
            <div class="cur-modal-head cur-modal-head-bulk">
                <div>
                    <span class="cur-modal-eyebrow">⚡ Mode Input Cepat Multi-Row (AJAX)</span>
                    <h3 id="bulk-modal-title">Tambah Beberapa Data Sekaligus</h3>
                </div>
                <div class="cur-bulk-head-right">
                    <div class="cur-bulk-entity-switch" id="bulk-entity-switch">
                        <button type="button" class="cur-bes-btn" data-bulk-type="programs"
                            onclick="openBulkModal('programs')">Program</button>
                        <button type="button" class="cur-bes-btn" data-bulk-type="subjects"
                            onclick="openBulkModal('subjects')">Mata Uji</button>
                        <button type="button" class="cur-bes-btn" data-bulk-type="topics"
                            onclick="openBulkModal('topics')">Bab &amp; Sub-Bab</button>
                    </div>
                    <button type="button" class="cur-modal-close" onclick="closeCurModal('modal-bulk-builder')"
                        aria-label="Tutup">&times;</button>
                </div>
            </div>

            <div class="cur-modal-body cur-bulk-body">
                {{-- Default Header Controls (otomatis berubah sesuai tipe entity) --}}
                <div class="cur-bulk-defaults" id="bulk-defaults-box"></div>

                {{-- Panel Tempel Cepat (Opsional, toggle) --}}
                <div class="cur-paste-box" id="bulk-paste-box" hidden>
                    <div class="cur-paste-head">
                        <strong id="bulk-paste-title">📋 Tempel Daftar Sekaligus (Satu item per baris atau copy dari
                            Excel)</strong>
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-xs"
                            onclick="togglePasteBox(false)">Tutup</button>
                    </div>
                    <textarea id="bulk-paste-input" rows="4" class="cur-input cur-textarea"
                        placeholder="Tempel daftar di sini..."></textarea>
                    <div class="cur-paste-foot">
                        <small id="bulk-paste-hint" class="cur-hint"></small>
                        <button type="button" class="cur-btn cur-btn-indigo cur-btn-sm" onclick="parseQuickPaste()">
                            ✨ Ubah Jadi Baris Input
                        </button>
                    </div>
                </div>

                {{-- Toolbar Penambah Baris --}}
                <div class="cur-bulk-toolbar">
                    <div class="cur-bulk-toolbar-left">
                        <button type="button" class="cur-btn cur-btn-soft-blue cur-btn-sm" onclick="addBulkRow()">
                            + 1 Baris
                        </button>
                        <button type="button" class="cur-btn cur-btn-soft-blue cur-btn-sm"
                            onclick="addMultipleBulkRows(5)">
                            + 5 Baris
                        </button>
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-sm" onclick="togglePasteBox()">
                            📋 Tempel Daftar / Excel
                        </button>
                    </div>
                    <div class="cur-bulk-toolbar-right">
                        <span class="cur-bulk-counter" id="bulk-rows-counter">0 baris siap disimpan</span>
                        <button type="button" class="cur-btn cur-btn-ghost cur-btn-sm" onclick="resetBulkRows()">
                            Kosongkan
                        </button>
                    </div>
                </div>

                {{-- Container Baris Multi-Row --}}
                <div class="cur-bulk-rows-wrap" id="bulk-rows-container"></div>
            </div>

            <div class="cur-modal-foot">
                <div class="cur-modal-foot-note">
                    💡 Baris yang kolom wajibnya kosong akan otomatis dilewati saat penyimpanan.
                </div>
                <div class="cur-modal-foot-actions">
                    <button type="button" class="cur-btn cur-btn-ghost"
                        onclick="closeCurModal('modal-bulk-builder')">Batal</button>
                    <button type="button" class="cur-btn cur-btn-primary" id="btn-submit-bulk"
                        onclick="submitBulkRows()">
                        🚀 Simpan Semua Baris
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        if (typeof window.jQuery === 'undefined') {
            document.write('<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"><\/script>');
        }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        window.__CURRICULUM_CONFIG__ = {
            csrfToken: "{{ csrf_token() }}",
            routes: {
                data: "{{ route('admin.curriculum.data') }}",
                saveProgram: "{{ route('admin.programs.save') }}",
                bulkPrograms: "{{ route('admin.programs.bulk-save') }}",
                saveSubject: "{{ route('admin.subjects.save') }}",
                bulkSubjects: "{{ route('admin.subjects.bulk-save') }}",
                saveTopic: "{{ route('admin.topics.save') }}",
                bulkTopics: "{{ route('admin.topics.bulk-save') }}",
                toggleTemplate: "{{ route('admin.curriculum.toggle', ['table' => '__TABLE__', 'id' => 0, 'column' => '__COL__']) }}",
                deleteTemplate: "{{ route('admin.curriculum.delete', ['table' => '__TABLE__', 'id' => 0]) }}",
                bulkDelete: "{{ route('admin.curriculum.bulk-delete') }}"
            },
            initialData: @json($curriculumPayload)
        };
    </script>
    @php
        $currJsPath = public_path('assets-dashboard/admin/js/features/curriculum.js');
        $currJsVer = file_exists($currJsPath) ? filemtime($currJsPath) : time();
    @endphp
    <script src="{{ asset('assets-dashboard/admin/js/features/curriculum.js') }}?v={{ $currJsVer }}"></script>
@endpush

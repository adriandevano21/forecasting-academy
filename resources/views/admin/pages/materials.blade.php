@extends('admin.frame-admin')

@section('title', 'Video Materi & Modul PDF')
@section('breadcrumb', 'Video & Modul')
@section('page_title', 'Manajemen Video Pembelajaran & Modul PDF')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/materials.css') }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary" onclick="openMaterialModal()">+ Tambah Materi</button>
@endsection

@section('content')
    @php
        $totalAll = $materials->count();
        $totalVideo = $materials->filter(fn($m) => strtolower($m->type ?? 'video') === 'video')->count();
        $totalPdf = $materials->filter(fn($m) => strtolower($m->type ?? '') === 'pdf')->count();
        $totalText = $materials->filter(fn($m) => strtolower($m->type ?? '') === 'text')->count();

        $categoryOptions = $materials
            ->map(fn($m) => strtoupper(trim($m->category ?? 'TIU')))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $mentorOptions = $materials
            ->map(fn($m) => trim($m->instructor_name ?: 'Tim Mentor'))
            ->unique()
            ->sort()
            ->values();

        $formatDurationHuman = static function ($seconds): string {
            $sec = max(0, (int) $seconds);
            if ($sec === 0) {
                return '0 dtk';
            }
            $h = intdiv($sec, 3600);
            $m = intdiv($sec % 3600, 60);
            $s = $sec % 60;

            $parts = [];
            if ($h > 0) {
                $parts[] = $h . 'j';
            }
            if ($m > 0) {
                $parts[] = $m . 'm';
            }
            if ($s > 0 || empty($parts)) {
                $parts[] = $s . 'd';
            }

            return implode(' ', $parts);
        };

        $formatDurationClock = static function ($seconds): string {
            $sec = max(0, (int) $seconds);
            $h = str_pad((string) intdiv($sec, 3600), 2, '0', STR_PAD_LEFT);
            $m = str_pad((string) intdiv($sec % 3600, 60), 2, '0', STR_PAD_LEFT);
            $s = str_pad((string) ($sec % 60), 2, '0', STR_PAD_LEFT);
            return "{$h}:{$m}:{$s}";
        };
    @endphp

    <div class="adm-card mat-card-shell">
        {{-- HEADER KARTU --}}
        <div class="adm-card-head mat-head-flex">
            <div>
                <h3>🎬 Daftar Video, Modul PDF &amp; Rangkuman (<code>materials</code>)</h3>
                <p>Konten di sini otomatis tersedia untuk dipilih pada Bundling Paket Belajar.</p>
            </div>
            <div class="mat-result-badge" id="mat-visible-counter">
                Menampilkan <strong>{{ $totalAll }}</strong> dari <strong>{{ $totalAll }}</strong> materi
            </div>
        </div>

        {{-- TAB PEMISAH: SEMUA | VIDEO | MODUL PDF | RANGKUMAN TEKS --}}
        <div class="mat-tabs-bar" role="tablist" aria-label="Filter Tipe Materi">
            <button type="button" class="mat-tab-btn is-active" data-mat-tab="all" role="tab" aria-selected="true">
                <span class="mat-tab-icon">📚</span>
                <span>Semua</span>
                <span class="mat-tab-count" data-tab-count="all">{{ $totalAll }}</span>
            </button>
            <button type="button" class="mat-tab-btn" data-mat-tab="video" role="tab" aria-selected="false">
                <span class="mat-tab-icon">🎬</span>
                <span>Video</span>
                <span class="mat-tab-count" data-tab-count="video">{{ $totalVideo }}</span>
            </button>
            <button type="button" class="mat-tab-btn" data-mat-tab="pdf" role="tab" aria-selected="false">
                <span class="mat-tab-icon">📄</span>
                <span>Modul PDF</span>
                <span class="mat-tab-count" data-tab-count="pdf">{{ $totalPdf }}</span>
            </button>
            <button type="button" class="mat-tab-btn" data-mat-tab="text" role="tab" aria-selected="false">
                <span class="mat-tab-icon">📝</span>
                <span>Rangkuman</span>
                <span class="mat-tab-count" data-tab-count="text">{{ $totalText }}</span>
            </button>
        </div>

        {{-- TOOLBAR PENCARIAN & FILTER SELECT2 --}}
        <div class="mat-toolbar">
            <form class="mat-search-form" id="mat-search-form" onsubmit="return false;">
                <div class="mat-search-input-wrap">
                    <span class="mat-search-ico" aria-hidden="true">🔍</span>
                    <input type="text" id="mat-search-input" class="adm-input mat-search-input"
                        placeholder="Cari ID, judul materi, bab, sub-bab, mentor, atau URL..." autocomplete="off">
                    <button type="button" id="mat-search-clear" class="mat-clear-x" title="Hapus teks pencarian"
                        style="display:none;">&times;</button>
                </div>
                <button type="submit" id="mat-search-btn" class="btn-primary mat-btn-search">
                    🔍 Cari
                </button>
            </form>

            <div class="mat-filters-row">
                <div class="mat-filter-item">
                    <select id="mat-filter-category" class="adm-input mat-select2-filter" data-placeholder="Semua Kategori"
                        aria-label="Filter Kategori">
                        <option value="all">Semua Kategori</option>
                        @foreach ($categoryOptions as $cat)
                            <option value="{{ strtolower($cat) }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mat-filter-item">
                    <select id="mat-filter-mentor" class="adm-input mat-select2-filter" data-placeholder="Semua Mentor"
                        aria-label="Filter Mentor">
                        <option value="all">Semua Mentor</option>
                        @foreach ($mentorOptions as $mentorName)
                            <option value="{{ strtolower($mentorName) }}">{{ $mentorName }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mat-filter-item mat-filter-item-sm">
                    <select id="mat-filter-preview" class="adm-input mat-select2-filter" data-placeholder="Semua Akses"
                        aria-label="Filter Akses Preview">
                        <option value="all">Semua Akses</option>
                        <option value="1">Gratis Preview</option>
                        <option value="0">Berbayar</option>
                    </select>
                </div>

                <button type="button" id="mat-reset-btn" class="mat-btn-reset" onclick="resetMaterialFilters()">
                    ↺ Reset
                </button>
            </div>
        </div>

        {{-- TABEL SORTABLE --}}
        <div class="table-wrap">
            <table class="adm-table mat-table" id="materials-table">
                <thead>
                    <tr>
                        <th class="mat-th-sort mat-col-id" data-sort-key="id" data-sort-type="number" aria-sort="none">
                            <button type="button" class="mat-sort-trigger">
                                <span>ID</span>
                                <span class="mat-sort-icon" aria-hidden="true">↕</span>
                            </button>
                        </th>
                        <th class="mat-th-sort" data-sort-key="title" data-sort-type="string" aria-sort="none">
                            <button type="button" class="mat-sort-trigger">
                                <span>Judul Materi &amp; Tautan</span>
                                <span class="mat-sort-icon" aria-hidden="true">↕</span>
                            </button>
                        </th>
                        <th class="mat-th-sort" data-sort-key="category" data-sort-type="string" aria-sort="none">
                            <button type="button" class="mat-sort-trigger">
                                <span>Kategori, Bab &amp; Sub-Bab</span>
                                <span class="mat-sort-icon" aria-hidden="true">↕</span>
                            </button>
                        </th>
                        <th class="mat-th-sort" data-sort-key="mentor" data-sort-type="string" aria-sort="none">
                            <button type="button" class="mat-sort-trigger">
                                <span>Mentor</span>
                                <span class="mat-sort-icon" aria-hidden="true">↕</span>
                            </button>
                        </th>
                        <th class="mat-th-sort" data-sort-key="type" data-sort-type="string" aria-sort="none">
                            <button type="button" class="mat-sort-trigger">
                                <span>Tipe</span>
                                <span class="mat-sort-icon" aria-hidden="true">↕</span>
                            </button>
                        </th>
                        <th class="mat-th-sort" data-sort-key="duration" data-sort-type="number" aria-sort="none">
                            <button type="button" class="mat-sort-trigger">
                                <span>Durasi</span>
                                <span class="mat-sort-icon" aria-hidden="true">↕</span>
                            </button>
                        </th>
                        <th class="mat-th-sort" data-sort-key="preview" data-sort-type="number" aria-sort="none">
                            <button type="button" class="mat-sort-trigger">
                                <span>Preview</span>
                                <span class="mat-sort-icon" aria-hidden="true">↕</span>
                            </button>
                        </th>
                        <th class="mat-col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody id="materials-tbody">
                    @foreach ($materials as $mt)
                        @php
                            $matType = strtolower($mt->type ?? 'video');
                            $matCat = strtoupper($mt->category ?? 'TIU');
                            $matMentor = trim($mt->instructor_name ?: 'Tim Mentor');
                            $matSub = $mt->sub_chapter ?: $mt->topic_name ?? '-';
                            $matDuration = max(0, (int) ($mt->duration ?? 0));
                            $matIsFree = $mt->is_free_preview ? 1 : 0;
                            $typeLabelMap = [
                                'video' => '🎬 VIDEO',
                                'pdf' => '📄 PDF',
                                'text' => '📝 TEKS',
                            ];
                            $searchIndex = strtolower(
                                implode(' ', [
                                    '#' . $mt->id,
                                    $mt->id,
                                    $mt->title,
                                    $mt->content_url,
                                    $matCat,
                                    $mt->chapter,
                                    $matSub,
                                    $matMentor,
                                    $matType,
                                    $matIsFree ? 'gratis preview' : 'berbayar',
                                ]),
                            );
                        @endphp
                        <tr class="mat-row" data-id="{{ $mt->id }}" data-title="{{ strtolower($mt->title) }}"
                            data-category="{{ strtolower($matCat) }}"
                            data-category-sort="{{ strtolower($matCat . ' ' . $mt->chapter . ' ' . $matSub) }}"
                            data-mentor="{{ strtolower($matMentor) }}" data-type="{{ $matType }}"
                            data-duration="{{ $matDuration }}" data-preview="{{ $matIsFree }}"
                            data-search="{{ $searchIndex }}">
                            <td class="mat-cell-id">
                                <span class="mat-id-badge">#{{ $mt->id }}</span>
                            </td>
                            <td class="mat-cell-title">
                                <div class="mat-title-main">{{ $mt->title }}</div>
                                <a href="{{ $mt->content_url }}" target="_blank" rel="noopener noreferrer"
                                    class="mat-url-link" title="{{ $mt->content_url }}">
                                    🔗 {{ Str::limit($mt->content_url, 52) }}
                                </a>
                            </td>
                            <td>
                                <div class="mat-cat-line">
                                    <span class="badge-cat cat-{{ strtolower($matCat) }}">{{ $matCat }}</span>
                                    @if (!empty($mt->chapter))
                                        <span class="mat-chapter-txt">{{ $mt->chapter }}</span>
                                    @endif
                                </div>
                                <strong class="mat-subchapter-txt">{{ $matSub }}</strong>
                            </td>
                            <td>
                                <span class="mat-mentor-chip">
                                    <span class="mat-mentor-dot">{{ strtoupper(substr($matMentor, 0, 1)) }}</span>
                                    <span>{{ $matMentor }}</span>
                                </span>
                            </td>
                            <td>
                                <span class="mat-type-pill type-{{ $matType }}">
                                    {{ $typeLabelMap[$matType] ?? strtoupper($matType) }}
                                </span>
                            </td>
                            <td>
                                <div class="mat-dur-main" title="{{ $matDuration }} detik">
                                    ⏱️ {{ $formatDurationHuman($matDuration) }}
                                </div>
                                <small class="mat-dur-clock">{{ $formatDurationClock($matDuration) }}</small>
                            </td>
                            <td>
                                <button type="button" class="toggle-btn {{ $matIsFree ? 'on' : 'off' }}"
                                    onclick="toggleStatus('materials', {{ $mt->id }}, 'is_free_preview')">
                                    {{ $matIsFree ? 'Gratis' : 'Berbayar' }}
                                </button>
                            </td>
                            <td class="mat-cell-actions">
                                <div class="mat-action-group">
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick="openMaterialModalById({{ $mt->id }})">✏️ Edit</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('materials', {{ $mt->id }})">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    @endforeach

                    {{-- BARIS KOSONG SAAT HASIL FILTER / PENCARIAN TIDAK DITEMUKAN --}}
                    <tr id="mat-empty-row" class="mat-empty-row" style="{{ $totalAll === 0 ? '' : 'display:none;' }}">
                        <td colspan="8">
                            <div class="mat-empty-box">
                                <div class="mat-empty-icon">📭</div>
                                <h4>Tidak ada materi ditemukan</h4>
                                <p>Coba ubah kata kunci pencarian, tab tipe materi, atau reset filter.</p>
                                @if ($totalAll > 0)
                                    <button type="button" class="btn-xs mat-btn-reset" onclick="resetMaterialFilters()">
                                        ↺ Tampilkan Semua Materi
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-material">
        <form action="{{ route('admin.materials.save') }}" method="POST" id="mat-modal-form" class="mat-modal-form">
            @csrf
            <input type="hidden" name="id" id="mat_id">
            {{-- Nilai total detik yang dikirim ke backend (AdminController::saveMaterial) --}}
            <input type="hidden" name="duration" id="mat_dur" value="900">

            <div class="form-grid-2">
                <div>
                    <label class="adm-label" for="mat_topic">Sub-Bab (<code>topic_id</code>)</label>
                    <select name="topic_id" id="mat_topic" class="adm-input mat-modal-select2" required>
                        @foreach ($topics as $t)
                            <option value="{{ $t->id }}" data-category="{{ $t->category }}"
                                data-chapter="{{ $t->chapter }}" data-subchapter="{{ $t->name }}">
                                [{{ $t->category }}] {{ $t->chapter ? $t->chapter . ' — ' : '' }}{{ $t->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="adm-label" for="mat_inst">Mentor Pengajar</label>
                    <select name="instructor_id" id="mat_inst" class="adm-input mat-modal-select2">
                        <option value="">Tim Mentor (Default)</option>
                        @foreach ($instructors as $inst)
                            <option value="{{ $inst->id }}">{{ $inst->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-grid-3 mt-10">
                <div>
                    <label class="adm-label" for="mat_category">Kategori</label>
                    <input type="text" name="category" id="mat_category" class="adm-input" required>
                </div>
                <div>
                    <label class="adm-label" for="mat_chapter">Bab</label>
                    <input type="text" name="chapter" id="mat_chapter" class="adm-input" required>
                </div>
                <div>
                    <label class="adm-label" for="mat_sub_chapter">Sub-Bab</label>
                    <input type="text" name="sub_chapter" id="mat_sub_chapter" class="adm-input" required>
                </div>
            </div>

            <div class="mt-10">
                <label class="adm-label" for="mat_title">Judul Materi</label>
                <input type="text" name="title" id="mat_title" class="adm-input"
                    placeholder="Contoh: Trik Cepat Deret Angka & Pola Bertingkat" required>
            </div>

            <div class="mat-type-dur-grid mt-10">
                <div>
                    <label class="adm-label" for="mat_type">Tipe Konten</label>
                    <select name="type" id="mat_type" class="adm-input mat-modal-select2">
                        <option value="video">🎬 Video Pembelajaran</option>
                        <option value="pdf">📄 Modul PDF</option>
                        <option value="text">📝 Rangkuman Teks</option>
                    </select>
                </div>

                <div>
                    <div class="mat-dur-label-row">
                        <label class="adm-label">Durasi (Jam : Menit : Detik)</label>
                        <span class="mat-dur-summary" id="mat_dur_preview">00:15:00 (900 dtk)</span>
                    </div>

                    <div class="mat-hms-grid">
                        <div class="mat-hms-field">
                            <input type="number" id="mat_dur_h" class="adm-input mat-hms-input" min="0"
                                max="99" value="0" inputmode="numeric" aria-label="Jam">
                            <span class="mat-hms-unit">Jam</span>
                        </div>
                        <span class="mat-hms-sep">:</span>
                        <div class="mat-hms-field">
                            <input type="number" id="mat_dur_m" class="adm-input mat-hms-input" min="0"
                                max="599" value="15" inputmode="numeric" aria-label="Menit">
                            <span class="mat-hms-unit">Mnt</span>
                        </div>
                        <span class="mat-hms-sep">:</span>
                        <div class="mat-hms-field">
                            <input type="number" id="mat_dur_s" class="adm-input mat-hms-input" min="0"
                                max="599" value="0" inputmode="numeric" aria-label="Detik">
                            <span class="mat-hms-unit">Dtk</span>
                        </div>
                    </div>

                    <div class="mat-dur-presets">
                        <button type="button" class="mat-preset-btn" data-preset-sec="300">5m</button>
                        <button type="button" class="mat-preset-btn" data-preset-sec="600">10m</button>
                        <button type="button" class="mat-preset-btn" data-preset-sec="900">15m</button>
                        <button type="button" class="mat-preset-btn" data-preset-sec="1800">30m</button>
                        <button type="button" class="mat-preset-btn" data-preset-sec="3600">1j</button>
                        <button type="button" class="mat-preset-btn" data-preset-sec="5400">1j 30m</button>
                    </div>
                </div>
            </div>

            <div class="mt-10">
                <div class="mat-url-label-row">
                    <label class="adm-label" for="mat_url">URL Video / File PDF</label>
                    <a href="#" id="mat_url_test" target="_blank" rel="noopener noreferrer"
                        class="mat-url-test-link" style="display:none;">🔗 Tes Tautan</a>
                </div>
                <input type="url" name="content_url" id="mat_url" class="adm-input"
                    placeholder="https://youtube.com/... atau https://drive.google.com/..." required>
            </div>

            <div class="swal-checks-bar mt-10">
                <label class="chk-label">
                    <input type="checkbox" name="is_free_preview" id="mat_free">
                    Gratis Preview (Bisa diakses tanpa berlangganan)
                </label>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        window.__MATERIALS_MAP__ = @json($materials->keyBy('id')->toArray());
    </script>
    <script src="{{ asset('assets-dashboard/admin/js/features/materials.js') }}"></script>
@endpush

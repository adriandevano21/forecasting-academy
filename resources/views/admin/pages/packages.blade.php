@extends('admin.frame-admin')

@section('title', 'Katalog Paket & Bundling')
@section('breadcrumb', 'Paket & Bundling')
@section('page_title', 'Katalog Paket Belajar & Isi Bundling')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    @php
        $pkgCssRel = 'assets-dashboard/admin/css/features/packages.css';
        $pkgCssPath = public_path($pkgCssRel);
        $pkgCssVer = is_file($pkgCssPath) ? (filemtime($pkgCssPath) ?: '20270101-3') : '20270101-3';
    @endphp
    <link rel="stylesheet" href="{{ asset($pkgCssRel) }}?v={{ $pkgCssVer }}">
@endpush

@section('header_actions')
    <button type="button" class="btn-primary pkg-header-cta" onclick="openPackageModal()">
        <span>+ Buat Paket Bundling</span>
    </button>
@endsection

@section('content')
    @php
        $typeLabels = [
            'bundling' => 'Bundling Lengkap',
            'to_full' => 'Paket Tryout Full',
            'to_materi' => 'TO Per Materi',
            'custom' => 'Custom',
            'private_1on1' => 'Private 1-on-1',
        ];

        $packagesPayloadMap = [];
        foreach ($packages as $p) {
            $packagesPayloadMap[(int) $p->id] = $p;
        }
    @endphp

    {{-- 1. STRIP RINGKASAN KPI --}}
    <div class="pkg-kpi-grid">
        <div class="pkg-kpi-card kpi-blue">
            <div class="pkg-kpi-top">
                <span>Total Paket</span>
                <span class="pkg-kpi-ic">📦</span>
            </div>
            <strong>{{ $pkgStats['total'] }}</strong>
            <small>Katalog aktif di database</small>
        </div>
        <div class="pkg-kpi-card kpi-cyan">
            <div class="pkg-kpi-top">
                <span>Tampil di Beranda</span>
                <span class="pkg-kpi-ic">🌐</span>
            </div>
            <strong>{{ $pkgStats['homepage'] }}</strong>
            <small>Aktif di halaman etalase</small>
        </div>
        <div class="pkg-kpi-card kpi-emerald">
            <div class="pkg-kpi-top">
                <span>Pendaftaran Terbuka</span>
                <span class="pkg-kpi-ic">✅</span>
            </div>
            <strong>{{ $pkgStats['available'] }}</strong>
            <small>Kuota &amp; jadwal tersedia</small>
        </div>
        <div class="pkg-kpi-card kpi-rose">
            <div class="pkg-kpi-top">
                <span>Penuh / Ditutup</span>
                <span class="pkg-kpi-ic">🔒</span>
            </div>
            <strong>{{ $pkgStats['full_or_closed'] }}</strong>
            <small>Status full atau di luar jadwal</small>
        </div>
    </div>

    {{-- 2. KARTU TABEL & TOOLBAR FILTER SELECT2 --}}
    <div class="adm-card pkg-main-card">
        <div class="adm-card-head pkg-card-head">
            <div>
                <h3>📦 Daftar Paket Penjualan &amp; Kuota</h3>
                <p>Kelola harga, thumbnail, isi bundling, kuota peserta, status penuh, serta jadwal buka-tutup pendaftaran.
                </p>
            </div>
        </div>

        {{-- TOOLBAR FILTER --}}
        <div class="pkg-toolbar">
            <div class="pkg-search-box">
                <svg class="pkg-search-ic" width="15" height="15" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <circle cx="11" cy="11" r="8" />
                    <path d="m21 21-4.35-4.35" />
                </svg>
                <input type="text" id="pkg-table-search" class="adm-input pkg-search-input"
                    placeholder="Cari nama paket, badge, isi bundling, atau catatan kuota..." autocomplete="off">
            </div>

            <div class="pkg-filter-group">
                <div class="pkg-select-slot">
                    <select id="pkg-filter-type" class="pkg-s2-filter" data-placeholder="Semua Tipe">
                        <option value="ALL">Semua Tipe Paket</option>
                        @foreach ($typeLabels as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="pkg-select-slot">
                    <select id="pkg-filter-quota" class="pkg-s2-filter" data-placeholder="Status Kuota">
                        <option value="ALL">Semua Status Kuota</option>
                        <option value="available">✅ Tersedia</option>
                        <option value="nearly_full">⚡ Hampir Penuh</option>
                        <option value="full">🔴 Penuh (Full)</option>
                        <option value="scheduled_closed">⏰ Di Luar Jadwal</option>
                    </select>
                </div>

                <div class="pkg-select-slot">
                    <select id="pkg-filter-home" class="pkg-s2-filter" data-placeholder="Etalase Beranda">
                        <option value="ALL">Semua Etalase</option>
                        <option value="shown">🌐 Tampil Beranda</option>
                        <option value="hidden">🙈 Disembunyikan</option>
                    </select>
                </div>

                <button type="button" id="pkg-reset-filter" class="pkg-btn-reset" title="Reset Filter">
                    ↺ Reset
                </button>
            </div>
        </div>

        {{-- TABEL PAKET RESPONSIF --}}
        <div class="table-wrap pkg-table-wrap">
            <table class="adm-table pkg-table" id="pkg-data-table">
                <thead>
                    <tr>
                        <th>Paket &amp; Harga</th>
                        <th>Isi Bundling</th>
                        <th>Kuota &amp; Jadwal Daftar</th>
                        <th>Status Kontrol</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($packages as $pkg)
                        @php
                            $searchHaystack = strtolower(
                                implode(
                                    ' ',
                                    array_filter([
                                        $pkg->name,
                                        $pkg->type,
                                        $typeLabels[$pkg->type] ?? $pkg->type,
                                        $pkg->badge_text,
                                        $pkg->full_note,
                                        implode(' ', $pkg->bundled_tryouts),
                                        implode(' ', $pkg->bundled_videos),
                                        implode(' ', $pkg->bundled_pdfs),
                                        implode(' ', $pkg->bundled_mentors),
                                    ]),
                                ),
                            );

                            $quotaBadgeMap = [
                                'full' => ['cls' => 'q-full', 'label' => '🔴 Penuh'],
                                'nearly_full' => ['cls' => 'q-warn', 'label' => '⚡ Hampir Penuh'],
                                'scheduled_closed' => [
                                    'cls' => 'q-sched',
                                    'label' =>
                                        $pkg->schedule_state === 'upcoming' ? '🕒 Belum Buka' : '⛔ Tutup Jadwal',
                                ],
                                'available' => ['cls' => 'q-open', 'label' => '✅ Tersedia'],
                            ];
                            $qBadge = $quotaBadgeMap[$pkg->quota_status] ?? $quotaBadgeMap['available'];

                            $cntTo = count($pkg->bundled_tryouts);
                            $cntVid = count($pkg->bundled_videos);
                            $cntPdf = count($pkg->bundled_pdfs);
                            $cntMent = count($pkg->bundled_mentors);
                            $hasPriv = $pkg->private_sessions_count > 0 || $cntMent > 0;
                            $hasAnyBundle = $cntTo + $cntVid + $cntPdf > 0 || $hasPriv;

                            $hiddenCount = max(0, $cntTo - 2) + max(0, $cntVid - 1) + max(0, $cntPdf - 1);
                        @endphp

                        <tr class="pkg-row {{ $pkg->quota_status === 'full' ? 'is-row-full' : '' }}"
                            data-type="{{ $pkg->type }}" data-quota="{{ $pkg->quota_status }}"
                            data-home="{{ $pkg->show_on_homepage ? 'shown' : 'hidden' }}"
                            data-search="{{ $searchHaystack }}">

                            {{-- KOLOM 1: THUMBNAIL, NAMA & HARGA --}}
                            <td data-label="Paket & Harga">
                                <div class="pkg-identity-cell">
                                    <div class="pkg-thumb-box">
                                        @if ($pkg->thumbnail_url)
                                            <img src="{{ $pkg->thumbnail_url }}" data-raw-src="{{ $pkg->thumbnail }}"
                                                alt="{{ $pkg->name }}" referrerpolicy="no-referrer" loading="lazy"
                                                class="js-gdrive-thumb">
                                        @else
                                            <span
                                                class="pkg-thumb-fallback">{{ strtoupper(substr($pkg->name, 0, 2)) }}</span>
                                        @endif
                                    </div>
                                    <div class="pkg-id-meta">
                                        <div class="pkg-meta-badges">
                                            <span class="badge-tag">{{ $typeLabels[$pkg->type] ?? $pkg->type }}</span>
                                            <span class="pkg-order-chip">#{{ $pkg->sort_order }}</span>
                                            @if ($pkg->badge_text)
                                                <span class="pkg-custom-badge">★ {{ $pkg->badge_text }}</span>
                                            @endif
                                        </div>

                                        <strong class="pkg-name-title">{{ $pkg->name }}</strong>

                                        <div class="pkg-price-row">
                                            @if ($pkg->discount_price)
                                                <s class="text-muted">Rp {{ number_format($pkg->price, 0, ',', '.') }}</s>
                                                <strong class="text-blue">Rp
                                                    {{ number_format($pkg->discount_price, 0, ',', '.') }}</strong>
                                                @if ($pkg->discount_pct > 0)
                                                    <span class="pkg-disc-chip">-{{ $pkg->discount_pct }}%</span>
                                                @endif
                                            @else
                                                <strong>Rp {{ number_format($pkg->price, 0, ',', '.') }}</strong>
                                            @endif
                                            <span class="pkg-period-chip">· {{ $pkg->active_period_days }} hari</span>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- KOLOM 2: ISI BUNDLING (TERKELOMPOK & RAPI) --}}
                            <td data-label="Isi Bundling">
                                @if (!$hasAnyBundle)
                                    <div class="pkg-bundle-empty">
                                        <span>Belum ada isi paket</span>
                                        <button type="button" class="pkg-bundle-empty-btn"
                                            onclick="openPackageModal({{ $pkg->id }}, 'bundling')">+ Rakit</button>
                                    </div>
                                @else
                                    <div class="pkg-inv-card" id="pkg-inv-{{ $pkg->id }}">
                                        {{-- Baris Metric Hitung Cepat --}}
                                        <div class="pkg-inv-stats">
                                            @if ($cntTo > 0)
                                                <span class="pkg-inv-stat st-to">🗂️ <b>{{ $cntTo }}</b>
                                                    Tryout</span>
                                            @endif
                                            @if ($cntVid > 0)
                                                <span class="pkg-inv-stat st-vid">🎬 <b>{{ $cntVid }}</b>
                                                    Video</span>
                                            @endif
                                            @if ($cntPdf > 0)
                                                <span class="pkg-inv-stat st-pdf">📄 <b>{{ $cntPdf }}</b> PDF</span>
                                            @endif
                                            @if ($hasPriv)
                                                <span class="pkg-inv-stat st-priv">👨‍🏫
                                                    <b>{{ $pkg->private_sessions_count }}x</b> Private</span>
                                            @endif
                                        </div>

                                        {{-- Daftar Item Terkelompok --}}
                                        <div class="pkg-inv-groups">
                                            @if ($cntTo > 0)
                                                <div class="pkg-inv-group grp-to">
                                                    <span class="pkg-inv-glbl">Tryout</span>
                                                    <ul class="pkg-inv-list">
                                                        @foreach ($pkg->bundled_tryouts as $idx => $bt)
                                                            <li class="{{ $idx >= 2 ? 'is-extra-item' : '' }}"
                                                                title="{{ $bt }}">
                                                                {{ \Illuminate\Support\Str::limit($bt, 42) }}
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endif

                                            @if ($cntVid > 0)
                                                <div class="pkg-inv-group grp-vid">
                                                    <span class="pkg-inv-glbl">Video</span>
                                                    <ul class="pkg-inv-list">
                                                        @foreach ($pkg->bundled_videos as $idx => $bv)
                                                            <li class="{{ $idx >= 1 ? 'is-extra-item' : '' }}"
                                                                title="{{ $bv }}">
                                                                {{ \Illuminate\Support\Str::limit($bv, 40) }}
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endif

                                            @if ($cntPdf > 0)
                                                <div class="pkg-inv-group grp-pdf">
                                                    <span class="pkg-inv-glbl">Modul</span>
                                                    <ul class="pkg-inv-list">
                                                        @foreach ($pkg->bundled_pdfs as $idx => $bp)
                                                            <li class="{{ $idx >= 1 ? 'is-extra-item' : '' }}"
                                                                title="{{ $bp }}">
                                                                {{ \Illuminate\Support\Str::limit($bp, 40) }}
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endif

                                            @if ($hasPriv)
                                                <div class="pkg-inv-group grp-priv">
                                                    <span class="pkg-inv-glbl">Mentor</span>
                                                    <ul class="pkg-inv-list">
                                                        <li>
                                                            {{ $pkg->private_sessions_count }}x Sesi Live
                                                            @if ($cntMent > 0)
                                                                ·
                                                                <strong>{{ implode(', ', $pkg->bundled_mentors) }}</strong>
                                                            @endif
                                                        </li>
                                                    </ul>
                                                </div>
                                            @endif
                                        </div>

                                        @if ($hiddenCount > 0)
                                            <button type="button" class="pkg-inv-expand-btn"
                                                data-more-label="+ Lihat {{ $hiddenCount }} item lainnya"
                                                onclick="togglePkgInventoryExpand({{ $pkg->id }}, this)">
                                                + Lihat {{ $hiddenCount }} item lainnya
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            </td>

                            {{-- KOLOM 3: KUOTA, FULL NOTE & JADWAL --}}
                            <td data-label="Kuota & Jadwal">
                                <div class="pkg-quota-cell">
                                    <div class="pkg-quota-top">
                                        <span class="pkg-q-badge {{ $qBadge['cls'] }}">{{ $qBadge['label'] }}</span>
                                        <span class="pkg-q-num">
                                            @if ($pkg->max_quota)
                                                <b>{{ $pkg->enrolled_count }}</b> / {{ $pkg->max_quota }} peserta
                                            @else
                                                <b>{{ $pkg->enrolled_count }}</b> / ∞ Unlimited
                                            @endif
                                        </span>
                                    </div>

                                    @if ($pkg->max_quota)
                                        <div class="pkg-q-bar-track">
                                            <div class="pkg-q-bar-fill {{ $pkg->quota_status === 'full' ? 'is-full' : ($pkg->quota_status === 'nearly_full' ? 'is-warn' : 'is-ok') }}"
                                                style="width: {{ $pkg->quota_pct }}%"></div>
                                        </div>
                                    @endif

                                    @if ($pkg->full_note)
                                        <div class="pkg-full-note">💬 {{ $pkg->full_note }}</div>
                                    @endif

                                    @if ($pkg->registration_open_label || $pkg->registration_close_label)
                                        <div class="pkg-sched-box">
                                            @if ($pkg->registration_open_label)
                                                <span>🟢 Buka: {{ $pkg->registration_open_label }}</span>
                                            @endif
                                            @if ($pkg->registration_close_label)
                                                <span>🔴 Tutup: {{ $pkg->registration_close_label }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </td>

                            {{-- KOLOM 4: TOMBOL TOGGLE STATUS --}}
                            <td data-label="Status Kontrol">
                                <div class="pkg-toggles-stack">
                                    <div class="pkg-toggle-line">
                                        <span>Kuota Full</span>
                                        <button type="button"
                                            class="toggle-btn {{ $pkg->is_full ? 'pkg-btn-full-on' : 'on' }}"
                                            onclick="toggleStatus('packages', {{ $pkg->id }}, 'is_full')">
                                            {{ $pkg->is_full ? 'Penuh' : 'Buka' }}
                                        </button>
                                    </div>
                                    <div class="pkg-toggle-line">
                                        <span>Beranda</span>
                                        <button type="button"
                                            class="toggle-btn {{ $pkg->show_on_homepage ? 'on' : 'off' }}"
                                            onclick="toggleStatus('packages', {{ $pkg->id }}, 'show_on_homepage')">
                                            {{ $pkg->show_on_homepage ? 'Tampil' : 'Sembunyi' }}
                                        </button>
                                    </div>
                                    <div class="pkg-toggle-line">
                                        <span>Highlight</span>
                                        <button type="button" class="toggle-btn {{ $pkg->is_featured ? 'on' : 'off' }}"
                                            onclick="toggleStatus('packages', {{ $pkg->id }}, 'is_featured')">
                                            {{ $pkg->is_featured ? 'Ya' : 'Tidak' }}
                                        </button>
                                    </div>
                                </div>
                            </td>

                            {{-- KOLOM 5: AKSI --}}
                            <td data-label="Aksi">
                                <div class="pkg-actions-wrap">
                                    <button type="button" class="btn-xs btn-edit"
                                        onclick="openPackageModal({{ $pkg->id }})">✏️ Edit</button>
                                    <button type="button" class="btn-xs btn-danger"
                                        onclick="deleteRecord('packages', {{ $pkg->id }})">Hapus</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="pkg-empty-row">
                                Belum ada paket belajar. Klik <strong>+ Buat Paket Bundling</strong> untuk memulai.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div id="pkg-filter-empty" class="pkg-filter-empty" style="display: none;">
                <span>🔍 Tidak ada paket yang cocok dengan filter atau kata kunci pencarian.</span>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <template id="tpl-modal-package">
        <form action="{{ route('admin.packages.save') }}" method="POST" enctype="multipart/form-data"
            id="pkg-modal-form" class="pkg-modal-shell">
            @csrf
            <input type="hidden" name="id" id="pkg_id">
            <input type="hidden" name="remove_thumbnail" id="pkg_remove_thumbnail" value="0">

            {{-- NAVIGASI 3 TAB MODAL --}}
            <div class="pm-tabs" role="tablist">
                <button type="button" class="pm-tab is-active" data-pm-tab="info">
                    <span class="pm-tab-step">1</span>
                    <span class="pm-tab-label">Info &amp; Harga</span>
                </button>
                <button type="button" class="pm-tab" data-pm-tab="bundling">
                    <span class="pm-tab-step">2</span>
                    <span class="pm-tab-label">Isi Paket</span>
                    <span class="pm-tab-badge" id="pm-total-bundle-badge">0</span>
                </button>
                <button type="button" class="pm-tab" data-pm-tab="quota">
                    <span class="pm-tab-step">3</span>
                    <span class="pm-tab-label">Kuota &amp; Jadwal</span>
                    <span class="pm-tab-dot" id="pm-quota-status-dot"></span>
                </button>
            </div>

            {{-- ================================================================
                 TAB 1: INFORMASI DASAR, HARGA, UPLOAD THUMBNAIL & CHECKLIST FITUR
                 ================================================================ --}}
            <div class="pm-pane is-active" data-pm-pane="info">
                <div class="pm-grid-2-1">
                    <div>
                        <label class="adm-label">Nama Paket <span class="pm-req">*</span></label>
                        <input type="text" name="name" id="pkg_name" class="adm-input"
                            placeholder="Contoh: Bundling Super SKD CPNS 2026" required>
                    </div>
                    <div>
                        <label class="adm-label">Tipe Paket <span class="pm-req">*</span></label>
                        <select name="type" id="pkg_type" class="adm-input pm-s2-modal">
                            <option value="bundling">Bundling Lengkap</option>
                            <option value="to_full">Paket Tryout Full</option>
                            <option value="to_materi">TO Per Materi</option>
                            <option value="custom">Custom</option>
                            <option value="private_1on1">Private 1-on-1</option>
                        </select>
                    </div>
                </div>

                <div class="pm-grid-3 mt-10">
                    <div>
                        <label class="adm-label">Badge Label Etalase</label>
                        <input type="text" name="badge_text" id="pkg_badge" class="adm-input"
                            placeholder="Terlaris • Hemat 40%">
                    </div>
                    <div>
                        <label class="adm-label">Masa Aktif (Hari)</label>
                        <input type="number" name="active_period_days" id="pkg_days" class="adm-input" value="365"
                            min="1" required>
                    </div>
                    <div>
                        <label class="adm-label">Urutan Tampil</label>
                        <input type="number" name="sort_order" id="pkg_sort" class="adm-input" value="1"
                            min="0">
                    </div>
                </div>

                {{-- HARGA & KALKULATOR HEMAT LIVE --}}
                <div class="pm-price-box mt-10">
                    <div class="pm-grid-2">
                        <div>
                            <label class="adm-label">Harga Normal (Rp) <span class="pm-req">*</span></label>
                            <input type="number" name="price" id="pkg_price" class="adm-input" placeholder="250000"
                                min="0" required>
                        </div>
                        <div>
                            <label class="adm-label">Harga Diskon (Rp) <small class="pm-hint">(Opsional)</small></label>
                            <input type="number" name="discount_price" id="pkg_disc" class="adm-input"
                                placeholder="149000" min="0">
                        </div>
                    </div>
                    <div class="pm-price-preview" id="pm-price-preview">
                        <span>Harga jual tampil: <strong id="pm-final-price">Rp 0</strong></span>
                        <span class="pm-save-pill" id="pm-save-pill" style="display:none;">Hemat 0%</span>
                    </div>
                </div>

                {{-- UPLOAD THUMBNAIL MODERN (DROPZONE + TOMBOL CUSTOM + OPSI URL / GOOGLE DRIVE) --}}
                <div class="pm-upload-card mt-10" id="pm-thumb-dropzone">
                    <input type="file" name="thumbnail_file" id="pkg_thumbnail_file" class="pm-sr-file"
                        accept="image/jpeg,image/png,image/webp">

                    <div class="pm-upload-preview" id="pm-thumb-preview">
                        <img id="pm-thumb-img" src="" alt="Preview Thumbnail" referrerpolicy="no-referrer"
                            style="display:none;">
                        <div class="pm-upload-empty" id="pm-thumb-empty">
                            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="3" width="18" height="18" rx="3" />
                                <circle cx="8.5" cy="8.5" r="1.5" />
                                <path d="m21 15-5-5L5 21" />
                            </svg>
                            <span>Belum ada gambar</span>
                        </div>
                    </div>

                    <div class="pm-upload-body">
                        <div class="pm-upload-head">
                            <div>
                                <label class="adm-label mb-0">Thumbnail Paket</label>
                                <p class="pm-upload-sub">Tarik &amp; lepas gambar di kotak ini, unggah file (JPG/PNG/WEBP ·
                                    Maks. 2 MB), atau tempel link URL / Google Drive.</p>
                            </div>
                        </div>

                        <div class="pm-upload-actions">
                            <button type="button" class="pm-btn-upload" id="pm-btn-trigger-upload">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                                    stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                    <polyline points="17 8 12 3 7 8" />
                                    <line x1="12" y1="3" x2="12" y2="15" />
                                </svg>
                                <span id="pm-btn-upload-text">Pilih Gambar</span>
                            </button>

                            <button type="button" class="pm-btn-url-toggle" id="pm-btn-toggle-url">
                                🔗 Pakai Link URL / Drive
                            </button>

                            <button type="button" class="pm-btn-remove-img" id="pm-btn-remove-thumb"
                                style="display:none;">
                                🗑️ Hapus
                            </button>
                        </div>

                        <div class="pm-file-meta" id="pm-file-meta" style="display:none;"></div>

                        <div class="pm-url-drawer" id="pm-url-drawer" style="display:none;">
                            <input type="text" name="thumbnail" id="pkg_thumbnail" class="adm-input"
                                placeholder="Tempel URL gambar, link Google Drive (/file/d/.../view), atau uploads/packages/cover.jpg">
                        </div>
                    </div>
                </div>

                {{-- DESKRIPSI SINGKAT --}}
                <div class="mt-10">
                    <label class="adm-label">Deskripsi Singkat Paket</label>
                    <textarea name="short_description" id="pkg_desc" rows="2" class="adm-input"
                        placeholder="Ringkasan keunggulan paket yang tampil di kartu etalase..."></textarea>
                </div>

                {{-- CHECKLIST FITUR ETALASE INTERAKTIF (USER-FRIENDLY BUILDER) --}}
                <div class="pm-feat-builder mt-10">
                    <div class="pm-feat-head">
                        <div class="pm-feat-title-wrap">
                            <label class="adm-label mb-0">✨ Checklist Fitur Etalase</label>
                            <span class="pm-line-count" id="pm-features-count">0 poin</span>
                        </div>
                        <button type="button" class="pm-feat-mode-btn" id="pm-feat-toggle-raw">
                            📝 Mode Teks Massal
                        </button>
                    </div>

                    {{-- Panel Builder Interaktif --}}
                    <div id="pm-feat-visual-panel">
                        <div class="pm-feat-add-row">
                            <input type="text" id="pm-feat-new-input" class="adm-input"
                                placeholder="Ketik keunggulan paket lalu tekan Enter... (misal: 10x Tryout CAT Sistem Acak)">
                            <button type="button" class="pm-feat-add-btn" id="pm-feat-add-btn">+ Tambah</button>
                        </div>

                        <div class="pm-feat-suggestions">
                            <span class="pm-sug-lbl">Saran cepat:</span>
                            <button type="button" class="pm-sug-chip" data-feat-sug="Akses Tryout CAT Sistem Acak">+
                                Tryout CAT</button>
                            <button type="button" class="pm-sug-chip" data-feat-sug="Video Pembahasan Lengkap HD">+
                                Video Pembahasan</button>
                            <button type="button" class="pm-sug-chip" data-feat-sug="Modul PDF Ringkasan Materi">+ Modul
                                PDF</button>
                            <button type="button" class="pm-sug-chip" data-feat-sug="Rapor Diagnostik per Sub-Bab">+
                                Rapor Diagnostik</button>
                            <button type="button" class="pm-sug-chip" data-feat-sug="Sesi Mentoring Private 1-on-1">+
                                Mentoring 1-on-1</button>
                            <button type="button" class="pm-sug-chip"
                                data-feat-sug="Akses Fleksibel 24/7 di HP & Laptop">+ Akses 24/7</button>
                        </div>

                        <div class="pm-feat-list" id="pm-feat-list"></div>
                    </div>

                    {{-- Panel Textarea Raw (selalu sinkron untuk submit ke Laravel) --}}
                    <div id="pm-feat-raw-panel" style="display:none;">
                        <small class="pm-hint d-block mb-6">Tempel atau edit beberapa poin sekaligus (1 baris = 1 poin
                            checklist):</small>
                        <textarea name="features_text" id="pkg_features" rows="5" class="adm-input"
                            placeholder="10x Tryout CAT SKD Sistem Acak&#10;Video Pembahasan Lengkap&#10;Rapor Diagnostik per Sub-Bab"></textarea>
                    </div>
                </div>

                <div class="swal-checks-bar pm-checks-bar">
                    <label class="chk-label"><input type="checkbox" name="show_on_homepage" id="pkg_home" checked>
                        <span>Tampil di Beranda</span></label>
                    <label class="chk-label"><input type="checkbox" name="is_featured" id="pkg_feat">
                        <span>Highlight Terlaris</span></label>
                </div>
            </div>

            {{-- ================================================================
                 TAB 2: STUDIO PENGATURAN ISI BUNDLING INTERAKTIF
                 ================================================================ --}}
            <div class="pm-pane" data-pm-pane="bundling">
                {{-- SUB-TAB KATEGORI --}}
                <div class="bp-subtabs" role="tablist">
                    <button type="button" class="bp-subtab is-active" data-bp-tab="tryout">
                        <span>🗂️ Tryout</span>
                        <b class="bp-cnt" id="bp-cnt-tryout">0</b>
                    </button>
                    <button type="button" class="bp-subtab" data-bp-tab="video">
                        <span>🎬 Video</span>
                        <b class="bp-cnt" id="bp-cnt-video">0</b>
                    </button>
                    <button type="button" class="bp-subtab" data-bp-tab="pdf">
                        <span>📄 Modul PDF</span>
                        <b class="bp-cnt" id="bp-cnt-pdf">0</b>
                    </button>
                    <button type="button" class="bp-subtab" data-bp-tab="private">
                        <span>👨‍🏫 Private 1-on-1</span>
                        <b class="bp-cnt" id="bp-cnt-private">0</b>
                    </button>
                </div>

                {{-- SUB-PANEL 1: TRYOUT --}}
                <div class="bp-panel is-active" data-bp-panel="tryout">
                    <div class="bp-toolbar">
                        <input type="text" class="adm-input bp-search" data-bp-search="tryout"
                            placeholder="🔍 Cari kode atau judul tryout...">
                        <div class="bp-toolbar-right">
                            <div class="bp-s2-wrap">
                                <select id="bp-filter-to-program" class="pm-s2-modal bp-cat-filter"
                                    data-bp-filter="tryout">
                                    <option value="ALL">Semua Program</option>
                                    @foreach ($tryoutPrograms as $progName)
                                        <option value="{{ strtolower($progName) }}">{{ $progName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="bp-s2-wrap bp-s2-sm">
                                <select id="bp-filter-to-mode" class="pm-s2-modal bp-mode-filter" data-bp-mode="tryout">
                                    <option value="ALL">Semua</option>
                                    <option value="SELECTED">Terpilih</option>
                                </select>
                            </div>
                            <button type="button" class="bp-mini-btn" onclick="bpBatchToggle('tryout', true)">Pilih
                                Semua</button>
                            <button type="button" class="bp-mini-btn is-ghost"
                                onclick="bpBatchToggle('tryout', false)">Kosongkan</button>
                        </div>
                    </div>

                    <div class="bp-cards-grid" data-bp-grid="tryout">
                        @forelse ($tryouts as $to)
                            <label class="bp-card" data-bp-type="tryout" data-bp-id="{{ $to->id }}"
                                data-bp-code="{{ $to->code }}" data-bp-label="{{ $to->title }}"
                                data-bp-meta="{{ $to->actual_questions_count ?? 0 }} soal · {{ $to->duration_minutes ?? 0 }} mnt"
                                data-bp-cat="{{ strtolower($to->program_name ?? '') }}"
                                data-bp-search="{{ strtolower(($to->code ?? '') . ' ' . ($to->title ?? '') . ' ' . ($to->program_name ?? '') . ' ' . ($to->type ?? '')) }}">
                                <input type="checkbox" name="tryout_ids[]" value="{{ $to->id }}"
                                    class="bp-chk chk-pkg-tryout">
                                <span class="bp-check-mark" aria-hidden="true">✓</span>
                                <div class="bp-card-body">
                                    <div class="bp-card-top">
                                        <span class="bp-code-tag">{{ $to->code }}</span>
                                        @if (!empty($to->program_name))
                                            <span class="bp-meta-tag">{{ $to->program_name }}</span>
                                        @endif
                                    </div>
                                    <strong class="bp-card-title">{{ $to->title }}</strong>
                                    <small class="bp-card-sub">
                                        📄 {{ $to->actual_questions_count ?? 0 }} soal · ⏱️
                                        {{ $to->duration_minutes ?? 0 }} menit
                                    </small>
                                </div>
                            </label>
                        @empty
                            <div class="bp-empty">Belum ada master tryout tersedia.</div>
                        @endforelse
                    </div>
                </div>

                {{-- SUB-PANEL 2: VIDEO --}}
                <div class="bp-panel" data-bp-panel="video">
                    <div class="bp-toolbar">
                        <input type="text" class="adm-input bp-search" data-bp-search="video"
                            placeholder="🔍 Cari judul video, bab, atau sub-bab...">
                        <div class="bp-toolbar-right">
                            <div class="bp-s2-wrap">
                                <select id="bp-filter-video-cat" class="pm-s2-modal bp-cat-filter"
                                    data-bp-filter="video">
                                    <option value="ALL">Semua Kategori</option>
                                    @foreach ($videoCategories as $vc)
                                        <option value="{{ strtolower($vc) }}">{{ $vc }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="bp-s2-wrap bp-s2-sm">
                                <select id="bp-filter-video-mode" class="pm-s2-modal bp-mode-filter"
                                    data-bp-mode="video">
                                    <option value="ALL">Semua</option>
                                    <option value="SELECTED">Terpilih</option>
                                </select>
                            </div>
                            <button type="button" class="bp-mini-btn" onclick="bpBatchToggle('video', true)">Pilih
                                Semua</button>
                            <button type="button" class="bp-mini-btn is-ghost"
                                onclick="bpBatchToggle('video', false)">Kosongkan</button>
                        </div>
                    </div>

                    <div class="bp-cards-grid" data-bp-grid="video">
                        @forelse ($materials->where('type', 'video') as $mat)
                            @php
                                $durMin = $mat->duration ? max(1, (int) round($mat->duration / 60)) . ' mnt' : 'Video';
                            @endphp
                            <label class="bp-card" data-bp-type="video" data-bp-id="{{ $mat->id }}"
                                data-bp-code="{{ strtoupper($mat->category ?? 'VIDEO') }}"
                                data-bp-label="{{ $mat->title }}" data-bp-meta="{{ $durMin }}"
                                data-bp-cat="{{ strtolower($mat->category ?? '') }}"
                                data-bp-search="{{ strtolower(($mat->title ?? '') . ' ' . ($mat->category ?? '') . ' ' . ($mat->chapter ?? '') . ' ' . ($mat->sub_chapter ?? '')) }}">
                                <input type="checkbox" name="video_ids[]" value="{{ $mat->id }}"
                                    class="bp-chk chk-pkg-video">
                                <span class="bp-check-mark" aria-hidden="true">✓</span>
                                <div class="bp-card-body">
                                    <div class="bp-card-top">
                                        <span
                                            class="bp-code-tag is-amber">{{ strtoupper($mat->category ?? 'VIDEO') }}</span>
                                        <span class="bp-meta-tag">🎬 {{ $durMin }}</span>
                                    </div>
                                    <strong class="bp-card-title">{{ $mat->title }}</strong>
                                    @if (!empty($mat->chapter) || !empty($mat->sub_chapter))
                                        <small class="bp-card-sub">
                                            {{ $mat->chapter }}@if (!empty($mat->chapter) && !empty($mat->sub_chapter))
                                                ›
                                            @endif{{ $mat->sub_chapter }}
                                        </small>
                                    @endif
                                </div>
                            </label>
                        @empty
                            <div class="bp-empty">Belum ada materi video tersedia.</div>
                        @endforelse
                    </div>
                </div>

                {{-- SUB-PANEL 3: MODUL PDF / TEKS --}}
                <div class="bp-panel" data-bp-panel="pdf">
                    <div class="bp-toolbar">
                        <input type="text" class="adm-input bp-search" data-bp-search="pdf"
                            placeholder="🔍 Cari judul modul PDF atau sub-bab...">
                        <div class="bp-toolbar-right">
                            <div class="bp-s2-wrap">
                                <select id="bp-filter-pdf-cat" class="pm-s2-modal bp-cat-filter" data-bp-filter="pdf">
                                    <option value="ALL">Semua Kategori</option>
                                    @foreach ($pdfCategories as $pc)
                                        <option value="{{ strtolower($pc) }}">{{ $pc }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="bp-s2-wrap bp-s2-sm">
                                <select id="bp-filter-pdf-mode" class="pm-s2-modal bp-mode-filter" data-bp-mode="pdf">
                                    <option value="ALL">Semua</option>
                                    <option value="SELECTED">Terpilih</option>
                                </select>
                            </div>
                            <button type="button" class="bp-mini-btn" onclick="bpBatchToggle('pdf', true)">Pilih
                                Semua</button>
                            <button type="button" class="bp-mini-btn is-ghost"
                                onclick="bpBatchToggle('pdf', false)">Kosongkan</button>
                        </div>
                    </div>

                    <div class="bp-cards-grid" data-bp-grid="pdf">
                        @forelse ($materials->whereIn('type', ['pdf', 'text']) as $mat)
                            <label class="bp-card" data-bp-type="pdf" data-bp-id="{{ $mat->id }}"
                                data-bp-code="{{ strtoupper($mat->category ?? 'PDF') }}"
                                data-bp-label="{{ $mat->title }}" data-bp-meta="{{ strtoupper($mat->type) }}"
                                data-bp-cat="{{ strtolower($mat->category ?? '') }}"
                                data-bp-search="{{ strtolower(($mat->title ?? '') . ' ' . ($mat->category ?? '') . ' ' . ($mat->chapter ?? '') . ' ' . ($mat->sub_chapter ?? '')) }}">
                                <input type="checkbox" name="pdf_ids[]" value="{{ $mat->id }}"
                                    class="bp-chk chk-pkg-pdf">
                                <span class="bp-check-mark" aria-hidden="true">✓</span>
                                <div class="bp-card-body">
                                    <div class="bp-card-top">
                                        <span
                                            class="bp-code-tag is-purple">{{ strtoupper($mat->category ?? 'PDF') }}</span>
                                        <span class="bp-meta-tag">📄 {{ strtoupper($mat->type) }}</span>
                                    </div>
                                    <strong class="bp-card-title">{{ $mat->title }}</strong>
                                    @if (!empty($mat->chapter) || !empty($mat->sub_chapter))
                                        <small class="bp-card-sub">
                                            {{ $mat->chapter }}@if (!empty($mat->chapter) && !empty($mat->sub_chapter))
                                                ›
                                            @endif{{ $mat->sub_chapter }}
                                        </small>
                                    @endif
                                </div>
                            </label>
                        @empty
                            <div class="bp-empty">Belum ada modul PDF atau materi teks tersedia.</div>
                        @endforelse
                    </div>
                </div>

                {{-- SUB-PANEL 4: PRIVATE 1-ON-1 --}}
                <div class="bp-panel" data-bp-panel="private">
                    <div class="bp-private-stepper-bar">
                        <div>
                            <label class="adm-label mb-0">Jumlah Sesi Mentoring Live 1-on-1</label>
                            <small class="pm-hint">Setel 0 jika paket ini tidak menyertakan sesi private.</small>
                        </div>
                        <div class="bp-stepper">
                            <button type="button" class="bp-step-btn" onclick="stepPrivateSessions(-1)">−</button>
                            <input type="number" name="private_sessions_count" id="pkg_priv_count"
                                class="adm-input bp-step-input" value="0" min="0">
                            <button type="button" class="bp-step-btn" onclick="stepPrivateSessions(1)">+</button>
                        </div>
                    </div>

                    <div class="bp-toolbar mt-8">
                        <input type="text" class="adm-input bp-search" data-bp-search="private"
                            placeholder="🔍 Cari nama atau email mentor...">
                        <div class="bp-toolbar-right">
                            <button type="button" class="bp-mini-btn" onclick="bpBatchToggle('private', true)">Pilih
                                Semua</button>
                            <button type="button" class="bp-mini-btn is-ghost"
                                onclick="bpBatchToggle('private', false)">Kosongkan</button>
                        </div>
                    </div>

                    <div class="bp-cards-grid" data-bp-grid="private">
                        @forelse ($mentors as $m)
                            <label class="bp-card" data-bp-type="private" data-bp-id="{{ $m->id }}"
                                data-bp-code="MENTOR" data-bp-label="{{ $m->name }}"
                                data-bp-meta="{{ $m->email ?? 'Mentor' }}" data-bp-cat="mentor"
                                data-bp-search="{{ strtolower($m->name . ' ' . ($m->email ?? '')) }}">
                                <input type="checkbox" name="mentor_ids[]" value="{{ $m->id }}"
                                    class="bp-chk chk-pkg-mentor">
                                <span class="bp-check-mark" aria-hidden="true">✓</span>
                                <div class="bp-mentor-avatar">{{ strtoupper(substr($m->name, 0, 1)) }}</div>
                                <div class="bp-card-body">
                                    <strong class="bp-card-title">{{ $m->name }}</strong>
                                    <small class="bp-card-sub">{{ $m->email ?? 'Pengajar Forecasting Academy' }}</small>
                                </div>
                            </label>
                        @empty
                            <div class="bp-empty">Belum ada akun pengajar/mentor (role instructor).</div>
                        @endforelse
                    </div>
                </div>

                {{-- RINGKASAN ITEM TERPILIH (BUNDLING SUMMARY DOCK) --}}
                <div class="bp-dock" id="bp-summary-dock">
                    <div class="bp-dock-head">
                        <div class="bp-dock-title">
                            <span>📦 Ringkasan Item Terpilih</span>
                            <span class="bp-dock-total-pill" id="bp-dock-total-pill">0 Item</span>
                        </div>
                        <div class="bp-dock-actions">
                            <button type="button" class="bp-dock-clear" id="bp-dock-clear-all"
                                onclick="bpClearAllSelections()" style="display:none;">
                                🗑️ Kosongkan Semua
                            </button>
                        </div>
                    </div>

                    {{-- 4 Kartu Ringkasan per Kategori (Klik untuk lompat ke tab) --}}
                    <div class="bp-dock-metrics">
                        <button type="button" class="bp-dm-tile is-to" data-jump-tab="tryout">
                            <span class="bp-dm-ic">🗂️</span>
                            <div>
                                <strong id="bp-dm-tryout">0</strong>
                                <small>Tryout</small>
                            </div>
                        </button>
                        <button type="button" class="bp-dm-tile is-vid" data-jump-tab="video">
                            <span class="bp-dm-ic">🎬</span>
                            <div>
                                <strong id="bp-dm-video">0</strong>
                                <small>Video</small>
                            </div>
                        </button>
                        <button type="button" class="bp-dm-tile is-pdf" data-jump-tab="pdf">
                            <span class="bp-dm-ic">📄</span>
                            <div>
                                <strong id="bp-dm-pdf">0</strong>
                                <small>Modul PDF</small>
                            </div>
                        </button>
                        <button type="button" class="bp-dm-tile is-priv" data-jump-tab="private">
                            <span class="bp-dm-ic">👨‍🏫</span>
                            <div>
                                <strong id="bp-dm-private">0</strong>
                                <small id="bp-dm-private-lbl">Private</small>
                            </div>
                        </button>
                    </div>

                    {{-- Daftar Item Terkelompok per Kategori --}}
                    <div class="bp-dock-body" id="bp-dock-groups">
                        <div class="bp-dock-empty">
                            Belum ada item yang dipilih. Centang kartu Tryout, Video, Modul PDF, atau Mentor di atas untuk
                            merakit isi paket.
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 TAB 3: KUOTA PESERTA, STATUS FULL & JADWAL PENDAFTARAN
                 ================================================================ --}}
            <div class="pm-pane" data-pm-pane="quota">
                {{-- SAKLAR STATUS FULL MANUAL --}}
                <label class="pm-full-switch-card" id="pm-full-card">
                    <div class="pm-fsc-text">
                        <strong>🔒 Tandai Kuota Paket Penuh (`is_full`)</strong>
                        <span>Aktifkan untuk langsung menutup pendaftaran paket ini di etalase meskipun kuota masih
                            tersisa.</span>
                    </div>
                    <span class="pm-switch">
                        <input type="checkbox" name="is_full" id="pkg_is_full" value="1">
                        <span class="pm-switch-slider"></span>
                    </span>
                </label>

                {{-- KUOTA & LIVE METER --}}
                <div class="pm-quota-box mt-10">
                    <div class="pm-grid-2">
                        <div>
                            <label class="adm-label">Batas Maksimal Peserta (`max_quota`)</label>
                            <input type="number" name="max_quota" id="pkg_max_quota" class="adm-input" min="1"
                                placeholder="Kosongkan = Unlimited (∞)">
                        </div>
                        <div>
                            <label class="adm-label">Jumlah Peserta Terdaftar (`enrolled_count`)</label>
                            <input type="number" name="enrolled_count" id="pkg_enrolled_count" class="adm-input"
                                min="0" value="0">
                        </div>
                    </div>

                    <div class="pm-quota-meter-wrap" id="pm-quota-meter-wrap">
                        <div class="pm-qm-head">
                            <span id="pm-qm-label">Kuota Unlimited (∞)</span>
                            <strong id="pm-qm-pct">Terbuka</strong>
                        </div>
                        <div class="pm-qm-track">
                            <div class="pm-qm-fill" id="pm-qm-fill" style="width: 0%"></div>
                        </div>
                    </div>
                </div>

                {{-- CATATAN KUOTA + PRESET CEPAT --}}
                <div class="mt-10">
                    <label class="adm-label">Keterangan Status Kuota (`full_note`)</label>
                    <input type="text" name="full_note" id="pkg_full_note" class="adm-input" maxlength="255"
                        placeholder="Misal: Kuota penuh — Batch 2 dibuka bulan depan / Sisa 5 kursi">
                    <div class="pm-note-presets">
                        <button type="button" class="pm-preset-chip" onclick="applyFullNotePreset('Kuota Penuh')">Kuota
                            Penuh</button>
                        <button type="button" class="pm-preset-chip"
                            onclick="applyFullNotePreset('Sisa 5 kursi terakhir!')">Sisa 5 kursi terakhir!</button>
                        <button type="button" class="pm-preset-chip"
                            onclick="applyFullNotePreset('Batch berikutnya segera dibuka')">Batch berikutnya segera
                            dibuka</button>
                        <button type="button" class="pm-preset-chip is-clear"
                            onclick="applyFullNotePreset('')">Bersihkan</button>
                    </div>
                </div>

                {{-- JADWAL BUKA & TUTUP PENDAFTARAN --}}
                <div class="pm-sched-panel mt-10">
                    <div class="pm-label-between">
                        <label class="adm-label mb-0">🗓️ Jadwal Pendaftaran <small class="pm-hint">(Opsional — kosongkan
                                jika selalu terbuka)</small></label>
                        <button type="button" class="bp-mini-btn is-ghost" onclick="clearPackageSchedule()">Hapus
                            Jadwal</button>
                    </div>

                    <div class="pm-grid-2 mt-8">
                        <div>
                            <label class="adm-label">Mulai Buka (`registration_open_at`)</label>
                            <input type="datetime-local" name="registration_open_at" id="pkg_reg_open"
                                class="adm-input">
                        </div>
                        <div>
                            <label class="adm-label">Batas Tutup (`registration_close_at`)</label>
                            <input type="datetime-local" name="registration_close_at" id="pkg_reg_close"
                                class="adm-input">
                        </div>
                    </div>

                    <div class="pm-sched-live-badge" id="pm-sched-live-badge">
                        🟢 Pendaftaran selalu terbuka tanpa batas jadwal.
                    </div>
                </div>
            </div>
        </form>
    </template>
@endsection

@push('scripts')
    <script>
        window.__ADMIN_PACKAGES_MAP__ = @json($packagesPayloadMap);
    </script>
    <script>
        (function() {
            function loadScript(src, cb) {
                var s = document.createElement('script');
                s.src = src;
                s.onload = cb || function() {};
                document.head.appendChild(s);
            }

            function ensureSelect2() {
                if (window.jQuery && window.jQuery.fn && window.jQuery.fn.select2) {
                    window.dispatchEvent(new Event('pkg:select2-ready'));
                    return;
                }
                loadScript('https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', function() {
                    window.dispatchEvent(new Event('pkg:select2-ready'));
                });
            }
            if (!window.jQuery) {
                loadScript('https://code.jquery.com/jquery-3.7.1.min.js', ensureSelect2);
            } else {
                ensureSelect2();
            }
        })();
    </script>
    @php
        $pkgJsRel = 'assets-dashboard/admin/js/features/packages.js';
        $pkgJsPath = public_path($pkgJsRel);
        $pkgJsVer = is_file($pkgJsPath) ? (filemtime($pkgJsPath) ?: '20270101-3') : '20270101-3';
    @endphp
    <script src="{{ asset($pkgJsRel) }}?v={{ $pkgJsVer }}"></script>
@endpush

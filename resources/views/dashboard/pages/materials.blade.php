@extends('dashboard.layouts.frame-peserta')

@section('title', 'Video Materi & Modul')
@section('breadcrumb', 'Video Materi')
@section('page_title', '🎬 Video Materi & Modul PDF')
@section('show_search', true)
@section('search_placeholder', 'Cari judul materi, topik, atau mentor...')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/materials.css') }}">
@endpush

@section('content')
    <div class="mt-hero-bar">
        <div>
            <span class="fp-section-tag">Learning Management System • Proteksi Konten Aktif</span>
            <h2 class="mt-hero-title">Video Pembelajaran &amp; Modul Trik Cepat</h2>
            <p class="mt-hero-sub">Materi ditampilkan berdasarkan paket belajar aktif milik Anda beserta akses preview
                gratis.</p>
        </div>

        <div class="mt-hero-stats">
            <div class="mt-stat-pill">
                <span class="mt-stat-ic">📦</span>
                <div>
                    <strong>{{ $purchasedPackages->count() }}</strong>
                    <small>Paket Aktif</small>
                </div>
            </div>
            <div class="mt-stat-pill">
                <span class="mt-stat-ic">🎬</span>
                <div>
                    <strong>{{ $totalVideos }}</strong>
                    <small>Video</small>
                </div>
            </div>
            <div class="mt-stat-pill">
                <span class="mt-stat-ic">📄</span>
                <div>
                    <strong>{{ $totalPdfs }}</strong>
                    <small>Modul PDF</small>
                </div>
            </div>
        </div>
    </div>

    @if ($totalAccessibleMaterials > 0)
        <div class="mt-controls-wrap">
            {{-- Filter Tipe Konten --}}
            <div class="mt-type-tabs" id="mt-type-filters">
                <button type="button" class="mt-type-btn active" data-type="all">
                    Semua ({{ $totalAccessibleMaterials }})
                </button>
                <button type="button" class="mt-type-btn" data-type="video">
                    🎬 Video ({{ $totalVideos }})
                </button>
                <button type="button" class="mt-type-btn" data-type="pdf">
                    📄 Modul PDF ({{ $totalPdfs }})
                </button>
            </div>

            {{-- Filter Mata Uji --}}
            <div class="fp-filter-bar mt-subj-bar" id="mat-filters">
                <button type="button" class="fp-filter-chip active" data-subj="all">Semua Mata Uji</button>
                @foreach ($subjectsList as $subj)
                    <button type="button" class="fp-filter-chip"
                        data-subj="{{ $subj }}">{{ $subj }}</button>
                @endforeach
            </div>
        </div>

        {{-- 1. KELOMPOK MATERI BERDASARKAN PAKET AKTIF YANG DIBELI --}}
        @foreach ($purchasedPackages as $pkg)
            <section class="mt-pkg-section" data-pkg-group="pkg-{{ $pkg->package_id }}">
                <header class="mt-pkg-header">
                    <div class="mt-pkg-info">
                        <div class="mt-pkg-badges">
                            <span class="mt-pkg-badge-owned">✅ Paket Aktif</span>
                            @if (!empty($pkg->badge_text))
                                <span class="mt-pkg-badge-sub">{{ $pkg->badge_text }}</span>
                            @endif
                            <span class="mt-pkg-exp">⏳ {{ $pkg->expires_label }}</span>
                        </div>
                        <h3 class="mt-pkg-title">📦 {{ $pkg->package_name }}</h3>
                        <p class="mt-pkg-meta">
                            {{ $pkg->video_count }} Video Pembelajaran • {{ $pkg->pdf_count }} Modul PDF
                        </p>
                    </div>

                    <div class="mt-pkg-progress">
                        <div class="mt-pkg-prog-head">
                            <span>Progres Paket</span>
                            <strong>{{ $pkg->avg_progress }}%</strong>
                        </div>
                        <div class="fp-progress-bg">
                            <div class="fp-progress-fill fp-fill-unggul" style="width: {{ $pkg->avg_progress }}%"></div>
                        </div>
                    </div>
                </header>

                <div class="mt-grid">
                    @foreach ($pkg->materials as $mat)
                        @php
                            $isPdf = in_array($mat->type, ['pdf', 'text'], true);
                            $filterType = $isPdf ? 'pdf' : 'video';
                        @endphp
                        <article class="mt-card {{ $isPdf ? 'is-pdf' : 'is-video' }}" data-id="{{ $mat->id }}"
                            data-type="{{ $filterType }}" data-subj="{{ $mat->subject_name }}"
                            data-search="{{ strtolower($mat->title . ' ' . $mat->subject_name . ' ' . ($mat->topic_name ?? '') . ' ' . ($mat->instructor_name ?? '') . ' ' . $pkg->package_name) }}">
                            <div>
                                <div class="mt-thumb {{ $isPdf ? 'thumb-pdf' : 'thumb-video' }}">
                                    <div class="mt-play">{{ $isPdf ? '📄' : '▶' }}</div>
                                    <span class="mt-type-pill">{{ $isPdf ? 'MODUL PDF' : 'VIDEO HD' }}</span>
                                    <span class="mt-dur">
                                        {{ $isPdf ? 'Baca di Layar' : $mat->duration_minutes . ' Menit' }}
                                    </span>
                                    @if ($mat->is_free_preview)
                                        <span class="mt-free">Gratis Preview</span>
                                    @endif
                                </div>

                                <div class="mt-tags-row">
                                    <span class="fp-tag">{{ $mat->subject_name }}</span>
                                    @if (!empty($mat->topic_name))
                                        <span class="mt-topic-chip">{{ $mat->topic_name }}</span>
                                    @endif
                                </div>

                                <h4 class="mt-title">{{ $mat->title }}</h4>
                                <p class="mt-mentor">👨‍🏫 {{ $mat->instructor_name ?? 'Mentor Forecasting Academy' }}</p>
                            </div>

                            <div class="mt-card-foot">
                                <div class="mt-prog">
                                    <div class="mt-prog-lbl">
                                        <span>{{ $isPdf ? 'Status Baca' : 'Progres Tontonan' }}</span>
                                        <strong class="js-card-prog-val">{{ $mat->progress_percent }}%</strong>
                                    </div>
                                    <div class="fp-progress-bg">
                                        <div class="fp-progress-fill fp-fill-unggul js-card-prog-bar"
                                            style="width: {{ $mat->progress_percent }}%"></div>
                                    </div>
                                </div>

                                <button type="button"
                                    class="fp-btn {{ $isPdf ? 'fp-btn-outline' : 'fp-btn-primary' }} fp-btn-block js-open-material"
                                    data-access-url="{{ route('dashboard.materials.access', $mat->id) }}"
                                    data-material-id="{{ $mat->id }}">
                                    {{ $isPdf ? '📖 Buka Modul PDF' : '▶ Putar Video Materi' }}
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach

        {{-- 2. KELOMPOK MATERI GRATIS (FREE PREVIEW) --}}
        @if ($freeMaterials->isNotEmpty())
            <section class="mt-pkg-section is-free-section" data-pkg-group="pkg-free">
                <header class="mt-pkg-header">
                    <div class="mt-pkg-info">
                        <div class="mt-pkg-badges">
                            <span class="mt-pkg-badge-free">🎁 Akses Terbuka</span>
                        </div>
                        <h3 class="mt-pkg-title">✨ Materi Gratis &amp; Preview Pembelajaran</h3>
                        <p class="mt-pkg-meta">
                            {{ $freeMaterials->count() }} materi pilihan yang dapat diakses gratis sebelum berlangganan
                            paket penuh.
                        </p>
                    </div>
                </header>

                <div class="mt-grid">
                    @foreach ($freeMaterials as $mat)
                        @php
                            $isPdf = in_array($mat->type, ['pdf', 'text'], true);
                            $filterType = $isPdf ? 'pdf' : 'video';
                        @endphp
                        <article class="mt-card {{ $isPdf ? 'is-pdf' : 'is-video' }}" data-id="{{ $mat->id }}"
                            data-type="{{ $filterType }}" data-subj="{{ $mat->subject_name }}"
                            data-search="{{ strtolower($mat->title . ' ' . $mat->subject_name . ' ' . ($mat->topic_name ?? '') . ' ' . ($mat->instructor_name ?? '') . ' gratis free preview') }}">
                            <div>
                                <div class="mt-thumb {{ $isPdf ? 'thumb-pdf' : 'thumb-video' }}">
                                    <div class="mt-play">{{ $isPdf ? '📄' : '▶' }}</div>
                                    <span class="mt-type-pill">{{ $isPdf ? 'MODUL PDF' : 'VIDEO HD' }}</span>
                                    <span class="mt-dur">
                                        {{ $isPdf ? 'Baca di Layar' : $mat->duration_minutes . ' Menit' }}
                                    </span>
                                    <span class="mt-free">Gratis Preview</span>
                                </div>

                                <div class="mt-tags-row">
                                    <span class="fp-tag">{{ $mat->subject_name }}</span>
                                    @if (!empty($mat->topic_name))
                                        <span class="mt-topic-chip">{{ $mat->topic_name }}</span>
                                    @endif
                                </div>

                                <h4 class="mt-title">{{ $mat->title }}</h4>
                                <p class="mt-mentor">👨‍🏫 {{ $mat->instructor_name ?? 'Mentor Forecasting Academy' }}</p>
                            </div>

                            <div class="mt-card-foot">
                                <div class="mt-prog">
                                    <div class="mt-prog-lbl">
                                        <span>{{ $isPdf ? 'Status Baca' : 'Progres Tontonan' }}</span>
                                        <strong class="js-card-prog-val">{{ $mat->progress_percent }}%</strong>
                                    </div>
                                    <div class="fp-progress-bg">
                                        <div class="fp-progress-fill fp-fill-unggul js-card-prog-bar"
                                            style="width: {{ $mat->progress_percent }}%"></div>
                                    </div>
                                </div>

                                <button type="button"
                                    class="fp-btn {{ $isPdf ? 'fp-btn-outline' : 'fp-btn-primary' }} fp-btn-block js-open-material"
                                    data-access-url="{{ route('dashboard.materials.access', $mat->id) }}"
                                    data-material-id="{{ $mat->id }}">
                                    {{ $isPdf ? '📖 Buka Modul Gratis' : '▶ Putar Video Gratis' }}
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="fp-card mt-no-filter-result" id="mt-empty-filter" style="display: none;">
            <div class="fp-empty">
                <div class="fp-empty-ic">🔎</div>
                <h4>Materi Tidak Ditemukan</h4>
                <p>Coba ubah kata kunci pencarian atau pilih filter mata uji lainnya.</p>
            </div>
        </div>
    @else
        <div class="fp-card">
            <div class="fp-empty">
                <div class="fp-empty-ic">🔒</div>
                <h4>Belum Ada Paket Materi Aktif</h4>
                <p>Aktifkan paket belajar terlebih dahulu untuk membuka akses penuh ke seluruh video pembahasan dan modul
                    PDF eksklusif.</p>
                <a href="{{ route('dashboard.packages') }}" class="fp-btn fp-btn-primary" style="margin-top: 12px;">
                    🛒 Lihat Katalog Paket Belajar
                </a>
            </div>
        </div>
    @endif

    {{-- =====================================================================
         MODAL PLAYER VIDEO & PDF TERPROTEKSI (FULLSCREEN + ANTI-DOWNLOAD + WATERMARK)
         ===================================================================== --}}
    <div class="mt-viewer-backdrop" id="mt-secure-modal" aria-hidden="true">
        <div class="mt-viewer-dialog" id="mt-viewer-dialog">
            <div class="mt-viewer-topbar">
                <div class="mt-viewer-heading">
                    <span class="mt-viewer-badge" id="mt-v-badge">MATERI</span>
                    <div class="mt-viewer-title-wrap">
                        <h3 id="mt-v-title">Memuat Materi...</h3>
                        <small id="mt-v-sub">Konten dilindungi hak cipta Forecasting Academy</small>
                    </div>
                </div>

                <div class="mt-viewer-actions">
                    <button type="button" class="mt-act-btn" id="mt-btn-fullscreen" title="Perbesar Layar Penuh">
                        ⛶ <span class="mt-act-lbl">Layar Penuh</span>
                    </button>
                    <button type="button" class="mt-act-btn is-close" id="mt-btn-close" title="Tutup">
                        ✕
                    </button>
                </div>
            </div>

            {{-- Area Stage yang Masuk ke Mode Fullscreen --}}
            <div class="mt-viewer-stage" id="mt-viewer-stage">
                {{-- Loader --}}
                <div class="mt-stage-loader" id="mt-stage-loader">
                    <div class="mt-spinner"></div>
                    <p>Memverifikasi hak akses &amp; menyiapkan konten terproteksi...</p>
                </div>

                {{-- Kontainer Media (Video / Embed / PDF Canvas) --}}
                <div class="mt-media-mount" id="mt-media-mount"></div>

                {{-- Watermark Identitas Peserta Bergerak Dinamis --}}
                <div class="mt-watermark-layer" id="mt-watermark-layer" aria-hidden="true">
                    <div class="mt-watermark-tag" id="mt-watermark-tag"></div>
                </div>

                {{-- Tirai Hitam Anti-Screenshot / Pindah Tab / Gestur Layar --}}
                <div class="mt-privacy-curtain" id="mt-privacy-curtain">
                    <div class="mt-curtain-box">
                        <div class="mt-curtain-ic">🛡️</div>
                        <h4>Layar Dilindungi</h4>
                        <p id="mt-curtain-msg">Konten disembunyikan sementara karena terdeteksi perpindahan jendela atau
                            upaya tangkapan/rekam layar.</p>
                        <button type="button" class="fp-btn fp-btn-primary" id="mt-btn-resume">
                            Lanjutkan Belajar
                        </button>
                    </div>
                </div>
            </div>

            {{-- Toolbar Khusus PDF (Muncul hanya saat membuka PDF) --}}
            <div class="mt-pdf-toolbar" id="mt-pdf-toolbar" style="display: none;">
                <div class="mt-pdf-nav">
                    <button type="button" class="mt-tool-btn" id="mt-pdf-prev">◀ Prev</button>
                    <span class="mt-pdf-page-ind">
                        Hal <strong id="mt-pdf-curr">1</strong> / <span id="mt-pdf-total">1</span>
                    </span>
                    <button type="button" class="mt-tool-btn" id="mt-pdf-next">Next ▶</button>
                </div>
                <div class="mt-pdf-zoom">
                    <button type="button" class="mt-tool-btn" id="mt-pdf-zoom-out">－</button>
                    <span id="mt-pdf-zoom-lbl">100%</span>
                    <button type="button" class="mt-tool-btn" id="mt-pdf-zoom-in">＋</button>
                </div>
            </div>

            <div class="mt-viewer-footer">
                <span class="mt-sec-notice">🔒 Dilindungi Watermark Digital • Dilarang mengunduh, menyalin, atau merekam
                    ulang</span>
                <button type="button" class="mt-done-btn" id="mt-btn-mark-done">
                    ✓ Tandai Selesai
                </button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    {{-- PDF.js untuk merender PDF ke Canvas tanpa tombol Download/Print bawaan browser --}}
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js" crossorigin="anonymous"
        referrerpolicy="no-referrer"></script>
    <script>
        window.MT_CONFIG = {
            csrfToken: @json(csrf_token()),
            pdfWorkerSrc: 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js'
        };
    </script>
    <script src="{{ asset('assets-dashboard/js/pages/materials.js') }}"></script>
@endpush

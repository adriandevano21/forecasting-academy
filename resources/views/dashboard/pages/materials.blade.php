@extends('dashboard.layouts.frame-peserta')

@section('title', 'Video Materi & Modul')
@section('breadcrumb', 'Video Materi')
@section('page_title', '🎬 Video Materi & Modul')
@section('show_search', true)
@section('search_placeholder', 'Cari judul materi / mentor...')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/materials.css') }}">
@endpush

@section('content')
    <div class="fp-section-head">
        <span class="fp-section-tag">Learning Management System</span>
        <h2>Video Pembelajaran &amp; Modul Trik Cepat</h2>
        <p>Dipandu langsung oleh mentor statistika STIS dan praktisi psikotes.</p>
    </div>

    <div class="fp-filter-bar" id="mat-filters">
        <button type="button" class="fp-filter-chip active" data-subj="all">Semua Mata Uji
            ({{ $materials->count() }})</button>
        @foreach ($subjectsList as $subj)
            <button type="button" class="fp-filter-chip" data-subj="{{ $subj }}">{{ $subj }}</button>
        @endforeach
    </div>

    <div class="mt-grid">
        @forelse ($materials as $mat)
            <article class="mt-card" data-subj="{{ $mat->subject_name }}"
                data-search="{{ strtolower($mat->title . ' ' . $mat->subject_name . ' ' . ($mat->instructor_name ?? '')) }}">
                <div>
                    <div class="mt-thumb">
                        <div class="mt-play">▶</div>
                        <span class="mt-dur">{{ $mat->duration_minutes }} Menit</span>
                        @if ($mat->is_free_preview)
                            <span class="mt-free">Gratis Preview</span>
                        @endif
                    </div>
                    <span class="fp-tag">{{ $mat->subject_name }}</span>
                    <h3 class="mt-title">{{ $mat->title }}</h3>
                    <p class="mt-mentor">👨‍🏫 {{ $mat->instructor_name ?? 'Mentor Forecasting Academy' }}</p>
                </div>

                <div>
                    <div class="mt-prog">
                        <div class="mt-prog-lbl">
                            <span>Progres Tontonan</span>
                            <strong>{{ $mat->progress_percent }}%</strong>
                        </div>
                        <div class="fp-progress-bg">
                            <div class="fp-progress-fill fp-fill-unggul" style="width: {{ $mat->progress_percent }}%">
                            </div>
                        </div>
                    </div>
                    <button type="button" class="fp-btn fp-btn-outline fp-btn-block js-play-video"
                        data-title="{{ $mat->title }}" data-url="{{ $mat->content_url ?? '' }}">
                        ▶ Putar Video Materi
                    </button>
                </div>
            </article>
        @empty
            <div class="fp-card" style="grid-column: 1/-1;">
                <div class="fp-empty">
                    <div class="fp-empty-ic">🎬</div>
                    <h4>Belum Ada Video Materi</h4>
                    <p>Materi pembelajaran sedang disiapkan oleh mentor.</p>
                </div>
            </div>
        @endforelse
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/js/pages/materials.js') }}"></script>
@endpush

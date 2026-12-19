@extends('admin.frame-admin')

@section('title', 'Ringkasan & Alur Kerja')
@section('breadcrumb', 'Ringkasan')
@section('page_title', 'Ringkasan & Alur Manajemen')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/admin/css/features/overview.css') }}">
@endpush

@section('header_actions')
    <a href="{{ route('admin.tryouts.index', ['create' => 1]) }}" class="btn-primary">+ Tryout Baru</a>
@endsection

@section('content')
    <div class="kpi-grid">
        <a href="{{ route('admin.tryouts.index') }}" class="kpi-card">
            <div class="kpi-icon bg-blue">🗂️</div>
            <div><small>Master Paket Tryout</small>
                <h3>{{ $summary['tryouts'] }} Paket</h3>
            </div>
        </a>
        <a href="{{ route('admin.questions.index') }}" class="kpi-card">
            <div class="kpi-icon bg-amber">❓</div>
            <div><small>Total Bank Soal</small>
                <h3>{{ $summary['totalQuestions'] }} Butir</h3>
            </div>
        </a>
        <a href="{{ route('admin.packages.index') }}" class="kpi-card">
            <div class="kpi-icon bg-emerald">📦</div>
            <div><small>Paket Bundling Dijual</small>
                <h3>{{ $summary['packages'] }} Katalog</h3>
            </div>
        </a>
        <a href="{{ route('admin.transactions.index') }}" class="kpi-card">
            <div class="kpi-icon bg-rose">💰</div>
            <div><small>Pendapatan ({{ $summary['paidTrx'] }} Lunas)</small>
                <h3>Rp {{ number_format($summary['revenue'], 0, ',', '.') }}</h3>
            </div>
        </a>
    </div>

    <div class="adm-card mb-14">
        <div class="adm-card-head">
            <div>
                <h3>🚀 Alur Kerja Terpadu Forecasting Academy</h3>
                <p>Klik langkah di bawah untuk langsung menuju halaman manajemen masing-masing fitur.</p>
            </div>
        </div>
        <div class="workflow-steps">
            <a href="{{ route('admin.curriculum.index') }}" class="wf-step">
                <span class="wf-num">Langkah 1</span>
                <h4>Kategori, Bab & Sub-Bab</h4>
                <p>Susun mata uji (TWK/TIU/TKP/MTK/PSIKOTES), Bab, dan Sub-Bab.</p>
            </a>
            <a href="{{ route('admin.questions.index') }}" class="wf-step">
                <span class="wf-num">Langkah 2</span>
                <h4>Bank Soal Terpusat</h4>
                <p>Input soal beserta Kategori, Bab, Sub-Bab, gambar, & opsi A–E.</p>
            </a>
            <a href="{{ route('admin.tryouts.index') }}" class="wf-step">
                <span class="wf-num">Langkah 3</span>
                <h4>Aturan Kuota & Kolam Tryout</h4>
                <p>Atur Pool vs Kuota Tampil Acak (misal Pool 45 &rarr; Tampil 30 soal).</p>
            </a>
            <a href="{{ route('admin.packages.index') }}" class="wf-step">
                <span class="wf-num">Langkah 4</span>
                <h4>Rakit Paket Bundling</h4>
                <p>Centang Tryout, Video Materi, Modul PDF, & Mentor Private 1-on-1.</p>
            </a>
        </div>
    </div>

    <div class="adm-card">
        <div class="adm-card-head">
            <div>
                <h3>📋 Ringkasan Master Tryout & Kuota Kategori Aktif</h3>
                <p>Pantau rasio kolam soal (`available_pool_count`) terhadap kuota tampil acak (`display_quota`).</p>
            </div>
            <a href="{{ route('admin.tryouts.index') }}" class="btn-outline">Kelola Semua Tryout &rarr;</a>
        </div>
        <div class="table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Paket Tryout</th>
                        <th>Aturan Urutan & Kuota Kategori</th>
                        <th>Pool &rarr; Tampil</th>
                        <th>Pintasan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tryouts as $to)
                        <tr>
                            <td><span class="badge-tag">{{ $to->code }}</span></td>
                            <td><strong>{{ $to->title }}</strong><br><small
                                    class="text-muted">{{ $to->program_name ?? 'Umum' }} • {{ $to->duration_minutes }}
                                    Menit</small></td>
                            <td>
                                <div class="ov-rule-wrap">
                                    @forelse ($to->category_rules as $rl)
                                        <span class="ov-rule-pill"><strong>#{{ $rl->sort_order }}
                                                {{ $rl->category }}:</strong>
                                            {{ $rl->available_pool_count }}&rarr;{{ $rl->display_quota }}
                                            (PG:{{ $rl->passing_grade }})
                                        </span>
                                    @empty
                                        <span class="text-muted">Belum diatur</span>
                                    @endforelse
                                </div>
                            </td>
                            <td><span class="toggle-btn on">Pool
                                    {{ $to->actual_questions_count }}/{{ $to->total_pool_questions }} • Tampil
                                    {{ $to->total_questions }}</span></td>
                            <td>
                                <a href="{{ route('admin.tryouts.index', ['edit' => $to->id]) }}"
                                    class="btn-xs btn-edit">⚙️ Kuota</a>
                                <a href="{{ route('admin.questions.index', ['tryout_id' => $to->id]) }}"
                                    class="btn-xs btn-primary">Soal &rarr;</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/admin/js/features/overview.js') }}"></script>
@endpush

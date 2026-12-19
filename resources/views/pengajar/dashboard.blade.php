@extends('pengajar.frame-pengajar')

@section('title', 'Ringkasan Pengajar')
@section('page_title', 'Ringkasan Pengajar')
@section('page_subtitle', 'Selamat datang kembali, ' . ($instructor->name ?? 'Instruktur') . '. Berikut evaluasi terkini
    peserta.')

@section('topbar_actions')
    <a href="{{ route('pengajar.bank-soal') }}" class="pg-btn pg-btn-primary">
        <i class="fa-solid fa-pen-to-square"></i>
        <span>Kelola Soal</span>
    </a>
@endsection

@section('content')
    {{-- KPI CARDS --}}
    <section class="pg-kpi-grid">
        <div class="pg-kpi-card kpi-blue">
            <div class="pg-kpi-icon"><i class="fa-solid fa-user-graduate"></i></div>
            <div class="pg-kpi-body">
                <span class="pg-kpi-label">Total Siswa Terdaftar</span>
                <strong class="pg-kpi-value">{{ number_format($stats['total_students']) }}</strong>
                <small class="pg-kpi-note">{{ $stats['attempts_done'] }} sesi ujian selesai</small>
            </div>
        </div>

        <div class="pg-kpi-card kpi-cyan">
            <div class="pg-kpi-icon"><i class="fa-solid fa-award"></i></div>
            <div class="pg-kpi-body">
                <span class="pg-kpi-label">Rata-Rata Skor Tryout</span>
                <strong class="pg-kpi-value">{{ $stats['avg_score'] }}</strong>
                <small class="pg-kpi-note">Tingkat lulus: {{ $stats['pass_rate'] }}%</small>
            </div>
        </div>

        <div class="pg-kpi-card kpi-amber">
            <div class="pg-kpi-icon"><i class="fa-solid fa-layer-group"></i></div>
            <div class="pg-kpi-body">
                <span class="pg-kpi-label">Total Bank Soal</span>
                <strong class="pg-kpi-value">{{ number_format($stats['total_questions']) }}</strong>
                <small class="pg-kpi-note">Tersebar di {{ $stats['total_tryouts'] }} paket tryout</small>
            </div>
        </div>

        <div class="pg-kpi-card kpi-emerald">
            <div class="pg-kpi-icon"><i class="fa-solid fa-stopwatch"></i></div>
            <div class="pg-kpi-body">
                <span class="pg-kpi-label">Sedang Mengerjakan</span>
                <strong class="pg-kpi-value">{{ number_format($stats['attempts_ongoing']) }}</strong>
                <small class="pg-kpi-note">Sesi aktif saat ini (live)</small>
            </div>
        </div>
    </section>

    {{-- MAIN TWO-COLUMN OVERVIEW --}}
    <section class="pg-grid-2-1">
        {{-- Kolom Kiri: Sesi Tryout Siswa Terbaru --}}
        <div class="pg-card">
            <div class="pg-card-header">
                <div>
                    <h2 class="pg-card-title"><i class="fa-solid fa-clock-rotate-left text-blue"></i> Hasil Tryout Siswa
                        Terbaru</h2>
                    <p class="pg-card-desc">Klik tombol intip cepat atau buka analisis lengkap untuk mengecek jawaban siswa.
                    </p>
                </div>
                <a href="{{ route('pengajar.hasil-siswa') }}" class="pg-btn pg-btn-outline pg-btn-sm">
                    Lihat Semua <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>

            <div class="pg-table-wrap">
                <table class="pg-table">
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th>Paket Tryout</th>
                            <th>Skor</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentAttempts as $att)
                            <tr>
                                <td data-label="Siswa">
                                    <div class="pg-user-cell">
                                        <div class="pg-mini-avatar">{{ strtoupper(substr($att->student_name, 0, 1)) }}</div>
                                        <div>
                                            <strong class="pg-cell-main">{{ $att->student_name }}</strong>
                                            <small class="pg-cell-sub">{{ $att->student_email }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Paket Tryout">
                                    <span class="pg-badge badge-soft-blue">{{ $att->tryout_code ?? 'TO' }}</span>
                                    <div class="pg-cell-main mt-4">
                                        {{ \Illuminate\Support\Str::limit($att->tryout_title, 34) }}</div>
                                </td>
                                <td data-label="Skor">
                                    <strong class="pg-score-num">{{ $att->total_score }}</strong>
                                </td>
                                <td data-label="Status">
                                    @if (is_null($att->finished_at))
                                        <span class="pg-badge badge-amber"><i class="fa-solid fa-spinner fa-spin"></i>
                                            Berlangsung</span>
                                    @elseif ($att->is_passed)
                                        <span class="pg-badge badge-emerald"><i class="fa-solid fa-circle-check"></i> Lulus
                                            PG</span>
                                    @else
                                        <span class="pg-badge badge-rose"><i class="fa-solid fa-circle-xmark"></i> Belum
                                            Lulus</span>
                                    @endif
                                </td>
                                <td data-label="Aksi" class="text-right">
                                    <div class="pg-action-group">
                                        <button type="button" class="pg-btn pg-btn-soft-cyan pg-btn-xs"
                                            onclick="openQuickAttemptModal({{ $att->id }})" title="Preview Cepat">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                        <a href="{{ route('pengajar.hasil-siswa.detail', $att->id) }}"
                                            class="pg-btn pg-btn-primary pg-btn-xs">
                                            Cek Detail
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="pg-empty-cell">
                                    <i class="fa-regular fa-folder-open"></i> Belum ada data sesi tryout siswa.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Kolom Kanan: Distribusi Soal & Topik Perlu Perhatian --}}
        <div class="pg-stack">
            <div class="pg-card">
                <div class="pg-card-header">
                    <div>
                        <h2 class="pg-card-title"><i class="fa-solid fa-triangle-exclamation text-amber"></i> Topik Perlu
                            Pendalaman</h2>
                        <p class="pg-card-desc">Sub-materi dengan persentase akurasi terendah.</p>
                    </div>
                </div>

                <div class="pg-weak-list">
                    @forelse ($weakTopics as $wt)
                        <div class="pg-weak-item">
                            <div class="pg-weak-head">
                                <strong>{{ $wt->topic_name }}</strong>
                                <span
                                    class="pg-badge {{ $wt->avg_accuracy < 50 ? 'badge-rose' : ($wt->avg_accuracy < 75 ? 'badge-amber' : 'badge-emerald') }}">
                                    {{ $wt->avg_accuracy }}% Akurasi
                                </span>
                            </div>
                            <div class="pg-weak-meta">
                                <span>{{ $wt->subject_name ?? 'Umum' }}</span>
                                <span>• {{ $wt->weak_count }} siswa lemah • {{ $wt->avg_speed }} dtk/soal</span>
                            </div>
                            <div class="pg-progress-track">
                                <div class="pg-progress-fill {{ $wt->avg_accuracy < 50 ? 'fill-rose' : ($wt->avg_accuracy < 75 ? 'fill-amber' : 'fill-emerald') }}"
                                    style="width: {{ min(100, max(5, $wt->avg_accuracy)) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <div class="pg-empty-mini">Belum ada data diagnostic kompetensi siswa.</div>
                    @endforelse
                </div>
            </div>

            <div class="pg-card">
                <div class="pg-card-header">
                    <div>
                        <h2 class="pg-card-title"><i class="fa-solid fa-cubes text-cyan"></i> Sebaran Bank Soal</h2>
                        <p class="pg-card-desc">Jumlah soal aktif per kategori uji.</p>
                    </div>
                </div>

                <div class="pg-cat-chips">
                    @foreach ($questionDistribution as $qd)
                        <a href="{{ route('pengajar.bank-soal', ['category' => $qd->category]) }}"
                            class="pg-cat-stat-card">
                            <span class="pg-cat-badge cat-{{ strtolower($qd->category) }}">{{ $qd->category }}</span>
                            <strong>{{ $qd->total }} Soal</strong>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endsection

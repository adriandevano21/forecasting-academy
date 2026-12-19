@extends('pengajar.frame-pengajar')

@section('title', 'Cek Hasil Semua Siswa')
@section('page_title', 'Hasil Tryout & Evaluasi Siswa')
@section('page_subtitle', 'Pantau skor, status kelulusan passing grade, kecepatan pengerjaan, dan rapor kompetensi
    seluruh siswa.')

@section('content')
    {{-- RINGKASAN FILTER --}}
    <section class="pg-mini-stats">
        <div class="pg-mini-stat">
            <span>Total Sesi</span>
            <strong>{{ $summary['total'] }}</strong>
        </div>
        <div class="pg-mini-stat stat-emerald">
            <span>Lulus Passing Grade</span>
            <strong>{{ $summary['passed'] }}</strong>
        </div>
        <div class="pg-mini-stat stat-rose">
            <span>Belum Lulus</span>
            <strong>{{ $summary['failed'] }}</strong>
        </div>
        <div class="pg-mini-stat stat-amber">
            <span>Sedang Ujian</span>
            <strong>{{ $summary['ongoing'] }}</strong>
        </div>
        <div class="pg-mini-stat stat-blue">
            <span>Rata-Rata Skor</span>
            <strong>{{ $summary['avg'] }}</strong>
        </div>
    </section>

    {{-- PANEL FILTER DENGAN SELECT2 --}}
    <section class="pg-card mb-20">
        <form action="{{ route('pengajar.hasil-siswa') }}" method="GET" class="pg-filter-form">
            <input type="hidden" name="view" value="{{ $activeSubTab }}">

            <div class="pg-filter-grid">
                <div class="pg-field">
                    <label class="pg-label">Pilih Siswa</label>
                    <select name="student_id" class="pg-select2" data-placeholder="Semua Siswa">
                        <option value="all" {{ $filterStudent === 'all' ? 'selected' : '' }}>Semua Siswa
                            ({{ $students->count() }})</option>
                        @foreach ($students as $st)
                            <option value="{{ $st->id }}"
                                {{ (string) $filterStudent === (string) $st->id ? 'selected' : '' }}>
                                {{ $st->name }} — {{ $st->email }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="pg-field">
                    <label class="pg-label">Paket Tryout</label>
                    <select name="tryout_id" class="pg-select2" data-placeholder="Semua Tryout">
                        <option value="all" {{ $filterTryout === 'all' ? 'selected' : '' }}>Semua Paket Tryout</option>
                        @foreach ($tryouts as $to)
                            <option value="{{ $to->id }}"
                                {{ (string) $filterTryout === (string) $to->id ? 'selected' : '' }}>
                                [{{ $to->code ?? 'TO' }}] {{ $to->title }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="pg-field">
                    <label class="pg-label">Status Sesi</label>
                    <select name="status" class="pg-select2" data-placeholder="Semua Status">
                        <option value="all" {{ $filterStatus === 'all' ? 'selected' : '' }}>Semua Status</option>
                        <option value="passed" {{ $filterStatus === 'passed' ? 'selected' : '' }}>Lulus Passing Grade
                        </option>
                        <option value="failed" {{ $filterStatus === 'failed' ? 'selected' : '' }}>Belum Lulus</option>
                        <option value="ongoing" {{ $filterStatus === 'ongoing' ? 'selected' : '' }}>Sedang Mengerjakan
                        </option>
                    </select>
                </div>

                <div class="pg-field">
                    <label class="pg-label">Cari Cepat</label>
                    <div class="pg-search-input">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" name="q" value="{{ $search }}"
                            placeholder="Nama siswa / judul tryout..." class="pg-input">
                    </div>
                </div>
            </div>

            <div class="pg-filter-actions">
                <button type="submit" class="pg-btn pg-btn-primary">
                    <i class="fa-solid fa-filter"></i> Terapkan Filter
                </button>
                <a href="{{ route('pengajar.hasil-siswa') }}" class="pg-btn pg-btn-outline">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </a>
            </div>
        </form>
    </section>

    {{-- TAB SWITCHER: RIWAYAT TRYOUT VS RAPOR KOMPETENSI --}}
    <div class="pg-tabs-bar">
        <a href="{{ route('pengajar.hasil-siswa', array_merge(request()->query(), ['view' => 'attempts'])) }}"
            class="pg-tab-btn {{ $activeSubTab === 'attempts' ? 'active' : '' }}">
            <i class="fa-solid fa-list-check"></i> Riwayat Hasil Tryout ({{ $attempts->count() }})
        </a>
        <a href="{{ route('pengajar.hasil-siswa', array_merge(request()->query(), ['view' => 'diagnostics'])) }}"
            class="pg-tab-btn {{ $activeSubTab === 'diagnostics' ? 'active' : '' }}">
            <i class="fa-solid fa-radar"></i> Rapor Competency Diagnostics ({{ $diagnostics->count() }})
        </a>
    </div>

    @if ($activeSubTab === 'attempts')
        {{-- TABEL HASIL TRYOUT SEMUA SISWA --}}
        <section class="pg-card">
            <div class="pg-table-wrap">
                <table class="pg-table">
                    <thead>
                        <tr>
                            <th>Peserta</th>
                            <th>Paket Tryout</th>
                            <th>Waktu Pengerjaan</th>
                            <th>Progres & Perilaku</th>
                            <th>Skor Akhir</th>
                            <th>Status</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($attempts as $att)
                            <tr>
                                <td data-label="Peserta">
                                    <div class="pg-user-cell">
                                        <div class="pg-mini-avatar">{{ strtoupper(substr($att->student_name, 0, 1)) }}
                                        </div>
                                        <div>
                                            <strong class="pg-cell-main">{{ $att->student_name }}</strong>
                                            <small class="pg-cell-sub">{{ $att->student_email }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Paket Tryout">
                                    <span
                                        class="pg-badge badge-soft-blue">{{ $att->tryout_code ?? 'TO-' . $att->tryout_id }}</span>
                                    <div class="pg-cell-main mt-4">{{ $att->tryout_title }}</div>
                                </td>
                                <td data-label="Waktu">
                                    <div class="pg-cell-main">
                                        {{ \Carbon\Carbon::parse($att->started_at)->format('d M Y, H:i') }}</div>
                                    <small class="pg-cell-sub">
                                        Durasi tercatat: {{ round($att->total_time_seconds / 60, 1) }} menit
                                    </small>
                                </td>
                                <td data-label="Progres">
                                    <div class="pg-cell-main">{{ $att->answered_count }} /
                                        {{ $att->tryout_total_questions }} dijawab</div>
                                    @if ($att->doubtful_count > 0)
                                        <small class="text-amber"><i class="fa-solid fa-flag"></i>
                                            {{ $att->doubtful_count }} ragu-ragu</small>
                                    @else
                                        <small class="pg-cell-sub">Tidak ada tanda ragu</small>
                                    @endif
                                </td>
                                <td data-label="Skor Akhir">
                                    <span class="pg-score-pill">{{ $att->total_score }}</span>
                                </td>
                                <td data-label="Status">
                                    @if ($att->is_ongoing)
                                        <span class="pg-badge badge-amber"><i class="fa-solid fa-spinner fa-spin"></i>
                                            Berlangsung</span>
                                    @elseif ($att->is_passed)
                                        <span class="pg-badge badge-emerald"><i class="fa-solid fa-check"></i> Lulus</span>
                                    @else
                                        <span class="pg-badge badge-rose"><i class="fa-solid fa-xmark"></i> Belum
                                            Lulus</span>
                                    @endif
                                </td>
                                <td data-label="Aksi" class="text-right">
                                    <div class="pg-action-group">
                                        <button type="button" class="pg-btn pg-btn-soft-cyan pg-btn-xs"
                                            onclick="openQuickAttemptModal({{ $att->id }})">
                                            <i class="fa-solid fa-bolt"></i> Intip
                                        </button>
                                        <a href="{{ route('pengajar.hasil-siswa.detail', $att->id) }}"
                                            class="pg-btn pg-btn-primary pg-btn-xs">
                                            <i class="fa-solid fa-magnifying-glass-chart"></i> Detail
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="pg-empty-cell">
                                    <i class="fa-regular fa-face-meh-blank"></i> Tidak ditemukan hasil tryout siswa sesuai
                                    filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        {{-- TABEL RAPOR COMPETENCY DIAGNOSTICS --}}
        <section class="pg-card">
            <div class="pg-table-wrap">
                <table class="pg-table">
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th>Topik / Sub-Bab</th>
                            <th>Benar / Total</th>
                            <th>Akurasi</th>
                            <th>Rata-Rata Kecepatan</th>
                            <th>Status Kompetensi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($diagnostics as $dg)
                            <tr>
                                <td data-label="Siswa">
                                    <strong class="pg-cell-main">{{ $dg->student_name }}</strong>
                                    <small class="pg-cell-sub">{{ $dg->student_email }}</small>
                                </td>
                                <td data-label="Topik">
                                    <span
                                        class="pg-cat-badge cat-{{ strtolower($dg->category ?? ($dg->subject_code ?? 'tiu')) }}">
                                        {{ strtoupper($dg->category ?? ($dg->subject_code ?? 'UMUM')) }}
                                    </span>
                                    <div class="pg-cell-main mt-4">{{ $dg->topic_name }}</div>
                                    <small class="pg-cell-sub">{{ $dg->chapter ?? $dg->subject_name }}</small>
                                </td>
                                <td data-label="Benar / Total">
                                    <strong>{{ $dg->total_correct }}</strong> / {{ $dg->total_answered }} soal
                                </td>
                                <td data-label="Akurasi">
                                    <div class="pg-cell-main">{{ round($dg->accuracy_percentage, 1) }}%</div>
                                    <div class="pg-progress-track mt-4" style="max-width:120px;">
                                        <div class="pg-progress-fill {{ $dg->status_label === 'Unggul' ? 'fill-emerald' : ($dg->status_label === 'Cukup' ? 'fill-amber' : 'fill-rose') }}"
                                            style="width: {{ min(100, $dg->accuracy_percentage) }}%"></div>
                                    </div>
                                </td>
                                <td data-label="Kecepatan">
                                    <strong>{{ round($dg->avg_time_seconds) }} dtk</strong> / soal
                                </td>
                                <td data-label="Status">
                                    @if ($dg->status_label === 'Unggul')
                                        <span class="pg-badge badge-emerald">Unggul</span>
                                    @elseif ($dg->status_label === 'Cukup')
                                        <span class="pg-badge badge-amber">Cukup</span>
                                    @else
                                        <span class="pg-badge badge-rose">Lemah</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="pg-empty-cell">Belum ada data rapor kompetensi untuk filter ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection

@extends('dashboard.layouts.frame-peserta')

@section('title', 'Lab Tes Psikologi')
@section('breadcrumb', 'Lab Psikotes')
@section('page_title', '🧠 Laboratorium Tes Psikologi')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets-dashboard/css/pages/psikotes.css') }}">
@endpush

@section('content')
    <div class="fp-section-head">
        <span class="fp-section-tag">Simulasi Non-Kognitif</span>
        <h2>Laboratorium Tes Psikologi Interaktif</h2>
        <p>Latih kecepatan hitung, konsistensi grafik kerja, refleks klasifikasi, serta daya ingat visual denah.</p>
    </div>

    <div class="ps-grid">
        <article class="ps-card">
            <div>
                <div class="ps-ic ps-blue">🧮</div>
                <span class="fp-tag">Ketelitian &amp; Grafik Kerja</span>
                <h3>Tes Koran (Pauli / Kraepelin)</h3>
                <p>Simulasi penjumlahan deret angka vertikal dengan perpindahan kolom otomatis untuk mengukur kecepatan dan
                    daya tahan kerja.</p>
                <div class="ps-meta">
                    <span>⏱️ Durasi: 15 Menit</span>
                    <span>📊 Output: Grafik Konsistensi</span>
                </div>
            </div>
            <button type="button" class="fp-btn fp-btn-primary fp-btn-block js-psiko-start"
                data-title="Simulator Tes Koran (Pauli/Kraepelin)"
                data-msg="Siapkan fokus Anda. Jumlahkan dua angka berdekatan dan ketik digit satuannya secara cepat sebelum kolom berpindah otomatis.">
                🚀 Mulai Tes Koran
            </button>
        </article>

        <article class="ps-card">
            <div>
                <div class="ps-ic ps-amber">⚡</div>
                <span class="fp-tag">Fokus &amp; Refleks Cepat</span>
                <h3>Tes Ganjil Genap Cepat</h3>
                <p>Uji refleks kognitif dan akurasi klasifikasi kombinasi angka ganjil-genap dalam tekanan hitung mundur per
                    detik.</p>
                <div class="ps-meta">
                    <span>⏱️ Durasi: 5 Menit</span>
                    <span>🎯 Output: Skor Refleks</span>
                </div>
            </div>
            <button type="button" class="fp-btn fp-btn-primary fp-btn-block js-psiko-start"
                data-title="Simulator Ganjil Genap Cepat"
                data-msg="Tekan tombol Ganjil atau Genap secepat mungkin sesuai kombinasi angka yang muncul di layar.">
                ⚡ Mulai Ganjil Genap
            </button>
        </article>

        <article class="ps-card">
            <div>
                <div class="ps-ic ps-emerald">🗺️</div>
                <span class="fp-tag">Memorisasi 2 Fase</span>
                <h3>Tes Hafal Denah &amp; Arah</h3>
                <p>Fase 1 menghafal letak gedung pada peta, lalu Fase 2 peta disembunyikan otomatis saat Anda menjawab
                    pertanyaan arah lokasi.</p>
                <div class="ps-meta">
                    <span>⏱️ Durasi: 2 Fase</span>
                    <span>🧭 Output: Akurasi Spasial</span>
                </div>
            </div>
            <button type="button" class="fp-btn fp-btn-primary fp-btn-block js-psiko-start"
                data-title="Simulator 2 Fase: Hafal Denah"
                data-msg="Fase 1 memberi Anda waktu 120 detik untuk menghafal denah gedung sebelum pertanyaan navigasi dimulai.">
                🗺️ Mulai Hafal Denah
            </button>
        </article>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets-dashboard/js/pages/psikotes.js') }}"></script>
@endpush

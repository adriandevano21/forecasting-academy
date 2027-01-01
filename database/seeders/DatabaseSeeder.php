<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();
        $defaultPassword = Hash::make('password123');

        // =====================================================================
        // 1. USERS (Admin, Pengajar / Mentor & Peserta)
        // =====================================================================
        $adminId = DB::table('users')->insertGetId([
            'name'       => 'Admin Forecasting Academy',
            'email'      => 'admin@forecasting-ac.com',
            'google_id'  => null,
            'avatar'     => null,
            'password'   => $defaultPassword,
            'role'       => 'admin',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $mentorTiuId = DB::table('users')->insertGetId([
            'name'       => 'Mentor TIU Numerik (Pengajar 1)',
            'email'      => 'pengajar@gmail.com',
            'google_id'  => null,
            'avatar'     => null,
            'password'   => $defaultPassword,
            'role'       => 'instructor',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $mentorDeretId = DB::table('users')->insertGetId([
            'name'       => 'Mentor TIU Logika & Deret',
            'email'      => 'mentor.tiu@forecasting-ac.com',
            'google_id'  => null,
            'avatar'     => null,
            'password'   => $defaultPassword,
            'role'       => 'instructor',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $mentorTwkId = DB::table('users')->insertGetId([
            'name'       => 'Mentor TWK & TKP',
            'email'      => 'mentor.twk@forecasting-ac.com',
            'google_id'  => null,
            'avatar'     => null,
            'password'   => $defaultPassword,
            'role'       => 'instructor',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $studentId = DB::table('users')->insertGetId([
            'name'       => 'Siswa Demo FAC',
            'email'      => 'siswa@gmail.com',
            'google_id'  => '100987654321098765432',
            'avatar'     => null,
            'password'   => $defaultPassword,
            'role'       => 'student',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $student2Id = DB::table('users')->insertGetId([
            'name'       => 'Murid Simulasi SKD',
            'email'      => 'murid@gmail.com',
            'google_id'  => null,
            'avatar'     => null,
            'password'   => $defaultPassword,
            'role'       => 'student',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // =====================================================================
        // 2. CMS BERANDA: SITE SETTINGS, LANDING MENUS & LANDING FEATURES
        // =====================================================================
        DB::table('site_settings')->insert([
            [
                'key'          => 'brand_name',
                'group'        => 'general',
                'label'        => 'Nama Brand Utama',
                'type'         => 'text',
                'value'        => 'Forecasting',
                'is_displayed' => true,
                'sort_order'   => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'brand_subname',
                'group'        => 'general',
                'label'        => 'Sub Nama Brand',
                'type'         => 'text',
                'value'        => 'Academy',
                'is_displayed' => true,
                'sort_order'   => 2,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'hero_badge',
                'group'        => 'hero',
                'label'        => 'Badge Atas Hero',
                'type'         => 'text',
                'value'        => 'Platform E-Learning & Smart CBT',
                'is_displayed' => true,
                'sort_order'   => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'hero_title',
                'group'        => 'hero',
                'label'        => 'Judul Utama Hero',
                'type'         => 'text',
                'value'        => 'Taklukkan SKD CPNS & Kedinasan Berbasis Data Diagnostik',
                'is_displayed' => true,
                'sort_order'   => 2,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'hero_subtitle',
                'group'        => 'hero',
                'label'        => 'Subjudul Hero',
                'type'         => 'text',
                'value'        => 'Latihan CAT berbasis pemetaan kompetensi per Bab & Sub-Bab, pelacakan waktu per soal, dan pendampingan intensif bersama mentor.',
                'is_displayed' => true,
                'sort_order'   => 3,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'footer_about',
                'group'        => 'general',
                'label'        => 'Deskripsi Singkat Footer',
                'type'         => 'text',
                'value'        => 'Forecasting Academy adalah platform bimbingan belajar dan Smart CBT yang berfokus pada analisis diagnostik kompetensi peserta CPNS & Sekolah Kedinasan.',
                'is_displayed' => true,
                'sort_order'   => 10,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'footer_copyright',
                'group'        => 'general',
                'label'        => 'Teks Hak Cipta Footer',
                'type'         => 'text',
                'value'        => 'Forecasting Academy. Seluruh hak cipta dilindungi.',
                'is_displayed' => true,
                'sort_order'   => 11,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'contact_whatsapp',
                'group'        => 'footer_contact',
                'label'        => 'WhatsApp Admin',
                'type'         => 'text',
                'value'        => '+62 812-3456-7890',
                'is_displayed' => true,
                'sort_order'   => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'contact_email',
                'group'        => 'footer_contact',
                'label'        => 'Email Resmi',
                'type'         => 'text',
                'value'        => 'support@forecasting-ac.com',
                'is_displayed' => true,
                'sort_order'   => 2,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'contact_hours',
                'group'        => 'footer_contact',
                'label'        => 'Jam Layanan',
                'type'         => 'text',
                'value'        => 'Senin – Minggu, 08.00 – 21.00 WIB',
                'is_displayed' => true,
                'sort_order'   => 3,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'social_instagram',
                'group'        => 'footer_social',
                'label'        => 'Instagram',
                'type'         => 'url',
                'value'        => 'https://instagram.com/forecastingacademy',
                'is_displayed' => true,
                'sort_order'   => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'key'          => 'social_youtube',
                'group'        => 'footer_social',
                'label'        => 'YouTube',
                'type'         => 'url',
                'value'        => 'https://youtube.com/@forecastingacademy',
                'is_displayed' => true,
                'sort_order'   => 2,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
        ]);

        DB::table('landing_menus')->insert([
            ['title' => 'Tentang Kami', 'url' => '#tentang', 'location' => 'navbar', 'is_displayed' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Fitur Unggulan', 'url' => '#fitur', 'location' => 'navbar', 'is_displayed' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Program & Silabus', 'url' => '#program', 'location' => 'navbar', 'is_displayed' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Paket Belajar', 'url' => '#paket', 'location' => 'navbar', 'is_displayed' => true, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Katalog Paket Bundling', 'url' => '#paket', 'location' => 'footer_quicklink', 'is_displayed' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Simulasi Tryout SKD & SKB', 'url' => '#program', 'location' => 'footer_quicklink', 'is_displayed' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Cara Kerja Competency Diagnostic', 'url' => '#fitur', 'location' => 'footer_quicklink', 'is_displayed' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('landing_features')->insert([
            [
                'title'        => 'Competency Diagnostic Mapping',
                'description'  => 'Evaluasi mendalam pasca-tryout yang memetakan penguasaanmu di setiap Kategori, Bab, dan Sub-Bab menjadi status Unggul (≥75%), Cukup, atau Lemah (<50%).',
                'icon_key'     => 'chart',
                'color_theme'  => 'blue',
                'is_displayed' => true,
                'sort_order'   => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'title'        => 'Pengacakan Berurutan per Kategori',
                'description'  => 'Soal diacak secara dinamis sesuai kuota tiap kategori namun tetap menjaga urutan baku ujian (misal: 10 TWK acak dulu, disusul 10 TIU acak, lalu 10 TKP acak).',
                'icon_key'     => 'layers',
                'color_theme'  => 'cyan',
                'is_displayed' => false,
                'sort_order'   => 2,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'title'        => 'Time-Spent Tracker per Soal',
                'description'  => 'Mencatat akurat berapa detik waktu yang kamu habiskan pada tiap butir soal dan berapa kali soal dikunjungi ulang dibanding waktu ideal.',
                'icon_key'     => 'clock',
                'color_theme'  => 'amber',
                'is_displayed' => true,
                'sort_order'   => 3,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'title'        => 'Simulasi Tes Psikologi Khusus',
                'description'  => 'Dilengkapi modul interaktif khusus untuk Tes Koran (Pauli/Kraepelin), Ganjil Genap, serta ujian 2 fase memorisasi untuk Tes Hafal Denah.',
                'icon_key'     => 'brain',
                'color_theme'  => 'emerald',
                'is_displayed' => true,
                'sort_order'   => 4,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'title'        => 'Video Materi & Pembahasan',
                'description'  => 'Akses ratusan video konsep dasar dan trik cepat dari mentor berpengalaman lengkap dengan pelacak progres tontonan.',
                'icon_key'     => 'video',
                'color_theme'  => 'purple',
                'is_displayed' => true,
                'sort_order'   => 5,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
            [
                'title'        => 'Sesi Private 1-on-1 Mentoring',
                'description'  => 'Booking sesi konsultasi privat 1-on-1 langsung bersama pengajar ahli statistika atau psikolog pilihanmu.',
                'icon_key'     => 'users',
                'color_theme'  => 'rose',
                'is_displayed' => true,
                'sort_order'   => 6,
                'created_at'   => $now,
                'updated_at'   => $now,
            ],
        ]);

        // =====================================================================
        // 3. KURIKULUM: PROGRAMS, SUBJECTS & TOPICS (SESUAI SQL DUMP)
        // =====================================================================
        $programSkdId = DB::table('programs')->insertGetId([
            'name'              => 'Seleksi Kompetensi Dasar (SKD)',
            'slug'              => 'seleksi-kompetensi-dasar-skd',
            'badge_text'        => 'Fokus Utama • CPNS',
            'description'       => 'Program persiapan intensif TWK, TIU, dan TKP untuk CPNS & Sekolah Kedinasan dengan pemetaan Bab & Sub-Bab akurat.',
            'custom_stat_label' => null,
            'show_on_homepage'  => true,
            'sort_order'        => 1,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);

        $subjTwkId = DB::table('subjects')->insertGetId([
            'program_id'    => $programSkdId,
            'name'          => 'Tes Wawasan Kebangsaan (TWK)',
            'code'          => 'TWK',
            'passing_grade' => 65,
            'is_displayed'  => true,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        $subjTiuId = DB::table('subjects')->insertGetId([
            'program_id'    => $programSkdId,
            'name'          => 'Tes Intelegensia Umum (TIU)',
            'code'          => 'TIU',
            'passing_grade' => 80,
            'is_displayed'  => true,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        $subjTkpId = DB::table('subjects')->insertGetId([
            'program_id'    => $programSkdId,
            'name'          => 'Tes Karakteristik Pribadi (TKP)',
            'code'          => 'TKP',
            'passing_grade' => 166,
            'is_displayed'  => true,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        $topicDefinitions = [
            // TWK
            'twk_integritas'        => [$subjTwkId, 'TWK', 'Integritas', 'Transparansi, Akuntabilitas, & Anti-Korupsi'],
            'twk_nasionalisme_sej'  => [$subjTwkId, 'TWK', 'Nasionalisme', 'Konsep Dasar & Sejarah Perjuangan'],
            'twk_nasionalisme_eko'  => [$subjTwkId, 'TWK', 'Nasionalisme', 'Nasionalisme Ekonomi & Kultural'],
            'twk_bela_teritorial'   => [$subjTwkId, 'TWK', 'Bela Negara', 'Kedaulatan Teritorial & Wilayah Strategis'],
            'twk_bela_profesi'      => [$subjTwkId, 'TWK', 'Bela Negara', 'Kontribusi Nyata & Pengabdian Profesi'],
            'twk_pilar_pancasila'   => [$subjTwkId, 'TWK', 'Pilar Negara', 'Pancasila'],
            'twk_pilar_uud'         => [$subjTwkId, 'TWK', 'Pilar Negara', 'UUD NRI Tahun 1945'],
            'twk_pilar_bhinneka'    => [$subjTwkId, 'TWK', 'Pilar Negara', 'Bhinneka Tunggal Ika'],
            'twk_pilar_nkri'        => [$subjTwkId, 'TWK', 'Pilar Negara', 'Negara Kesatuan Republik Indonesia (NKRI)'],
            'twk_bindo_teks'        => [$subjTwkId, 'TWK', 'Bahasa Indonesia', 'Penalaran Teks & Ide Pokok'],
            'twk_bindo_diksi'       => [$subjTwkId, 'TWK', 'Bahasa Indonesia', 'Makna Kata & Diksi'],
            'twk_bindo_ejaan'       => [$subjTwkId, 'TWK', 'Bahasa Indonesia', 'Ejaan & Tanda Baca'],

            // TIU
            'tiu_silogisme'         => [$subjTiuId, 'TIU', 'Kemampuan Verbal', 'Silogisme'],
            'tiu_analogi'           => [$subjTiuId, 'TIU', 'Kemampuan Verbal', 'Analogi Kata'],
            'tiu_analitis'          => [$subjTiuId, 'TIU', 'Kemampuan Verbal', 'Penalaran Analitis'],
            'tiu_hitung_cepat'      => [$subjTiuId, 'TIU', 'Kemampuan Numerik', 'Hitung Cepat (Pecahan, Desimal & Persen)'],
            'tiu_perbandingan'      => [$subjTiuId, 'TIU', 'Kemampuan Numerik', 'Perbandingan Kuantitatif'],
            'tiu_deret'             => [$subjTiuId, 'TIU', 'Kemampuan Numerik', 'Deret Angka'],
            'tiu_kecukupan'         => [$subjTiuId, 'TIU', 'Kemampuan Numerik', 'Kecukupan Data'],
            'tiu_figural_beda'      => [$subjTiuId, 'TIU', 'Kemampuan Figural', 'Ketidaksamaan'],
            'tiu_figural_serial'    => [$subjTiuId, 'TIU', 'Kemampuan Figural', 'Serial Gambar'],
            'tiu_figural_9kotak'    => [$subjTiuId, 'TIU', 'Kemampuan Figural', 'Figural 9 Kotak'],

            // TKP
            'tkp_pelayanan'         => [$subjTkpId, 'TKP', 'Pelayanan Publik', 'Pelayanan Publik'],
            'tkp_profesionalisme'   => [$subjTkpId, 'TKP', 'Profesionalisme', 'Profesionalisme'],
            'tkp_jejaring'          => [$subjTkpId, 'TKP', 'Jejaring Kerja', 'Jejaring Kerja'],
            'tkp_sosbud'            => [$subjTkpId, 'TKP', 'Sosial Budaya', 'Sosial Budaya'],
            'tkp_tik'               => [$subjTkpId, 'TKP', 'Teknologi Informasi dan Komunikasi (TIK)', 'Teknologi Informasi dan Komunikasi (TIK)'],
            'tkp_antiradikalisme'   => [$subjTkpId, 'TKP', 'Anti Radikalisme', 'Anti Radikalisme'],
        ];

        $topics = [];
        foreach ($topicDefinitions as $key => [$subjectId, $category, $chapter, $name]) {
            $topics[$key] = DB::table('topics')->insertGetId([
                'subject_id'  => $subjectId,
                'category'    => $category,
                'chapter'     => $chapter,
                'name'        => $name,
                'description' => "Sub-bab {$name} ({$chapter})",
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }

        // =====================================================================
        // 4. MATERI PEMBELAJARAN (SAMPEL RIIL DARI SQL DUMP)
        // =====================================================================
        $materialsSeed = [
            ['tiu_hitung_cepat', $mentorTiuId, '[22122026] Zoom TIU Hitung Cepat', 'video', 'https://drive.google.com/file/d/1nV7jvnFJ6PwwnBCsg25VnKPZLS839HrW/view', 5828, false],
            ['tiu_hitung_cepat', $mentorTiuId, '[22122026] Modul TIU Hitung Cepat', 'pdf', 'https://drive.google.com/file/d/1jMGr7AAvYX9O1clrbDIR5Cwm3YP-e909/view?usp=sharing', 0, false],
            ['tiu_hitung_cepat', $mentorTiuId, '[22122026] Catatan TIU Hitung Cepat', 'text', 'https://drive.google.com/file/d/1ya7tShYvWY_WedlUproGLl2rsf--bYXq/view?usp=sharing', 0, false],
            ['tiu_deret', $mentorDeretId, '[23122026] Modul TIU Deret Angka', 'pdf', 'https://drive.google.com/file/d/1rq_BsSAmnWDRoHamQLJUMWUfA-_73S8K/view?usp=sharing', 0, false],
            ['tiu_deret', $mentorDeretId, '[23122026] Zoom TIU Deret Angka', 'video', 'https://drive.google.com/file/d/1TuBzMK2JmXupqLSpGtOzucZ9ar7yp9kv/view?usp=sharing', 5752, false],
            ['twk_nasionalisme_eko', $mentorTwkId, '[24122026] Zoom TWK Nasionalisme dan Bela Negara', 'video', 'https://drive.google.com/file/d/1Q7VhF24ZKcVDBbwOi6T5mo_mF0PSbeVH/view?usp=sharing', 4947, false],
            ['twk_integritas', $mentorTwkId, '[25122026] Zoom TWK Integritas', 'video', 'https://drive.google.com/file/d/14kmED8Za0J3q5vL0MbDaL0CcIxKBQ-dc/view?usp=sharing', 5841, false],
            ['tiu_perbandingan', $mentorTiuId, '[26122026] Zoom TIU Perbandingan Kuantitatif', 'video', 'https://drive.google.com/file/d/1Ny2IPMcJm2MWKiWGKORqoPOb7zKL_-V6/view?usp=sharing', 5937, true],
        ];

        $materialIds = [];
        foreach ($materialsSeed as [$topicKey, $instructorId, $title, $type, $url, $duration, $isFree]) {
            [, $cat, $chap, $subChap] = $topicDefinitions[$topicKey];
            $id = DB::table('materials')->insertGetId([
                'topic_id'        => $topics[$topicKey],
                'instructor_id'   => $instructorId,
                'category'        => $cat,
                'chapter'         => $chap,
                'sub_chapter'     => $subChap,
                'title'           => $title,
                'type'            => $type,
                'content_url'     => $url,
                'duration'        => $duration,
                'is_free_preview' => $isFree,
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
            $materialIds[] = ['id' => $id, 'type' => $type];
        }

        // Progres menonton materi untuk siswa demo
        DB::table('user_material_progress')->insert([
            'user_id'             => $studentId,
            'material_id'         => $materialIds[0]['id'],
            'is_completed'        => true,
            'last_watched_second' => 5828,
            'created_at'          => $now,
            'updated_at'          => $now,
        ]);

        // =====================================================================
        // 5. MASTER TRYOUT & BANK SOAL (SAMPEL RIIL DARI SQL DUMP)
        // =====================================================================
        $tryoutFullId = DB::table('tryouts')->insertGetId([
            'program_id'                 => $programSkdId,
            'title'                      => 'Tryout 1 SKD CPNS Kelas A',
            'code'                       => 'TO-SKD-01',
            'type'                       => 'full_skd',
            'duration_minutes'           => 100,
            'total_pool_questions'       => 15,
            'total_questions'            => 12,
            'is_randomized_per_category' => true,
            'instruction'                => 'Kerjakan seluruh soal sesuai urutan kategori TWK, TIU, dan TKP. TWK & TIU: Benar +5, Salah 0. TKP: Rentang skor 1 sampai 5.',
            'is_active'                  => true,
            'created_at'                 => $now,
            'updated_at'                 => $now,
        ]);

        $tryoutMateriId = DB::table('tryouts')->insertGetId([
            'program_id'                 => $programSkdId,
            'title'                      => 'Drill TIU: Berrel Hitung Cepat Pecahan',
            'code'                       => 'TO-TIU-HC01',
            'type'                       => 'per_materi',
            'duration_minutes'           => 15,
            'total_pool_questions'       => 4,
            'total_questions'            => 4,
            'is_randomized_per_category' => true,
            'instruction'                => 'Latihan fokus Sub-Bab Hitung Cepat (Pecahan, Desimal & Persen). Target waktu ideal 50 detik/soal.',
            'is_active'                  => true,
            'created_at'                 => $now,
            'updated_at'                 => $now,
        ]);

        // Daftar sampel soal asli (TWK, TIU, TKP untuk TO Full SKD)
        $skdQuestionsData = [
            // --- 5 SOAL TWK ---
            [
                'topic_key'  => 'twk_nasionalisme_eko',
                'text'       => 'Pada Desember 2026, UNESCO memasukkan Budaya Tempe dari Indonesia ke dalam Daftar Representatif Warisan Budaya Takbenda Kemanusiaan. Di sebuah kampung perajin tempe, sebagian besar perajin sudah berusia lanjut dan sulit memperoleh penerus. Sikap warga muda yang paling mencerminkan cinta tanah air adalah ....',
                'image'      => null,
                'discussion' => 'Jawaban: B. Mempelajari keterampilan para perajin dan ikut meneruskannya agar tradisi tersebut tetap hidup. Cinta tanah air diwujudkan melalui keterlibatan langsung menjaga keberlanjutan warisan budaya bangsa.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Menyebarluaskan berita pengakuan tersebut agar masyarakat semakin bangga terhadap budaya bangsa.', 0],
                    ['B', 'Mempelajari keterampilan para perajin dan ikut meneruskannya agar tradisi tersebut tetap hidup.', 5],
                    ['C', 'Mengonsumsi tempe buatan perajin setempat agar usaha mereka memperoleh penghasilan yang stabil.', 0],
                    ['D', 'Mengembangkan kemasan tempe yang modern agar produk tersebut mampu bersaing di pasar luar negeri.', 0],
                    ['E', 'Mengusulkan festival tempe tahunan agar kampung perajin semakin dikenal oleh masyarakat luas.', 0],
                ],
            ],
            [
                'topic_key'  => 'twk_bela_profesi',
                'text'       => 'Laporan pemerintah pada 2026 menyebutkan sekitar 200 ribu anak Indonesia terpapar judi online. Seorang guru bersama orang tua murid kemudian membentuk kelompok pendampingan digital untuk mengenali dan mencegah paparan tersebut di lingkungan sekolah. Prinsip bela negara yang paling tepat tercermin dalam tindakan tersebut adalah ....',
                'image'      => null,
                'discussion' => 'Jawaban: E. Bela negara dapat dilakukan sesuai peran untuk mencegah ancaman terhadap generasi bangsa (ancaman nonmiliter).',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Bela negara dilakukan dengan membantu aparat menindak pelaku kejahatan di ruang digital.', 0],
                    ['B', 'Bela negara diwujudkan melalui penguatan kerja sama antara sekolah dan keluarga murid.', 0],
                    ['C', 'Bela negara diarahkan pada peningkatan kemampuan anak dalam menggunakan teknologi digital.', 0],
                    ['D', 'Bela negara dilaksanakan melalui kepatuhan masyarakat terhadap aturan penggunaan internet.', 0],
                    ['E', 'Bela negara dapat dilakukan sesuai peran untuk mencegah ancaman terhadap generasi bangsa.', 5],
                ],
            ],
            [
                'topic_key'  => 'twk_nasionalisme_sej',
                'text'       => 'Pada masa awal kemerdekaan, aturan peninggalan kolonial menetapkan laut teritorial hanya sejauh 3 mil dari pantai setiap pulau sehingga terdapat laut bebas di antara pulau-pulau Indonesia. Pemerintah kemudian mengumumkan Deklarasi Djuanda pada 13 Desember 1957, dan prinsip negara kepulauan akhirnya diakui dalam Konvensi Hukum Laut PBB 1982. Pelajaran strategis yang paling tepat dari peristiwa tersebut adalah ....',
                'image'      => null,
                'discussion' => 'Jawaban: C. Keutuhan wilayah dapat diperkuat melalui ketegasan sikap nasional (Deklarasi Djuanda) dan diplomasi hukum yang konsisten hingga diakui UNCLOS 1982.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Penguatan armada laut menjadi syarat utama agar klaim wilayah suatu negara diakui oleh negara lain.', 0],
                    ['B', 'Pengakuan internasional perlu diperoleh lebih dahulu sebelum negara menyatakan kepentingan wilayahnya.', 0],
                    ['C', 'Keutuhan wilayah dapat diperkuat melalui ketegasan sikap nasional dan diplomasi hukum yang konsisten.', 5],
                    ['D', 'Perubahan aturan kolonial cukup dilakukan melalui pernyataan sepihak pemerintah yang telah merdeka.', 0],
                    ['E', 'Penguasaan laut perlu diutamakan daripada daratan karena menentukan kemajuan ekonomi negara kepulauan.', 0],
                ],
            ],
            [
                'topic_key'  => 'twk_pilar_pancasila',
                'text'       => 'Seorang pria tertangkap mengambil bahan makanan di posko pengungsian banjir. Sejumlah warga yang marah mulai memukulinya. Tindakan yang paling mencerminkan sila ke-2 Pancasila adalah ....',
                'image'      => null,
                'discussion' => 'Jawaban: D. Menghentikan pemukulan, memastikan keselamatannya, lalu menyerahkannya kepada petugas (beradab dan adil sesuai proses hukum).',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Meminta warga menunggu keputusan pengelola posko sebelum memberikan hukuman.', 0],
                    ['B', 'Merekam kejadian tersebut agar tindakan warga dapat dipertanggungjawabkan nantinya.', 0],
                    ['C', 'Mengganti bahan makanan yang diambil agar permasalahan segera dapat diselesaikan.', 0],
                    ['D', 'Menghentikan pemukulan, memastikan keselamatannya, lalu menyerahkannya kepada petugas.', 5],
                    ['E', 'Menanyakan alasan perbuatannya agar warga dapat mempertimbangkan pemberian maaf.', 0],
                ],
            ],
            [
                'topic_key'  => 'twk_integritas',
                'text'       => 'Menjelang akhir tahun, sebuah bingkisan bernilai cukup besar dikirim kurir ke rumah seorang pejabat pengadaan. Pengirimnya adalah perusahaan yang sedang mengikuti tender, dan bingkisan itu tidak dapat dikembalikan karena kurir sudah pergi serta berisi makanan yang mudah rusak. Tindakan yang paling mencerminkan integritas adalah ....',
                'image'      => null,
                'discussion' => 'Jawaban: B. Melaporkan penerimaan bingkisan melalui mekanisme gratifikasi (KPK/UPG instansi) dan mengikuti arahannya.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Menyalurkan bingkisan ke panti asuhan agar tidak dinikmati secara pribadi oleh dirinya.', 0],
                    ['B', 'Melaporkan penerimaan bingkisan melalui mekanisme gratifikasi dan mengikuti arahannya.', 5],
                    ['C', 'Menyimpan bingkisan di kantor sampai proses tender selesai dan pemenangnya diumumkan.', 0],
                    ['D', 'Mengirimkan uang pengganti kepada perusahaan agar tidak timbul utang budi di antara mereka.', 0],
                    ['E', 'Memberitahukan bingkisan tersebut kepada rekan panitia agar tidak menimbulkan kecurigaan.', 0],
                ],
            ],

            // --- 5 SOAL TIU ---
            [
                'topic_key'  => 'tiu_silogisme',
                'text'       => "Tidak ada dokter yang sedang bertugas di ruang operasi yang diperbolehkan menerima panggilan telepon pribadi. Seorang dokter baru saja menerima panggilan telepon pribadi dari keluarganya dan membahas rencana makan malam.\nKesimpulan yang paling tepat adalah ...",
                'image'      => null,
                'discussion' => 'Kunci Jawaban: B. Dokter tersebut tidak sedang bertugas di ruang operasi (modus tollens dari premis pertama).',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Semua dokter yang membahas rencana makan malam tidak bertugas di ruang operasi.', 0],
                    ['B', 'Dokter tersebut tidak sedang bertugas di ruang operasi.', 5],
                    ['C', 'Semua dokter yang tidak bertugas di ruang operasi selalu menerima panggilan pribadi.', 0],
                    ['D', 'Tidak ada dokter yang boleh menerima panggilan telepon dari keluarga.', 0],
                    ['E', 'Sebagian dokter yang bertugas di ruang operasi menerima panggilan penting.', 0],
                ],
            ],
            [
                'topic_key'  => 'tiu_analogi',
                'text'       => 'KEDELAI : TEMPE = ...',
                'image'      => null,
                'discussion' => 'Kunci Jawaban: C. Tebu : Gula. Kedelai adalah bahan baku utama pembuat tempe, setara dengan tebu sebagai bahan baku utama gula.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Beras : Sawah', 0],
                    ['B', 'Ayam : Telur', 0],
                    ['C', 'Tebu : Gula', 5],
                    ['D', 'Kelapa : Pohon', 0],
                    ['E', 'Susu : Sapi', 0],
                ],
            ],
            [
                'topic_key'  => 'tiu_kecukupan',
                'text'       => "Diketahui x dan y bilangan real memenuhi x + y = 10. Berapakah nilai 3x + y?\n(1) x - y = 2;\n(2) 2x - y = 8.",
                'image'      => null,
                'discussion' => 'Kunci Jawaban: D. Salah satu pernyataan SAJA cukup. Baik pernyataan (1) maupun (2) masing-masing menghasilkan x = 6, y = 4 sehingga 3x + y = 22.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Pernyataan (1) SAJA cukup', 0],
                    ['B', 'Pernyataan (2) SAJA cukup', 0],
                    ['C', 'Dua pernyataan BERSAMA-SAMA cukup', 0],
                    ['D', 'Salah satu pernyataan SAJA cukup', 5],
                    ['E', 'Pernyataan (1) dan (2) tidak cukup', 0],
                ],
            ],
            [
                'topic_key'  => 'tiu_perbandingan',
                'text'       => 'Jarak antara Kota A dan Kota B adalah 240 km. Pada pukul 07.30, sebuah mobil berangkat dari Kota A menuju Kota B dengan kecepatan rata-rata 55 km/jam. Di waktu yang sama, mobil lain berangkat dari Kota B menuju Kota A dengan kecepatan rata-rata 65 km/jam. Jika keduanya melalui jalur yang sama dan tidak berhenti di perjalanan, pada pukul berapa kedua mobil tersebut akan saling berpapasan?',
                'image'      => null,
                'discussion' => 'Kunci Jawaban: C. 09.30. Waktu berpapasan = 240 / (55 + 65) = 240 / 120 = 2 jam. Jadi 07.30 + 2 jam = 09.30.',
                'disc_image' => null,
                'options'    => [
                    ['A', '09.00', 0],
                    ['B', '09.15', 0],
                    ['C', '09.30', 5],
                    ['D', '09.45', 0],
                    ['E', '10.00', 0],
                ],
            ],
            [
                'topic_key'  => 'tiu_figural_beda',
                'text'       => 'Perhatikan Gambar Berikut',
                'image'      => 'https://drive.google.com/file/d/1mwdIyG1AQWzHj9bWeuPsdexa8eJgDnrG/view?usp=drive_link',
                'discussion' => null,
                'disc_image' => 'https://drive.google.com/file/d/1F97FrmkEX0GcWGOs0dTOFyW-29IE1Hm6/view?usp=drive_link',
                'options'    => [
                    ['A', 'A', 0],
                    ['B', 'B', 0],
                    ['C', 'C', 0],
                    ['D', 'D', 0],
                    ['E', 'E', 5],
                ],
            ],

            // --- 5 SOAL TKP (SKOR BERTINGKAT 1-5) ---
            [
                'topic_key'  => 'tkp_pelayanan',
                'text'       => 'Konflik di Timur Tengah pada 2026 membuat sejumlah warga negara Indonesia dipulangkan ke tanah air. Anda bertugas di meja layanan kedatangan bandara. Seorang ibu yang kelelahan mengaku paspor dan kartu identitasnya hilang saat evakuasi, sedangkan antrean di belakangnya masih panjang. Tindakan Anda adalah…',
                'image'      => null,
                'discussion' => 'Jawaban: B (Skor 5). Empati, verifikasi data evakuasi, dan kelancaran antrean terpenuhi dalam satu tindakan nyata.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Memintanya menghubungi keluarga agar mengirimkan salinan dokumen sebelum kembali ke meja layanan.', 2],
                    ['B', 'Menenangkannya, memverifikasi identitasnya lewat data evakuasi, dan meminta rekan melanjutkan antrean.', 5],
                    ['C', 'Mengantarnya ke meja khusus dokumen hilang dan menjelaskan persoalannya kepada petugas di sana agar ia tidak perlu mengulang cerita.', 4],
                    ['D', 'Mempersilakannya langsung keluar karena ia sudah pasti merupakan korban konflik yang perlu ditolong.', 1],
                    ['E', 'Mencatat datanya dengan ramah dan memintanya menunggu di ruang tunggu hingga seluruh penumpang dalam antrean selesai dilayani.', 3],
                ],
            ],
            [
                'topic_key'  => 'tkp_profesionalisme',
                'text'       => 'Menjelang pemilihan kepala daerah, atasan Anda mengirim pesan di grup kantor yang meminta seluruh pegawai menyukai dan membagikan unggahan salah satu bakal calon. Beberapa rekan langsung melakukannya karena khawatir penilaian kinerjanya terpengaruh. Sikap Anda adalah…',
                'image'      => null,
                'discussion' => 'Jawaban: E (Skor 5). Berani, santun, dan bertahap dalam menjaga netralitas ASN.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Tidak mengikuti permintaan tersebut dan langsung melaporkannya kepada lembaga pengawas pemilihan disertai tangkapan layar sebagai bukti.', 4],
                    ['B', 'Menyukai unggahan itu tanpa membagikannya karena dampaknya dianggap tidak seberapa.', 1],
                    ['C', 'Tidak mengikuti permintaan tersebut dan menyarankan rekan terdekat melakukan hal yang sama.', 3],
                    ['D', 'Mendiamkan pesan tersebut dan berpura-pura belum membacanya agar tidak timbul masalah.', 2],
                    ['E', 'Tidak mengikutinya, mengingatkan atasan secara pribadi, dan melapor lewat kanal resmi bila permintaan itu berlanjut.', 5],
                ],
            ],
            [
                'topic_key'  => 'tkp_jejaring',
                'text'       => 'Bantuan bencana mengalir dari instansi, relawan, perusahaan, dan pembuat konten. Akibatnya, satu posko kelebihan pakaian, sedangkan posko lain kekurangan air bersih. Anda ditugaskan sebagai penghubung antarpihak. Langkah Anda adalah…',
                'image'      => null,
                'discussion' => 'Jawaban: C (Skor 5). Menyatukan satu data kebutuhan dan pembagian peran sehingga kolaborasi berjalan efektif.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Memindahkan kelebihan pakaian ke posko lain dengan kendaraan operasional yang tersedia.', 2],
                    ['B', 'Meminta seluruh bantuan dikirim ke gudang instansi Anda untuk dibagikan secara merata.', 3],
                    ['C', 'Mengajak semua pihak menyepakati satu data kebutuhan dan pembagian wilayah penyaluran.', 5],
                    ['D', 'Membatasi penyaluran hanya bagi instansi resmi agar bantuan lebih mudah diatur.', 1],
                    ['E', 'Membuat daftar kebutuhan setiap posko dan membagikannya kepada seluruh pemberi bantuan.', 4],
                ],
            ],
            [
                'topic_key'  => 'tkp_sosbud',
                'text'       => 'Banjir terjadi beberapa hari sebelum Natal. Di posko yang Anda kelola terdapat pengungsi dari berbagai agama. Sebagian pengungsi ingin beribadah Natal, sedangkan satu-satunya ruang tertutup sudah rutin dipakai untuk salat berjamaah. Anda akan…',
                'image'      => null,
                'discussion' => 'Jawaban: C (Skor 5). Adil, melibatkan perwakilan pengungsi melalui musyawarah, dan mempererat kebersamaan.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Menyediakan tenda terpisah untuk ibadah Natal agar kegiatan ibadah yang sudah berjalan tidak terganggu.', 3],
                    ['B', 'Menyusun jadwal bergantian penggunaan ruang dan mengumumkannya kepada seluruh pengungsi.', 4],
                    ['C', 'Mengajak perwakilan pengungsi menyepakati jadwal bergantian dan menyiapkan ruang bersama-sama.', 5],
                    ['D', 'Menyarankan ibadah dilakukan secara pribadi agar tidak timbul perbedaan di dalam posko.', 1],
                    ['E', 'Mengantar pengungsi yang ingin beribadah ke gereja terdekat di luar wilayah banjir.', 2],
                ],
            ],
            [
                'topic_key'  => 'tkp_tik',
                'text'       => 'Rekan Anda memasukkan daftar nama, NIK, dan riwayat penyakit warga ke aplikasi kecerdasan artifisial umum agar ringkasan laporan selesai lebih cepat. Ia menawarkan cara itu kepada Anda karena tenggatnya sama. Sikap Anda adalah…',
                'image'      => null,
                'discussion' => 'Jawaban: C (Skor 5). Melindungi data pribadi warga, bertanggung jawab atas data yang telanjur masuk, dan tetap adaptif memanfaatkan AI secara aman.',
                'disc_image' => null,
                'options'    => [
                    ['A', 'Menolak cara tersebut dan mengerjakan ringkasan laporan Anda sendiri secara manual.', 3],
                    ['B', 'Menolak cara tersebut dan menyarankan agar seluruh data identitas dihapus terlebih dahulu sebelum menggunakan aplikasi AI apa pun.', 4],
                    ['C', 'Menjelaskan risikonya, mengajaknya melaporkan data yang telanjur masuk, dan memakai AI tanpa data identitas.', 5],
                    ['D', 'Memakai aplikasi AI lain yang kebijakan privasinya dianggap lebih baik.', 2],
                    ['E', 'Mengikuti cara tersebut dan segera menghapus riwayat percakapannya setelah selesai.', 1],
                ],
            ],
        ];

        $catOrderMap = ['TWK' => 1, 'TIU' => 2, 'TKP' => 3];
        $insertedSkdQuestions = [];

        foreach ($skdQuestionsData as $idx => $qData) {
            [, $cat, $chap, $subChap] = $topicDefinitions[$qData['topic_key']];
            $qId = DB::table('questions')->insertGetId([
                'tryout_id'            => $tryoutFullId,
                'topic_id'             => $topics[$qData['topic_key']],
                'category'             => $cat,
                'chapter'              => $chap,
                'sub_chapter'          => $subChap,
                'question_number'      => $idx + 1,
                'question_text'        => $qData['text'],
                'question_image'       => $qData['image'],
                'ideal_time_seconds'   => 50,
                'discussion_text'      => $qData['discussion'],
                'discussion_image'     => $qData['disc_image'],
                'discussion_video_url' => null,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);

            $optIdsByLabel = [];
            foreach ($qData['options'] as [$label, $optText, $weight]) {
                $optId = DB::table('question_options')->insertGetId([
                    'question_id'  => $qId,
                    'option_label' => $label,
                    'option_text'  => $optText,
                    'option_image' => null,
                    'score_weight' => $weight,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
                $optIdsByLabel[$label] = ['id' => $optId, 'weight' => $weight];
            }

            DB::table('tryout_questions')->insert([
                'tryout_id'           => $tryoutFullId,
                'question_id'         => $qId,
                'category'            => $cat,
                'category_sort_order' => $catOrderMap[$cat],
                'question_number'     => $idx + 1,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);

            $insertedSkdQuestions[] = [
                'id'       => $qId,
                'topic_id' => $topics[$qData['topic_key']],
                'category' => $cat,
                'chapter'  => $chap,
                'sub'      => $subChap,
                'options'  => $optIdsByLabel,
            ];
        }

        // Aturan kuota acak per kategori untuk Tryout 1 SKD CPNS Kelas A
        // Pool: 5 TWK, 5 TIU, 5 TKP -> Tampil acak berurutan: 4 TWK, 4 TIU, 4 TKP
        DB::table('tryout_category_rules')->insert([
            [
                'tryout_id'            => $tryoutFullId,
                'category'             => 'TWK',
                'available_pool_count' => 5,
                'display_quota'        => 4,
                'passing_grade'        => 15,
                'sort_order'           => 1,
                'is_randomized'        => true,
                'created_at'           => $now,
                'updated_at'           => $now,
            ],
            [
                'tryout_id'            => $tryoutFullId,
                'category'             => 'TIU',
                'available_pool_count' => 5,
                'display_quota'        => 4,
                'passing_grade'        => 15,
                'sort_order'           => 2,
                'is_randomized'        => true,
                'created_at'           => $now,
                'updated_at'           => $now,
            ],
            [
                'tryout_id'            => $tryoutFullId,
                'category'             => 'TKP',
                'available_pool_count' => 5,
                'display_quota'        => 4,
                'passing_grade'        => 16,
                'sort_order'           => 3,
                'is_randomized'        => true,
                'created_at'           => $now,
                'updated_at'           => $now,
            ],
        ]);

        // 4 Soal Drill Berrel Hitung Cepat (sampel riil dari SQL dump)
        $drillQuestionsData = [
            [
                'text'       => '[Berrel Hitung Cepat Pecahan - Soal No. 1] Hasil dari (3/4 ÷ 0,5) + (2/3 × 0,75) - 1/5 adalah...',
                'discussion' => 'Jawaban: C. 1 4/5. (3/4 × 2/1) + (2/3 × 3/4) - 1/5 = 3/2 + 1/2 - 1/5 = 2 - 1/5 = 9/5 = 1 4/5.',
                'options'    => [['A', '1 2/5', 0], ['B', '1 3/5', 0], ['C', '1 4/5', 5], ['D', '2 1/5', 0], ['E', '2 2/5', 0]],
            ],
            [
                'text'       => '[Berrel Hitung Cepat Pecahan - Soal No. 2] Hasil dari 1/2 + 12 ÷ 18 - 1/6 adalah...',
                'discussion' => 'Jawaban: C. 1. 1/2 + 2/3 - 1/6 = 3/6 + 4/6 - 1/6 = 6/6 = 1.',
                'options'    => [['A', '0,33', 0], ['B', '0,66', 0], ['C', '1', 5], ['D', '1,33', 0], ['E', '1,66', 0]],
            ],
            [
                'text'       => '[Berrel Hitung Cepat Pecahan - Soal No. 3] Hasil dari 3/4 + 1,25 - 2/5 × 1 1/2 adalah...',
                'discussion' => 'Jawaban: A. 1,40. 0,75 + 1,25 - (0,4 × 1,5) = 2,00 - 0,60 = 1,40.',
                'options'    => [['A', '1,40', 5], ['B', '1,45', 0], ['C', '1,50', 0], ['D', '1,55', 0], ['E', '1,60', 0]],
            ],
            [
                'text'       => '[Berrel Hitung Cepat Pecahan - Soal No. 4] Nilai dari (30% × 20%) / 0,2 adalah...',
                'discussion' => 'Jawaban: A. 30%. Karena 20% = 0,2, maka (30% × 0,2) / 0,2 = 30%.',
                'options'    => [['A', '30%', 5], ['B', '20%', 0], ['C', '0,2', 0], ['D', '300%', 0], ['E', '0,4', 0]],
            ],
        ];

        [, $hcCat, $hcChap, $hcSub] = $topicDefinitions['tiu_hitung_cepat'];
        foreach ($drillQuestionsData as $idx => $dData) {
            $qId = DB::table('questions')->insertGetId([
                'tryout_id'            => null,
                'topic_id'             => $topics['tiu_hitung_cepat'],
                'category'             => $hcCat,
                'chapter'              => $hcChap,
                'sub_chapter'          => $hcSub,
                'question_number'      => $idx + 1,
                'question_text'        => $dData['text'],
                'question_image'       => null,
                'ideal_time_seconds'   => 50,
                'discussion_text'      => $dData['discussion'],
                'discussion_image'     => null,
                'discussion_video_url' => null,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);

            foreach ($dData['options'] as [$label, $optText, $weight]) {
                DB::table('question_options')->insert([
                    'question_id'  => $qId,
                    'option_label' => $label,
                    'option_text'  => $optText,
                    'option_image' => null,
                    'score_weight' => $weight,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
            }

            DB::table('tryout_questions')->insert([
                'tryout_id'           => $tryoutMateriId,
                'question_id'         => $qId,
                'category'            => 'TIU',
                'category_sort_order' => 1,
                'question_number'     => $idx + 1,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        }

        DB::table('tryout_category_rules')->insert([
            'tryout_id'            => $tryoutMateriId,
            'category'             => 'TIU',
            'available_pool_count' => 4,
            'display_quota'        => 4,
            'passing_grade'        => 15,
            'sort_order'           => 1,
            'is_randomized'        => true,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);

        // =====================================================================
        // 6. PAKET PENJUALAN & ISI BUNDLING (SAMPEL RIIL DARI SQL DUMP)
        // =====================================================================
        $pkgBundlingId = DB::table('packages')->insertGetId([
            'name'                   => 'FAC CPNS 2026- A',
            'thumbnail'              => null,
            'slug'                   => 'fac-cpns-a-8exx',
            'type'                   => 'bundling',
            'badge_text'             => 'Kelas Intensif • Populer',
            'short_description'      => 'Bundling lengkap kelas live online, rekaman Zoom, modul PDF, tryout CBT, dan sesi konsultasi mentor.',
            'features'               => json_encode([
                'Exclusive Class',
                '25 x Pertemuan Online',
                'TO Online Berbasis CBT',
                'Free Akses Rekaman Kelas',
                'Free Konsultasi',
            ]),
            'private_sessions_count' => 25,
            'price'                  => 500000,
            'discount_price'         => null,
            'active_period_days'     => 365,
            'is_featured'            => true,
            'show_on_homepage'       => true,
            'sort_order'             => 1,
            'created_at'             => $now,
            'updated_at'             => $now,
        ]);

        $pkgTryoutId = DB::table('packages')->insertGetId([
            'name'                   => 'Tryout SKD Paket 1',
            'thumbnail'              => null,
            'slug'                   => 'tryout-skd-paket-1-rv7r',
            'type'                   => 'to_full',
            'badge_text'             => 'Tryout SKD • CPNS',
            'short_description'      => 'Simulasi Tryout Full SKD berbasis CAT lengkap dengan analisis kompetensi per Sub-Bab.',
            'features'               => json_encode([
                'Simulasi CAT Full SKD',
                'Analisis Diagnostik Sub-Bab',
                'Pembahasan Lengkap',
            ]),
            'private_sessions_count' => 0,
            'price'                  => 30000,
            'discount_price'         => null,
            'active_period_days'     => 365,
            'is_featured'            => false,
            'show_on_homepage'       => true,
            'sort_order'             => 2,
            'created_at'             => $now,
            'updated_at'             => $now,
        ]);

        // Isi Bundling FAC CPNS 2026- A
        $bundlingItems = [
            ['package_id' => $pkgBundlingId, 'item_type' => 'tryout', 'item_id' => $tryoutFullId, 'custom_note' => 'Akses Tryout CAT', 'created_at' => $now, 'updated_at' => $now],
            ['package_id' => $pkgBundlingId, 'item_type' => 'tryout', 'item_id' => $tryoutMateriId, 'custom_note' => 'Akses Tryout CAT', 'created_at' => $now, 'updated_at' => $now],
            ['package_id' => $pkgBundlingId, 'item_type' => 'private_1on1', 'item_id' => $mentorTiuId, 'custom_note' => '25x Sesi Private 1-on-1', 'created_at' => $now, 'updated_at' => $now],
            ['package_id' => $pkgBundlingId, 'item_type' => 'private_1on1', 'item_id' => $mentorDeretId, 'custom_note' => '25x Sesi Private 1-on-1', 'created_at' => $now, 'updated_at' => $now],
            ['package_id' => $pkgBundlingId, 'item_type' => 'private_1on1', 'item_id' => $mentorTwkId, 'custom_note' => '25x Sesi Private 1-on-1', 'created_at' => $now, 'updated_at' => $now],
        ];

        foreach ($materialIds as $m) {
            $bundlingItems[] = [
                'package_id'  => $pkgBundlingId,
                'item_type'   => $m['type'] === 'video' ? 'video' : 'pdf',
                'item_id'     => $m['id'],
                'custom_note' => $m['type'] === 'video' ? 'Video Pembelajaran' : 'Modul PDF',
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        // Isi Paket Tryout SKD Paket 1
        $bundlingItems[] = [
            'package_id'  => $pkgTryoutId,
            'item_type'   => 'tryout',
            'item_id'     => $tryoutFullId,
            'custom_note' => 'Akses Tryout CAT',
            'created_at'  => $now,
            'updated_at'  => $now,
        ];

        DB::table('package_items')->insert($bundlingItems);

        // =====================================================================
        // 7. TRANSAKSI & HAK AKSES AKTIF PESERTA
        // =====================================================================
        DB::table('transactions')->insert([
            [
                'user_id'        => $studentId,
                'package_id'     => $pkgBundlingId,
                'invoice_code'   => 'INV-FAC-20261227-001',
                'total_amount'   => 500000,
                'payment_status' => 'paid',
                'payment_method' => 'QRIS',
                'paid_at'        => $now->copy()->subDays(2),
                'created_at'     => $now->copy()->subDays(2),
                'updated_at'     => $now->copy()->subDays(2),
            ],
            [
                'user_id'        => $student2Id,
                'package_id'     => $pkgTryoutId,
                'invoice_code'   => 'INV-FAC-20261228-002',
                'total_amount'   => 30000,
                'payment_status' => 'pending',
                'payment_method' => 'QRIS',
                'paid_at'        => null,
                'created_at'     => $now->copy()->subHours(5),
                'updated_at'     => $now->copy()->subHours(5),
            ],
        ]);

        DB::table('user_accesses')->insert([
            'user_id'    => $studentId,
            'package_id' => $pkgBundlingId,
            'expires_at' => $now->copy()->addDays(365),
            'created_at' => $now->copy()->subDays(2),
            'updated_at' => $now->copy()->subDays(2),
        ]);

        // =====================================================================
        // 8. SAMPEL ATTEMPT, JAWABAN CAT & COMPETENCY DIAGNOSTICS
        // =====================================================================
        // Ambil 12 soal (4 TWK, 4 TIU, 4 TKP) untuk simulasi sesi selesai
        $selectedForAttempt = array_merge(
            array_slice($insertedSkdQuestions, 0, 4),
            array_slice($insertedSkdQuestions, 5, 4),
            array_slice($insertedSkdQuestions, 10, 4)
        );

        $snapshotIds = array_column($selectedForAttempt, 'id');

        // Pola jawaban simulasi (sebagian benar penuh, sebagian salah/skor menengah agar muncul status Unggul, Cukup, Lemah)
        $chosenLabels = ['B', 'E', 'C', 'A', 'B', 'C', 'A', 'C', 'B', 'E', 'E', 'C'];
        $spentTimes   = [36, 42, 58, 65, 31, 24, 74, 48, 28, 33, 41, 29];

        $attemptStarted  = $now->copy()->subHours(2);
        $attemptFinished = $now->copy()->subHours(1)->subMinutes(45);

        $attemptId = DB::table('tryout_attempts')->insertGetId([
            'user_id'               => $studentId,
            'tryout_id'             => $tryoutFullId,
            'question_snapshot_ids' => json_encode($snapshotIds),
            'started_at'            => $attemptStarted,
            'finished_at'           => $attemptFinished,
            'total_score'           => 0,
            'is_passed'             => false,
            'created_at'            => $attemptStarted,
            'updated_at'            => $attemptFinished,
        ]);

        $totalScore = 0;
        $diagGroups = [];

        foreach ($selectedForAttempt as $idx => $qInfo) {
            $chosenLabel = $chosenLabels[$idx];
            $optData     = $qInfo['options'][$chosenLabel];
            $score       = $optData['weight'];
            $spent       = $spentTimes[$idx];
            $totalScore += $score;

            DB::table('tryout_answers')->insert([
                'tryout_attempt_id'  => $attemptId,
                'question_id'        => $qInfo['id'],
                'question_option_id' => $optData['id'],
                'category'           => $qInfo['category'],
                'assigned_number'    => $idx + 1,
                'score_earned'       => $score,
                'time_spent_seconds' => $spent,
                'visit_count'        => $idx % 3 === 0 ? 2 : 1,
                'is_doubtful'        => $idx === 6,
                'first_opened_at'    => $attemptStarted->copy()->addSeconds($idx * 45),
                'last_answered_at'   => $attemptStarted->copy()->addSeconds($idx * 45 + $spent),
                'created_at'         => $attemptFinished,
                'updated_at'         => $attemptFinished,
            ]);

            $tid = $qInfo['topic_id'];
            if (!isset($diagGroups[$tid])) {
                $diagGroups[$tid] = [
                    'topic_id'       => $tid,
                    'category'       => $qInfo['category'],
                    'chapter'        => $qInfo['chapter'],
                    'sub_chapter'    => $qInfo['sub'],
                    'total_answered' => 0,
                    'total_correct'  => 0,
                    'total_time'     => 0,
                ];
            }

            $diagGroups[$tid]['total_answered']++;
            if ($score >= 5) {
                $diagGroups[$tid]['total_correct']++;
            }
            $diagGroups[$tid]['total_time'] += $spent;
        }

        DB::table('tryout_attempts')->where('id', $attemptId)->update([
            'total_score' => $totalScore,
            'is_passed'   => $totalScore >= 46,
        ]);

        foreach ($diagGroups as $dg) {
            $acc = round(($dg['total_correct'] / $dg['total_answered']) * 100, 1);
            $avg = round($dg['total_time'] / $dg['total_answered'], 1);
            $status = $acc >= 75 ? 'Unggul' : ($acc >= 50 ? 'Cukup' : 'Lemah');

            DB::table('competency_diagnostics')->insert([
                'user_id'             => $studentId,
                'topic_id'            => $dg['topic_id'],
                'category'            => $dg['category'],
                'chapter'             => $dg['chapter'],
                'sub_chapter'         => $dg['sub_chapter'],
                'total_answered'      => $dg['total_answered'],
                'total_correct'       => $dg['total_correct'],
                'accuracy_percentage' => $acc,
                'total_time_seconds'  => $dg['total_time'],
                'avg_time_seconds'    => $avg,
                'status_label'        => $status,
                'created_at'          => $attemptFinished,
                'updated_at'          => $attemptFinished,
            ]);
        }

        // =====================================================================
        // 9. SAMPEL LOG AKTIVITAS & ERROR AKSES (UNTUK DASHBOARD AUDIT ADMIN)
        // =====================================================================
        DB::table('user_activity_logs')->insert([
            [
                'user_id'      => $studentId,
                'user_role'    => 'student',
                'module'       => 'auth',
                'action'       => 'login_google',
                'description'  => 'User Siswa Demo FAC (siswa@gmail.com) berhasil login menggunakan Google OAuth.',
                'subject_type' => 'users',
                'subject_id'   => $studentId,
                'http_method'  => 'GET',
                'route_name'   => 'login.google.callback',
                'url'          => 'http://forecasting-academy.test/auth/google/callback',
                'status_code'  => 200,
                'duration_ms'  => 145,
                'ip_address'   => '127.0.0.1',
                'user_agent'   => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/159.0.0.0',
                'metadata'     => json_encode(['provider' => 'google']),
                'created_at'   => $now->copy()->subHours(3),
            ],
            [
                'user_id'      => $studentId,
                'user_role'    => 'student',
                'module'       => 'tryout',
                'action'       => 'tryout_submitted',
                'description'  => "Menyelesaikan Tryout 1 SKD CPNS Kelas A dengan skor total {$totalScore}.",
                'subject_type' => 'tryout_attempts',
                'subject_id'   => $attemptId,
                'http_method'  => 'POST',
                'route_name'   => 'cat.finish',
                'url'          => "http://forecasting-academy.test/dashboard/tryout/{$attemptId}/finish",
                'status_code'  => 200,
                'duration_ms'  => 210,
                'ip_address'   => '127.0.0.1',
                'user_agent'   => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/159.0.0.0',
                'metadata'     => json_encode(['tryout_id' => $tryoutFullId, 'total_score' => $totalScore]),
                'created_at'   => $attemptFinished,
            ],
        ]);

        DB::table('access_error_logs')->insert([
            [
                'user_id'         => $student2Id,
                'user_role'       => 'student',
                'feature_module'  => 'tryout_cat',
                'error_type'      => 'access_denied',
                'http_status'     => 403,
                'error_code'      => 'TRYOUT_PACKAGE_LOCKED',
                'error_message'   => "Akses ditolak ke Tryout #{$tryoutFullId} (Tryout 1 SKD CPNS Kelas A): paket belum dibeli atau masa aktif habis.",
                'exception_class' => null,
                'file_path'       => null,
                'line_number'     => null,
                'route_name'      => 'cat.show',
                'http_method'     => 'GET',
                'url'             => "http://forecasting-academy.test/dashboard/tryout/{$tryoutFullId}/exam",
                'request_payload' => json_encode(['tryout_id' => $tryoutFullId, 'tryout_title' => 'Tryout 1 SKD CPNS Kelas A']),
                'ip_address'      => '127.0.0.1',
                'user_agent'      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/159.0.0.0',
                'is_resolved'     => false,
                'resolved_by'     => null,
                'resolved_at'     => null,
                'created_at'      => $now->copy()->subHours(1),
            ],
            [
                'user_id'         => $mentorTiuId,
                'user_role'       => 'instructor',
                'feature_module'  => 'auth',
                'error_type'      => 'auth_error',
                'http_status'     => 401,
                'error_code'      => 'INVALID_CREDENTIALS',
                'error_message'   => 'Percobaan login manual gagal (password salah) untuk email: pengajar@gmail.com',
                'exception_class' => null,
                'file_path'       => null,
                'line_number'     => null,
                'route_name'      => 'login.post',
                'http_method'     => 'POST',
                'url'             => 'http://forecasting-academy.test/login',
                'request_payload' => json_encode(['email' => 'pengajar@gmail.com']),
                'ip_address'      => '127.0.0.1',
                'user_agent'      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/159.0.0.0',
                'is_resolved'     => true,
                'resolved_by'     => $adminId,
                'resolved_at'     => $now->copy()->subMinutes(20),
                'created_at'      => $now->copy()->subHours(4),
            ],
        ]);
    }
}
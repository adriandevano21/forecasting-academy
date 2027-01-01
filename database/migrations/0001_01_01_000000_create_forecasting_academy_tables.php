<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // =====================================================================
        // 1. TABEL USERS, BIODATA PESERTA, AUTH & SISTEM LARAVEL
        // =====================================================================
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('google_id')->nullable()->unique();
            $table->string('avatar')->nullable();
            $table->string('password')->nullable();
            $table->enum('role', ['student', 'admin', 'instructor'])->default('student');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('phone', 25)->nullable()->comment('Nomor HP / WhatsApp aktif');
            $table->enum('gender', ['L', 'P'])->nullable()->comment('L = Laki-laki, P = Perempuan');
            $table->string('birth_place', 100)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('province', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('education_level', 50)->nullable()->comment('SMA/SMK/MA, D3, D4/S1, S2');
            $table->string('school_or_university', 150)->nullable()->comment('Asal sekolah atau perguruan tinggi');
            $table->string('major', 120)->nullable()->comment('Jurusan / Program Studi');
            $table->string('target_selection', 100)->nullable()->comment('CPNS, Kedinasan STIS, Kedinasan Lain, PPPK, BUMN');
            $table->string('target_institution', 150)->nullable()->comment('Instansi/Formasi tujuan');
            $table->string('referral_source', 100)->nullable()->comment('Instagram, TikTok, Teman, YouTube, dll');
            $table->text('bio')->nullable();
            $table->boolean('is_completed')->default(false)->comment('1 = Biodata wajib sudah dilengkapi peserta');
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        if (!Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->bigInteger('expiration');
            });
        }

        if (!Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->bigInteger('expiration');
            });
        }

        if (!Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedSmallInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (!Schema::hasTable('job_batches')) {
            Schema::create('job_batches', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            });
        }

        if (!Schema::hasTable('failed_jobs')) {
            Schema::create('failed_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->unique();
                $table->string('connection');
                $table->string('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }

        // =====================================================================
        // 2. KELOMPOK TABEL CMS BERANDA, MENU, FITUR & FOOTER
        // =====================================================================
        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('group')->default('general');
            $table->string('label');
            $table->enum('type', ['text', 'json', 'url'])->default('text');
            $table->text('value')->nullable();
            $table->boolean('is_displayed')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('landing_menus', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('url');
            $table->enum('location', ['navbar', 'footer_quicklink'])->default('navbar');
            $table->boolean('is_displayed')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('landing_features', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('icon_key')->default('chart');
            $table->string('color_theme')->default('blue');
            $table->boolean('is_displayed')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // =====================================================================
        // 3. KELOMPOK TABEL KURIKULUM & SPESIALISASI
        // =====================================================================
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('badge_text')->default('Program Prioritas')->nullable();
            $table->text('description')->nullable();
            $table->string('custom_stat_label')->nullable();
            $table->boolean('show_on_homepage')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 20)->nullable()->comment('Contoh: TWK, TIU, TKP, MTK, PSIKOTES');
            $table->integer('passing_grade')->default(0);
            $table->boolean('is_displayed')->default(true);
            $table->timestamps();
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('category', 50)->nullable()->comment('Contoh: TWK, TIU, TKP, MTK, PSIKOTES');
            $table->string('chapter')->nullable()->comment('Bab Materi');
            $table->string('name')->comment('Sub Bab / Topik');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        // =====================================================================
        // 4. KELOMPOK TABEL MATERI PEMBELAJARAN (VIDEO, PDF & MODUL TEKS)
        // =====================================================================
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->foreignId('instructor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 50)->nullable()->comment('TWK, TIU, TKP, MTK, PSIKOTES');
            $table->string('chapter')->nullable()->comment('Bab Materi');
            $table->string('sub_chapter')->nullable()->comment('Sub Bab Materi');
            $table->string('title');
            $table->enum('type', ['video', 'pdf', 'text']);
            $table->string('content_url');
            $table->integer('duration')->default(0)->comment('Durasi dalam detik');
            $table->boolean('is_free_preview')->default(false);
            $table->timestamps();
        });

        Schema::create('user_material_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
            $table->boolean('is_completed')->default(false);
            $table->integer('last_watched_second')->default(0);
            $table->timestamps();
        });

        // =====================================================================
        // 5. KELOMPOK MASTER PAKET TRYOUT, KUOTA ACAK & BANK SOAL TERPUSAT
        // =====================================================================
        Schema::create('tryouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('title');
            $table->string('code')->unique()->nullable();
            $table->enum('type', ['per_materi', 'full_skd', 'psikologi_koran', 'hafal_denah']);
            $table->integer('duration_minutes')->default(60);
            $table->integer('total_pool_questions')->default(0);
            $table->integer('total_questions')->default(20);
            $table->boolean('is_randomized_per_category')->default(true);
            $table->text('instruction')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tryout_category_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tryout_id')->constrained('tryouts')->cascadeOnDelete();
            $table->string('category', 50);
            $table->integer('available_pool_count')->default(0);
            $table->integer('display_quota')->default(10);
            $table->integer('passing_grade')->default(0);
            $table->integer('sort_order')->default(1);
            $table->boolean('is_randomized')->default(true);
            $table->timestamps();
            $table->unique(['tryout_id', 'category'], 'uq_tryout_cat_rule');
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tryout_id')->nullable()->constrained('tryouts')->nullOnDelete();
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->string('category', 50)->index();
            $table->string('chapter', 150)->index();
            $table->string('sub_chapter', 150)->index();
            $table->integer('question_number')->default(1);
            $table->longText('question_text');
            $table->string('question_image')->nullable();
            $table->integer('ideal_time_seconds')->default(54);
            $table->longText('discussion_text')->nullable();
            $table->string('discussion_image')->nullable();
            $table->string('discussion_video_url')->nullable();
            $table->timestamps();
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->char('option_label', 2);
            $table->text('option_text');
            $table->string('option_image')->nullable();
            $table->integer('score_weight')->default(0);
            $table->timestamps();
        });

        Schema::create('tryout_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tryout_id')->constrained('tryouts')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->string('category', 50)->index();
            $table->integer('category_sort_order')->default(1);
            $table->integer('question_number')->default(1);
            $table->timestamps();
            $table->unique(['tryout_id', 'question_id'], 'uq_tryout_question_bank');
        });

        // =====================================================================
        // 6. KELOMPOK PAKET PENJUALAN, KUOTA, VOUCHER, TRANSAKSI & HAK AKSES
        // =====================================================================
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('thumbnail')->nullable();
            $table->string('slug')->unique();
            $table->enum('type', ['to_materi', 'to_full', 'bundling', 'custom', 'private_1on1']);
            $table->string('badge_text')->nullable();
            $table->text('short_description')->nullable();
            $table->json('features')->nullable();
            $table->integer('private_sessions_count')->default(0);
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('discount_price')->nullable();
            $table->integer('active_period_days')->default(365);

            // Kontrol Status Full / Kuota & Jadwal Pendaftaran Paket
            $table->boolean('is_full')->default(false)->comment('1 = Kuota paket/kelas penuh');
            $table->unsignedInteger('max_quota')->nullable()->comment('Batas maksimal peserta (NULL = unlimited)');
            $table->unsignedInteger('enrolled_count')->default(0)->comment('Jumlah peserta terdaftar saat ini');
            $table->string('full_note', 255)->nullable()->comment('Keterangan kuota/full yang tampil di kartu paket');
            $table->timestamp('registration_open_at')->nullable();
            $table->timestamp('registration_close_at')->nullable();

            $table->boolean('is_featured')->default(false);
            $table->boolean('show_on_homepage')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('packages')->cascadeOnDelete();
            $table->enum('item_type', ['tryout', 'material', 'video', 'pdf', 'private_1on1']);
            $table->unsignedBigInteger('item_id')->default(0);
            $table->string('custom_note')->nullable();
            $table->index(['item_type', 'item_id']);
            $table->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique()->comment('Kode voucher huruf besar');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->enum('discount_type', ['percentage', 'fixed'])->default('fixed');
            $table->unsignedBigInteger('discount_value');
            $table->unsignedBigInteger('max_discount_amount')->nullable();
            $table->unsignedBigInteger('min_transaction_amount')->default(0);
            $table->foreignId('package_id')->nullable()->constrained('packages')->nullOnDelete();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->unsignedInteger('per_user_limit')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'expires_at'], 'idx_vouchers_active_window');
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('package_id')->constrained('packages')->cascadeOnDelete();
            $table->string('invoice_code')->unique();
            $table->unsignedBigInteger('original_amount')->default(0)->comment('Harga sebelum voucher');
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->string('voucher_code', 50)->nullable()->comment('Snapshot kode voucher saat checkout');
            $table->unsignedBigInteger('discount_amount')->default(0)->comment('Potongan dari voucher');
            $table->unsignedBigInteger('total_amount')->comment('Total bayar final');
            $table->enum('payment_status', ['pending', 'paid', 'expired'])->default('pending');
            $table->string('payment_method')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('voucher_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->unsignedBigInteger('discount_applied')->default(0);
            $table->timestamp('used_at')->useCurrent();
            $table->timestamps();

            $table->index(['voucher_id', 'user_id'], 'idx_vu_voucher_user');
        });

        Schema::create('user_accesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('package_id')->constrained('packages')->cascadeOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // =====================================================================
        // 7. KELOMPOK SESI UJIAN CAT, JAWABAN PER SOAL & COMPETENCY DIAGNOSTIC
        // =====================================================================
        Schema::create('tryout_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tryout_id')->constrained('tryouts')->cascadeOnDelete();
            $table->json('question_snapshot_ids')->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();
            $table->integer('total_score')->default(0);
            $table->boolean('is_passed')->default(false);
            $table->timestamps();
        });

        Schema::create('tryout_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tryout_attempt_id')->constrained('tryout_attempts')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->foreignId('question_option_id')->nullable()->constrained('question_options')->nullOnDelete();
            $table->string('category', 50)->nullable();
            $table->integer('assigned_number')->default(1);
            $table->integer('score_earned')->default(0);
            $table->integer('time_spent_seconds')->default(0);
            $table->integer('visit_count')->default(0);
            $table->boolean('is_doubtful')->default(false);
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_answered_at')->nullable();
            $table->timestamps();
            $table->unique(['tryout_attempt_id', 'question_id'], 'uq_attempt_question');
        });

        Schema::create('competency_diagnostics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->string('category', 50)->nullable();
            $table->string('chapter', 150)->nullable();
            $table->string('sub_chapter', 150)->nullable();
            $table->integer('total_answered')->default(0);
            $table->integer('total_correct')->default(0);
            $table->double('accuracy_percentage')->default(0);
            $table->integer('total_time_seconds')->default(0);
            $table->double('avg_time_seconds')->default(0);
            $table->enum('status_label', ['Unggul', 'Cukup', 'Lemah'])->default('Lemah');
            $table->timestamps();
        });

        // =====================================================================
        // 8. MONITORING AKTIVITAS, ERROR AKSES & LAPORAN/SARAN/KRITIKAN USER
        // =====================================================================
        Schema::create('user_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_role', 30)->default('guest');
            $table->string('module', 50);
            $table->string('action', 80);
            $table->text('description');
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('http_method', 10)->default('GET');
            $table->string('route_name', 150)->nullable();
            $table->text('url');
            $table->unsignedSmallInteger('status_code')->default(200);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('user_id', 'idx_ual_user_id');
            $table->index(['module', 'action'], 'idx_ual_module_action');
            $table->index(['subject_type', 'subject_id'], 'idx_ual_subject');
            $table->index('created_at', 'idx_ual_created_at');
        });

        Schema::create('access_error_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_role', 30)->default('guest');
            $table->string('feature_module', 50);
            $table->enum('error_type', [
                'auth_error',
                'access_denied',
                'not_found',
                'validation_error',
                'csrf_expired',
                'rate_limit',
                'server_exception',
                'client_ajax_error',
            ])->default('server_exception');
            $table->unsignedSmallInteger('http_status')->default(500);
            $table->string('error_code', 60)->nullable();
            $table->text('error_message');
            $table->string('exception_class')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedInteger('line_number')->nullable();
            $table->string('route_name', 150)->nullable();
            $table->string('http_method', 10)->default('GET');
            $table->text('url');
            $table->json('request_payload')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->boolean('is_resolved')->default(false);
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index('feature_module', 'idx_ael_feature');
            $table->index(['error_type', 'http_status'], 'idx_ael_type_status');
            $table->index('is_resolved', 'idx_ael_resolved');
            $table->index('user_id', 'idx_ael_user_id');
            $table->index('created_at', 'idx_ael_created_at');
        });

        Schema::create('user_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reporter_name', 150)->nullable();
            $table->string('reporter_email', 150)->nullable();
            $table->enum('type', ['report', 'suggestion', 'criticism', 'question_error'])->default('suggestion');
            $table->string('category', 50)->default('umum');
            $table->string('subject', 200);
            $table->text('message');
            $table->string('related_type', 60)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->string('page_url', 500)->nullable();
            $table->string('attachment_url', 255)->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->enum('priority', ['low', 'normal', 'high', 'urgent'])->default('normal');
            $table->enum('status', ['open', 'in_review', 'resolved', 'closed'])->default('open');
            $table->text('admin_reply')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->boolean('is_anonymous')->default(false);
            $table->timestamps();

            $table->index(['type', 'status'], 'idx_fb_type_status');
            $table->index(['related_type', 'related_id'], 'idx_fb_related');
            $table->index('created_at', 'idx_fb_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_feedbacks');
        Schema::dropIfExists('access_error_logs');
        Schema::dropIfExists('user_activity_logs');
        Schema::dropIfExists('competency_diagnostics');
        Schema::dropIfExists('tryout_answers');
        Schema::dropIfExists('tryout_attempts');
        Schema::dropIfExists('user_accesses');
        Schema::dropIfExists('voucher_usages');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('package_items');
        Schema::dropIfExists('packages');
        Schema::dropIfExists('tryout_questions');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('tryout_category_rules');
        Schema::dropIfExists('tryouts');
        Schema::dropIfExists('user_material_progress');
        Schema::dropIfExists('materials');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('programs');
        Schema::dropIfExists('landing_features');
        Schema::dropIfExists('landing_menus');
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('user_profiles');
        Schema::dropIfExists('users');
    }
};
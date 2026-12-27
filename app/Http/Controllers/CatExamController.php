<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class CatExamController extends Controller
{
    /**
     * Header keamanan tambahan: mencegah caching soal di browser & embed iframe
     */
    private function securityHeaders(): array
    {
        return [
            'Cache-Control'          => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'                 => 'no-cache',
            'Expires'                => 'Sat, 01 Jan 2000 00:00:00 GMT',
            'X-Frame-Options'        => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    /**
     * Normalisasi URL gambar soal/opsi agar link Google Drive (/file/d/.../view)
     * maupun path lokal bisa langsung tampil di tag <img>.
     */
    private function normalizeImageUrl(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }

        $url = trim($url);

        // Konversi berbagai format link Google Drive ke endpoint thumbnail resolusi tinggi
        if (preg_match('/(?:drive\.google\.com|docs\.google\.com|lh3\.googleusercontent\.com)/i', $url)) {
            $fileId = null;

            if (preg_match('/\/file\/d\/([a-zA-Z0-9_-]+)/', $url, $m)) {
                $fileId = $m[1];
            } elseif (preg_match('/\/d\/([a-zA-Z0-9_-]+)/', $url, $m)) {
                $fileId = $m[1];
            } elseif (preg_match('/[?&]id=([a-zA-Z0-9_-]+)/', $url, $m)) {
                $fileId = $m[1];
            }

            if ($fileId) {
                return "https://drive.google.com/thumbnail?id={$fileId}&sz=w1600";
            }
        }

        // Jika URL eksternal penuh (http/https) atau base64 data URI
        if (preg_match('/^(https?:\/\/|data:image\/)/i', $url)) {
            return $url;
        }

        // Jika path lokal (misal: storage/questions/soal1.png)
        return asset(ltrim($url, '/'));
    }

    /**
     * Verifikasi apakah user memiliki hak akses aktif ke tryout melalui user_accesses -> package_items
     */
    private function hasTryoutAccess($user, int $tryoutId): bool
    {
        if (!$user) {
            return false;
        }

        // Admin diizinkan mengakses untuk keperluan pratinjau / pengujian soal
        if (($user->role ?? null) === 'admin') {
            return true;
        }

        $now = Carbon::now();

        return DB::table('user_accesses')
            ->join('package_items', 'user_accesses.package_id', '=', 'package_items.package_id')
            ->join('tryouts', 'package_items.item_id', '=', 'tryouts.id')
            ->where('user_accesses.user_id', $user->id)
            ->where('package_items.item_type', 'tryout')
            ->where('package_items.item_id', $tryoutId)
            ->where('tryouts.is_active', 1)
            ->where(function ($q) use ($now) {
                $q->whereNull('user_accesses.expires_at')
                    ->orWhere('user_accesses.expires_at', '>=', $now);
            })
            ->exists();
    }

    /**
     * 1. Menampilkan Halaman Penjelasan Tryout & Mesin CAT
     */
    public function show($id)
    {
        $user = Auth::user();
        if (!$user) {
            ActivityLogger::logError(
                errorType: 'auth_error',
                message: "Pengguna belum login mencoba membuka halaman Tryout CAT #{$id}.",
                httpStatus: 401,
                featureModule: 'tryout_cat',
                errorCode: 'CAT_UNAUTHENTICATED'
            );
            return redirect()->route('login')->with('error', 'Silakan login terlebih dahulu.');
        }

        $tryoutQuery = DB::table('tryouts')->where('tryouts.id', $id);

        if (Schema::hasColumn('tryouts', 'program_id')) {
            $tryoutQuery->leftJoin('programs', 'tryouts.program_id', '=', 'programs.id')
                ->select('tryouts.*', 'programs.name as program_name');
        }

        $tryout = $tryoutQuery->first();

        if (!$tryout) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Tryout #{$id} tidak ditemukan saat membuka halaman CAT.",
                httpStatus: 404,
                featureModule: 'tryout_cat',
                errorCode: 'TRYOUT_NOT_FOUND'
            );
            return redirect()->route('dashboard.tryouts')->with('error', 'Paket Tryout tidak ditemukan.');
        }

        // Proteksi akses: pastikan user sudah membeli paket yang berisi tryout ini
        if (!$this->hasTryoutAccess($user, (int) $tryout->id)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "Akses ditolak ke Tryout #{$tryout->id} ({$tryout->title}): paket belum dibeli atau masa aktif habis.",
                httpStatus: 403,
                featureModule: 'tryout_cat',
                errorCode: 'TRYOUT_PACKAGE_LOCKED',
                extraPayload: ['tryout_id' => $tryout->id, 'tryout_title' => $tryout->title]
            );
            return redirect()->route('dashboard.tryouts')
                ->with('error', 'Anda belum memiliki akses ke tryout ini atau masa aktif paket Anda sudah berakhir.');
        }

        // Ambil aturan urutan kategori & kuota soal jika tabel tryout_category_rules ada
        $rules = collect();
        if (Schema::hasTable('tryout_category_rules')) {
            $rules = DB::table('tryout_category_rules')
                ->where('tryout_id', $id)
                ->orderBy('sort_order', 'asc')
                ->get();
        }

        // Cek sesi ujian yang masih aktif (finished_at IS NULL) dan waktunya belum habis
        $activeAttempt = DB::table('tryout_attempts')
            ->where('user_id', $user->id)
            ->where('tryout_id', $id)
            ->whereNull('finished_at')
            ->orderByDesc('id')
            ->first();

        if ($activeAttempt) {
            $startedAt = Carbon::parse($activeAttempt->started_at);
            $endTime   = $startedAt->copy()->addMinutes($tryout->duration_minutes ?: 30);

            // Jika sesi lama sudah lewat batas waktu, otomatis tutup sesi tersebut
            if (Carbon::now()->greaterThanOrEqualTo($endTime)) {
                DB::table('tryout_attempts')
                    ->where('id', $activeAttempt->id)
                    ->update([
                        'finished_at' => $endTime,
                        'updated_at'  => now(),
                    ]);
                $activeAttempt = null;
            }
        }

        ActivityLogger::log(
            module: 'tryout',
            action: 'view_tryout_briefing',
            description: "Membuka halaman briefing Tryout: {$tryout->title}.",
            subjectType: 'tryouts',
            subjectId: (int) $tryout->id,
            metadata: ['has_active_attempt' => (bool) $activeAttempt]
        );

        return response()
            ->view('dashboard.cat-exam', compact('user', 'tryout', 'rules', 'activeAttempt'))
            ->withHeaders($this->securityHeaders());
    }

    /**
     * 2. Konfirmasi Mulai Ujian: Buat Attempt, Acak Soal per Kategori, & Mulai Timer
     */
    public function startExam(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user) {
            ActivityLogger::logError(
                errorType: 'auth_error',
                message: "Gagal startExam Tryout #{$id}: sesi login berakhir.",
                httpStatus: 401,
                featureModule: 'tryout_cat',
                errorCode: 'START_EXAM_UNAUTHENTICATED'
            );
            return response()->json([
                'status'  => 'error',
                'message' => 'Sesi login berakhir. Silakan login kembali.',
            ], 401);
        }

        $tryout = DB::table('tryouts')->where('id', $id)->first();
        if (!$tryout) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Gagal startExam: Paket Tryout #{$id} tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'tryout_cat',
                errorCode: 'TRYOUT_NOT_FOUND'
            );
            return response()->json([
                'status'  => 'error',
                'message' => 'Paket Tryout tidak ditemukan.',
            ], 404);
        }

        // Proteksi akses via endpoint AJAX startExam
        if (!$this->hasTryoutAccess($user, (int) $tryout->id)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "Percobaan AJAX startExam ditolak pada Tryout #{$tryout->id} ({$tryout->title}): paket terkunci.",
                httpStatus: 403,
                featureModule: 'tryout_cat',
                errorCode: 'TRYOUT_PACKAGE_LOCKED',
                extraPayload: ['tryout_id' => $tryout->id]
            );
            return response()->json([
                'status'  => 'error',
                'message' => 'Anda belum memiliki akses ke tryout ini. Silakan beli paket terlebih dahulu.',
            ], 403);
        }

        $now = Carbon::now();

        // Cek apakah ada attempt yang sedang berjalan (finished_at IS NULL)
        $attempt = DB::table('tryout_attempts')
            ->where('user_id', $user->id)
            ->where('tryout_id', $id)
            ->whereNull('finished_at')
            ->orderByDesc('id')
            ->first();

        // Jika ada attempt menggantung tapi waktunya sudah habis, tutup dulu
        if ($attempt) {
            $startedCheck = Carbon::parse($attempt->started_at);
            $endCheck     = $startedCheck->copy()->addMinutes($tryout->duration_minutes ?: 30);

            if ($now->greaterThanOrEqualTo($endCheck)) {
                DB::table('tryout_attempts')
                    ->where('id', $attempt->id)
                    ->update([
                        'finished_at' => $endCheck,
                        'updated_at'  => $now,
                    ]);
                $attempt = null;
            }
        }

        $isNewAttempt = false;

        if (!$attempt) {
            $isNewAttempt        = true;
            $selectedQuestionIds = [];

            // A. Jika ada tabel tryout_category_rules & tryout_questions, acak sesuai kuota per kategori
            if (Schema::hasTable('tryout_category_rules') && Schema::hasTable('tryout_questions')) {
                $rules = DB::table('tryout_category_rules')
                    ->where('tryout_id', $id)
                    ->orderBy('sort_order', 'asc')
                    ->get();

                foreach ($rules as $rule) {
                    $query = DB::table('tryout_questions')
                        ->join('questions', 'tryout_questions.question_id', '=', 'questions.id')
                        ->where('tryout_questions.tryout_id', $id)
                        ->where('tryout_questions.category', $rule->category);

                    if ($rule->is_randomized ?? true) {
                        $query->inRandomOrder();
                    } else {
                        $query->orderBy('tryout_questions.question_number', 'asc');
                    }

                    $catIds = $query->limit($rule->display_quota)
                        ->pluck('questions.id')
                        ->toArray();

                    $selectedQuestionIds = array_merge($selectedQuestionIds, $catIds);
                }
            }

            // B. Fallback 1: Ambil dari tabel questions berdasarkan tryout_id
            if (empty($selectedQuestionIds)) {
                $selectedQuestionIds = DB::table('questions')
                    ->where('tryout_id', $id)
                    ->orderBy('id', 'asc')
                    ->pluck('id')
                    ->toArray();
            }

            // C. Fallback 2: Ambil soal dari bank soal umum jika tryout ini belum punya soal spesifik
            if (empty($selectedQuestionIds)) {
                $selectedQuestionIds = DB::table('questions')
                    ->limit($tryout->total_questions ?: 30)
                    ->pluck('id')
                    ->toArray();
            }

            $selectedQuestionIds = array_values(array_unique($selectedQuestionIds));

            // Siapkan data insert ke tryout_attempts sesuai kolom yang ada di database
            $attemptData = [
                'user_id'     => $user->id,
                'tryout_id'   => $id,
                'started_at'  => $now,
                'finished_at' => null,
                'total_score' => 0,
                'is_passed'   => 0,
                'created_at'  => $now,
                'updated_at'  => $now,
            ];

            if (Schema::hasColumn('tryout_attempts', 'question_snapshot_ids')) {
                $attemptData['question_snapshot_ids'] = json_encode($selectedQuestionIds);
            }

            $attemptId = DB::table('tryout_attempts')->insertGetId($attemptData);

            // Inisialisasi baris jawaban di tryout_answers agar urutan soal terkunci
            $hasCategoryCol   = Schema::hasColumn('tryout_answers', 'category');
            $hasAssignedNoCol = Schema::hasColumn('tryout_answers', 'assigned_number');
            $questionsMap     = DB::table('questions')->whereIn('id', $selectedQuestionIds)->get()->keyBy('id');

            foreach ($selectedQuestionIds as $idx => $qId) {
                $qObj = $questionsMap[$qId] ?? null;

                $ansInsert = [
                    'tryout_attempt_id'  => $attemptId,
                    'question_id'        => $qId,
                    'question_option_id' => null,
                    'score_earned'       => 0,
                    'time_spent_seconds' => 0,
                    'visit_count'        => 0,
                    'is_doubtful'        => 0,
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ];

                if ($hasCategoryCol) {
                    $ansInsert['category'] = $qObj->category ?? 'UMUM';
                }
                if ($hasAssignedNoCol) {
                    $ansInsert['assigned_number'] = $idx + 1;
                }

                DB::table('tryout_answers')->insert($ansInsert);
            }

            $attempt = DB::table('tryout_attempts')->where('id', $attemptId)->first();
        }

        // Hitung sisa waktu ujian dalam detik
        $startedAt        = Carbon::parse($attempt->started_at);
        $endTime          = $startedAt->copy()->addMinutes($tryout->duration_minutes ?: 30);
        $remainingSeconds = max(0, (int) $now->diffInSeconds($endTime, false));

        // Ambil daftar soal sesuai urutan di tryout_answers
        $answerRows = DB::table('tryout_answers')
            ->where('tryout_attempt_id', $attempt->id)
            ->orderBy('id', 'asc')
            ->get();

        $hasSubjCode   = Schema::hasColumn('subjects', 'code');
        $questionsData = [];

        foreach ($answerRows as $index => $ans) {
            $qQuery = DB::table('questions')
                ->leftJoin('topics', 'questions.topic_id', '=', 'topics.id')
                ->leftJoin('subjects', 'topics.subject_id', '=', 'subjects.id')
                ->select(
                    'questions.*',
                    'topics.name as topic_name',
                    'subjects.name as subject_name'
                )
                ->where('questions.id', $ans->question_id);

            if ($hasSubjCode) {
                $qQuery->addSelect('subjects.code as subject_code');
            }

            $q = $qQuery->first();

            if ($q) {
                $options = DB::table('question_options')
                    ->where('question_id', $q->id)
                    ->orderBy('option_label', 'asc')
                    ->get()
                    ->map(function ($opt) {
                        return [
                            'id'    => $opt->id,
                            'label' => trim($opt->option_label),
                            'text'  => $opt->option_text,
                            'image' => $this->normalizeImageUrl($opt->option_image ?? null),
                        ];
                    });

                $categoryLabel = $q->category ?? ($q->subject_code ?? 'CAT');
                $chapterLabel  = $q->chapter ?? ($q->subject_name ?? 'Materi Ujian');
                $subChapLabel  = $q->sub_chapter ?? ($q->topic_name ?? 'Sub-Topik');

                $questionsData[] = [
                    'number'             => $index + 1,
                    'question_id'        => $q->id,
                    'category'           => $categoryLabel,
                    'chapter'            => $chapterLabel,
                    'sub_chapter'        => $subChapLabel,
                    'question_text'      => $q->question_text,
                    'question_image'     => $this->normalizeImageUrl($q->question_image ?? null),
                    'ideal_time_seconds' => $q->ideal_time_seconds ?? 54,
                    'selected_option_id' => $ans->question_option_id,
                    'selected_label'     => $this->getOptionLabel($options, $ans->question_option_id),
                    'is_doubtful'        => (bool) ($ans->is_doubtful ?? false),
                    'time_spent_seconds' => (int) ($ans->time_spent_seconds ?? 0),
                    'options'            => $options,
                ];
            }
        }

        ActivityLogger::log(
            module: 'tryout',
            action: $isNewAttempt ? 'tryout_started' : 'tryout_resumed',
            description: ($isNewAttempt ? 'Memulai' : 'Melanjutkan') . " pengerjaan Tryout: {$tryout->title} (Attempt #{$attempt->id}, " . count($questionsData) . " soal).",
            subjectType: 'tryout_attempts',
            subjectId: (int) $attempt->id,
            metadata: [
                'tryout_id'         => (int) $tryout->id,
                'duration_minutes'  => $tryout->duration_minutes ?: 30,
                'remaining_seconds' => $remainingSeconds,
                'questions_count'   => count($questionsData),
            ]
        );

        return response()->json([
            'status'            => 'success',
            'attempt_id'        => $attempt->id,
            'remaining_seconds' => $remainingSeconds,
            'duration_minutes'  => $tryout->duration_minutes ?: 30,
            'questions'         => $questionsData,
        ])->withHeaders($this->securityHeaders());
    }

    private function getOptionLabel($options, $optionId)
    {
        if (!$optionId) {
            return null;
        }
        foreach ($options as $opt) {
            if ($opt['id'] == $optionId) {
                return $opt['label'];
            }
        }
        return null;
    }

    /**
     * 3. Simpan / Hapus Jawaban Peserta, Status Ragu-ragu, & Akumulasi Waktu per Soal
     * Mendukung action_type:
     * - 'save'  : menyimpan opsi jawaban terpilih (atau menghapus jika option_id null)
     * - 'clear' : menghapus jawaban yang sebelumnya dipilih
     * - 'doubt' : mengubah status ragu-ragu tanpa mengubah jawaban & tanpa menambah visit_count
     * - 'skip'  : melewati/berpindah soal (mencatat delta waktu & status ragu-ragu)
     */
    public function saveAnswer(Request $request, $attemptId)
    {
        $user = Auth::user();
        if (!$user) {
            ActivityLogger::logError(
                errorType: 'auth_error',
                message: "Gagal saveAnswer pada Attempt #{$attemptId}: pengguna tidak terautentikasi.",
                httpStatus: 401,
                featureModule: 'tryout_cat',
                errorCode: 'SAVE_ANSWER_UNAUTHENTICATED'
            );
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        // Validasi sesi milik user yang sedang login & belum selesai
        $attempt = DB::table('tryout_attempts')
            ->where('id', $attemptId)
            ->where('user_id', $user->id)
            ->first();

        if (!$attempt) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Gagal saveAnswer: Sesi ujian Attempt #{$attemptId} tidak ditemukan atau bukan milik user #{$user->id}.",
                httpStatus: 404,
                featureModule: 'tryout_cat',
                errorCode: 'ATTEMPT_NOT_FOUND'
            );
            return response()->json(['status' => 'error', 'message' => 'Sesi ujian tidak ditemukan'], 404);
        }

        if (!is_null($attempt->finished_at)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "Percobaan menyimpan jawaban pada sesi Attempt #{$attemptId} yang sudah selesai.",
                httpStatus: 403,
                featureModule: 'tryout_cat',
                errorCode: 'ATTEMPT_ALREADY_FINISHED'
            );
            return response()->json(['status' => 'error', 'message' => 'Sesi ujian sudah selesai'], 403);
        }

        $questionId   = $request->input('question_id');
        $rawOptionId  = $request->input('option_id');
        $optionId     = ($rawOptionId === null || $rawOptionId === '') ? null : (int) $rawOptionId;
        $deltaSeconds = max(0, (int) $request->input('delta_seconds', 0));
        $isDoubtful   = $request->boolean('is_doubtful', false);
        $actionType   = (string) $request->input('action_type', 'save'); // save | clear | doubt | skip

        $existing = DB::table('tryout_answers')
            ->where('tryout_attempt_id', $attemptId)
            ->where('question_id', $questionId)
            ->first();

        if (!$existing) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Data soal #{$questionId} tidak ditemukan dalam Attempt #{$attemptId}.",
                httpStatus: 404,
                featureModule: 'tryout_cat',
                errorCode: 'ATTEMPT_QUESTION_NOT_FOUND'
            );
            return response()->json(['status' => 'error', 'message' => 'Data soal tidak ditemukan'], 404);
        }

        // Tentukan opsi akhir berdasarkan jenis aksi
        if ($actionType === 'clear') {
            $finalOptionId = null;
        } elseif ($actionType === 'save') {
            $finalOptionId = $optionId;
        } else {
            // 'skip' atau 'doubt': pertahankan jawaban yang ada
            $finalOptionId = $existing->question_option_id ? (int) $existing->question_option_id : null;
        }

        $scoreWeight = 0;
        if ($finalOptionId) {
            $opt = DB::table('question_options')
                ->where('id', $finalOptionId)
                ->where('question_id', $questionId)
                ->first();
            $scoreWeight = $opt ? (int) $opt->score_weight : 0;
        }

        // Hitung last_answered_at secara akurat (null jika dihapus)
        if ($actionType === 'clear' || ($actionType === 'save' && is_null($finalOptionId))) {
            $lastAnsweredAt = null;
        } elseif ($actionType === 'save' && !is_null($finalOptionId)) {
            $lastAnsweredAt = now();
        } else {
            $lastAnsweredAt = $existing->last_answered_at;
        }

        // Tambah visit_count hanya saat berpindah soal (ada delta waktu) agar statistik kunjungan akurat
        $visitIncrement = ($deltaSeconds > 0 && in_array($actionType, ['save', 'skip'], true)) ? 1 : 0;

        DB::table('tryout_answers')
            ->where('id', $existing->id)
            ->update([
                'question_option_id' => $finalOptionId,
                'score_earned'       => $scoreWeight,
                'is_doubtful'        => $isDoubtful ? 1 : 0,
                'first_opened_at'    => $existing->first_opened_at ?? now(),
                'last_answered_at'   => $lastAnsweredAt,
                'time_spent_seconds' => DB::raw("time_spent_seconds + {$deltaSeconds}"),
                'visit_count'        => DB::raw("visit_count + {$visitIncrement}"),
                'updated_at'         => now(),
            ]);

        $updated = DB::table('tryout_answers')->where('id', $existing->id)->first();

        $logAction = match ($actionType) {
            'clear' => 'question_cleared',
            'doubt' => 'question_doubt_toggled',
            'skip'  => 'question_skipped',
            default => $finalOptionId ? 'question_answered' : 'question_cleared',
        };

        $logDesc = match ($logAction) {
            'question_cleared'       => "Menghapus jawaban soal #{$questionId} pada Attempt #{$attemptId}.",
            'question_doubt_toggled' => ($isDoubtful ? 'Menandai ragu-ragu' : 'Menghapus tanda ragu-ragu') . " soal #{$questionId} pada Attempt #{$attemptId}.",
            'question_skipped'       => "Melewati/berpindah dari soal #{$questionId} pada Attempt #{$attemptId} (+{$deltaSeconds} dtk).",
            default                  => "Menyimpan jawaban soal #{$questionId} pada Attempt #{$attemptId} (+{$deltaSeconds} dtk).",
        };

        ActivityLogger::log(
            module: 'tryout',
            action: $logAction,
            description: $logDesc,
            subjectType: 'tryout_attempts',
            subjectId: (int) $attemptId,
            metadata: [
                'question_id'        => (int) $questionId,
                'question_option_id' => $finalOptionId,
                'is_doubtful'        => $isDoubtful,
                'delta_seconds'      => $deltaSeconds,
                'total_time_spent'   => (int) $updated->time_spent_seconds,
            ]
        );

        return response()->json([
            'status'             => 'success',
            'question_option_id' => $updated->question_option_id,
            'is_doubtful'        => (bool) $updated->is_doubtful,
            'time_spent_seconds' => (int) $updated->time_spent_seconds,
            'visit_count'        => (int) $updated->visit_count,
        ])->withHeaders($this->securityHeaders());
    }

    /**
     * 4. Selesaikan Ujian, Hitung Skor Total, Passing Grade per Kategori, & Update competency_diagnostics
     */
    public function finishExam(Request $request, $attemptId)
    {
        $user = Auth::user();
        if (!$user) {
            ActivityLogger::logError(
                errorType: 'auth_error',
                message: "Gagal finishExam pada Attempt #{$attemptId}: pengguna tidak terautentikasi.",
                httpStatus: 401,
                featureModule: 'tryout_cat',
                errorCode: 'FINISH_EXAM_UNAUTHENTICATED'
            );
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated'], 401);
        }

        $attempt = DB::table('tryout_attempts')
            ->where('id', $attemptId)
            ->where('user_id', $user->id)
            ->first();

        if (!$attempt) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Gagal finishExam: Sesi ujian Attempt #{$attemptId} tidak ditemukan atau bukan milik user #{$user->id}.",
                httpStatus: 404,
                featureModule: 'tryout_cat',
                errorCode: 'ATTEMPT_NOT_FOUND'
            );
            return response()->json(['status' => 'error', 'message' => 'Sesi ujian tidak ditemukan'], 404);
        }

        // Update tambahan waktu pada soal terakhir yang sedang dibuka saat klik Selesai
        if ($request->filled('last_question_id') && is_null($attempt->finished_at)) {
            $delta = max(0, (int) $request->input('last_delta_seconds', 0));
            DB::table('tryout_answers')
                ->where('tryout_attempt_id', $attemptId)
                ->where('question_id', $request->input('last_question_id'))
                ->update([
                    'time_spent_seconds' => DB::raw("time_spent_seconds + {$delta}"),
                    'visit_count'        => DB::raw("visit_count + 1"),
                    'updated_at'         => now(),
                ]);
        }

        // Hitung total skor seluruh jawaban pada sesi ini
        $totalScore = (int) DB::table('tryout_answers')
            ->where('tryout_attempt_id', $attemptId)
            ->sum('score_earned');

        // Evaluasi kelulusan Passing Grade per kategori (tryout_category_rules)
        $isPassed = true;
        if (Schema::hasTable('tryout_category_rules')) {
            $rules = DB::table('tryout_category_rules')
                ->where('tryout_id', $attempt->tryout_id)
                ->get();

            if ($rules->count() > 0) {
                $scoresByCategory = DB::table('tryout_answers')
                    ->join('questions', 'tryout_answers.question_id', '=', 'questions.id')
                    ->where('tryout_answers.tryout_attempt_id', $attemptId)
                    ->selectRaw('UPPER(COALESCE(tryout_answers.category, questions.category, "UMUM")) as cat_key, SUM(tryout_answers.score_earned) as cat_score')
                    ->groupBy('cat_key')
                    ->pluck('cat_score', 'cat_key');

                foreach ($rules as $rule) {
                    $catKey         = strtoupper($rule->category);
                    $earnedCatScore = (int) ($scoresByCategory[$catKey] ?? 0);
                    if ($earnedCatScore < (int) $rule->passing_grade) {
                        $isPassed = false;
                        break;
                    }
                }
            } else {
                $isPassed = $totalScore >= 65;
            }
        } else {
            $isPassed = $totalScore >= 65;
        }

        // Tandai sesi tryout selesai dengan mengisi finished_at & is_passed
        DB::table('tryout_attempts')
            ->where('id', $attemptId)
            ->update([
                'finished_at' => $attempt->finished_at ?? now(),
                'total_score' => $totalScore,
                'is_passed'   => $isPassed ? 1 : 0,
                'updated_at'  => now(),
            ]);

        // =====================================================================
        // UPDATE OTOMATIS TABEL `competency_diagnostics` PER TOPIK
        // =====================================================================
        $userTopicAnswers = DB::table('tryout_answers')
            ->join('tryout_attempts', 'tryout_answers.tryout_attempt_id', '=', 'tryout_attempts.id')
            ->join('questions', 'tryout_answers.question_id', '=', 'questions.id')
            ->leftJoin('topics', 'questions.topic_id', '=', 'topics.id')
            ->where('tryout_attempts.user_id', $attempt->user_id)
            ->whereNotNull('tryout_attempts.finished_at')
            ->whereNotNull('questions.topic_id')
            ->select(
                'questions.topic_id',
                'topics.name as topic_name',
                'tryout_answers.score_earned',
                'tryout_answers.time_spent_seconds',
                'questions.category as q_category',
                'questions.chapter as q_chapter',
                'questions.sub_chapter as q_sub_chapter'
            )
            ->get()
            ->groupBy('topic_id');

        $hasDiagCategory = Schema::hasColumn('competency_diagnostics', 'category');
        $hasDiagChapter  = Schema::hasColumn('competency_diagnostics', 'chapter');
        $hasDiagSubChap  = Schema::hasColumn('competency_diagnostics', 'sub_chapter');

        foreach ($userTopicAnswers as $topicId => $items) {
            $totalAnswered = $items->count();
            $totalCorrect  = $items->where('score_earned', '>=', 4)->count();
            $totalTime     = (int) $items->sum('time_spent_seconds');
            $avgTime       = $totalAnswered > 0 ? round($totalTime / $totalAnswered, 1) : 0;
            $accuracy      = $totalAnswered > 0 ? round(($totalCorrect / $totalAnswered) * 100, 1) : 0;

            $statusLabel = 'Lemah';
            if ($accuracy >= 75) {
                $statusLabel = 'Unggul';
            } elseif ($accuracy >= 50) {
                $statusLabel = 'Cukup';
            }

            $firstItem = $items->first();

            $diagPayload = [
                'total_answered'      => $totalAnswered,
                'total_correct'       => $totalCorrect,
                'accuracy_percentage' => $accuracy,
                'total_time_seconds'  => $totalTime,
                'avg_time_seconds'    => $avgTime,
                'status_label'        => $statusLabel,
                'updated_at'          => now(),
            ];

            if ($hasDiagCategory) {
                $diagPayload['category'] = $firstItem->q_category ?? 'UMUM';
            }
            if ($hasDiagChapter) {
                $diagPayload['chapter'] = $firstItem->q_chapter ?? 'Materi Ujian';
            }
            if ($hasDiagSubChap) {
                $diagPayload['sub_chapter'] = $firstItem->q_sub_chapter ?? ($firstItem->topic_name ?? 'Sub-Topik');
            }

            $existingDiag = DB::table('competency_diagnostics')
                ->where('user_id', $attempt->user_id)
                ->where('topic_id', $topicId)
                ->first();

            if ($existingDiag) {
                DB::table('competency_diagnostics')
                    ->where('id', $existingDiag->id)
                    ->update($diagPayload);
            } else {
                $diagPayload['user_id']    = $attempt->user_id;
                $diagPayload['topic_id']   = $topicId;
                $diagPayload['created_at'] = now();
                DB::table('competency_diagnostics')->insert($diagPayload);
            }
        }

        $tryoutTitle = DB::table('tryouts')->where('id', $attempt->tryout_id)->value('title') ?? "Tryout #{$attempt->tryout_id}";

        ActivityLogger::log(
            module: 'tryout',
            action: 'tryout_submitted',
            description: "Menyelesaikan Tryout: {$tryoutTitle} (Attempt #{$attemptId}) dengan skor {$totalScore} (" . ($isPassed ? 'Lulus PG' : 'Belum Lulus PG') . ").",
            subjectType: 'tryout_attempts',
            subjectId: (int) $attemptId,
            metadata: [
                'tryout_id'   => (int) $attempt->tryout_id,
                'total_score' => $totalScore,
                'is_passed'   => $isPassed,
            ]
        );

        $redirectUrl = Route::has('dashboard.analysis')
            ? route('dashboard.analysis', $attemptId)
            : url('/dashboard');

        return response()->json([
            'status'       => 'success',
            'total_score'  => $totalScore,
            'is_passed'    => $isPassed,
            'redirect_url' => $redirectUrl,
        ])->withHeaders($this->securityHeaders());
    }
}
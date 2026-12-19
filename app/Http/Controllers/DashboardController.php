<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DashboardController extends Controller
{
    /**
     * Arahkan otomatis jika user bukan peserta (student) agar alur panel konsisten.
     */
    private function redirectIfNonStudent($user)
    {
        if ($user->role === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        if ($user->role === 'instructor') {
            return redirect()->route('pengajar.dashboard');
        }

        return null;
    }

    /**
     * Ambil daftar paket aktif yang dimiliki user dari tabel user_accesses
     */
    private function getActiveUserPackages($userId)
    {
        $now = Carbon::now();

        return DB::table('user_accesses')
            ->join('packages', 'user_accesses.package_id', '=', 'packages.id')
            ->where('user_accesses.user_id', $userId)
            ->where(function ($q) use ($now) {
                $q->whereNull('user_accesses.expires_at')
                    ->orWhere('user_accesses.expires_at', '>=', $now);
            })
            ->select(
                'user_accesses.id as access_id',
                'user_accesses.expires_at',
                'user_accesses.created_at as purchased_at',
                'packages.id as package_id',
                'packages.name as package_name',
                'packages.type as package_type',
                'packages.badge_text',
                'packages.sort_order'
            )
            ->orderBy('packages.sort_order')
            ->orderByRaw('CASE WHEN user_accesses.expires_at IS NULL THEN 1 ELSE 0 END DESC')
            ->orderByDesc('user_accesses.expires_at')
            ->get()
            ->unique('package_id')
            ->values();
    }

    /**
     * Ambil daftar ID tryout aktif yang boleh diakses user berdasarkan paketnya
     */
    private function getAccessibleTryoutIds($userId): array
    {
        $packageIds = $this->getActiveUserPackages($userId)
            ->pluck('package_id')
            ->toArray();

        if (empty($packageIds)) {
            return [];
        }

        return DB::table('package_items')
            ->join('tryouts', 'package_items.item_id', '=', 'tryouts.id')
            ->whereIn('package_items.package_id', $packageIds)
            ->where('package_items.item_type', 'tryout')
            ->where('tryouts.is_active', 1)
            ->distinct()
            ->pluck('tryouts.id')
            ->toArray();
    }

    /**
     * Ambil sesi dengan nilai tertinggi untuk setiap tryout berbeda yang dimiliki user,
     * sekaligus hitung akumulasi peta kompetensi sub-topik khusus dari sesi-sesi terbaik tersebut.
     */
    private function getBestOwnedAttemptsData($userId): array
    {
        $accessibleTryoutIds = $this->getAccessibleTryoutIds($userId);

        $emptySummary = [
            'total_owned_tryouts'       => count($accessibleTryoutIds),
            'completed_tryouts'         => 0,
            'passed_count'              => 0,
            'failed_count'              => 0,
            'highest_score'             => 0,
            'avg_best_score'            => 0,
            'avg_accuracy'              => 0,
            'avg_speed'                 => 0,
            'total_questions_evaluated' => 0,
        ];

        $emptyDiagSummary = [
            'unggul'       => 0,
            'cukup'        => 0,
            'lemah'        => 0,
            'avg_accuracy' => 0,
            'avg_speed'    => 0,
        ];

        if (empty($accessibleTryoutIds)) {
            return [
                'bestAttempts'       => collect(),
                'diagnostics'        => collect(),
                'diagSummary'        => $emptyDiagSummary,
                'accumulatedSummary' => $emptySummary,
            ];
        }

        // 1. Ambil semua attempt pada tryout yang dimiliki user, urutkan dari skor tertinggi
        $allOwnedAttempts = DB::table('tryout_attempts')
            ->join('tryouts', 'tryout_attempts.tryout_id', '=', 'tryouts.id')
            ->where('tryout_attempts.user_id', $userId)
            ->whereIn('tryout_attempts.tryout_id', $accessibleTryoutIds)
            ->where(function ($q) {
                $q->whereNotNull('tryout_attempts.finished_at')
                    ->orWhere('tryout_attempts.total_score', '>', 0);
            })
            ->select(
                'tryout_attempts.*',
                'tryouts.title as tryout_title',
                'tryouts.type as tryout_type',
                'tryouts.duration_minutes',
                'tryouts.total_questions'
            )
            ->orderByDesc('tryout_attempts.total_score')
            ->orderByDesc('tryout_attempts.finished_at')
            ->orderByDesc('tryout_attempts.id')
            ->get();

        if ($allOwnedAttempts->isEmpty()) {
            return [
                'bestAttempts'       => collect(),
                'diagnostics'        => collect(),
                'diagSummary'        => $emptyDiagSummary,
                'accumulatedSummary' => $emptySummary,
            ];
        }

        // 2. Ambil tepat 1 sesi (nilai tertinggi) untuk setiap tryout_id yang berbeda
        $bestAttempts = $allOwnedAttempts
            ->groupBy('tryout_id')
            ->map(function ($group) {
                $best                 = $group->first();
                $best->attempts_count = $group->count();
                $best->is_passed      = (bool) $best->is_passed;
                $best->total_score    = (int) ($best->total_score ?? 0);
                return $best;
            })
            ->sort(function ($a, $b) {
                if ($a->total_score !== $b->total_score) {
                    return $b->total_score <=> $a->total_score;
                }
                return strcmp((string) ($b->finished_at ?? ''), (string) ($a->finished_at ?? ''));
            })
            ->values();

        $bestAttemptIds = $bestAttempts->pluck('id')->all();

        // 3. Ambil seluruh jawaban hanya dari sesi nilai tertinggi tiap tryout berbeda
        $bestAnswers = DB::table('tryout_answers as ans')
            ->join('tryout_attempts as ta', 'ta.id', '=', 'ans.tryout_attempt_id')
            ->join('questions as q', 'q.id', '=', 'ans.question_id')
            ->leftJoin('topics as top', 'top.id', '=', 'q.topic_id')
            ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
            ->whereIn('ans.tryout_attempt_id', $bestAttemptIds)
            ->select(
                'ans.tryout_attempt_id',
                'ans.question_id',
                'ans.question_option_id',
                'ans.score_earned',
                'ans.time_spent_seconds',
                'ta.tryout_id',
                'q.topic_id',
                'q.category as q_category',
                'q.chapter',
                'q.sub_chapter',
                'top.name as topic_name',
                'top.description as topic_desc',
                'sub.name as subject_name',
                'sub.code as subject_code'
            )
            ->get();

        // Ambil bobot maksimal per soal sekali query untuk akurasi yang tepat (termasuk soal TKP/parsial)
        $questionIds  = $bestAnswers->pluck('question_id')->unique()->filter()->values();
        $maxWeightMap = $questionIds->isNotEmpty()
            ? DB::table('question_options')
                ->whereIn('question_id', $questionIds)
                ->select('question_id', DB::raw('MAX(score_weight) as max_weight'))
                ->groupBy('question_id')
                ->pluck('max_weight', 'question_id')
            : collect();

        $bestAnswers->transform(function ($row) use ($maxWeightMap) {
            $maxWeight       = (int) ($maxWeightMap[$row->question_id] ?? 5);
            $isAnswered      = !is_null($row->question_option_id);
            $row->is_correct = $isAnswered && ((int) $row->score_earned >= $maxWeight && $maxWeight > 0);
            $row->group_key  = $row->topic_id
                ? 'topic_' . $row->topic_id
                : 'sub_' . strtolower(trim(($row->subject_code ?: $row->q_category ?: 'UMUM') . '_' . ($row->sub_chapter ?: 'Umum')));
            return $row;
        });

        // 4. Tempelkan metrik kecepatan & akurasi ke masing-masing kartu tryout terbaik
        $answersByAttempt = $bestAnswers->groupBy('tryout_attempt_id');

        $bestAttempts->transform(function ($att) use ($answersByAttempt) {
            $rows               = $answersByAttempt->get($att->id, collect());
            $totalQ             = $rows->count();
            $correctQ           = $rows->where('is_correct', true)->count();
            $att->avg_speed     = $totalQ > 0 ? (int) round($rows->avg('time_spent_seconds')) : 0;
            $att->accuracy      = $totalQ > 0 ? (int) round(($correctQ / $totalQ) * 100) : 0;
            $att->correct_count = $correctQ;
            $att->answered_rows = $totalQ;
            return $att;
        });

        // 5. Bangun Akumulasi Peta Kompetensi Sub-Topik dari tryout-tryout berbeda (nilai tertinggi saja)
        $accumulatedDiagnostics = $bestAnswers
            ->groupBy('group_key')
            ->map(function ($items) {
                $first         = $items->first();
                $totalAnswered = $items->count();
                $totalCorrect  = $items->where('is_correct', true)->count();
                $accuracy      = $totalAnswered > 0 ? round(($totalCorrect / $totalAnswered) * 100, 1) : 0;
                $avgTime       = $totalAnswered > 0 ? (int) round($items->avg('time_spent_seconds')) : 0;
                $tryoutsCount  = $items->pluck('tryout_id')->unique()->count();

                $statusLabel = $accuracy >= 75 ? 'Unggul' : ($accuracy >= 50 ? 'Cukup' : 'Lemah');

                return (object) [
                    'topic_id'            => $first->topic_id,
                    'subject_name'        => $first->subject_name ?: ($first->q_category ?: 'Kompetensi'),
                    'topic_name'          => $first->topic_name ?: ($first->sub_chapter ?: 'Sub-Topik Umum'),
                    'topic_desc'          => $first->topic_desc,
                    'total_answered'      => $totalAnswered,
                    'total_correct'       => $totalCorrect,
                    'tryouts_count'       => $tryoutsCount,
                    'accuracy_percentage' => $accuracy,
                    'avg_time_seconds'    => $avgTime,
                    'status_label'        => $statusLabel,
                ];
            })
            ->sortBy('accuracy_percentage')
            ->values();

        $totalEvaluated  = $bestAnswers->count();
        $totalCorrectAll = $bestAnswers->where('is_correct', true)->count();
        $overallAccuracy = $totalEvaluated > 0 ? round(($totalCorrectAll / $totalEvaluated) * 100, 1) : 0;
        $overallSpeed    = $totalEvaluated > 0 ? (int) round($bestAnswers->avg('time_spent_seconds')) : 0;

        $diagSummary = [
            'unggul'       => $accumulatedDiagnostics->where('status_label', 'Unggul')->count(),
            'cukup'        => $accumulatedDiagnostics->where('status_label', 'Cukup')->count(),
            'lemah'        => $accumulatedDiagnostics->where('status_label', 'Lemah')->count(),
            'avg_accuracy' => $overallAccuracy,
            'avg_speed'    => $overallSpeed,
        ];

        $accumulatedSummary = [
            'total_owned_tryouts'       => count($accessibleTryoutIds),
            'completed_tryouts'         => $bestAttempts->count(),
            'passed_count'              => $bestAttempts->where('is_passed', true)->count(),
            'failed_count'              => $bestAttempts->where('is_passed', false)->count(),
            'highest_score'             => (int) ($bestAttempts->max('total_score') ?? 0),
            'avg_best_score'            => (int) round($bestAttempts->avg('total_score') ?? 0),
            'avg_accuracy'              => $overallAccuracy,
            'avg_speed'                 => $overallSpeed,
            'total_questions_evaluated' => $totalEvaluated,
        ];

        return [
            'bestAttempts'       => $bestAttempts,
            'diagnostics'        => $accumulatedDiagnostics,
            'diagSummary'        => $diagSummary,
            'accumulatedSummary' => $accumulatedSummary,
        ];
    }

    /**
     * Data bersama untuk Master Template (frame-peserta.blade.php)
     */
    private function getFrameData($user): array
    {
        $settings = DB::table('site_settings')
            ->whereIn('key', ['brand_name', 'brand_subname', 'footer_whatsapp'])
            ->pluck('value', 'key');

        $diagnostics = DB::table('competency_diagnostics')
            ->join('topics', 'competency_diagnostics.topic_id', '=', 'topics.id')
            ->join('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->where('competency_diagnostics.user_id', $user->id)
            ->select(
                'competency_diagnostics.*',
                'topics.name as topic_name',
                'topics.description as topic_desc',
                'subjects.name as subject_name'
            )
            ->orderBy('accuracy_percentage', 'asc')
            ->get();

        $diagSummary = [
            'unggul'       => $diagnostics->where('status_label', 'Unggul')->count(),
            'cukup'        => $diagnostics->where('status_label', 'Cukup')->count(),
            'lemah'        => $diagnostics->where('status_label', 'Lemah')->count(),
            'avg_accuracy' => $diagnostics->count() > 0 ? round($diagnostics->avg('accuracy_percentage'), 1) : 0,
            'avg_speed'    => $diagnostics->count() > 0 ? round($diagnostics->avg('avg_time_seconds'), 0) : 0,
        ];

        $accessibleTryoutCount = count($this->getAccessibleTryoutIds($user->id));

        $navCounts = [
            'tryouts'  => $accessibleTryoutCount,
            'attempts' => DB::table('tryout_attempts')->where('user_id', $user->id)->count(),
            'lemah'    => $diagSummary['lemah'],
        ];

        return compact('user', 'settings', 'diagnostics', 'diagSummary', 'navCounts');
    }

    /**
     * Fitur 1: Ringkasan & Progres (/dashboard)
     */
    public function index()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $now  = Carbon::now();
        $data = $this->getFrameData($user);

        $data['myAccesses'] = DB::table('user_accesses')
            ->join('packages', 'user_accesses.package_id', '=', 'packages.id')
            ->where('user_accesses.user_id', $user->id)
            ->select('user_accesses.*', 'packages.name as package_name', 'packages.badge_text')
            ->orderByRaw('CASE WHEN user_accesses.expires_at IS NULL THEN 1 ELSE 0 END DESC')
            ->orderByDesc('user_accesses.expires_at')
            ->get()
            ->map(function ($acc) use ($now) {
                if (is_null($acc->expires_at)) {
                    $acc->days_remaining = null;
                    $acc->is_active      = true;
                } else {
                    $expires             = Carbon::parse($acc->expires_at);
                    $acc->days_remaining = max(0, (int) $now->diffInDays($expires, false));
                    $acc->is_active      = $expires->greaterThanOrEqualTo($now);
                }
                return $acc;
            });

        $data['attemptsHistory'] = DB::table('tryout_attempts')
            ->join('tryouts', 'tryout_attempts.tryout_id', '=', 'tryouts.id')
            ->where('tryout_attempts.user_id', $user->id)
            ->select('tryout_attempts.*', 'tryouts.title as tryout_title', 'tryouts.type as tryout_type')
            ->orderByDesc('tryout_attempts.finished_at')
            ->orderByDesc('tryout_attempts.id')
            ->get()
            ->map(function ($att) {
                $att->avg_speed = round(
                    DB::table('tryout_answers')->where('tryout_attempt_id', $att->id)->avg('time_spent_seconds') ?? 0
                );
                return $att;
            });

        $data['roleStats'] = null;

        return view('dashboard.pages.overview', $data);
    }

    /**
     * Fitur 2: Daftar Hasil & Diagnostik (/dashboard/diagnostik)
     */
    public function diagnostic()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $data     = $this->getFrameData($user);
        $bestData = $this->getBestOwnedAttemptsData($user->id);

        $data['bestAttempts']       = $bestData['bestAttempts'];
        $data['attemptsHistory']    = $bestData['bestAttempts'];
        $data['diagnostics']        = $bestData['diagnostics'];
        $data['diagSummary']        = $bestData['diagSummary'];
        $data['accumulatedSummary'] = $bestData['accumulatedSummary'];

        return view('dashboard.pages.diagnostic', $data);
    }

    /**
     * Fitur 3: Simulasi Tryout CBT (/dashboard/tryout)
     */
    public function tryouts()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $data = $this->getFrameData($user);

        // 1. Ambil paket aktif milik user
        $ownedPackages = $this->getActiveUserPackages($user->id);
        $packageIds    = $ownedPackages->pluck('package_id')->toArray();

        if (empty($packageIds)) {
            $data['purchasedPackages']      = collect();
            $data['tryouts']                = collect();
            $data['tryoutTypes']            = collect();
            $data['totalAccessibleTryouts'] = 0;

            return view('dashboard.pages.tryouts', $data);
        }

        // 2. Ambil semua tryout aktif yang termasuk dalam paket-paket user
        $packageTryoutRows = DB::table('package_items')
            ->join('tryouts', 'package_items.item_id', '=', 'tryouts.id')
            ->whereIn('package_items.package_id', $packageIds)
            ->where('package_items.item_type', 'tryout')
            ->where('tryouts.is_active', 1)
            ->select(
                'package_items.package_id',
                'tryouts.*'
            )
            ->orderBy('tryouts.id')
            ->get();

        // 3. Ambil seluruh riwayat pengerjaan user untuk tryout yang bisa diakses
        $tryoutIds = $packageTryoutRows->pluck('id')->unique()->values()->toArray();

        $attemptsByTryout = !empty($tryoutIds)
            ? DB::table('tryout_attempts')
                ->where('user_id', $user->id)
                ->whereIn('tryout_id', $tryoutIds)
                ->orderByDesc('finished_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('tryout_id')
            : collect();

        // Tempelkan statistik riwayat ke setiap item tryout
        $packageTryoutRows->transform(function ($to) use ($attemptsByTryout) {
            $userAttempts     = $attemptsByTryout->get($to->id, collect());
            $finishedAttempts = $userAttempts->whereNotNull('finished_at');

            $to->user_attempts_count = $userAttempts->count();
            $to->best_score          = $finishedAttempts->isNotEmpty()
                ? (int) $finishedAttempts->max('total_score')
                : (int) ($userAttempts->max('total_score') ?? 0);
            $to->latest_attempt_id   = optional($finishedAttempts->first())->id;

            return $to;
        });

        // 4. Kelompokkan tryout ke masing-masing paket yang dibeli user
        $groupedByPackage = $packageTryoutRows->groupBy('package_id');

        $purchasedPackages = $ownedPackages->map(function ($pkg) use ($groupedByPackage) {
            $pkg->tryouts = $groupedByPackage
                ->get($pkg->package_id, collect())
                ->unique('id')
                ->values();
            return $pkg;
        });

        $uniqueTryouts = $packageTryoutRows->unique('id')->values();

        $data['purchasedPackages']      = $purchasedPackages;
        $data['tryouts']                = $uniqueTryouts;
        $data['tryoutTypes']            = $uniqueTryouts->pluck('type')->filter()->unique()->values();
        $data['totalAccessibleTryouts'] = $uniqueTryouts->count();

        return view('dashboard.pages.tryouts', $data);
    }

    /**
     * Fitur 4: Video Materi & Modul (/dashboard/materi)
     */
    public function materials()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $data = $this->getFrameData($user);

        $data['materials'] = DB::table('materials')
            ->join('topics', 'materials.topic_id', '=', 'topics.id')
            ->join('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->leftJoin('users as instructors', 'materials.instructor_id', '=', 'instructors.id')
            ->leftJoin('user_material_progress', function ($join) use ($user) {
                $join->on('materials.id', '=', 'user_material_progress.material_id')
                    ->where('user_material_progress.user_id', '=', $user->id);
            })
            ->select(
                'materials.*',
                'topics.name as topic_name',
                'subjects.name as subject_name',
                'instructors.name as instructor_name',
                'user_material_progress.is_completed',
                'user_material_progress.last_watched_second'
            )
            ->get()
            ->map(function ($mat) {
                $duration              = max(1, (int) $mat->duration);
                $watched               = (int) ($mat->last_watched_second ?? 0);
                $mat->progress_percent = $mat->is_completed ? 100 : min(99, round(($watched / $duration) * 100));
                $mat->duration_minutes = ceil($duration / 60);
                return $mat;
            });

        $data['subjectsList'] = $data['materials']->pluck('subject_name')->unique()->values();

        return view('dashboard.pages.materials', $data);
    }

    /**
     * Fitur 5: Lab Tes Psikologi (/dashboard/psikotes)
     */
    public function psikotes()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $data = $this->getFrameData($user);

        return view('dashboard.pages.psikotes', $data);
    }

    /**
     * Fitur 6: Katalog Paket & Riwayat Transaksi (/dashboard/paket)
     */
    public function packages()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $now  = Carbon::now();
        $data = $this->getFrameData($user);

        $myAccesses = DB::table('user_accesses')
            ->where('user_id', $user->id)
            ->get()
            ->map(function ($acc) use ($now) {
                $acc->is_active = is_null($acc->expires_at)
                    ? true
                    : Carbon::parse($acc->expires_at)->greaterThanOrEqualTo($now);
                return $acc;
            });

        $data['catalogPackages'] = DB::table('packages')
            ->orderBy('sort_order')
            ->get()
            ->map(function ($pkg) use ($myAccesses) {
                $pkg->features_list = json_decode($pkg->features ?? '[]', true);
                $pkg->is_owned      = $myAccesses->where('package_id', $pkg->id)->where('is_active', true)->isNotEmpty();
                return $pkg;
            });

        $data['packageTypes'] = $data['catalogPackages']->pluck('type')->filter()->unique()->values();

        $data['transactions'] = DB::table('transactions')
            ->join('packages', 'transactions.package_id', '=', 'packages.id')
            ->where('transactions.user_id', $user->id)
            ->select('transactions.*', 'packages.name as package_name')
            ->orderByDesc('transactions.created_at')
            ->get();

        return view('dashboard.pages.packages', $data);
    }

    /**
     * Fitur 7: Pengaturan Akun & Password (/dashboard/pengaturan)
     */
    public function settings()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $data = $this->getFrameData($user);

        return view('dashboard.pages.settings', $data);
    }

    /**
     * Halaman Detail Analisis, Passing Grade & Pembahasan Per Sesi Tryout
     */
    public function analysis($attemptId)
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $frameData  = $this->getFrameData($user);
        $rawAttempt = DB::table('tryout_attempts')->where('id', $attemptId)->first();

        if (!$rawAttempt) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Sesi tryout attempt #{$attemptId} tidak ditemukan saat membuka halaman analisis.",
                httpStatus: 404,
                featureModule: 'diagnostic',
                errorCode: 'ATTEMPT_NOT_FOUND'
            );
            abort(404, 'Data sesi tryout tidak ditemukan.');
        }

        if ((int) $rawAttempt->user_id !== (int) Auth::id() && Auth::user()->role !== 'admin') {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "Percobaan ilegal membuka analisis sesi attempt #{$attemptId} milik user #{$rawAttempt->user_id}.",
                httpStatus: 403,
                featureModule: 'diagnostic',
                errorCode: 'FOREIGN_ATTEMPT_ACCESS'
            );
            abort(403, 'Anda tidak memiliki akses ke hasil tryout ini.');
        }

        // 1. Ambil Data Attempt & Master Tryout Milik User
        $attempt = DB::table('tryout_attempts as ta')
            ->join('tryouts as t', 't.id', '=', 'ta.tryout_id')
            ->select(
                'ta.*',
                't.title as tryout_title',
                't.type as tryout_type',
                't.duration_minutes',
                't.total_questions'
            )
            ->where('ta.id', $attemptId)
            ->where('ta.user_id', $user->id)
            ->first();

        if (!$attempt) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Data master tryout untuk attempt #{$attemptId} tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'diagnostic',
                errorCode: 'ATTEMPT_TRYOUT_MISSING'
            );
            return redirect()->route('dashboard.diagnostic')
                ->withErrors(['Data sesi tryout tidak ditemukan atau bukan milik akun Anda.']);
        }

        ActivityLogger::log(
            module: 'diagnostic',
            action: 'view_analysis',
            description: "Membuka analisis & pembahasan {$attempt->tryout_title} (Attempt #{$attemptId}, Skor: {$attempt->total_score}).",
            subjectType: 'tryout_attempts',
            subjectId: (int) $attemptId,
            metadata: ['tryout_id' => $attempt->tryout_id, 'total_score' => $attempt->total_score]
        );

        // 2. Ambil Paket Aktif & Daftar Tryout yang Dimiliki User
        $ownedPackages = $this->getActiveUserPackages($user->id);
        $packageIds    = $ownedPackages->pluck('package_id')->toArray();

        $ownedTryoutRows = !empty($packageIds)
            ? DB::table('package_items')
                ->join('tryouts', 'package_items.item_id', '=', 'tryouts.id')
                ->whereIn('package_items.package_id', $packageIds)
                ->whereIn('package_items.item_type', ['tryout', 'App\\Models\\Tryout'])
                ->where('tryouts.is_active', 1)
                ->select(
                    'package_items.package_id',
                    'tryouts.id',
                    'tryouts.title',
                    'tryouts.type',
                    'tryouts.duration_minutes',
                    'tryouts.total_questions'
                )
                ->orderBy('tryouts.id')
                ->get()
            : collect();

        // 3. Ambil Seluruh Riwayat Percobaan User
        $allUserAttemptsRaw = DB::table('tryout_attempts as ta')
            ->join('tryouts as t', 't.id', '=', 'ta.tryout_id')
            ->select(
                'ta.id',
                'ta.tryout_id',
                'ta.total_score',
                'ta.started_at',
                'ta.finished_at',
                'ta.is_passed',
                't.title as tryout_title',
                't.type as tryout_type',
                't.duration_minutes',
                't.total_questions'
            )
            ->where('ta.user_id', $user->id)
            ->where(function ($q) use ($attempt) {
                $q->whereNotNull('ta.finished_at')
                    ->orWhere('ta.total_score', '>', 0)
                    ->orWhere('ta.id', $attempt->id);
            })
            ->orderBy('ta.id', 'asc')
            ->get();

        // Pengaman: hitung akumulasi skor aktual dari tryout_answers jika total_score di header masih 0
        $allAttemptIds   = $allUserAttemptsRaw->pluck('id')->all();
        $answerScoreSums = !empty($allAttemptIds)
            ? DB::table('tryout_answers')
                ->whereIn('tryout_attempt_id', $allAttemptIds)
                ->select('tryout_attempt_id', DB::raw('SUM(score_earned) as sum_score'))
                ->groupBy('tryout_attempt_id')
                ->pluck('sum_score', 'tryout_attempt_id')
            : collect();

        // Hitung nomor urut percobaan, selisih skor, dan penanda terbaik per tryout_id (key integer)
        $attemptsGroupedByTryout = $allUserAttemptsRaw
            ->groupBy(fn ($row) => (int) $row->tryout_id)
            ->map(function ($group) use ($answerScoreSums) {
                $ordered = $group->sortBy('id')->values()->map(function ($item) use ($answerScoreSums) {
                    $dbScore           = (int) ($item->total_score ?? 0);
                    $ansScore          = (int) ($answerScoreSums[$item->id] ?? 0);
                    $item->total_score = $dbScore > 0 ? $dbScore : $ansScore;
                    $item->is_passed   = (bool) $item->is_passed;
                    return $item;
                });

                $maxScore = (int) ($ordered->max('total_score') ?? 0);
                $bestRow  = $ordered
                    ->sort(function ($a, $b) {
                        if ($a->total_score !== $b->total_score) {
                            return $b->total_score <=> $a->total_score;
                        }
                        return $b->id <=> $a->id;
                    })
                    ->first();
                $latestId  = optional($ordered->last())->id;
                $prevScore = null;

                return $ordered->map(function ($item, $idx) use ($bestRow, $latestId, $maxScore, &$prevScore) {
                    $score                = (int) $item->total_score;
                    $item->attempt_number = $idx + 1;
                    $item->is_latest      = ((int) $item->id === (int) $latestId);
                    $item->is_best        = ($bestRow && (int) $item->id === (int) $bestRow->id && $maxScore > 0);
                    $item->score_diff     = is_null($prevScore) ? null : ($score - $prevScore);
                    $prevScore            = $score;
                    return $item;
                })->sortByDesc('attempt_number')->values();
            });

        // Kelompokkan tryout yang dimiliki ke masing-masing paket (tanpa duplikasi ID tryout)
        $seenTryoutIds     = [];
        $ownedTryoutGroups = collect();
        $rowsByPackage     = $ownedTryoutRows->groupBy(fn ($r) => (int) $r->package_id);

        foreach ($ownedPackages as $pkg) {
            $items = $rowsByPackage->get((int) $pkg->package_id, collect())
                ->filter(function ($to) use (&$seenTryoutIds) {
                    $toId = (int) $to->id;
                    if (in_array($toId, $seenTryoutIds, true)) {
                        return false;
                    }
                    $seenTryoutIds[] = $toId;
                    return true;
                })
                ->map(function ($to) use ($attemptsGroupedByTryout, $attempt, $pkg) {
                    $toId           = (int) $to->id;
                    $tryoutAttempts = $attemptsGroupedByTryout->get($toId, collect());
                    $bestAtt        = $tryoutAttempts->firstWhere('is_best', true) ?? $tryoutAttempts->first();

                    $to->id                = $toId;
                    $to->group_name        = $pkg->package_name;
                    $to->attempts_count    = $tryoutAttempts->count();
                    $to->best_score        = $tryoutAttempts->isNotEmpty() ? (int) $tryoutAttempts->max('total_score') : 0;
                    $to->best_is_passed    = (bool) optional($bestAtt)->is_passed;
                    $to->latest_attempt_id = optional($tryoutAttempts->first())->id;
                    $to->best_attempt_id   = optional($bestAtt)->id;
                    $to->is_current        = ($toId === (int) $attempt->tryout_id);
                    return $to;
                })
                ->values();

            if ($items->isNotEmpty()) {
                $ownedTryoutGroups->push((object) [
                    'group_name' => $pkg->package_name,
                    'tryouts'    => $items,
                ]);
            }
        }

        // Sertakan juga tryout dari riwayat percobaan yang belum masuk di paket aktif (termasuk tryout saat ini)
        $extraTryouts = collect();
        foreach ($attemptsGroupedByTryout as $toId => $tryoutAttempts) {
            $toId = (int) $toId;
            if (in_array($toId, $seenTryoutIds, true)) {
                continue;
            }
            $seenTryoutIds[] = $toId;
            $sample          = $tryoutAttempts->first();
            $bestAtt         = $tryoutAttempts->firstWhere('is_best', true) ?? $sample;

            $extraTryouts->push((object) [
                'id'                => $toId,
                'title'             => $sample->tryout_title,
                'type'              => $sample->tryout_type,
                'duration_minutes'  => $sample->duration_minutes,
                'total_questions'   => $sample->total_questions,
                'group_name'        => 'Riwayat Tryout Lainnya',
                'attempts_count'    => $tryoutAttempts->count(),
                'best_score'        => (int) ($tryoutAttempts->max('total_score') ?? 0),
                'best_is_passed'    => (bool) optional($bestAtt)->is_passed,
                'latest_attempt_id' => optional($sample)->id,
                'best_attempt_id'   => optional($bestAtt)->id,
                'is_current'        => ($toId === (int) $attempt->tryout_id),
            ]);
        }

        if ($extraTryouts->isNotEmpty()) {
            $ownedTryoutGroups->push((object) [
                'group_name' => 'Riwayat Tryout Lainnya',
                'tryouts'    => $extraTryouts->values(),
            ]);
        }

        $ownedTryoutsCount = $ownedTryoutGroups->sum(fn ($g) => $g->tryouts->count());

        // Daftar seluruh percobaan KHUSUS untuk tryout yang sedang dibuka
        $currentTryoutAttempts = $attemptsGroupedByTryout->get((int) $attempt->tryout_id, collect());
        $currentAttemptMeta    = $currentTryoutAttempts->firstWhere('id', $attempt->id);
        $bestAttemptForCurrent = $currentTryoutAttempts->firstWhere('is_best', true);

        if ((int) $attempt->total_score === 0 && $currentAttemptMeta && $currentAttemptMeta->total_score > 0) {
            $attempt->total_score = (int) $currentAttemptMeta->total_score;
        }

        $attemptHistorySummary = [
            'total_attempts'      => $currentTryoutAttempts->count(),
            'current_number'      => $currentAttemptMeta->attempt_number ?? 1,
            'is_best'             => (bool) ($currentAttemptMeta->is_best ?? false),
            'is_latest'           => (bool) ($currentAttemptMeta->is_latest ?? true),
            'score_diff'          => $currentAttemptMeta->score_diff ?? null,
            'best_score'          => (int) ($currentTryoutAttempts->max('total_score') ?? $attempt->total_score),
            'best_attempt_id'     => optional($bestAttemptForCurrent)->id ?? $attempt->id,
            'best_attempt_number' => optional($bestAttemptForCurrent)->attempt_number ?? 1,
            'best_attempt_passed' => (bool) optional($bestAttemptForCurrent)->is_passed,
            'best_attempt_date'   => optional($bestAttemptForCurrent)->finished_at
                ? Carbon::parse($bestAttemptForCurrent->finished_at)->format('d M Y, H:i')
                : 'Selesai',
            'avg_score'           => $currentTryoutAttempts->isNotEmpty()
                ? (int) round($currentTryoutAttempts->avg('total_score'))
                : (int) $attempt->total_score,
        ];

        // 4. Susun Payload JSON Terstruktur untuk Tom Select (Dropdown Tryout & Percobaan)
        $tryoutOptgroups   = [];
        $tryoutOptions     = [];
        $selectedTryoutUrl = null;

        foreach ($ownedTryoutGroups as $gIdx => $group) {
            $groupKey          = 'grp_' . $gIdx;
            $tryoutOptgroups[] = [
                'value' => $groupKey,
                'label' => $group->group_name,
            ];

            foreach ($group->tryouts as $to) {
                $hasAttempts = ((int) $to->attempts_count > 0) && !empty($to->latest_attempt_id);
                $targetUrl   = $hasAttempts
                    ? route('dashboard.analysis', $to->latest_attempt_id)
                    : route('cat.show', $to->id);

                if ($to->is_current) {
                    $selectedTryoutUrl = $targetUrl;
                }

                $tryoutOptions[] = [
                    'value'           => $targetUrl,
                    'text'            => $to->title,
                    'optgroup'        => $groupKey,
                    'id'              => (int) $to->id,
                    'title'           => $to->title,
                    'group'           => $group->group_name,
                    'type'            => strtoupper(str_replace('_', ' ', $to->type ?? 'SIMULASI CBT')),
                    'attempts'        => (int) $to->attempts_count,
                    'best_score'      => (int) $to->best_score,
                    'best_is_passed'  => (bool) ($to->best_is_passed ?? false),
                    'has_attempts'    => $hasAttempts,
                    'duration'        => (int) ($to->duration_minutes ?? 0),
                    'total_questions' => (int) ($to->total_questions ?? 0),
                    'is_current'      => (bool) $to->is_current,
                ];
            }
        }

        $attemptOptions     = [];
        $selectedAttemptUrl = route('dashboard.analysis', $attempt->id);

        foreach ($currentTryoutAttempts as $attItem) {
            $formattedDate = $attItem->finished_at
                ? Carbon::parse($attItem->finished_at)->format('d M Y, H:i')
                : ($attItem->started_at ? Carbon::parse($attItem->started_at)->format('d M Y, H:i') : 'Selesai');
            $attUrl = route('dashboard.analysis', $attItem->id);

            $attemptOptions[] = [
                'value'          => $attUrl,
                'text'           => 'Percobaan #' . $attItem->attempt_number . ' — ' . $attItem->total_score . ' Poin (' . $formattedDate . ')',
                'id'             => (int) $attItem->id,
                'attempt_number' => (int) $attItem->attempt_number,
                'score'          => (int) $attItem->total_score,
                'is_passed'      => (bool) $attItem->is_passed,
                'is_latest'      => (bool) $attItem->is_latest,
                'is_best'        => (bool) $attItem->is_best,
                'score_diff'     => $attItem->score_diff,
                'date'           => $formattedDate,
                'status_text'    => $attItem->is_passed ? 'Lulus PG' : 'Belum Lulus',
                'is_current'     => ((int) $attItem->id === (int) $attempt->id),
            ];
        }

        $switcherData = [
            'tryout' => [
                'selected'  => $selectedTryoutUrl,
                'optgroups' => $tryoutOptgroups,
                'options'   => $tryoutOptions,
            ],
            'attempt' => [
                'selected' => $selectedAttemptUrl,
                'options'  => $attemptOptions,
            ],
        ];

        // 5. Ambil Detail Jawaban Peserta + Soal + Topik + Mata Uji
        $rawAnswers = DB::table('tryout_answers as ans')
            ->join('questions as q', 'q.id', '=', 'ans.question_id')
            ->leftJoin('topics as top', 'top.id', '=', 'q.topic_id')
            ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
            ->select(
                'ans.id as answer_id',
                'ans.question_id',
                'ans.question_option_id as selected_option_id',
                'ans.category as ans_category',
                'ans.assigned_number',
                'ans.score_earned',
                'ans.time_spent_seconds',
                'ans.visit_count',
                'ans.is_doubtful',
                'q.question_number',
                'q.category as q_category',
                'q.chapter',
                'q.sub_chapter',
                'q.question_text',
                'q.question_image',
                'q.ideal_time_seconds',
                'q.discussion_text',
                'q.discussion_image',
                'q.discussion_video_url',
                'q.topic_id',
                'top.name as topic_name',
                'top.description as topic_desc',
                'sub.name as subject_name',
                'sub.code as subject_code'
            )
            ->where('ans.tryout_attempt_id', $attempt->id)
            ->orderByRaw('COALESCE(ans.assigned_number, q.question_number, ans.id) ASC')
            ->get();

        if ($rawAnswers->isEmpty()) {
            $rawAnswers = DB::table('questions as q')
                ->leftJoin('topics as top', 'top.id', '=', 'q.topic_id')
                ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
                ->select(
                    DB::raw('NULL as answer_id'),
                    'q.id as question_id',
                    DB::raw('NULL as selected_option_id'),
                    'q.category as ans_category',
                    'q.question_number as assigned_number',
                    DB::raw('0 as score_earned'),
                    DB::raw('0 as time_spent_seconds'),
                    DB::raw('0 as visit_count'),
                    DB::raw('0 as is_doubtful'),
                    'q.question_number',
                    'q.category as q_category',
                    'q.chapter',
                    'q.sub_chapter',
                    'q.question_text',
                    'q.question_image',
                    'q.ideal_time_seconds',
                    'q.discussion_text',
                    'q.discussion_image',
                    'q.discussion_video_url',
                    'q.topic_id',
                    'top.name as topic_name',
                    'top.description as topic_desc',
                    'sub.name as subject_name',
                    'sub.code as subject_code'
                )
                ->where('q.tryout_id', $attempt->tryout_id)
                ->orderBy('q.question_number')
                ->get();
        }

        // 6. Ambil Semua Opsi Jawaban (A-E)
        $questionIds       = $rawAnswers->pluck('question_id')->unique()->filter()->values();
        $optionsByQuestion = $questionIds->isNotEmpty()
            ? DB::table('question_options')
                ->whereIn('question_id', $questionIds)
                ->orderBy('option_label')
                ->get()
                ->groupBy('question_id')
            : collect();

        // 7. Susun Objek Lengkap Per Butir Soal
        $questionLogs = $rawAnswers->values()->map(function ($row, $idx) use ($optionsByQuestion) {
            $options        = $optionsByQuestion->get($row->question_id, collect());
            $maxWeight      = (int) ($options->max('score_weight') ?? 5);
            $correctOption  = $options->sortByDesc('score_weight')->first();
            $selectedOption = $options->firstWhere('id', $row->selected_option_id);

            $category     = $row->ans_category ?: ($row->q_category ?: ($row->subject_code ?: 'TIU'));
            $idealSeconds = (int) ($row->ideal_time_seconds ?: 54);
            $spentSeconds = (int) ($row->time_spent_seconds ?: 0);
            $scoreEarned  = (int) ($row->score_earned ?: 0);

            $isAnswered = !is_null($row->selected_option_id);
            $isCorrect  = $isAnswered && ($scoreEarned >= $maxWeight && $maxWeight > 0);
            $isPartial  = $isAnswered && !$isCorrect && ($scoreEarned > 0);
            $isOvertime = $spentSeconds > $idealSeconds;

            $row->slide_index        = $idx;
            $row->display_number     = $row->assigned_number ?: ($row->question_number ?: ($idx + 1));
            $row->category           = strtoupper(trim($category));
            $row->chapter            = $row->chapter ?: ($row->subject_name ?: 'Kompetensi Utama');
            $row->sub_chapter        = $row->sub_chapter ?: ($row->topic_name ?: 'Sub-Topik Umum');
            $row->topic_name         = $row->topic_name ?: $row->sub_chapter;
            $row->ideal_time_seconds = $idealSeconds;
            $row->time_spent_seconds = $spentSeconds;
            $row->visit_count        = max(1, (int) $row->visit_count);
            $row->is_doubtful        = (bool) $row->is_doubtful;
            $row->is_overtime        = $isOvertime;
            $row->is_answered        = $isAnswered;
            $row->is_answer_correct  = $isCorrect;
            $row->is_partial         = $isPartial;
            $row->max_weight         = $maxWeight;

            if (!$isAnswered) {
                $row->answer_status = 'empty';
            } elseif ($isCorrect) {
                $row->answer_status = 'correct';
            } elseif ($isPartial) {
                $row->answer_status = 'partial';
            } else {
                $row->answer_status = 'wrong';
            }

            $row->options         = $options;
            $row->selected_option = $selectedOption;
            $row->correct_option  = $correctOption;

            return $row;
        });

        $questionGroupsByCategory = $questionLogs->groupBy('category');
        $questionCategories       = $questionGroupsByCategory->keys()->values();

        // 8. Evaluasi Passing Grade Per Kategori
        $categoryRules = DB::getSchemaBuilder()->hasTable('tryout_category_rules')
            ? DB::table('tryout_category_rules')
                ->where('tryout_id', $attempt->tryout_id)
                ->orderBy('sort_order')
                ->get()
                ->keyBy(fn ($r) => strtoupper($r->category))
            : collect();

        $categoryBreakdown = $questionGroupsByCategory->map(function ($items, $cat) use ($categoryRules) {
            $rule             = $categoryRules->get(strtoupper($cat));
            $passingGrade     = $rule ? (int) $rule->passing_grade : ($cat === 'TWK' ? 65 : ($cat === 'TIU' ? 80 : ($cat === 'TKP' ? 166 : 65)));
            $earnedScore      = (int) $items->sum('score_earned');
            $maxPossibleScore = (int) $items->sum('max_weight');
            $correctCount     = $items->where('is_answer_correct', true)->count();
            $totalCount       = $items->count();

            return (object) [
                'category'        => $cat,
                'score_earned'    => $earnedScore,
                'max_score'       => $maxPossibleScore > 0 ? $maxPossibleScore : ($totalCount * 5),
                'passing_grade'   => $passingGrade,
                'pg_diff'         => $earnedScore - $passingGrade,
                'is_passed'       => $earnedScore >= $passingGrade,
                'correct_count'   => $correctCount,
                'total_questions' => $totalCount,
                'avg_time'        => $totalCount > 0 ? round($items->avg('time_spent_seconds')) : 0,
                'percentage'      => $maxPossibleScore > 0 ? min(100, round(($earnedScore / $maxPossibleScore) * 100)) : 0,
            ];
        })->values();

        // 9. Rekapitulasi Kompetensi Per Topik / Sub-Bab
        $attemptTopics = $questionLogs
            ->groupBy(function ($row) {
                return $row->topic_id
                    ? 'topic_' . $row->topic_id
                    : 'sub_' . strtolower(trim($row->category . '_' . $row->sub_chapter));
            })
            ->map(function ($items) {
                $first         = $items->first();
                $totalAnswered = $items->count();
                $totalCorrect  = $items->where('is_answer_correct', true)->count();
                $accuracy      = $totalAnswered > 0 ? round(($totalCorrect / $totalAnswered) * 100, 1) : 0;
                $avgTime       = $totalAnswered > 0 ? round($items->avg('time_spent_seconds'), 0) : 0;

                $statusLabel = $accuracy >= 75 ? 'Unggul' : ($accuracy >= 50 ? 'Cukup' : 'Lemah');

                return (object) [
                    'topic_id'            => $first->topic_id,
                    'category'            => $first->category,
                    'subject_name'        => $first->subject_name ?: $first->category,
                    'chapter'             => $first->chapter,
                    'topic_name'          => $first->sub_chapter ?: $first->topic_name,
                    'topic_desc'          => $first->topic_desc ?: ('Evaluasi sub-bab ' . ($first->sub_chapter ?: $first->topic_name)),
                    'total_answered'      => $totalAnswered,
                    'total_correct'       => $totalCorrect,
                    'accuracy_percentage' => $accuracy,
                    'avg_time_seconds'    => $avgTime,
                    'status_label'        => $statusLabel,
                ];
            })
            ->sortBy('accuracy_percentage')
            ->values();

        $attemptTopicsByCategory = $attemptTopics->groupBy('category')->map(function ($items, $cat) {
            return (object) [
                'category'     => $cat,
                'topics'       => $items->values(),
                'avg_accuracy' => $items->count() > 0 ? round($items->avg('accuracy_percentage')) : 0,
                'unggul'       => $items->where('status_label', 'Unggul')->count(),
                'cukup'        => $items->where('status_label', 'Cukup')->count(),
                'lemah'        => $items->where('status_label', 'Lemah')->count(),
            ];
        })->values();

        // 10. Metrik Utama Sesi Tryout
        $totalQuestionsCount = $questionLogs->count();
        $totalCorrectCount   = $questionLogs->where('is_answer_correct', true)->count();
        $totalTimeSpent      = (int) $questionLogs->sum('time_spent_seconds');

        $attemptMetrics = [
            'total_questions'    => $totalQuestionsCount,
            'total_answered'     => $questionLogs->where('is_answered', true)->count(),
            'total_correct'      => $totalCorrectCount,
            'total_partial'      => $questionLogs->where('is_partial', true)->count(),
            'total_wrong'        => $questionLogs->where('answer_status', 'wrong')->count(),
            'total_empty'        => $questionLogs->where('answer_status', 'empty')->count(),
            'accuracy'           => $totalQuestionsCount > 0 ? round(($totalCorrectCount / $totalQuestionsCount) * 100) : 0,
            'avg_speed'          => $totalQuestionsCount > 0 ? round($questionLogs->avg('time_spent_seconds')) : 0,
            'avg_ideal'          => $totalQuestionsCount > 0 ? round($questionLogs->avg('ideal_time_seconds')) : 54,
            'total_time_minutes' => round($totalTimeSpent / 60, 1),
            'overtime_count'     => $questionLogs->where('is_overtime', true)->count(),
            'doubtful_count'     => $questionLogs->where('is_doubtful', true)->count(),
            'unggul_count'       => $attemptTopics->where('status_label', 'Unggul')->count(),
            'cukup_count'        => $attemptTopics->where('status_label', 'Cukup')->count(),
            'lemah_count'        => $attemptTopics->where('status_label', 'Lemah')->count(),
        ];

        // 11. Rekomendasi Video Materi
        $weakTopicIds              = $attemptTopics->whereIn('status_label', ['Lemah', 'Cukup'])->pluck('topic_id')->filter();
        $recommendedMaterialsQuery = DB::table('materials as m')
            ->join('topics as top', 'top.id', '=', 'm.topic_id')
            ->join('subjects as sub', 'sub.id', '=', 'top.subject_id')
            ->leftJoin('users as u', 'u.id', '=', 'm.instructor_id')
            ->select(
                'm.*',
                'top.name as topic_name',
                'sub.name as subject_name',
                'u.name as instructor_name'
            );

        if ($weakTopicIds->isNotEmpty()) {
            $recommendedMaterialsQuery->whereIn('m.topic_id', $weakTopicIds);
        }

        $recommendedMaterials = $recommendedMaterialsQuery->limit(4)->get();

        return view('dashboard.pages.analysis', array_merge($frameData, compact(
            'attempt',
            'ownedTryoutGroups',
            'ownedTryoutsCount',
            'currentTryoutAttempts',
            'attemptHistorySummary',
            'switcherData',
            'attemptMetrics',
            'categoryBreakdown',
            'attemptTopics',
            'attemptTopicsByCategory',
            'questionLogs',
            'questionGroupsByCategory',
            'questionCategories',
            'recommendedMaterials'
        )));
    }

    /**
     * Simpan / Perbarui Password
     */
    public function updatePassword(Request $request)
    {
        $request->validate([
            'new_password' => 'required|string|min:6|confirmed',
        ], [
            'new_password.min'       => 'Password minimal harus terdiri dari 6 karakter.',
            'new_password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        DB::table('users')->where('id', Auth::id())->update([
            'password'   => Hash::make($request->new_password),
            'updated_at' => now(),
        ]);

        ActivityLogger::log(
            module: 'settings',
            action: 'password_updated',
            description: 'Peserta memperbarui kata sandi akun.',
            subjectType: 'users',
            subjectId: (int) Auth::id()
        );

        return back()->with('success', 'Password berhasil disimpan! Sekarang Anda bisa login memakai Email & Password.');
    }
}
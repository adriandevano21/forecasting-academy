<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    /**
     * Nomor WhatsApp default admin Forecasting Academy (format internasional untuk wa.me).
     */
    private const DEFAULT_WA_PHONE = '6282285993357';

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
     * Normalisasi URL gambar (soal, opsi, pembahasan, thumbnail paket) agar link Google Drive
     * (/file/d/.../view) maupun path lokal bisa langsung tampil di tag <img>.
     */
    private function normalizeImageUrl(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }

        $url = trim($url);
        if ($url === '') {
            return null;
        }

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

        // Jika path lokal (misal: uploads/packages/cover.png atau storage/discussions/pembahasan1.png)
        return asset(ltrim($url, '/'));
    }

    /**
     * Buat tautan WhatsApp wa.me dengan nomor admin aktif dan pesan template aman.
     */
    private function buildWaUrl(string $message, ?string $rawPhone = null): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($rawPhone ?? ''));
        if ($digits === '') {
            $digits = self::DEFAULT_WA_PHONE;
        } elseif (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (!str_starts_with($digits, '62')) {
            $digits = self::DEFAULT_WA_PHONE;
        }

        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($message);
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
            ->whereIn('package_items.item_type', ['tryout', 'App\\Models\\Tryout'])
            ->where('tryouts.is_active', 1)
            ->distinct()
            ->pluck('tryouts.id')
            ->toArray();
    }

    /**
     * Ambil daftar ID materi (video/pdf/text) yang termasuk di paket aktif milik user
     */
    private function getAccessibleMaterialIds($userId): array
    {
        $packageIds = $this->getActiveUserPackages($userId)
            ->pluck('package_id')
            ->toArray();

        if (empty($packageIds)) {
            return [];
        }

        return DB::table('package_items')
            ->whereIn('package_id', $packageIds)
            ->whereIn('item_type', ['material', 'video', 'pdf', 'text', 'App\\Models\\Material'])
            ->distinct()
            ->pluck('item_id')
            ->map(fn ($id) => (int) $id)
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
            'total_owned_tryouts' => count($accessibleTryoutIds),
            'completed_tryouts' => 0,
            'passed_count' => 0,
            'failed_count' => 0,
            'highest_score' => 0,
            'avg_best_score' => 0,
            'avg_accuracy' => 0,
            'avg_speed' => 0,
            'total_questions_evaluated' => 0,
        ];

        $emptyDiagSummary = [
            'unggul' => 0,
            'cukup' => 0,
            'lemah' => 0,
            'avg_accuracy' => 0,
            'avg_speed' => 0,
        ];

        if (empty($accessibleTryoutIds)) {
            return [
                'bestAttempts' => collect(),
                'diagnostics' => collect(),
                'diagSummary' => $emptyDiagSummary,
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
                'bestAttempts' => collect(),
                'diagnostics' => collect(),
                'diagSummary' => $emptyDiagSummary,
                'accumulatedSummary' => $emptySummary,
            ];
        }

        // 2. Ambil tepat 1 sesi (nilai tertinggi) untuk setiap tryout_id yang berbeda
        $bestAttempts = $allOwnedAttempts
            ->groupBy('tryout_id')
            ->map(function ($group) {
                $best = $group->first();
                $best->attempts_count = $group->count();
                $best->is_passed = (bool) $best->is_passed;
                $best->total_score = (int) ($best->total_score ?? 0);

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
        $questionIds = $bestAnswers->pluck('question_id')->unique()->filter()->values();
        $maxWeightMap = $questionIds->isNotEmpty()
            ? DB::table('question_options')
                ->whereIn('question_id', $questionIds)
                ->select('question_id', DB::raw('MAX(score_weight) as max_weight'))
                ->groupBy('question_id')
                ->pluck('max_weight', 'question_id')
            : collect();

        $bestAnswers->transform(function ($row) use ($maxWeightMap) {
            $maxWeight = (int) ($maxWeightMap[$row->question_id] ?? 5);
            $isAnswered = ! is_null($row->question_option_id);
            $row->is_correct = $isAnswered && ((int) $row->score_earned >= $maxWeight && $maxWeight > 0);
            $row->group_key = $row->topic_id
                ? 'topic_'.$row->topic_id
                : 'sub_'.strtolower(trim(($row->subject_code ?: $row->q_category ?: 'UMUM').'_'.($row->sub_chapter ?: 'Umum')));

            return $row;
        });

        // 4. Tempelkan metrik kecepatan & akurasi ke masing-masing kartu tryout terbaik
        $answersByAttempt = $bestAnswers->groupBy('tryout_attempt_id');

        $bestAttempts->transform(function ($att) use ($answersByAttempt) {
            $rows = $answersByAttempt->get($att->id, collect());
            $totalQ = $rows->count();
            $correctQ = $rows->where('is_correct', true)->count();
            $att->avg_speed = $totalQ > 0 ? (int) round($rows->avg('time_spent_seconds')) : 0;
            $att->accuracy = $totalQ > 0 ? (int) round(($correctQ / $totalQ) * 100) : 0;
            $att->correct_count = $correctQ;
            $att->answered_rows = $totalQ;

            return $att;
        });

        // 5. Bangun Akumulasi Peta Kompetensi Sub-Topik dari tryout-tryout berbeda (nilai tertinggi saja)
        $accumulatedDiagnostics = $bestAnswers
            ->groupBy('group_key')
            ->map(function ($items) {
                $first = $items->first();
                $totalAnswered = $items->count();
                $totalCorrect = $items->where('is_correct', true)->count();
                $accuracy = $totalAnswered > 0 ? round(($totalCorrect / $totalAnswered) * 100, 1) : 0;
                $avgTime = $totalAnswered > 0 ? (int) round($items->avg('time_spent_seconds')) : 0;
                $tryoutsCount = $items->pluck('tryout_id')->unique()->count();

                $statusLabel = $accuracy >= 75 ? 'Unggul' : ($accuracy >= 50 ? 'Cukup' : 'Lemah');

                return (object) [
                    'topic_id' => $first->topic_id,
                    'subject_name' => $first->subject_name ?: ($first->q_category ?: 'Kompetensi'),
                    'topic_name' => $first->topic_name ?: ($first->sub_chapter ?: 'Sub-Topik Umum'),
                    'topic_desc' => $first->topic_desc,
                    'total_answered' => $totalAnswered,
                    'total_correct' => $totalCorrect,
                    'tryouts_count' => $tryoutsCount,
                    'accuracy_percentage' => $accuracy,
                    'avg_time_seconds' => $avgTime,
                    'status_label' => $statusLabel,
                ];
            })
            ->sortBy('accuracy_percentage')
            ->values();

        $totalEvaluated = $bestAnswers->count();
        $totalCorrectAll = $bestAnswers->where('is_correct', true)->count();
        $overallAccuracy = $totalEvaluated > 0 ? round(($totalCorrectAll / $totalEvaluated) * 100, 1) : 0;
        $overallSpeed = $totalEvaluated > 0 ? (int) round($bestAnswers->avg('time_spent_seconds')) : 0;

        $diagSummary = [
            'unggul' => $accumulatedDiagnostics->where('status_label', 'Unggul')->count(),
            'cukup' => $accumulatedDiagnostics->where('status_label', 'Cukup')->count(),
            'lemah' => $accumulatedDiagnostics->where('status_label', 'Lemah')->count(),
            'avg_accuracy' => $overallAccuracy,
            'avg_speed' => $overallSpeed,
        ];

        $accumulatedSummary = [
            'total_owned_tryouts' => count($accessibleTryoutIds),
            'completed_tryouts' => $bestAttempts->count(),
            'passed_count' => $bestAttempts->where('is_passed', true)->count(),
            'failed_count' => $bestAttempts->where('is_passed', false)->count(),
            'highest_score' => (int) ($bestAttempts->max('total_score') ?? 0),
            'avg_best_score' => (int) round($bestAttempts->avg('total_score') ?? 0),
            'avg_accuracy' => $overallAccuracy,
            'avg_speed' => $overallSpeed,
            'total_questions_evaluated' => $totalEvaluated,
        ];

        return [
            'bestAttempts' => $bestAttempts,
            'diagnostics' => $accumulatedDiagnostics,
            'diagSummary' => $diagSummary,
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
            'unggul' => $diagnostics->where('status_label', 'Unggul')->count(),
            'cukup' => $diagnostics->where('status_label', 'Cukup')->count(),
            'lemah' => $diagnostics->where('status_label', 'Lemah')->count(),
            'avg_accuracy' => $diagnostics->count() > 0 ? round($diagnostics->avg('accuracy_percentage'), 1) : 0,
            'avg_speed' => $diagnostics->count() > 0 ? round($diagnostics->avg('avg_time_seconds'), 0) : 0,
        ];

        $accessibleTryoutCount = count($this->getAccessibleTryoutIds($user->id));

        $navCounts = [
            'tryouts' => $accessibleTryoutCount,
            'attempts' => DB::table('tryout_attempts')->where('user_id', $user->id)->count(),
            'lemah' => $diagSummary['lemah'],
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

        $now = Carbon::now();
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
                    $acc->is_active = true;
                } else {
                    $expires = Carbon::parse($acc->expires_at);
                    $acc->days_remaining = max(0, (int) $now->diffInDays($expires, false));
                    $acc->is_active = $expires->greaterThanOrEqualTo($now);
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

        $data = $this->getFrameData($user);
        $bestData = $this->getBestOwnedAttemptsData($user->id);

        $data['bestAttempts'] = $bestData['bestAttempts'];
        $data['attemptsHistory'] = $bestData['bestAttempts'];
        $data['diagnostics'] = $bestData['diagnostics'];
        $data['diagSummary'] = $bestData['diagSummary'];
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

        // Nilai default statistik agar view tidak pernah error Undefined variable $tryoutStats
        $defaultTryoutStats = [
            'total_packages' => 0,
            'total_tryouts' => 0,
            'completed' => 0,
            'completed_count' => 0,
            'remaining' => 0,
            'remaining_count' => 0,
            'total_attempts' => 0,
            'best_score' => 0,
            'highest_score' => 0,
            'avg_score' => 0,
            'passed_count' => 0,
        ];

        // 1. Ambil paket aktif milik user
        $ownedPackages = $this->getActiveUserPackages($user->id);
        $packageIds = $ownedPackages->pluck('package_id')->toArray();

        if (empty($packageIds)) {
            $data['purchasedPackages'] = collect();
            $data['tryouts'] = collect();
            $data['tryoutTypes'] = collect();
            $data['totalAccessibleTryouts'] = 0;
            $data['tryoutStats'] = $defaultTryoutStats;

            return view('dashboard.pages.tryouts', $data);
        }

        // 2. Ambil semua tryout aktif yang termasuk dalam paket-paket user
        $packageTryoutRows = DB::table('package_items')
            ->join('tryouts', 'package_items.item_id', '=', 'tryouts.id')
            ->whereIn('package_items.package_id', $packageIds)
            ->whereIn('package_items.item_type', ['tryout', 'App\\Models\\Tryout'])
            ->where('tryouts.is_active', 1)
            ->select(
                'package_items.package_id',
                'tryouts.*'
            )
            ->orderBy('tryouts.id')
            ->get();

        // 3. Ambil seluruh riwayat pengerjaan user untuk tryout yang bisa diakses
        $tryoutIds = $packageTryoutRows->pluck('id')->unique()->values()->toArray();

        $attemptsByTryout = ! empty($tryoutIds)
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
            $userAttempts = $attemptsByTryout->get($to->id, collect());
            $finishedAttempts = $userAttempts->whereNotNull('finished_at');

            $to->user_attempts_count = $userAttempts->count();
            $to->best_score = $finishedAttempts->isNotEmpty()
                ? (int) $finishedAttempts->max('total_score')
                : (int) ($userAttempts->max('total_score') ?? 0);
            $to->is_passed = $finishedAttempts->contains(fn ($att) => (bool) ($att->is_passed ?? false));
            $to->latest_attempt_id = optional($finishedAttempts->first())->id;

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
        $completedTryouts = $uniqueTryouts->filter(fn ($to) => (int) ($to->user_attempts_count ?? 0) > 0);
        $totalAttempts = (int) $uniqueTryouts->sum(fn ($to) => (int) ($to->user_attempts_count ?? 0));
        $highestScore = $completedTryouts->isNotEmpty() ? (int) $completedTryouts->max('best_score') : 0;
        $avgScore = $completedTryouts->isNotEmpty() ? (int) round($completedTryouts->avg('best_score')) : 0;
        $passedCount = $uniqueTryouts->where('is_passed', true)->count();

        $data['purchasedPackages'] = $purchasedPackages;
        $data['tryouts'] = $uniqueTryouts;
        $data['tryoutTypes'] = $uniqueTryouts->pluck('type')->filter()->unique()->values();
        $data['totalAccessibleTryouts'] = $uniqueTryouts->count();
        $data['tryoutStats'] = [
            'total_packages' => $purchasedPackages->count(),
            'total_tryouts' => $uniqueTryouts->count(),
            'completed' => $completedTryouts->count(),
            'completed_count' => $completedTryouts->count(),
            'remaining' => max(0, $uniqueTryouts->count() - $completedTryouts->count()),
            'remaining_count' => max(0, $uniqueTryouts->count() - $completedTryouts->count()),
            'total_attempts' => $totalAttempts,
            'best_score' => $highestScore,
            'highest_score' => $highestScore,
            'avg_score' => $avgScore,
            'passed_count' => $passedCount,
        ];

        return view('dashboard.pages.tryouts', $data);
    }

    /**
     * Cek apakah user berhak mengakses materi (paket aktif yang memuat materi tsb ATAU gratis preview)
     */
    private function hasMaterialAccess($user, $material): bool
    {
        if (! $user || ! $material) {
            return false;
        }

        if (($user->role ?? null) === 'admin' || (bool) ($material->is_free_preview ?? false)) {
            return true;
        }

        $activePackageIds = $this->getActiveUserPackages($user->id)
            ->pluck('package_id')
            ->toArray();

        if (empty($activePackageIds)) {
            return false;
        }

        return DB::table('package_items')
            ->whereIn('package_id', $activePackageIds)
            ->whereIn('item_type', ['material', 'video', 'pdf', 'text', 'App\\Models\\Material'])
            ->where('item_id', $material->id)
            ->exists();
    }

    /**
     * Header keamanan anti-cache & anti-iframe untuk konten materi
     */
    private function materialSecurityHeaders(): array
    {
        return [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => 'Sat, 01 Jan 2000 00:00:00 GMT',
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    /**
     * Fitur 4: Video Materi & Modul PDF (/dashboard/materi)
     * Hanya menampilkan materi dari paket aktif milik user + materi gratis preview,
     * dikelompokkan rapi berdasarkan paket yang dibeli.
     */
    public function materials()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $now = Carbon::now();
        $data = $this->getFrameData($user);

        // 1. Ambil paket aktif milik user
        $ownedPackages = $this->getActiveUserPackages($user->id);
        $packageIds = $ownedPackages->pluck('package_id')->toArray();

        // 2. Ambil relasi materi yang masuk di paket-paket aktif user
        $packageMaterialRows = ! empty($packageIds)
            ? DB::table('package_items')
                ->join('materials', 'package_items.item_id', '=', 'materials.id')
                ->join('topics', 'materials.topic_id', '=', 'topics.id')
                ->join('subjects', 'topics.subject_id', '=', 'subjects.id')
                ->leftJoin('users as instructors', 'materials.instructor_id', '=', 'instructors.id')
                ->leftJoin('user_material_progress', function ($join) use ($user) {
                    $join->on('materials.id', '=', 'user_material_progress.material_id')
                        ->where('user_material_progress.user_id', '=', $user->id);
                })
                ->whereIn('package_items.package_id', $packageIds)
                ->whereIn('package_items.item_type', ['material', 'video', 'pdf', 'text', 'App\\Models\\Material'])
                ->select(
                    'package_items.package_id',
                    'materials.id',
                    'materials.topic_id',
                    'materials.instructor_id',
                    'materials.title',
                    'materials.type',
                    'materials.duration',
                    'materials.is_free_preview',
                    'topics.name as topic_name',
                    'subjects.name as subject_name',
                    'instructors.name as instructor_name',
                    'user_material_progress.is_completed',
                    'user_material_progress.last_watched_second'
                )
                ->orderBy('subjects.name')
                ->orderBy('materials.id')
                ->get()
            : collect();

        $formatMaterial = function ($mat) {
            $duration = max(1, (int) ($mat->duration ?? 60));
            $watched = (int) ($mat->last_watched_second ?? 0);
            $mat->type = strtolower(trim($mat->type ?? 'video'));
            $mat->progress_percent = ! empty($mat->is_completed) ? 100 : min(99, (int) round(($watched / $duration) * 100));
            $mat->duration_minutes = (int) ceil($duration / 60);
            $mat->is_free_preview = (bool) ($mat->is_free_preview ?? false);

            return $mat;
        };

        $packageMaterialRows->transform($formatMaterial);

        // 3. Kelompokkan materi ke masing-masing paket yang dimiliki user
        $groupedByPackage = $packageMaterialRows->groupBy('package_id');
        $ownedMaterialIds = $packageMaterialRows->pluck('id')->unique()->values()->toArray();

        $purchasedPackages = $ownedPackages
            ->map(function ($pkg) use ($groupedByPackage, $now) {
                $items = $groupedByPackage
                    ->get($pkg->package_id, collect())
                    ->unique('id')
                    ->values();

                $pkg->materials = $items;
                $pkg->video_count = $items->where('type', 'video')->count();
                $pkg->pdf_count = $items->whereIn('type', ['pdf', 'text'])->count();
                $pkg->avg_progress = $items->count() > 0 ? (int) round($items->avg('progress_percent')) : 0;

                if (is_null($pkg->expires_at)) {
                    $pkg->expires_label = 'Akses Selamanya';
                } else {
                    $days = max(0, (int) $now->diffInDays(Carbon::parse($pkg->expires_at), false));
                    $pkg->expires_label = 'Aktif '.$days.' hari lagi';
                }

                return $pkg;
            })
            ->filter(fn ($pkg) => $pkg->materials->isNotEmpty())
            ->values();

        // 4. Ambil materi Gratis Preview (is_free_preview = 1) yang belum termasuk di paket aktif
        $freeMaterialsQuery = DB::table('materials')
            ->join('topics', 'materials.topic_id', '=', 'topics.id')
            ->join('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->leftJoin('users as instructors', 'materials.instructor_id', '=', 'instructors.id')
            ->leftJoin('user_material_progress', function ($join) use ($user) {
                $join->on('materials.id', '=', 'user_material_progress.material_id')
                    ->where('user_material_progress.user_id', '=', $user->id);
            })
            ->where('materials.is_free_preview', 1)
            ->select(
                'materials.id',
                'materials.topic_id',
                'materials.instructor_id',
                'materials.title',
                'materials.type',
                'materials.duration',
                'materials.is_free_preview',
                'topics.name as topic_name',
                'subjects.name as subject_name',
                'instructors.name as instructor_name',
                'user_material_progress.is_completed',
                'user_material_progress.last_watched_second'
            )
            ->orderBy('subjects.name')
            ->orderBy('materials.id');

        if (! empty($ownedMaterialIds)) {
            $freeMaterialsQuery->whereNotIn('materials.id', $ownedMaterialIds);
        }

        $freeMaterials = $freeMaterialsQuery->get()->map($formatMaterial);

        // 5. Gabungkan statistik keseluruhan (tanpa duplikasi ID)
        $allAccessible = $packageMaterialRows
            ->concat($freeMaterials)
            ->unique('id')
            ->values();

        $data['purchasedPackages'] = $purchasedPackages;
        $data['freeMaterials'] = $freeMaterials;
        $data['materials'] = $allAccessible;
        $data['subjectsList'] = $allAccessible->pluck('subject_name')->filter()->unique()->sort()->values();
        $data['totalAccessibleMaterials'] = $allAccessible->count();
        $data['totalVideos'] = $allAccessible->where('type', 'video')->count();
        $data['totalPdfs'] = $allAccessible->whereIn('type', ['pdf', 'text'])->count();

        return response()
            ->view('dashboard.pages.materials', $data)
            ->withHeaders($this->materialSecurityHeaders());
    }

    /**
     * Endpoint JSON terproteksi untuk memuat sumber video/PDF saat tombol diklik
     * (URL asli tidak pernah dicetak di HTML halaman katalog maupun halaman analisis)
     */
    public function materialAccess($id)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Sesi login berakhir.'], 401);
        }

        $material = DB::table('materials')
            ->leftJoin('topics', 'materials.topic_id', '=', 'topics.id')
            ->leftJoin('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->leftJoin('users as instructors', 'materials.instructor_id', '=', 'instructors.id')
            ->leftJoin('user_material_progress', function ($join) use ($user) {
                $join->on('materials.id', '=', 'user_material_progress.material_id')
                    ->where('user_material_progress.user_id', '=', $user->id);
            })
            ->where('materials.id', $id)
            ->select(
                'materials.*',
                'topics.name as topic_name',
                'subjects.name as subject_name',
                'subjects.code as subject_code',
                'instructors.name as instructor_name',
                'user_material_progress.last_watched_second',
                'user_material_progress.is_completed'
            )
            ->first();

        if (! $material) {
            return response()->json(['status' => 'error', 'message' => 'Materi tidak ditemukan.'], 404);
        }

        if (! $this->hasMaterialAccess($user, $material)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "Akses ditolak ke materi #{$material->id} ({$material->title}): paket tidak aktif.",
                httpStatus: 403,
                featureModule: 'material',
                errorCode: 'MATERIAL_PACKAGE_LOCKED'
            );

            return response()->json([
                'status' => 'error',
                'message' => 'Anda belum memiliki akses aktif untuk membuka materi ini.',
            ], 403);
        }

        ActivityLogger::log(
            module: 'material',
            action: 'material_opened',
            description: "Membuka materi: {$material->title}",
            subjectType: 'materials',
            subjectId: (int) $material->id,
            metadata: ['type' => $material->type]
        );

        $rawUrl = trim((string) ($material->content_url ?? ''));
        $type = strtolower(trim($material->type ?? 'video'));
        $mode = 'video_file';
        $src = route('dashboard.materials.stream', $material->id);

        // Deteksi ID Google Drive dari berbagai format link (/file/d/..., /d/..., ?id=...)
        $driveFileId = null;
        if (preg_match('/drive\.google\.com\/(?:file\/d\/|open\?id=|uc\?(?:[^#]*&)?id=)([a-zA-Z0-9_-]+)/i', $rawUrl, $mDrive)) {
            $driveFileId = $mDrive[1];
        }

        if (preg_match('/docs\.google\.com\/(document|presentation|spreadsheets)\/d\/([a-zA-Z0-9_-]+)/i', $rawUrl, $mDoc)) {
            $mode = 'gdrive';
            $src = 'https://docs.google.com/'.$mDoc[1].'/d/'.$mDoc[2].'/preview';
        } elseif ($type === 'pdf' || str_ends_with(strtolower(parse_url($rawUrl, PHP_URL_PATH) ?? ''), '.pdf')) {
            if ($driveFileId) {
                $mode = 'gdrive';
                $src = 'https://drive.google.com/file/d/'.$driveFileId.'/preview';
            } else {
                $mode = 'pdf';
                $src = route('dashboard.materials.stream', $material->id);
            }
        } elseif (preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i', $rawUrl, $m)) {
            $mode = 'youtube';
            $src = 'https://www.youtube-nocookie.com/embed/'.$m[1].'?rel=0&modestbranding=1&iv_load_policy=3&playsinline=1&enablejsapi=1';
        } elseif (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/i', $rawUrl, $m)) {
            $mode = 'vimeo';
            $src = 'https://player.vimeo.com/video/'.$m[1].'?dnt=1&title=0&byline=0&portrait=0';
        } elseif ($driveFileId) {
            $mode = 'gdrive';
            $src = 'https://drive.google.com/file/d/'.$driveFileId.'/preview';
        } elseif ($type === 'text') {
            $mode = 'text';
            $src = $rawUrl;
        }

        $category = strtoupper(trim((string) ($material->category ?: ($material->subject_code ?: ($material->subject_name ?: 'MATERI')))));

        return response()->json([
            'status' => 'success',
            'id' => (int) $material->id,
            'title' => $material->title,
            'category' => $category,
            'subject' => $material->subject_name ?? 'Materi',
            'topic' => $material->sub_chapter ?: ($material->topic_name ?? ''),
            'instructor' => $material->instructor_name ?? 'Mentor Forecasting Academy',
            'type' => $type,
            'mode' => $mode,
            'src' => $src,
            'duration' => (int) ($material->duration ?? 0),
            'last_watched_second' => (int) ($material->last_watched_second ?? 0),
            'is_completed' => (bool) ($material->is_completed ?? false),
            'progress_url' => route('dashboard.materials.progress', $material->id),
            'watermark' => [
                'name' => $user->name,
                'email' => $user->email,
                'uid' => 'ID-'.str_pad((string) $user->id, 5, '0', STR_PAD_LEFT),
            ],
        ])->withHeaders($this->materialSecurityHeaders());
    }

    /**
     * Stream inline terproteksi untuk file Video lokal & PDF (lokal maupun eksternal untuk PDF.js)
     * Mencegah direct download & mendukung HTTP Range untuk seeking video MP4
     */
    public function streamMaterial(Request $request, $id)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthorized');
        }

        $material = DB::table('materials')->where('id', $id)->first();
        if (! $material || ! $this->hasMaterialAccess($user, $material)) {
            abort(403, 'Akses ditolak.');
        }

        // Cek referer agar URL stream tidak mudah dibuka langsung di tab baru / downloader eksternal
        $referer = (string) $request->headers->get('referer', '');
        $appHost = $request->getHost();
        if ($referer !== '' && parse_url($referer, PHP_URL_HOST) !== $appHost) {
            abort(403, 'Hotlinking tidak diizinkan.');
        }

        $rawUrl = trim((string) ($material->content_url ?? ''));
        if ($rawUrl === '') {
            abort(404, 'Sumber file tidak tersedia.');
        }

        // 1. Cek apakah file berada di server lokal (public/ atau storage/app/public/)
        $localPath = null;
        $urlPath = ltrim((string) parse_url($rawUrl, PHP_URL_PATH), '/');
        $candidates = [
            public_path($urlPath),
            storage_path('app/public/'.preg_replace('#^storage/#', '', $urlPath)),
            storage_path('app/'.$urlPath),
        ];

        $allowedRoots = array_filter([realpath(public_path()), realpath(storage_path('app'))]);
        foreach ($candidates as $cand) {
            $real = realpath($cand);
            if ($real && is_file($real)) {
                foreach ($allowedRoots as $root) {
                    if (str_starts_with($real, $root)) {
                        $localPath = $real;
                        break 2;
                    }
                }
            }
        }

        if ($localPath) {
            $fileSize = filesize($localPath);
            $mimeType = mime_content_type($localPath) ?: 'application/octet-stream';
            $start = 0;
            $end = $fileSize - 1;
            $status = 200;

            $headers = array_merge($this->materialSecurityHeaders(), [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="protected-content"',
                'Accept-Ranges' => 'bytes',
            ]);

            if ($request->headers->has('Range') && preg_match('/bytes=(\d*)-(\d*)/', $request->header('Range'), $matches)) {
                $cStart = $matches[1] !== '' ? (int) $matches[1] : $start;
                $cEnd = $matches[2] !== '' ? (int) $matches[2] : $end;
                if ($cStart <= $cEnd && $cEnd < $fileSize) {
                    $start = $cStart;
                    $end = $cEnd;
                    $status = 206;
                    $headers['Content-Range'] = "bytes {$start}-{$end}/{$fileSize}";
                }
            }

            $length = ($end - $start) + 1;
            $headers['Content-Length'] = $length;

            return response()->stream(function () use ($localPath, $start, $length) {
                $handle = fopen($localPath, 'rb');
                fseek($handle, $start);
                $remaining = $length;
                while ($remaining > 0 && ! feof($handle)) {
                    $chunk = fread($handle, min(1024 * 64, $remaining));
                    echo $chunk;
                    flush();
                    $remaining -= strlen($chunk);
                }
                fclose($handle);
            }, $status, $headers);
        }

        // 2. Jika file berada di URL eksternal HTTPS (misal PDF di cloud/CDN), proxy-kan agar PDF.js bebas CORS
        if (preg_match('#^https?://#i', $rawUrl)) {
            $remote = Http::timeout(25)->get($rawUrl);
            if (! $remote->successful()) {
                abort(404, 'Gagal memuat berkas materi dari server sumber.');
            }

            $mime = $remote->header('Content-Type') ?: ($material->type === 'pdf' ? 'application/pdf' : 'video/mp4');

            return response($remote->body(), 200, array_merge($this->materialSecurityHeaders(), [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="protected-content"',
            ]));
        }

        abort(404, 'Berkas materi tidak ditemukan.');
    }

    /**
     * Simpan progres tontonan video / baca modul PDF
     */
    public function updateMaterialProgress(Request $request, $id)
    {
        $user = Auth::user();
        $material = DB::table('materials')->where('id', $id)->first();

        if (! $user || ! $material || ! $this->hasMaterialAccess($user, $material)) {
            return response()->json(['status' => 'error'], 403);
        }

        $watchedSec = max(0, (int) $request->input('watched_second', 0));
        $isCompleted = $request->boolean('is_completed', false);
        $duration = max(1, (int) ($material->duration ?? 60));

        if ($watchedSec >= ($duration * 0.9)) {
            $isCompleted = true;
        }

        $existing = DB::table('user_material_progress')
            ->where('user_id', $user->id)
            ->where('material_id', $material->id)
            ->first();

        $finalCompleted = $isCompleted || (bool) ($existing->is_completed ?? false);
        $finalWatched = max($watchedSec, (int) ($existing->last_watched_second ?? 0));

        if ($existing) {
            DB::table('user_material_progress')
                ->where('id', $existing->id)
                ->update([
                    'last_watched_second' => $finalWatched,
                    'is_completed' => $finalCompleted ? 1 : 0,
                    'updated_at' => now(),
                ]);
        } else {
            DB::table('user_material_progress')->insert([
                'user_id' => $user->id,
                'material_id' => $material->id,
                'last_watched_second' => $finalWatched,
                'is_completed' => $finalCompleted ? 1 : 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if ($isCompleted && ! ($existing->is_completed ?? false)) {
            ActivityLogger::log(
                module: 'material',
                action: 'material_completed',
                description: "Menyelesaikan materi: {$material->title}",
                subjectType: 'materials',
                subjectId: (int) $material->id,
                metadata: ['type' => $material->type, 'watched_sec' => $finalWatched]
            );
        }

        $percent = $finalCompleted ? 100 : min(99, (int) round(($finalWatched / $duration) * 100));

        return response()->json([
            'status' => 'success',
            'progress_percent' => $percent,
            'is_completed' => $finalCompleted,
        ]);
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
     * Dilengkapi cover thumbnail (Google Drive/lokal/URL), kuota peserta, status penuh,
     * jadwal buka-tutup pendaftaran, urutan otomatis paket tersedia di paling atas,
     * penjabaran isi paket lengkap, deteksi irisan, & riwayat transaksi dengan opsi hapus.
     */
    public function packages()
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $now = Carbon::now();
        $data = $this->getFrameData($user);
        $waPhoneSetting = $data['settings']['footer_whatsapp'] ?? null;

        $packageTypeLabels = [
            'bundling' => 'Bundling Lengkap',
            'to_full' => 'Tryout Full',
            'to_materi' => 'Tryout Per Materi',
            'private_1on1' => 'Private 1-on-1',
            'custom' => 'Custom Bundling',
        ];

        $tryoutTypeLabels = [
            'full_skd' => 'Tryout Full SKD',
            'per_materi' => 'Mini TO Materi',
            'psikologi_koran' => 'Tes Psikologi',
            'hafal_denah' => 'Hafal Denah',
        ];

        $tryoutItemTypes = ['tryout', 'App\\Models\\Tryout'];
        $materialItemTypes = ['material', 'video', 'pdf', 'text', 'App\\Models\\Material'];
        $mentorItemTypes = ['private_1on1'];

        // 1. Ambil seluruh paket aktif milik user (berdasarkan user_accesses)
        $activeOwnedPackages = $this->getActiveUserPackages($user->id);
        $activeAccessByPkgId = $activeOwnedPackages->keyBy(fn ($row) => (int) $row->package_id);
        $ownedPackageIds = $activeOwnedPackages->pluck('package_id')->map(fn ($id) => (int) $id)->all();

        // 2. Ambil seluruh katalog paket + seluruh isi package_items secara batch (tanpa N+1)
        $rawCatalogPackages = DB::table('packages')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $allPackageIds = $rawCatalogPackages
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->merge($ownedPackageIds)
            ->unique()
            ->values()
            ->all();

        $allPackageItems = ! empty($allPackageIds)
            ? DB::table('package_items')
                ->whereIn('package_id', $allPackageIds)
                ->orderBy('id')
                ->get()
            : collect();

        $itemsByPackage = $allPackageItems->groupBy(fn ($item) => (int) $item->package_id);

        // 3. Petakan item apa saja yang SUDAH DIMILIKI user dari paket-paket aktifnya (untuk deteksi irisan)
        $ownedTryoutPackagesMap = [];
        $ownedMaterialPackagesMap = [];
        $ownedMentorPackagesMap = [];

        foreach ($activeOwnedPackages as $ownedPkg) {
            $ownedPkgId = (int) $ownedPkg->package_id;
            $ownedPkgName = (string) $ownedPkg->package_name;
            $ownedItems = $itemsByPackage->get($ownedPkgId, collect());

            foreach ($ownedItems as $item) {
                $itemId = (int) $item->item_id;
                $itemType = (string) $item->item_type;

                if (in_array($itemType, $tryoutItemTypes, true)) {
                    $ownedTryoutPackagesMap[$itemId][] = $ownedPkgName;
                } elseif (in_array($itemType, $materialItemTypes, true)) {
                    $ownedMaterialPackagesMap[$itemId][] = $ownedPkgName;
                } elseif (in_array($itemType, $mentorItemTypes, true)) {
                    $ownedMentorPackagesMap[$itemId][] = $ownedPkgName;
                }
            }
        }

        foreach ($ownedTryoutPackagesMap as $k => $names) {
            $ownedTryoutPackagesMap[$k] = array_values(array_unique($names));
        }
        foreach ($ownedMaterialPackagesMap as $k => $names) {
            $ownedMaterialPackagesMap[$k] = array_values(array_unique($names));
        }
        foreach ($ownedMentorPackagesMap as $k => $names) {
            $ownedMentorPackagesMap[$k] = array_values(array_unique($names));
        }

        // 4. Batch query detail master Tryout, Materi (Video/PDF/Teks), dan Mentor Private
        $allTryoutIds = $allPackageItems
            ->whereIn('item_type', $tryoutItemTypes)
            ->pluck('item_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $allMaterialIds = $allPackageItems
            ->whereIn('item_type', $materialItemTypes)
            ->pluck('item_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $allMentorIds = $allPackageItems
            ->whereIn('item_type', $mentorItemTypes)
            ->pluck('item_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $tryoutsMap = collect();
        if (! empty($allTryoutIds)) {
            $hasProgramsTable = Schema::hasTable('programs');
            $hasTryoutCodeCol = Schema::hasColumn('tryouts', 'code');

            $tryoutSelect = [
                'tryouts.id',
                'tryouts.title',
                'tryouts.type',
                'tryouts.duration_minutes',
                'tryouts.total_questions',
                'tryouts.is_active',
            ];
            if ($hasTryoutCodeCol) {
                $tryoutSelect[] = 'tryouts.code';
            }

            $tryoutQuery = DB::table('tryouts')
                ->whereIn('tryouts.id', $allTryoutIds)
                ->where('tryouts.is_active', 1);

            if ($hasProgramsTable && Schema::hasColumn('tryouts', 'program_id')) {
                $tryoutQuery->leftJoin('programs', 'programs.id', '=', 'tryouts.program_id');
                $tryoutSelect[] = 'programs.name as program_name';
            }

            $tryoutsMap = $tryoutQuery
                ->select($tryoutSelect)
                ->get()
                ->keyBy(fn ($row) => (int) $row->id);
        }

        $materialsMap = collect();
        if (! empty($allMaterialIds)) {
            $materialsMap = DB::table('materials')
                ->leftJoin('topics', 'topics.id', '=', 'materials.topic_id')
                ->leftJoin('subjects', 'subjects.id', '=', 'topics.subject_id')
                ->leftJoin('users as instructors', 'instructors.id', '=', 'materials.instructor_id')
                ->whereIn('materials.id', $allMaterialIds)
                ->select(
                    'materials.id',
                    'materials.title',
                    'materials.type',
                    'materials.category',
                    'materials.chapter',
                    'materials.sub_chapter',
                    'materials.duration',
                    'materials.is_free_preview',
                    'topics.name as topic_name',
                    'subjects.name as subject_name',
                    'subjects.code as subject_code',
                    'instructors.name as instructor_name'
                )
                ->get()
                ->keyBy(fn ($row) => (int) $row->id);
        }

        $mentorsMap = collect();
        if (! empty($allMentorIds)) {
            $mentorsMap = DB::table('users')
                ->whereIn('id', $allMentorIds)
                ->select('id', 'name', 'email')
                ->get()
                ->keyBy(fn ($row) => (int) $row->id);
        }

        // 5. Ambil Riwayat Transaksi milik user (sekalian mendeteksi invoice pending & izin hapus)
        $rawTransactions = DB::table('transactions')
            ->leftJoin('packages', 'transactions.package_id', '=', 'packages.id')
            ->where('transactions.user_id', $user->id)
            ->select(
                'transactions.*',
                'packages.name as package_name',
                'packages.type as package_type',
                'packages.badge_text as package_badge'
            )
            ->orderByDesc('transactions.created_at')
            ->orderByDesc('transactions.id')
            ->get();

        $transactions = $rawTransactions->map(function ($trx) use ($packageTypeLabels) {
            $status = strtolower(trim((string) ($trx->payment_status ?? 'pending')));

            $trx->package_name = $trx->package_name ?: 'Paket Belajar';
            $trx->package_type_label = $packageTypeLabels[$trx->package_type ?? '']
                ?? strtoupper(str_replace('_', ' ', (string) ($trx->package_type ?: 'PAKET')));
            $trx->status_normalized = $status;
            $trx->payment_method = $trx->payment_method ?: 'QRIS / Transfer';
            $trx->created_formatted = $trx->created_at
                ? Carbon::parse($trx->created_at)->translatedFormat('d M Y, H:i')
                : '-';
            $trx->paid_formatted = ! empty($trx->paid_at)
                ? Carbon::parse($trx->paid_at)->translatedFormat('d M Y, H:i')
                : null;
            $trx->invoice_url = route('dashboard.payment.invoice', $trx->invoice_code);
            $trx->checkout_url = ! empty($trx->package_id)
                ? route('dashboard.payment.checkout', $trx->package_id)
                : null;
            $trx->can_delete = ($status !== 'paid');
            $trx->delete_url = Route::has('dashboard.transactions.destroy')
                ? route('dashboard.transactions.destroy', $trx->id)
                : url('/dashboard/transaksi/' . $trx->id);

            return $trx;
        });

        $pendingTrxByPackage = $transactions
            ->where('status_normalized', 'pending')
            ->groupBy(fn ($trx) => (int) $trx->package_id)
            ->map(fn ($group) => $group->first());

        // 6. Susun Katalog Paket + Kolom Baru + Detail Isi + Penanda Irisan + Payload Modal JSON
        $packagesModalPayload = [];

        $catalogPackages = $rawCatalogPackages->map(function ($pkg) use (
            $now,
            $user,
            $waPhoneSetting,
            $activeAccessByPkgId,
            $itemsByPackage,
            $tryoutItemTypes,
            $materialItemTypes,
            $mentorItemTypes,
            $tryoutsMap,
            $materialsMap,
            $mentorsMap,
            $ownedTryoutPackagesMap,
            $ownedMaterialPackagesMap,
            $ownedMentorPackagesMap,
            $packageTypeLabels,
            $tryoutTypeLabels,
            $pendingTrxByPackage,
            &$packagesModalPayload
        ) {
            $pkgId = (int) $pkg->id;
            $activeAcc = $activeAccessByPkgId->get($pkgId);
            $isOwned = ! is_null($activeAcc);
            $pendingTrx = $pendingTrxByPackage->get($pkgId);
            $pkgItems = $itemsByPackage->get($pkgId, collect());

            $decodedFeatures = json_decode($pkg->features ?? '[]', true);
            $featuresList = is_array($decodedFeatures)
                ? array_values(array_filter($decodedFeatures, fn ($f) => trim((string) $f) !== ''))
                : [];

            // Thumbnail paket (URL langsung, Google Drive, atau file lokal)
            $thumbRaw = trim((string) ($pkg->thumbnail ?? ''));
            $thumbnailRaw = $thumbRaw !== '' ? $thumbRaw : null;
            $thumbnailUrl = $this->normalizeImageUrl($thumbnailRaw);

            // Harga, Diskon & Deteksi Promo
            $normalPrice = (int) ($pkg->price ?? 0);
            $discountPrice = ! empty($pkg->discount_price) ? (int) $pkg->discount_price : null;
            $hasDiscount = ! is_null($discountPrice) && $discountPrice > 0 && $discountPrice < $normalPrice;
            $effectivePrice = $hasDiscount ? $discountPrice : $normalPrice;
            $savingsAmount = $hasDiscount ? max(0, $normalPrice - $discountPrice) : 0;
            $discountPct = ($hasDiscount && $normalPrice > 0)
                ? (int) round(($savingsAmount / $normalPrice) * 100)
                : 0;
            $promoTextCheck = strtolower(trim(($pkg->name ?? '') . ' ' . ($pkg->badge_text ?? '')));
            $isPromo = $hasDiscount || (bool) preg_match('/promo|diskon|hemat|flash|spesial|special|off/i', $promoTextCheck);

            // Kuota, Status Penuh & Jadwal Pendaftaran (Kolom Baru `packages`)
            $isFullFlag = (bool) ($pkg->is_full ?? false);
            $maxQuota = (isset($pkg->max_quota) && (int) $pkg->max_quota > 0) ? (int) $pkg->max_quota : null;
            $enrolledCount = max(0, (int) ($pkg->enrolled_count ?? 0));
            $fullNote = ! empty($pkg->full_note) ? trim((string) $pkg->full_note) : null;

            $openAt = ! empty($pkg->registration_open_at) ? Carbon::parse($pkg->registration_open_at) : null;
            $closeAt = ! empty($pkg->registration_close_at) ? Carbon::parse($pkg->registration_close_at) : null;

            $regOpenLabel = $openAt ? $openAt->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : null;
            $regCloseLabel = $closeAt ? $closeAt->locale('id')->translatedFormat('d M Y, H:i') . ' WIB' : null;

            $scheduleState = 'always';
            if ($openAt && $now->lt($openAt)) {
                $scheduleState = 'upcoming';
            } elseif ($closeAt && $now->gt($closeAt)) {
                $scheduleState = 'closed';
            } elseif ($openAt || $closeAt) {
                $scheduleState = 'open';
            }

            $quotaPct = $maxQuota ? min(100, (int) round(($enrolledCount / $maxQuota) * 100)) : null;
            $remainingQuota = $maxQuota ? max(0, $maxQuota - $enrolledCount) : null;
            $isQuotaReached = $maxQuota !== null && $enrolledCount >= $maxQuota;

            if ($isFullFlag || $isQuotaReached) {
                $availabilityState = 'full';
                $isUnavailable = true;
            } elseif ($scheduleState === 'upcoming') {
                $availabilityState = 'upcoming';
                $isUnavailable = true;
            } elseif ($scheduleState === 'closed') {
                $availabilityState = 'closed';
                $isUnavailable = true;
            } elseif ($remainingQuota !== null && ($quotaPct >= 80 || $remainingQuota <= 5)) {
                $availabilityState = 'nearly_full';
                $isUnavailable = false;
            } else {
                $availabilityState = 'available';
                $isUnavailable = false;
            }

            $waMsg = match ($availabilityState) {
                'full' => "Halo Admin Forecasting Academy! 👋 Saya {$user->name} ({$user->email}) tertarik dengan paket *{$pkg->name}* yang saat ini kuotanya penuh. Boleh didaftarkan ke waiting list / info batch berikutnya?",
                'upcoming' => "Halo Admin Forecasting Academy! 👋 Saya {$user->name} ingin diingatkan saat pendaftaran paket *{$pkg->name}* dibuka. Boleh dibantu infonya?",
                'closed' => "Halo Admin Forecasting Academy! 👋 Pendaftaran paket *{$pkg->name}* sudah ditutup, apakah akan dibuka kembali di batch selanjutnya?",
                default => "Halo Admin Forecasting Academy! 👋 Saya {$user->name} ingin bertanya mengenai paket *{$pkg->name}*.",
            };
            $waInquiryUrl = $this->buildWaUrl($waMsg, $waPhoneSetting);

            // Label status aktif jika sudah dimiliki (tanpa mencantumkan "Masa aktif 365 hari")
            $ownedExpiresLabel = null;
            if ($isOwned) {
                if (is_null($activeAcc->expires_at)) {
                    $ownedExpiresLabel = 'Akses Aktif';
                } else {
                    $expCarbon = Carbon::parse($activeAcc->expires_at);
                    $ownedExpiresLabel = 'Aktif s.d. ' . $expCarbon->locale('id')->translatedFormat('d M Y');
                }
            }

            // Susun daftar isi Tryout dalam paket + tandai jika sudah dimiliki
            $seenTryoutIds = [];
            $pkgTryouts = [];
            foreach ($pkgItems->whereIn('item_type', $tryoutItemTypes) as $pi) {
                $tid = (int) $pi->item_id;
                if (in_array($tid, $seenTryoutIds, true) || ! $tryoutsMap->has($tid)) {
                    continue;
                }
                $seenTryoutIds[] = $tid;
                $to = $tryoutsMap->get($tid);
                $ownedVia = $ownedTryoutPackagesMap[$tid] ?? [];
                $itemOwned = $isOwned || ! empty($ownedVia);

                $pkgTryouts[] = [
                    'id' => $tid,
                    'code' => $to->code ?? ('TO-'.$tid),
                    'title' => $to->title,
                    'type' => $to->type ?? 'full_skd',
                    'type_label' => $tryoutTypeLabels[$to->type ?? ''] ?? strtoupper(str_replace('_', ' ', (string) ($to->type ?? 'CBT'))),
                    'program_name' => $to->program_name ?? 'Program Utama',
                    'duration_minutes' => (int) ($to->duration_minutes ?? 0),
                    'total_questions' => (int) ($to->total_questions ?? 0),
                    'is_owned' => $itemOwned,
                    'owned_via_packages' => $ownedVia,
                ];
            }

            // Susun daftar isi Materi (Video / PDF / Teks) dalam paket + tandai jika sudah dimiliki
            $seenMaterialIds = [];
            $pkgMaterials = [];
            foreach ($pkgItems->whereIn('item_type', $materialItemTypes) as $pi) {
                $mid = (int) $pi->item_id;
                if (in_array($mid, $seenMaterialIds, true) || ! $materialsMap->has($mid)) {
                    continue;
                }
                $seenMaterialIds[] = $mid;
                $mat = $materialsMap->get($mid);
                $matType = strtolower(trim((string) ($mat->type ?? 'video')));
                $durationSec = (int) ($mat->duration ?? 0);
                $durationMin = $durationSec > 0 ? (int) ceil($durationSec / 60) : 0;
                $ownedVia = $ownedMaterialPackagesMap[$mid] ?? [];
                $itemOwned = $isOwned || ! empty($ownedVia);

                $pkgMaterials[] = [
                    'id' => $mid,
                    'title' => $mat->title,
                    'type' => $matType,
                    'type_label' => $matType === 'video' ? 'Video' : ($matType === 'pdf' ? 'Modul PDF' : 'Modul Teks'),
                    'category' => strtoupper(trim((string) ($mat->category ?: ($mat->subject_code ?: 'MATERI')))),
                    'subject_name' => $mat->subject_name ?: ($mat->category ?: 'Materi Belajar'),
                    'topic_name' => $mat->sub_chapter ?: ($mat->topic_name ?: ''),
                    'duration_minutes' => $durationMin,
                    'instructor_name' => $mat->instructor_name ?: 'Mentor Forecasting Academy',
                    'is_free_preview' => (bool) ($mat->is_free_preview ?? false),
                    'is_owned' => $itemOwned,
                    'owned_via_packages' => $ownedVia,
                ];
            }

            // Susun daftar isi Mentor Private 1-on-1 dalam paket + tandai jika sudah dimiliki
            $seenMentorIds = [];
            $pkgMentors = [];
            foreach ($pkgItems->whereIn('item_type', $mentorItemTypes) as $pi) {
                $uid = (int) $pi->item_id;
                if (in_array($uid, $seenMentorIds, true) || ! $mentorsMap->has($uid)) {
                    continue;
                }
                $seenMentorIds[] = $uid;
                $mentor = $mentorsMap->get($uid);
                $ownedVia = $ownedMentorPackagesMap[$uid] ?? [];
                $itemOwned = $isOwned || ! empty($ownedVia);

                $pkgMentors[] = [
                    'id' => $uid,
                    'name' => $mentor->name,
                    'custom_note' => $pi->custom_note ?? 'Sesi Mentoring Private 1-on-1',
                    'is_owned' => $itemOwned,
                    'owned_via_packages' => $ownedVia,
                ];
            }

            $videosCount = count(array_filter($pkgMaterials, fn ($m) => $m['type'] === 'video'));
            $pdfsCount = count(array_filter($pkgMaterials, fn ($m) => in_array($m['type'], ['pdf', 'text'], true)));
            $tryoutsCount = count($pkgTryouts);
            $mentorsCount = count($pkgMentors);
            $totalItemsCount = $tryoutsCount + count($pkgMaterials) + $mentorsCount;

            $ownedTryoutsCount = count(array_filter($pkgTryouts, fn ($t) => $t['is_owned']));
            $ownedMaterialsCount = count(array_filter($pkgMaterials, fn ($m) => $m['is_owned']));
            $ownedMentorsCount = count(array_filter($pkgMentors, fn ($m) => $m['is_owned']));
            $ownedItemsCount = $ownedTryoutsCount + $ownedMaterialsCount + $ownedMentorsCount;
            $newItemsCount = max(0, $totalItemsCount - $ownedItemsCount);

            $hasOverlap = ! $isOwned && $ownedItemsCount > 0;
            $allItemsOwned = ! $isOwned && $totalItemsCount > 0 && $ownedItemsCount === $totalItemsCount;

            // Kumpulkan nama paket aktif lain yang beririsan
            $overlapSourcePackages = [];
            if ($hasOverlap) {
                foreach ($pkgTryouts as $t) {
                    foreach ($t['owned_via_packages'] as $srcPkg) {
                        $overlapSourcePackages[] = $srcPkg;
                    }
                }
                foreach ($pkgMaterials as $m) {
                    foreach ($m['owned_via_packages'] as $srcPkg) {
                        $overlapSourcePackages[] = $srcPkg;
                    }
                }
                foreach ($pkgMentors as $mn) {
                    foreach ($mn['owned_via_packages'] as $srcPkg) {
                        $overlapSourcePackages[] = $srcPkg;
                    }
                }
                $overlapSourcePackages = array_values(array_unique($overlapSourcePackages));
            }

            $typeKey = (string) ($pkg->type ?? 'bundling');
            $typeLabel = $packageTypeLabels[$typeKey] ?? strtoupper(str_replace('_', ' ', $typeKey));

            $checkoutUrl = route('dashboard.payment.checkout', $pkgId);
            $pendingInvoiceCode = $pendingTrx ? $pendingTrx->invoice_code : null;
            $pendingInvoiceUrl = $pendingTrx ? $pendingTrx->invoice_url : null;

            $pkg->features_list = $featuresList;
            $pkg->thumbnail = $thumbnailRaw;
            $pkg->thumbnail_url = $thumbnailUrl;
            $pkg->type_label = $typeLabel;
            $pkg->is_owned = $isOwned;
            $pkg->owned_expires_label = $ownedExpiresLabel;
            $pkg->normal_price = $normalPrice;
            $pkg->effective_price = $effectivePrice;
            $pkg->has_discount = $hasDiscount;
            $pkg->is_promo = $isPromo;
            $pkg->discount_percent = $discountPct;
            $pkg->savings_amount = $savingsAmount;
            $pkg->is_full = $isFullFlag;
            $pkg->max_quota = $maxQuota;
            $pkg->enrolled_count = $enrolledCount;
            $pkg->remaining_quota = $remainingQuota;
            $pkg->quota_pct = $quotaPct;
            $pkg->full_note = $fullNote;
            $pkg->schedule_state = $scheduleState;
            $pkg->registration_open_label = $regOpenLabel;
            $pkg->registration_close_label = $regCloseLabel;
            $pkg->availability_state = $availabilityState;
            $pkg->is_unavailable = $isUnavailable;
            $pkg->wa_inquiry_url = $waInquiryUrl;
            $pkg->checkout_url = $checkoutUrl;
            $pkg->pending_invoice_code = $pendingInvoiceCode;
            $pkg->pending_invoice_url = $pendingInvoiceUrl;
            $pkg->tryouts_count = $tryoutsCount;
            $pkg->videos_count = $videosCount;
            $pkg->pdfs_count = $pdfsCount;
            $pkg->mentors_count = $mentorsCount;
            $pkg->total_items_count = $totalItemsCount;
            $pkg->owned_items_count = $ownedItemsCount;
            $pkg->new_items_count = $newItemsCount;
            $pkg->has_overlap = $hasOverlap;
            $pkg->all_items_owned = $allItemsOwned;
            $pkg->overlap_source_names = $overlapSourcePackages;
            $pkg->private_sessions_count = (int) ($pkg->private_sessions_count ?? 0);
            $pkg->search_haystack = strtolower(
                $pkg->name.' '.
                $typeLabel.' '.
                ($pkg->badge_text ?? '').' '.
                ($pkg->short_description ?? '').' '.
                ($fullNote ?? '').' '.
                implode(' ', $featuresList).' '.
                implode(' ', array_column($pkgTryouts, 'title')).' '.
                implode(' ', array_column($pkgMaterials, 'title'))
            );

            // Payload terstruktur untuk popup detail paket sebelum checkout
            $packagesModalPayload[$pkgId] = [
                'id' => $pkgId,
                'name' => $pkg->name,
                'thumbnail' => $thumbnailRaw,
                'thumbnail_url' => $thumbnailUrl,
                'type' => $typeKey,
                'type_label' => $typeLabel,
                'badge_text' => $pkg->badge_text ?: 'Paket Belajar',
                'short_description' => $pkg->short_description ?: '',
                'is_featured' => (bool) ($pkg->is_featured ?? false),
                'is_promo' => $isPromo,
                'is_owned' => $isOwned,
                'owned_expires_label' => $ownedExpiresLabel,
                'private_sessions_count' => (int) ($pkg->private_sessions_count ?? 0),
                'price' => $normalPrice,
                'discount_price' => $hasDiscount ? $discountPrice : null,
                'effective_price' => $effectivePrice,
                'has_discount' => $hasDiscount,
                'discount_percent' => $discountPct,
                'savings_amount' => $savingsAmount,
                'is_full' => $isFullFlag,
                'max_quota' => $maxQuota,
                'enrolled_count' => $enrolledCount,
                'remaining_quota' => $remainingQuota,
                'quota_pct' => $quotaPct,
                'full_note' => $fullNote,
                'schedule_state' => $scheduleState,
                'registration_open_label' => $regOpenLabel,
                'registration_close_label' => $regCloseLabel,
                'availability_state' => $availabilityState,
                'is_unavailable' => $isUnavailable,
                'wa_inquiry_url' => $waInquiryUrl,
                'features' => $featuresList,
                'checkout_url' => $checkoutUrl,
                'pending_invoice_code' => $pendingInvoiceCode,
                'pending_invoice_url' => $pendingInvoiceUrl,
                'has_overlap' => $hasOverlap,
                'all_items_owned' => $allItemsOwned,
                'overlap_source_names' => $overlapSourcePackages,
                'counts' => [
                    'tryouts' => $tryoutsCount,
                    'videos' => $videosCount,
                    'pdfs' => $pdfsCount,
                    'mentors' => $mentorsCount,
                    'total_items' => $totalItemsCount,
                    'owned_items' => $ownedItemsCount,
                    'new_items' => $newItemsCount,
                ],
                'contents' => [
                    'tryouts' => $pkgTryouts,
                    'materials' => $pkgMaterials,
                    'mentors' => $pkgMentors,
                ],
            ];

            return $pkg;
        });

        // Urutkan otomatis: Tersedia dibeli -> Sudah Aktif -> Segera Dibuka -> Kuota Penuh/Ditutup
        $catalogPackages = $catalogPackages
            ->sort(function ($a, $b) {
                $rank = function ($pkg): int {
                    if (!$pkg->is_owned && !$pkg->is_unavailable) {
                        return 0; // Tersedia untuk dibeli
                    }
                    if ($pkg->is_owned) {
                        return 1; // Sudah aktif di akun
                    }

                    return match ($pkg->availability_state ?? 'closed') {
                        'upcoming' => 2,
                        'full'     => 3,
                        default    => 4, // closed
                    };
                };

                $rA = $rank($a);
                $rB = $rank($b);
                if ($rA !== $rB) {
                    return $rA <=> $rB;
                }

                $sA = (int) ($a->sort_order ?? 9999);
                $sB = (int) ($b->sort_order ?? 9999);
                if ($sA !== $sB) {
                    return $sA <=> $sB;
                }

                return (int) $a->id <=> (int) $b->id;
            })
            ->values();

        // 7. Statistik ringkas Katalog & Riwayat Transaksi
        $data['catalogPackages'] = $catalogPackages;
        $data['packageTypes'] = $catalogPackages->pluck('type')->filter()->unique()->values();
        $data['packageTypeLabels'] = $packageTypeLabels;
        $data['packagesModalPayload'] = $packagesModalPayload;
        $data['transactions'] = $transactions;

        $data['packageStats'] = [
            'total_catalog' => $catalogPackages->count(),
            'owned_count' => $catalogPackages->where('is_owned', true)->count(),
            'available_count' => $catalogPackages->filter(fn ($p) => ! $p->is_owned && ! $p->is_unavailable)->count(),
            'unavailable_count' => $catalogPackages->filter(fn ($p) => ! $p->is_owned && $p->is_unavailable)->count(),
            'promo_count' => $catalogPackages->where('is_promo', true)->count(),
            'overlap_count' => $catalogPackages->where('has_overlap', true)->count(),
            'pending_count' => $transactions->where('status_normalized', 'pending')->count(),
        ];

        $data['transactionStats'] = [
            'total' => $transactions->count(),
            'paid_count' => $transactions->where('status_normalized', 'paid')->count(),
            'pending_count' => $transactions->where('status_normalized', 'pending')->count(),
            'expired_count' => $transactions->whereNotIn('status_normalized', ['paid', 'pending'])->count(),
            'total_spent' => (int) $transactions->where('status_normalized', 'paid')->sum('total_amount'),
        ];

        return view('dashboard.pages.packages', $data);
    }

    /**
     * Hapus riwayat transaksi milik peserta (khusus status non-paid: pending/expired/failed/cancelled).
     */
    public function deleteTransaction(Request $request, $id)
    {
        $user = Auth::user();
        if ($redirect = $this->redirectIfNonStudent($user)) {
            return $redirect;
        }

        $trx = DB::table('transactions')
            ->where('id', (int) $id)
            ->where('user_id', $user->id)
            ->first();

        if (! $trx) {
            return redirect()->to(route('dashboard.packages') . '#riwayat-transaksi')
                ->with('error', 'Data transaksi tidak ditemukan atau bukan milik akun Anda.');
        }

        $status = strtolower(trim((string) ($trx->payment_status ?? 'pending')));
        if ($status === 'paid') {
            return redirect()->to(route('dashboard.packages') . '#riwayat-transaksi')
                ->with('error', 'Transaksi berstatus Lunas tidak dapat dihapus karena merupakan bukti pembayaran aktif.');
        }

        DB::beginTransaction();
        try {
            if (Schema::hasTable('voucher_usages') && Schema::hasColumn('voucher_usages', 'transaction_id')) {
                DB::table('voucher_usages')->where('transaction_id', $trx->id)->delete();
            }

            DB::table('transactions')->where('id', $trx->id)->delete();
            DB::commit();

            ActivityLogger::log(
                module: 'transaction',
                action: 'student_delete_transaction',
                description: "Peserta menghapus riwayat transaksi {$trx->invoice_code} (Status: {$status}).",
                subjectType: 'transactions',
                subjectId: (int) $trx->id,
                metadata: [
                    'invoice_code'   => $trx->invoice_code,
                    'package_id'     => $trx->package_id,
                    'payment_status' => $status,
                    'total_amount'   => $trx->total_amount,
                ]
            );

            return redirect()->to(route('dashboard.packages') . '#riwayat-transaksi')
                ->with('success', "Riwayat transaksi {$trx->invoice_code} berhasil dihapus.");
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: "Gagal menghapus riwayat transaksi #{$trx->id}: " . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'transaction',
                errorCode: 'STUDENT_DELETE_TRX_FAILED',
                exception: $e
            );

            return redirect()->to(route('dashboard.packages') . '#riwayat-transaksi')
                ->with('error', 'Gagal menghapus riwayat transaksi. Silakan coba lagi.');
        }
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

        $frameData = $this->getFrameData($user);
        $rawAttempt = DB::table('tryout_attempts')->where('id', $attemptId)->first();

        if (! $rawAttempt) {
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

        if (! $attempt) {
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
        $packageIds = $ownedPackages->pluck('package_id')->toArray();

        $ownedTryoutRows = ! empty($packageIds)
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
        $allAttemptIds = $allUserAttemptsRaw->pluck('id')->all();
        $answerScoreSums = ! empty($allAttemptIds)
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
                    $dbScore = (int) ($item->total_score ?? 0);
                    $ansScore = (int) ($answerScoreSums[$item->id] ?? 0);
                    $item->total_score = $dbScore > 0 ? $dbScore : $ansScore;
                    $item->is_passed = (bool) $item->is_passed;

                    return $item;
                });

                $maxScore = (int) ($ordered->max('total_score') ?? 0);
                $bestRow = $ordered
                    ->sort(function ($a, $b) {
                        if ($a->total_score !== $b->total_score) {
                            return $b->total_score <=> $a->total_score;
                        }

                        return $b->id <=> $a->id;
                    })
                    ->first();
                $latestId = optional($ordered->last())->id;
                $prevScore = null;

                return $ordered->map(function ($item, $idx) use ($bestRow, $latestId, $maxScore, &$prevScore) {
                    $score = (int) $item->total_score;
                    $item->attempt_number = $idx + 1;
                    $item->is_latest = ((int) $item->id === (int) $latestId);
                    $item->is_best = ($bestRow && (int) $item->id === (int) $bestRow->id && $maxScore > 0);
                    $item->score_diff = is_null($prevScore) ? null : ($score - $prevScore);
                    $prevScore = $score;

                    return $item;
                })->sortByDesc('attempt_number')->values();
            });

        // Kelompokkan tryout yang dimiliki ke masing-masing paket (tanpa duplikasi ID tryout)
        $seenTryoutIds = [];
        $ownedTryoutGroups = collect();
        $rowsByPackage = $ownedTryoutRows->groupBy(fn ($r) => (int) $r->package_id);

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
                    $toId = (int) $to->id;
                    $tryoutAttempts = $attemptsGroupedByTryout->get($toId, collect());
                    $bestAtt = $tryoutAttempts->firstWhere('is_best', true) ?? $tryoutAttempts->first();

                    $to->id = $toId;
                    $to->group_name = $pkg->package_name;
                    $to->attempts_count = $tryoutAttempts->count();
                    $to->best_score = $tryoutAttempts->isNotEmpty() ? (int) $tryoutAttempts->max('total_score') : 0;
                    $to->best_is_passed = (bool) optional($bestAtt)->is_passed;
                    $to->latest_attempt_id = optional($tryoutAttempts->first())->id;
                    $to->best_attempt_id = optional($bestAtt)->id;
                    $to->is_current = ($toId === (int) $attempt->tryout_id);

                    return $to;
                })
                ->values();

            if ($items->isNotEmpty()) {
                $ownedTryoutGroups->push((object) [
                    'group_name' => $pkg->package_name,
                    'tryouts' => $items,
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
            $sample = $tryoutAttempts->first();
            $bestAtt = $tryoutAttempts->firstWhere('is_best', true) ?? $sample;

            $extraTryouts->push((object) [
                'id' => $toId,
                'title' => $sample->tryout_title,
                'type' => $sample->tryout_type,
                'duration_minutes' => $sample->duration_minutes,
                'total_questions' => $sample->total_questions,
                'group_name' => 'Riwayat Tryout Lainnya',
                'attempts_count' => $tryoutAttempts->count(),
                'best_score' => (int) ($tryoutAttempts->max('total_score') ?? 0),
                'best_is_passed' => (bool) optional($bestAtt)->is_passed,
                'latest_attempt_id' => optional($sample)->id,
                'best_attempt_id' => optional($bestAtt)->id,
                'is_current' => ($toId === (int) $attempt->tryout_id),
            ]);
        }

        if ($extraTryouts->isNotEmpty()) {
            $ownedTryoutGroups->push((object) [
                'group_name' => 'Riwayat Tryout Lainnya',
                'tryouts' => $extraTryouts->values(),
            ]);
        }

        $ownedTryoutsCount = $ownedTryoutGroups->sum(fn ($g) => $g->tryouts->count());

        // Daftar seluruh percobaan KHUSUS untuk tryout yang sedang dibuka
        $currentTryoutAttempts = $attemptsGroupedByTryout->get((int) $attempt->tryout_id, collect());
        $currentAttemptMeta = $currentTryoutAttempts->firstWhere('id', $attempt->id);
        $bestAttemptForCurrent = $currentTryoutAttempts->firstWhere('is_best', true);

        if ((int) $attempt->total_score === 0 && $currentAttemptMeta && $currentAttemptMeta->total_score > 0) {
            $attempt->total_score = (int) $currentAttemptMeta->total_score;
        }

        $attemptHistorySummary = [
            'total_attempts' => $currentTryoutAttempts->count(),
            'current_number' => $currentAttemptMeta->attempt_number ?? 1,
            'is_best' => (bool) ($currentAttemptMeta->is_best ?? false),
            'is_latest' => (bool) ($currentAttemptMeta->is_latest ?? true),
            'score_diff' => $currentAttemptMeta->score_diff ?? null,
            'best_score' => (int) ($currentTryoutAttempts->max('total_score') ?? $attempt->total_score),
            'best_attempt_id' => optional($bestAttemptForCurrent)->id ?? $attempt->id,
            'best_attempt_number' => optional($bestAttemptForCurrent)->attempt_number ?? 1,
            'best_attempt_passed' => (bool) optional($bestAttemptForCurrent)->is_passed,
            'best_attempt_date' => optional($bestAttemptForCurrent)->finished_at
                ? Carbon::parse($bestAttemptForCurrent->finished_at)->format('d M Y, H:i')
                : 'Selesai',
            'avg_score' => $currentTryoutAttempts->isNotEmpty()
                ? (int) round($currentTryoutAttempts->avg('total_score'))
                : (int) $attempt->total_score,
        ];

        // 4. Susun Payload JSON Terstruktur untuk Tom Select (Dropdown Tryout & Percobaan)
        $tryoutOptgroups = [];
        $tryoutOptions = [];
        $selectedTryoutUrl = null;

        foreach ($ownedTryoutGroups as $gIdx => $group) {
            $groupKey = 'grp_'.$gIdx;
            $tryoutOptgroups[] = [
                'value' => $groupKey,
                'label' => $group->group_name,
            ];

            foreach ($group->tryouts as $to) {
                $hasAttempts = ((int) $to->attempts_count > 0) && ! empty($to->latest_attempt_id);
                $targetUrl = $hasAttempts
                    ? route('dashboard.analysis', $to->latest_attempt_id)
                    : route('cat.show', $to->id);

                if ($to->is_current) {
                    $selectedTryoutUrl = $targetUrl;
                }

                $tryoutOptions[] = [
                    'value' => $targetUrl,
                    'text' => $to->title,
                    'optgroup' => $groupKey,
                    'id' => (int) $to->id,
                    'title' => $to->title,
                    'group' => $group->group_name,
                    'type' => strtoupper(str_replace('_', ' ', $to->type ?? 'SIMULASI CBT')),
                    'attempts' => (int) $to->attempts_count,
                    'best_score' => (int) $to->best_score,
                    'best_is_passed' => (bool) ($to->best_is_passed ?? false),
                    'has_attempts' => $hasAttempts,
                    'duration' => (int) ($to->duration_minutes ?? 0),
                    'total_questions' => (int) ($to->total_questions ?? 0),
                    'is_current' => (bool) $to->is_current,
                ];
            }
        }

        $attemptOptions = [];
        $selectedAttemptUrl = route('dashboard.analysis', $attempt->id);

        foreach ($currentTryoutAttempts as $attItem) {
            $formattedDate = $attItem->finished_at
                ? Carbon::parse($attItem->finished_at)->format('d M Y, H:i')
                : ($attItem->started_at ? Carbon::parse($attItem->started_at)->format('d M Y, H:i') : 'Selesai');
            $attUrl = route('dashboard.analysis', $attItem->id);

            $attemptOptions[] = [
                'value' => $attUrl,
                'text' => 'Percobaan #'.$attItem->attempt_number.' — '.$attItem->total_score.' Poin ('.$formattedDate.')',
                'id' => (int) $attItem->id,
                'attempt_number' => (int) $attItem->attempt_number,
                'score' => (int) $attItem->total_score,
                'is_passed' => (bool) $attItem->is_passed,
                'is_latest' => (bool) $attItem->is_latest,
                'is_best' => (bool) $attItem->is_best,
                'score_diff' => $attItem->score_diff,
                'date' => $formattedDate,
                'status_text' => $attItem->is_passed ? 'Lulus PG' : 'Belum Lulus',
                'is_current' => ((int) $attItem->id === (int) $attempt->id),
            ];
        }

        $switcherData = [
            'tryout' => [
                'selected' => $selectedTryoutUrl,
                'optgroups' => $tryoutOptgroups,
                'options' => $tryoutOptions,
            ],
            'attempt' => [
                'selected' => $selectedAttemptUrl,
                'options' => $attemptOptions,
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

        // 6. Ambil Semua Opsi Jawaban (A-E) + Normalisasi URL Gambar Opsi (Google Drive / Lokal)
        $questionIds = $rawAnswers->pluck('question_id')->unique()->filter()->values();
        $optionsByQuestion = $questionIds->isNotEmpty()
            ? DB::table('question_options')
                ->whereIn('question_id', $questionIds)
                ->orderBy('option_label')
                ->get()
                ->map(function ($opt) {
                    $opt->option_image = $this->normalizeImageUrl($opt->option_image ?? null);

                    return $opt;
                })
                ->groupBy('question_id')
            : collect();

        // 7. Susun Objek Lengkap Per Butir Soal
        $questionLogs = $rawAnswers->values()->map(function ($row, $idx) use ($optionsByQuestion) {
            $options = $optionsByQuestion->get($row->question_id, collect());
            $maxWeight = (int) ($options->max('score_weight') ?? 5);
            $correctOption = $options->sortByDesc('score_weight')->first();
            $selectedOption = $options->firstWhere('id', $row->selected_option_id);

            // Normalisasi URL gambar soal & gambar pembahasan (termasuk link Google Drive)
            $row->question_image = $this->normalizeImageUrl($row->question_image ?? null);
            $row->discussion_image = $this->normalizeImageUrl($row->discussion_image ?? null);

            $category = $row->ans_category ?: ($row->q_category ?: ($row->subject_code ?: 'TIU'));
            $idealSeconds = (int) ($row->ideal_time_seconds ?: 54);
            $spentSeconds = (int) ($row->time_spent_seconds ?: 0);
            $scoreEarned = (int) ($row->score_earned ?: 0);

            $isAnswered = ! is_null($row->selected_option_id);
            $isCorrect = $isAnswered && ($scoreEarned >= $maxWeight && $maxWeight > 0);
            $isPartial = $isAnswered && ! $isCorrect && ($scoreEarned > 0);
            $isOvertime = $spentSeconds > $idealSeconds;

            $row->slide_index = $idx;
            $row->display_number = $row->assigned_number ?: ($row->question_number ?: ($idx + 1));
            $row->category = strtoupper(trim($category));
            $row->chapter = $row->chapter ?: ($row->subject_name ?: 'Kompetensi Utama');
            $row->sub_chapter = $row->sub_chapter ?: ($row->topic_name ?: 'Sub-Topik Umum');
            $row->topic_name = $row->topic_name ?: $row->sub_chapter;
            $row->ideal_time_seconds = $idealSeconds;
            $row->time_spent_seconds = $spentSeconds;
            $row->visit_count = max(1, (int) $row->visit_count);
            $row->is_doubtful = (bool) $row->is_doubtful;
            $row->is_overtime = $isOvertime;
            $row->is_answered = $isAnswered;
            $row->is_answer_correct = $isCorrect;
            $row->is_partial = $isPartial;
            $row->max_weight = $maxWeight;

            if (! $isAnswered) {
                $row->answer_status = 'empty';
            } elseif ($isCorrect) {
                $row->answer_status = 'correct';
            } elseif ($isPartial) {
                $row->answer_status = 'partial';
            } else {
                $row->answer_status = 'wrong';
            }

            $row->options = $options;
            $row->selected_option = $selectedOption;
            $row->correct_option = $correctOption;

            return $row;
        });

        $questionGroupsByCategory = $questionLogs->groupBy('category');
        $questionCategories = $questionGroupsByCategory->keys()->values();

        // 8. Evaluasi Passing Grade Per Kategori
        $categoryRules = DB::getSchemaBuilder()->hasTable('tryout_category_rules')
            ? DB::table('tryout_category_rules')
                ->where('tryout_id', $attempt->tryout_id)
                ->orderBy('sort_order')
                ->get()
                ->keyBy(fn ($r) => strtoupper($r->category))
            : collect();

        $categoryBreakdown = $questionGroupsByCategory->map(function ($items, $cat) use ($categoryRules) {
            $rule = $categoryRules->get(strtoupper($cat));
            $passingGrade = $rule ? (int) $rule->passing_grade : ($cat === 'TWK' ? 65 : ($cat === 'TIU' ? 80 : ($cat === 'TKP' ? 166 : 65)));
            $earnedScore = (int) $items->sum('score_earned');
            $maxPossibleScore = (int) $items->sum('max_weight');
            $correctCount = $items->where('is_answer_correct', true)->count();
            $totalCount = $items->count();

            return (object) [
                'category' => $cat,
                'score_earned' => $earnedScore,
                'max_score' => $maxPossibleScore > 0 ? $maxPossibleScore : ($totalCount * 5),
                'passing_grade' => $passingGrade,
                'pg_diff' => $earnedScore - $passingGrade,
                'is_passed' => $earnedScore >= $passingGrade,
                'correct_count' => $correctCount,
                'total_questions' => $totalCount,
                'avg_time' => $totalCount > 0 ? round($items->avg('time_spent_seconds')) : 0,
                'percentage' => $maxPossibleScore > 0 ? min(100, round(($earnedScore / $maxPossibleScore) * 100)) : 0,
            ];
        })->values();

        // 9. Rekapitulasi Kompetensi Per Topik / Sub-Bab
        $attemptTopics = $questionLogs
            ->groupBy(function ($row) {
                return $row->topic_id
                    ? 'topic_'.$row->topic_id
                    : 'sub_'.strtolower(trim($row->category.'_'.$row->sub_chapter));
            })
            ->map(function ($items) {
                $first = $items->first();
                $totalAnswered = $items->count();
                $totalCorrect = $items->where('is_answer_correct', true)->count();
                $accuracy = $totalAnswered > 0 ? round(($totalCorrect / $totalAnswered) * 100, 1) : 0;
                $avgTime = $totalAnswered > 0 ? round($items->avg('time_spent_seconds'), 0) : 0;

                $statusLabel = $accuracy >= 75 ? 'Unggul' : ($accuracy >= 50 ? 'Cukup' : 'Lemah');

                return (object) [
                    'topic_id' => $first->topic_id,
                    'category' => $first->category,
                    'subject_name' => $first->subject_name ?: $first->category,
                    'chapter' => $first->chapter,
                    'topic_name' => $first->sub_chapter ?: $first->topic_name,
                    'topic_desc' => $first->topic_desc ?: ('Evaluasi sub-bab '.($first->sub_chapter ?: $first->topic_name)),
                    'total_answered' => $totalAnswered,
                    'total_correct' => $totalCorrect,
                    'accuracy_percentage' => $accuracy,
                    'avg_time_seconds' => $avgTime,
                    'status_label' => $statusLabel,
                ];
            })
            ->sortBy('accuracy_percentage')
            ->values();

        $attemptTopicsByCategory = $attemptTopics->groupBy('category')->map(function ($items, $cat) {
            return (object) [
                'category' => $cat,
                'topics' => $items->values(),
                'avg_accuracy' => $items->count() > 0 ? round($items->avg('accuracy_percentage')) : 0,
                'unggul' => $items->where('status_label', 'Unggul')->count(),
                'cukup' => $items->where('status_label', 'Cukup')->count(),
                'lemah' => $items->where('status_label', 'Lemah')->count(),
            ];
        })->values();

        // 10. Metrik Utama Sesi Tryout
        $totalQuestionsCount = $questionLogs->count();
        $totalCorrectCount = $questionLogs->where('is_answer_correct', true)->count();
        $totalTimeSpent = (int) $questionLogs->sum('time_spent_seconds');

        $attemptMetrics = [
            'total_questions' => $totalQuestionsCount,
            'total_answered' => $questionLogs->where('is_answered', true)->count(),
            'total_correct' => $totalCorrectCount,
            'total_partial' => $questionLogs->where('is_partial', true)->count(),
            'total_wrong' => $questionLogs->where('answer_status', 'wrong')->count(),
            'total_empty' => $questionLogs->where('answer_status', 'empty')->count(),
            'accuracy' => $totalQuestionsCount > 0 ? round(($totalCorrectCount / $totalQuestionsCount) * 100) : 0,
            'avg_speed' => $totalQuestionsCount > 0 ? round($questionLogs->avg('time_spent_seconds')) : 0,
            'avg_ideal' => $totalQuestionsCount > 0 ? round($questionLogs->avg('ideal_time_seconds')) : 54,
            'total_time_minutes' => round($totalTimeSpent / 60, 1),
            'overtime_count' => $questionLogs->where('is_overtime', true)->count(),
            'doubtful_count' => $questionLogs->where('is_doubtful', true)->count(),
            'unggul_count' => $attemptTopics->where('status_label', 'Unggul')->count(),
            'cukup_count' => $attemptTopics->where('status_label', 'Cukup')->count(),
            'lemah_count' => $attemptTopics->where('status_label', 'Lemah')->count(),
        ];

        // 11. Rekomendasi Video & Modul Penguatan (Terproteksi — Tanpa Mencetak content_url ke Blade)
        $accessibleMaterialIds = $this->getAccessibleMaterialIds($user->id);
        $weakTopicIds = $attemptTopics
            ->whereIn('status_label', ['Lemah', 'Cukup'])
            ->pluck('topic_id')
            ->filter()
            ->unique()
            ->values();
        $weakCategories = $attemptTopics
            ->whereIn('status_label', ['Lemah', 'Cukup'])
            ->pluck('category')
            ->filter()
            ->unique()
            ->values();

        $buildMaterialQuery = function () use ($user) {
            return DB::table('materials as m')
                ->join('topics as top', 'top.id', '=', 'm.topic_id')
                ->join('subjects as sub', 'sub.id', '=', 'top.subject_id')
                ->leftJoin('users as u', 'u.id', '=', 'm.instructor_id')
                ->leftJoin('user_material_progress as ump', function ($join) use ($user) {
                    $join->on('m.id', '=', 'ump.material_id')
                        ->where('ump.user_id', '=', $user->id);
                })
                ->select(
                    'm.id',
                    'm.topic_id',
                    'm.instructor_id',
                    'm.category',
                    'm.chapter',
                    'm.sub_chapter',
                    'm.title',
                    'm.type',
                    'm.duration',
                    'm.is_free_preview',
                    'top.name as topic_name',
                    'sub.name as subject_name',
                    'sub.code as subject_code',
                    'u.name as instructor_name',
                    'ump.is_completed',
                    'ump.last_watched_second'
                );
        };

        $applyAccessFilter = function ($query) use ($user, $accessibleMaterialIds) {
            if (($user->role ?? null) === 'admin') {
                return $query;
            }

            return $query->where(function ($q) use ($accessibleMaterialIds) {
                $q->where('m.is_free_preview', 1);
                if (! empty($accessibleMaterialIds)) {
                    $q->orWhereIn('m.id', $accessibleMaterialIds);
                }
            });
        };

        // Prioritas 1: Materi (Video & Modul) yang dimiliki user sesuai sub-bab Lemah/Cukup
        $recommendedRaw = collect();
        if ($weakTopicIds->isNotEmpty()) {
            $recommendedRaw = $applyAccessFilter($buildMaterialQuery())
                ->whereIn('m.topic_id', $weakTopicIds)
                ->orderByRaw("FIELD(LOWER(COALESCE(m.type, 'video')), 'video', 'pdf', 'text')")
                ->orderBy('m.id')
                ->limit(8)
                ->get();
        }

        // Prioritas 2: Fallback ke kategori Lemah/Cukup yang dapat diakses user
        if ($recommendedRaw->isEmpty() && $weakCategories->isNotEmpty()) {
            $recommendedRaw = $applyAccessFilter($buildMaterialQuery())
                ->where(function ($q) use ($weakCategories) {
                    $q->whereIn(DB::raw('UPPER(COALESCE(m.category, ""))'), $weakCategories->all())
                        ->orWhereIn(DB::raw('UPPER(COALESCE(sub.code, ""))'), $weakCategories->all());
                })
                ->orderByRaw("FIELD(LOWER(COALESCE(m.type, 'video')), 'video', 'pdf', 'text')")
                ->orderBy('m.id')
                ->limit(8)
                ->get();
        }

        // Prioritas 3: Fallback ke materi yang dapat diakses user secara umum (Video & Modul)
        if ($recommendedRaw->isEmpty()) {
            $recommendedRaw = $applyAccessFilter($buildMaterialQuery())
                ->orderByRaw("FIELD(LOWER(COALESCE(m.type, 'video')), 'video', 'pdf', 'text')")
                ->orderBy('m.id')
                ->limit(6)
                ->get();
        }

        $recommendedMaterials = $recommendedRaw->unique('id')->values()->map(function ($mat) use ($user, $accessibleMaterialIds) {
            $duration = max(1, (int) ($mat->duration ?? 60));
            $watched = (int) ($mat->last_watched_second ?? 0);
            $type = strtolower(trim((string) ($mat->type ?? 'video')));
            if (! in_array($type, ['video', 'pdf', 'text'], true)) {
                $type = 'video';
            }

            $category = strtoupper(trim((string) ($mat->category ?: ($mat->subject_code ?: ($mat->subject_name ?: 'UMUM')))));
            $hasAccess = ($user->role ?? null) === 'admin'
                || (bool) ($mat->is_free_preview ?? false)
                || in_array((int) $mat->id, $accessibleMaterialIds, true);

            $mat->type = $type;
            $mat->category = $category;
            $mat->category_slug = strtolower(preg_replace('/[^a-z0-9]+/i', '', $category));
            $mat->chapter = $mat->chapter ?: ($mat->subject_name ?: $category);
            $mat->sub_chapter = $mat->sub_chapter ?: ($mat->topic_name ?: 'Sub-Bab Umum');
            $mat->duration_minutes = (int) ceil($duration / 60);
            $mat->is_completed = (bool) ($mat->is_completed ?? false);
            $mat->is_free_preview = (bool) ($mat->is_free_preview ?? false);
            $mat->progress_percent = $mat->is_completed ? 100 : min(99, (int) round(($watched / $duration) * 100));
            $mat->has_access = $hasAccess;
            $mat->access_url = route('dashboard.materials.access', $mat->id);
            $mat->progress_url = route('dashboard.materials.progress', $mat->id);

            return $mat;
        });

        $recommendedSummary = [
            'total' => $recommendedMaterials->count(),
            'video_count' => $recommendedMaterials->where('type', 'video')->count(),
            'modul_count' => $recommendedMaterials->whereIn('type', ['pdf', 'text'])->count(),
        ];

        $viewerWatermark = [
            'name' => $user->name,
            'email' => $user->email,
            'uid' => 'ID-'.str_pad((string) $user->id, 5, '0', STR_PAD_LEFT),
        ];

        return response()
            ->view('dashboard.pages.analysis', array_merge($frameData, compact(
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
                'recommendedMaterials',
                'recommendedSummary',
                'viewerWatermark'
            )))
            ->withHeaders($this->materialSecurityHeaders());
    }

    /**
     * Simpan / Perbarui Password
     */
    public function updatePassword(Request $request)
    {
        $request->validate([
            'new_password' => 'required|string|min:6|confirmed',
        ], [
            'new_password.min' => 'Password minimal harus terdiri dari 6 karakter.',
            'new_password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        DB::table('users')->where('id', Auth::id())->update([
            'password' => Hash::make($request->new_password),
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
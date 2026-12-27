<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class PaketkuController extends Controller
{
    public function index(Request $request)
    {
        $userId = Auth::id();
        if (!$userId) {
            return redirect()->route('login');
        }

        $now = Carbon::now();
        $focusPackageId = $request->query('package_id');

        // 1. Ambil Hak Akses Paket Aktif milik User
        $accessQuery = DB::table('user_accesses as ua')
            ->join('packages as p', 'p.id', '=', 'ua.package_id')
            ->select(
                'ua.id as access_id',
                'ua.package_id',
                'ua.expires_at',
                'ua.created_at as activated_at',
                'p.name',
                'p.slug',
                'p.type',
                'p.badge_text',
                'p.short_description',
                'p.features',
                'p.private_sessions_count',
                'p.active_period_days'
            )
            ->where('ua.user_id', $userId)
            ->where(function ($q) use ($now) {
                $q->whereNull('ua.expires_at')
                  ->orWhere('ua.expires_at', '>=', $now);
            });

        if (Schema::hasColumn('user_accesses', 'is_active')) {
            $accessQuery->where('ua.is_active', 1);
        }

        $rawAccesses = $accessQuery
            ->orderByDesc('ua.expires_at')
            ->orderByDesc('ua.id')
            ->get();

        // Deduplikasi jika user pernah memperpanjang paket yang sama (ambil masa aktif terpanjang)
        $activeAccesses = $rawAccesses->unique('package_id')->values();
        $packageIds = $activeAccesses->pluck('package_id')->all();

        // Jika belum ada paket aktif sama sekali
        if (empty($packageIds)) {
            $paketkuStats = [
                'total_packages'      => 0,
                'expiring_soon_count' => 0,
                'completed_tryouts'   => 0,
                'total_tryouts'       => 0,
                'completion_pct'      => 0,
                'passed_tryouts'      => 0,
                'attempted_tryouts'   => 0,
                'pass_rate_pct'       => 0,
                'avg_best_score'      => 0,
                'avg_speed_seconds'   => 0,
            ];

            return view('dashboard.pages.paketku', [
                'activePackages'        => collect(),
                'paketkuStats'          => $paketkuStats,
                'packageTypes'          => [],
                'tryoutAnalysisPayload' => [],
                'focusPackageId'        => $focusPackageId,
            ]);
        }

        // 2. Ambil Semua Isi Bundling (package_items)
        $allItems = DB::table('package_items')
            ->whereIn('package_id', $packageIds)
            ->get();

        $itemsByPackage = $allItems->groupBy('package_id');

        $tryoutItemTypes   = ['tryout', 'App\\Models\\Tryout'];
        $materialItemTypes = ['video', 'pdf', 'material', 'App\\Models\\Material'];
        $mentorItemTypes   = ['private_1on1'];

        $allTryoutIds = $allItems->whereIn('item_type', $tryoutItemTypes)->pluck('item_id')->unique()->values()->all();
        $allMaterialIds = $allItems->whereIn('item_type', $materialItemTypes)->pluck('item_id')->unique()->values()->all();
        $allMentorIds = $allItems->whereIn('item_type', $mentorItemTypes)->pluck('item_id')->unique()->values()->all();

        // 3. Batch Query Master Tryout & Aturan Kategori (Passing Grade)
        $tryoutsMap = collect();
        $rulesByTryout = collect();
        if (!empty($allTryoutIds)) {
            $tryoutsMap = DB::table('tryouts as t')
                ->leftJoin('programs as pr', 'pr.id', '=', 't.program_id')
                ->select('t.*', 'pr.name as program_name')
                ->whereIn('t.id', $allTryoutIds)
                ->get()
                ->keyBy('id');

            if (Schema::hasTable('tryout_category_rules')) {
                $rulesByTryout = DB::table('tryout_category_rules')
                    ->whereIn('tryout_id', $allTryoutIds)
                    ->orderBy('sort_order')
                    ->get()
                    ->groupBy('tryout_id');
            }
        }

        // 4. Batch Query Riwayat Pengerjaan (tryout_attempts) User
        $attemptsByTryout = collect();
        $answersByAttempt = collect();
        $maxWeightByQuestion = collect();

        if (!empty($allTryoutIds)) {
            $userAttempts = DB::table('tryout_attempts')
                ->where('user_id', $userId)
                ->whereIn('tryout_id', $allTryoutIds)
                ->whereNotNull('finished_at')
                ->orderBy('finished_at', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $attemptsByTryout = $userAttempts->groupBy('tryout_id');
            $attemptIds = $userAttempts->pluck('id')->all();

            if (!empty($attemptIds)) {
                $rawAnswers = DB::table('tryout_answers as ans')
                    ->join('questions as q', 'q.id', '=', 'ans.question_id')
                    ->leftJoin('topics as top', 'top.id', '=', 'q.topic_id')
                    ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
                    ->select(
                        'ans.tryout_attempt_id',
                        'ans.question_id',
                        'ans.question_option_id',
                        'ans.category as ans_category',
                        'ans.score_earned',
                        'ans.time_spent_seconds',
                        'ans.is_doubtful',
                        'q.category as q_category',
                        'q.chapter',
                        'q.sub_chapter',
                        'q.ideal_time_seconds',
                        'q.topic_id',
                        'top.name as topic_name',
                        'sub.code as subject_code'
                    )
                    ->whereIn('ans.tryout_attempt_id', $attemptIds)
                    ->get();

                $answersByAttempt = $rawAnswers->groupBy('tryout_attempt_id');

                $questionIds = $rawAnswers->pluck('question_id')->unique()->all();
                if (!empty($questionIds)) {
                    $maxWeightByQuestion = DB::table('question_options')
                        ->select('question_id', DB::raw('MAX(score_weight) as max_weight'))
                        ->whereIn('question_id', $questionIds)
                        ->groupBy('question_id')
                        ->pluck('max_weight', 'question_id');
                }
            }
        }

        // 5. Batch Query Materi (Video / PDF) & Mentor Private 1-on-1
        $materialsMap = collect();
        if (!empty($allMaterialIds)) {
            $materialsMap = DB::table('materials as m')
                ->leftJoin('topics as top', 'top.id', '=', 'm.topic_id')
                ->leftJoin('users as u', 'u.id', '=', 'm.instructor_id')
                ->select('m.*', 'top.name as topic_name', 'u.name as instructor_name')
                ->whereIn('m.id', $allMaterialIds)
                ->get()
                ->keyBy('id');
        }

        $mentorsMap = collect();
        if (!empty($allMentorIds)) {
            $mentorsMap = DB::table('users')
                ->select('id', 'name', 'email')
                ->whereIn('id', $allMentorIds)
                ->get()
                ->keyBy('id');
        }

        // 6. Bangun Objek Analisis Lengkap Per Tryout (agar tidak dihitung ulang jika tryout muncul di >1 paket)
        $analyzedTryouts = [];
        $tryoutAnalysisPayload = [];

        foreach ($tryoutsMap as $tid => $tryout) {
            $rules = $rulesByTryout->get($tid, collect())->values();
            $attempts = $attemptsByTryout->get($tid, collect())->values(); // ASC berdasarkan waktu selesai

            $attemptCount = $attempts->count();
            $latestAttempt = $attempts->last();
            $previousAttempt = $attemptCount >= 2 ? $attempts->get($attemptCount - 2) : null;
            $bestAttempt = $attempts->sortByDesc('total_score')->first();

            $bestScore = $bestAttempt ? (int) $bestAttempt->total_score : 0;
            $latestScore = $latestAttempt ? (int) $latestAttempt->total_score : 0;
            $scoreDelta = $previousAttempt ? ($latestScore - (int) $previousAttempt->total_score) : null;

            $isPassedAny = $attempts->contains(fn ($a) => (bool) $a->is_passed);
            $latestIsPassed = $latestAttempt ? (bool) $latestAttempt->is_passed : false;

            if ($attemptCount === 0) {
                $status = 'not_started';
            } elseif ($latestIsPassed) {
                $status = 'passed';
            } else {
                $status = 'failed';
            }

            // Analisis detail berdasarkan sesi TERAKHIR (agar mencerminkan performa terbaru user)
            $latestAnswers = $latestAttempt
                ? $answersByAttempt->get($latestAttempt->id, collect())
                : collect();

            $enrichedAnswers = $latestAnswers->map(function ($row) use ($maxWeightByQuestion) {
                $cat = strtoupper(trim((string) ($row->ans_category ?: ($row->q_category ?: ($row->subject_code ?: 'TIU')))));
                $maxW = (int) ($maxWeightByQuestion[$row->question_id] ?? 5);
                $earned = (int) ($row->score_earned ?? 0);
                $ideal = (int) ($row->ideal_time_seconds ?: 54);
                $spent = (int) ($row->time_spent_seconds ?: 0);
                $isAnswered = !is_null($row->question_option_id);
                $isCorrect = $isAnswered && $maxW > 0 && $earned >= $maxW;

                $row->resolved_category = $cat;
                $row->max_weight = $maxW > 0 ? $maxW : 5;
                $row->is_answered = $isAnswered;
                $row->is_correct = $isCorrect;
                $row->ideal_sec = $ideal;
                $row->spent_sec = $spent;
                $row->is_overtime = $spent > $ideal;
                $row->resolved_topic = $row->sub_chapter ?: ($row->topic_name ?: 'Sub-Topik Umum');
                $row->resolved_chapter = $row->chapter ?: $cat;

                return $row;
            });

            $totalAnswered = $enrichedAnswers->count();
            $totalCorrect = $enrichedAnswers->where('is_correct', true)->count();
            $accuracyPct = $totalAnswered > 0 ? (int) round(($totalCorrect / $totalAnswered) * 100) : 0;
            $avgTimeSec = $totalAnswered > 0 ? (int) round($enrichedAnswers->avg('spent_sec')) : 0;
            $avgIdealSec = $totalAnswered > 0 ? (int) round($enrichedAnswers->avg('ideal_sec')) : 54;
            $overtimeCount = $enrichedAnswers->where('is_overtime', true)->count();

            // Breakdown Per Kategori + Passing Grade
            $categoryBreakdown = [];
            $answersByCat = $enrichedAnswers->groupBy('resolved_category');
            $orderedCategories = $rules->pluck('category')->map(fn ($c) => strtoupper($c))->values()->all();

            foreach ($answersByCat->keys() as $ansCat) {
                if (!in_array($ansCat, $orderedCategories, true)) {
                    $orderedCategories[] = $ansCat;
                }
            }

            $rulesByCatKey = $rules->keyBy(fn ($r) => strtoupper($r->category));

            foreach ($orderedCategories as $catName) {
                $rule = $rulesByCatKey->get($catName);
                $catItems = $answersByCat->get($catName, collect());

                $defaultPg = match ($catName) {
                    'TWK' => 65,
                    'TIU' => 80,
                    'TKP' => 166,
                    default => 65,
                };

                $passingGrade = $rule ? (int) $rule->passing_grade : $defaultPg;
                $displayQuota = $rule ? (int) $rule->display_quota : $catItems->count();
                $scoreEarned = (int) $catItems->sum('score_earned');
                $maxScore = $catItems->isNotEmpty()
                    ? (int) $catItems->sum('max_weight')
                    : max($passingGrade, $displayQuota * 5);

                $pct = $maxScore > 0 ? min(100, (int) round(($scoreEarned / $maxScore) * 100)) : 0;
                $pgMarkerPct = $maxScore > 0 ? min(100, (int) round(($passingGrade / $maxScore) * 100)) : 0;

                $categoryBreakdown[] = (object) [
                    'category'      => $catName,
                    'score_earned'  => $scoreEarned,
                    'max_score'     => $maxScore,
                    'passing_grade' => $passingGrade,
                    'display_quota' => $displayQuota,
                    'gap_pg'        => $scoreEarned - $passingGrade,
                    'is_passed'     => $attemptCount > 0 ? ($scoreEarned >= $passingGrade) : null,
                    'pct'           => $pct,
                    'pg_marker_pct' => $pgMarkerPct,
                    'correct_count' => $catItems->where('is_correct', true)->count(),
                    'total_count'   => $catItems->count(),
                ];
            }

            // Peta Kompetensi Sub-Topik (Unggul / Cukup / Lemah) pada sesi terakhir
            $topicDiagnostics = $enrichedAnswers
                ->groupBy(fn ($r) => $r->resolved_category . '||' . $r->resolved_topic)
                ->map(function ($items) {
                    $first = $items->first();
                    $cnt = $items->count();
                    $cor = $items->where('is_correct', true)->count();
                    $acc = $cnt > 0 ? (int) round(($cor / $cnt) * 100) : 0;
                    $avgT = $cnt > 0 ? (int) round($items->avg('spent_sec')) : 0;
                    $lbl = $acc >= 75 ? 'Unggul' : ($acc >= 50 ? 'Cukup' : 'Lemah');

                    return (object) [
                        'category'       => $first->resolved_category,
                        'chapter'        => $first->resolved_chapter,
                        'topic_name'     => $first->resolved_topic,
                        'total_answered' => $cnt,
                        'total_correct'  => $cor,
                        'accuracy_pct'   => $acc,
                        'avg_time_sec'   => $avgT,
                        'status_label'   => $lbl,
                    ];
                })
                ->sortBy('accuracy_pct')
                ->values();

            $weakestTopic = $topicDiagnostics->first(fn ($t) => $t->accuracy_pct < 75);
            $strongestTopic = $topicDiagnostics->sortByDesc('accuracy_pct')->first(fn ($t) => $t->accuracy_pct >= 75);

            // Riwayat Semua Percobaan (untuk Grafik Tren & Tabel di Modal)
            $attemptHistory = [];
            foreach ($attempts as $aIdx => $att) {
                $attAnswers = $answersByAttempt->get($att->id, collect());
                $attCnt = $attAnswers->count();
                $attCor = $attAnswers->filter(function ($r) use ($maxWeightByQuestion) {
                    $mw = (int) ($maxWeightByQuestion[$r->question_id] ?? 5);
                    return !is_null($r->question_option_id) && $mw > 0 && (int) $r->score_earned >= $mw;
                })->count();

                $attAcc = $attCnt > 0 ? (int) round(($attCor / $attCnt) * 100) : 0;
                $attAvgTime = $attCnt > 0 ? (int) round($attAnswers->avg('time_spent_seconds')) : 0;

                $analysisUrl = Route::has('dashboard.analysis')
                    ? route('dashboard.analysis', $att->id)
                    : url('/dashboard/analysis/' . $att->id);

                $attemptHistory[] = [
                    'id'               => (int) $att->id,
                    'attempt_number'   => $aIdx + 1,
                    'total_score'      => (int) $att->total_score,
                    'is_passed'        => (bool) $att->is_passed,
                    'finished_label'   => $att->finished_at
                        ? Carbon::parse($att->finished_at)->translatedFormat('d M Y, H:i')
                        : 'Selesai',
                    'accuracy_pct'     => $attAcc,
                    'avg_time_seconds' => $attAvgTime,
                    'analysis_url'     => $analysisUrl,
                ];
            }

            $catShowUrl = Route::has('cat.show')
                ? route('cat.show', $tryout->id)
                : url('/cat/' . $tryout->id);

            $latestAnalysisUrl = $latestAttempt
                ? (Route::has('dashboard.analysis')
                    ? route('dashboard.analysis', $latestAttempt->id)
                    : url('/dashboard/analysis/' . $latestAttempt->id))
                : null;

            $toObj = (object) [
                'id'                    => (int) $tryout->id,
                'code'                  => $tryout->code ?? ('TO-' . $tryout->id),
                'title'                 => $tryout->title,
                'type'                  => $tryout->type ?? 'full_skd',
                'program_name'          => $tryout->program_name ?? 'Umum',
                'duration_minutes'      => (int) ($tryout->duration_minutes ?? 100),
                'total_questions'       => (int) ($tryout->total_questions ?? 0),
                'instruction'           => $tryout->instruction ?? '',
                'status'                => $status,
                'attempt_count'         => $attemptCount,
                'best_score'            => $bestScore,
                'latest_score'          => $latestScore,
                'score_delta'           => $scoreDelta,
                'best_attempt_id'       => $bestAttempt ? (int) $bestAttempt->id : null,
                'latest_attempt_id'     => $latestAttempt ? (int) $latestAttempt->id : null,
                'latest_finished_label' => ($latestAttempt && $latestAttempt->finished_at)
                    ? Carbon::parse($latestAttempt->finished_at)->translatedFormat('d M Y, H:i')
                    : null,
                'is_passed_any'         => $isPassedAny,
                'latest_is_passed'      => $latestIsPassed,
                'accuracy_pct'          => $accuracyPct,
                'avg_time_seconds'      => $avgTimeSec,
                'avg_ideal_seconds'     => $avgIdealSec,
                'overtime_count'        => $overtimeCount,
                'total_correct'         => $totalCorrect,
                'total_answered'        => $totalAnswered,
                'category_breakdown'    => $categoryBreakdown,
                'topic_diagnostics'     => $topicDiagnostics->all(),
                'strongest_topic'       => $strongestTopic,
                'weakest_topic'         => $weakestTopic,
                'attempt_history'       => $attemptHistory,
                'cat_url'               => $catShowUrl,
                'latest_analysis_url'   => $latestAnalysisUrl,
                'search_haystack'       => strtolower(
                    ($tryout->code ?? '') . ' ' .
                    $tryout->title . ' ' .
                    ($tryout->program_name ?? '') . ' ' .
                    implode(' ', array_map(fn ($c) => $c->category, $categoryBreakdown))
                ),
            ];

            $analyzedTryouts[$tid] = $toObj;
            $tryoutAnalysisPayload[$tid] = $toObj;
        }

        // 7. Susun Data Lengkap Per Paket Aktif + Statistik Global
        $typeLabels = [
            'bundling'     => 'Bundling Lengkap',
            'to_full'      => 'Tryout Full',
            'to_materi'    => 'Tryout Per Materi',
            'private_1on1' => 'Private 1-on-1',
            'custom'       => 'Custom Bundling',
        ];

        $uniqueTryoutStatusMap = [];
        $expiringSoonCount = 0;

        $activePackages = $activeAccesses->map(function ($acc) use (
            $itemsByPackage,
            $tryoutItemTypes,
            $materialItemTypes,
            $mentorItemTypes,
            $analyzedTryouts,
            $materialsMap,
            $mentorsMap,
            $typeLabels,
            $now,
            &$uniqueTryoutStatusMap,
            &$expiringSoonCount
        ) {
            $pkgItems = $itemsByPackage->get($acc->package_id, collect());

            $tryoutIds = $pkgItems->whereIn('item_type', $tryoutItemTypes)->pluck('item_id')->unique()->values();
            $materialIds = $pkgItems->whereIn('item_type', $materialItemTypes)->pluck('item_id')->unique()->values();
            $mentorItems = $pkgItems->whereIn('item_type', $mentorItemTypes)->unique('item_id')->values();

            $pkgTryouts = $tryoutIds
                ->map(fn ($tid) => $analyzedTryouts[$tid] ?? null)
                ->filter()
                ->values();

            foreach ($pkgTryouts as $pt) {
                $uniqueTryoutStatusMap[$pt->id] = $pt;
            }

            $pkgMaterials = $materialIds
                ->map(function ($mid) use ($materialsMap) {
                    $m = $materialsMap->get($mid);
                    if (!$m) {
                        return null;
                    }
                    $durSec = (int) ($m->duration ?? 0);
                    $durLabel = $durSec >= 60
                        ? floor($durSec / 60) . ' menit'
                        : ($durSec > 0 ? $durSec . ' detik' : 'Fleksibel');

                    return (object) [
                        'id'              => (int) $m->id,
                        'title'           => $m->title,
                        'type'            => strtolower($m->type ?? 'video'),
                        'category'        => strtoupper($m->category ?? 'UMUM'),
                        'chapter'         => $m->chapter ?? '',
                        'sub_chapter'     => $m->sub_chapter ?? ($m->topic_name ?? ''),
                        'duration_label'  => $durLabel,
                        'instructor_name' => $m->instructor_name ?? 'Tim Pengajar',
                        'content_url'     => $m->content_url ?? '#',
                    ];
                })
                ->filter()
                ->values();

            $pkgMentors = $mentorItems
                ->map(function ($mi) use ($mentorsMap) {
                    $u = $mentorsMap->get($mi->item_id);
                    if (!$u) {
                        return null;
                    }
                    return (object) [
                        'id'          => (int) $u->id,
                        'name'        => $u->name,
                        'email'       => $u->email,
                        'custom_note' => $mi->custom_note ?? 'Sesi Mentoring Private 1-on-1',
                    ];
                })
                ->filter()
                ->values();

            // Hitung masa aktif
            $isLifetime = is_null($acc->expires_at);
            $daysLeft = null;
            $expiresFormatted = 'Aktif Selamanya';
            $isExpiringSoon = false;

            if (!$isLifetime) {
                $expCarbon = Carbon::parse($acc->expires_at);
                $daysLeft = max(0, (int) $now->diffInDays($expCarbon, false));
                $expiresFormatted = $expCarbon->translatedFormat('d M Y');
                $isExpiringSoon = $daysLeft <= 14;
                if ($isExpiringSoon) {
                    $expiringSoonCount++;
                }
            }

            // Metrik Agregasi Paket
            $tryoutCount = $pkgTryouts->count();
            $attemptedList = $pkgTryouts->where('attempt_count', '>', 0);
            $completedCount = $attemptedList->count();
            $passedCount = $pkgTryouts->where('status', 'passed')->count();
            $failedCount = $pkgTryouts->where('status', 'failed')->count();
            $notStartedCount = $pkgTryouts->where('status', 'not_started')->count();
            $completionPct = $tryoutCount > 0 ? (int) round(($completedCount / $tryoutCount) * 100) : 0;
            $avgBestScore = $completedCount > 0 ? (int) round($attemptedList->avg('best_score')) : 0;

            $decodedFeatures = [];
            if (!empty($acc->features)) {
                $tmp = json_decode($acc->features, true);
                if (is_array($tmp)) {
                    $decodedFeatures = $tmp;
                }
            }

            $statusesInPackage = $pkgTryouts->pluck('status')->unique()->values()->all();

            $searchHaystack = strtolower(
                $acc->name . ' ' .
                ($acc->type ?? '') . ' ' .
                ($acc->short_description ?? '') . ' ' .
                $pkgTryouts->pluck('search_haystack')->implode(' ') . ' ' .
                $pkgMaterials->pluck('title')->implode(' ')
            );

            return (object) [
                'id'                     => (int) $acc->package_id,
                'access_id'              => (int) $acc->access_id,
                'name'                   => $acc->name,
                'slug'                   => $acc->slug,
                'type'                   => $acc->type ?? 'bundling',
                'type_label'             => $typeLabels[$acc->type ?? ''] ?? strtoupper(str_replace('_', ' ', (string) $acc->type)),
                'badge_text'             => $acc->badge_text,
                'short_description'      => $acc->short_description,
                'features'               => $decodedFeatures,
                'private_sessions_count' => (int) ($acc->private_sessions_count ?? 0),
                'is_lifetime'            => $isLifetime,
                'days_left'              => $daysLeft,
                'expires_formatted'      => $expiresFormatted,
                'is_expiring_soon'       => $isExpiringSoon,
                'tryouts'                => $pkgTryouts,
                'materials'              => $pkgMaterials,
                'mentors'                => $pkgMentors,
                'tryout_count'           => $tryoutCount,
                'completed_tryout_count' => $completedCount,
                'passed_tryout_count'    => $passedCount,
                'failed_tryout_count'    => $failedCount,
                'not_started_count'      => $notStartedCount,
                'completion_pct'         => $completionPct,
                'avg_best_score'         => $avgBestScore,
                'status_tags'            => $statusesInPackage,
                'search_haystack'        => $searchHaystack,
            ];
        })->values();

        // 8. Ringkasan Statistik Strip Atas (berdasarkan tryout unik agar tidak terhitung ganda)
        $uniqueTryoutsCol = collect($uniqueTryoutStatusMap)->values();
        $totalTryouts = $uniqueTryoutsCol->count();
        $attemptedTryoutsCol = $uniqueTryoutsCol->where('attempt_count', '>', 0);
        $attemptedCount = $attemptedTryoutsCol->count();
        $passedCount = $uniqueTryoutsCol->where('status', 'passed')->count();

        $paketkuStats = [
            'total_packages'      => $activePackages->count(),
            'expiring_soon_count' => $expiringSoonCount,
            'completed_tryouts'   => $attemptedCount,
            'total_tryouts'       => $totalTryouts,
            'completion_pct'      => $totalTryouts > 0 ? (int) round(($attemptedCount / $totalTryouts) * 100) : 0,
            'passed_tryouts'      => $passedCount,
            'attempted_tryouts'   => $attemptedCount,
            'pass_rate_pct'       => $attemptedCount > 0 ? (int) round(($passedCount / $attemptedCount) * 100) : 0,
            'avg_best_score'      => $attemptedCount > 0 ? (int) round($attemptedTryoutsCol->avg('best_score')) : 0,
            'avg_speed_seconds'   => $attemptedCount > 0 ? (int) round($attemptedTryoutsCol->avg('avg_time_seconds')) : 0,
        ];

        $packageTypes = $activePackages
            ->mapWithKeys(fn ($p) => [$p->type => $p->type_label])
            ->toArray();

        return view('dashboard.pages.paketku', [
            'activePackages'        => $activePackages,
            'paketkuStats'          => $paketkuStats,
            'packageTypes'          => $packageTypes,
            'tryoutAnalysisPayload' => $tryoutAnalysisPayload,
            'focusPackageId'        => $focusPackageId,
        ]);
    }
}
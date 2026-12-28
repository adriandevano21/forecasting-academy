<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminTryoutMonitorController extends AdminController
{
    /**
     * Normalisasi URL gambar soal agar link Google Drive maupun path lokal bisa tampil langsung.
     */
    private function normalizeImageUrl(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }

        $url = trim($url);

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

        if (preg_match('/^(https?:\/\/|data:image\/)/i', $url)) {
            return $url;
        }

        return asset(ltrim($url, '/'));
    }

    /**
     * Ambil daftar paket & ID Tryout yang boleh diakses oleh user saat ini.
     * - Admin: seluruh Tryout (dikelompokkan sesuai paket + grup non-paket bila ada).
     * - Instruktur/Mentor: hanya Tryout pada paket (packages) tempat akunnya terdaftar sebagai mentor (private_1on1).
     */
    private function resolveAccessibleScope($actor): array
    {
        $isAdmin = ($actor->role ?? '') === 'admin';

        $tryoutItemTypes = ['tryout', 'App\\Models\\Tryout'];

        $pkgItems = DB::table('package_items')
            ->whereIn('item_type', array_merge($tryoutItemTypes, ['private_1on1']))
            ->get();

        $packagesMap = DB::table('packages')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'badge_text', 'type'])
            ->keyBy('id');

        $tryoutPackagesMap = [];
        $packageTryoutMap  = [];
        $mentorPackageIds  = [];

        foreach ($pkgItems as $item) {
            if ($item->item_type === 'private_1on1' && (int) $item->item_id === (int) $actor->id) {
                $mentorPackageIds[] = (int) $item->package_id;
            }
        }
        $mentorPackageIds = array_values(array_unique($mentorPackageIds));

        $allowedTryoutIds = $isAdmin ? null : [];

        foreach ($pkgItems as $item) {
            if (!in_array($item->item_type, $tryoutItemTypes, true)) {
                continue;
            }

            $tid = (int) $item->item_id;
            $pid = (int) $item->package_id;

            if (isset($packagesMap[$pid])) {
                if ($isAdmin || in_array($pid, $mentorPackageIds, true)) {
                    $tryoutPackagesMap[$tid][$pid] = $packagesMap[$pid]->name;
                    $packageTryoutMap[$pid][]      = $tid;
                }
            }

            if (!$isAdmin && in_array($pid, $mentorPackageIds, true)) {
                $allowedTryoutIds[] = $tid;
            }
        }

        foreach ($packageTryoutMap as $pid => $tids) {
            $packageTryoutMap[$pid] = array_values(array_unique($tids));
        }

        if (!$isAdmin) {
            $allowedTryoutIds = array_values(array_unique($allowedTryoutIds));
        }

        $mentorPackages = collect($mentorPackageIds)
            ->map(fn($pid) => $packagesMap[$pid] ?? null)
            ->filter()
            ->values();

        return [
            'is_admin'            => $isAdmin,
            'allowed_tryout_ids'  => $allowedTryoutIds,
            'mentor_package_ids'  => $mentorPackageIds,
            'mentor_packages'     => $mentorPackages,
            'packages_map'        => $packagesMap,
            'package_tryout_map'  => $packageTryoutMap,
            'tryout_packages_map' => $tryoutPackagesMap,
        ];
    }

    /**
     * Cek apakah user boleh mengakses Tryout ID tertentu.
     */
    private function canAccessTryout($actor, int $tryoutId, ?array $scope = null): bool
    {
        $scope = $scope ?? $this->resolveAccessibleScope($actor);
        if ($scope['is_admin']) {
            return true;
        }

        return in_array($tryoutId, $scope['allowed_tryout_ids'] ?? [], true);
    }

    /**
     * Format durasi detik menjadi teks mudah dibaca (misal: "42m 15d" atau "1j 12m").
     */
    private function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0d';
        }
        $hrs = intdiv($seconds, 3600);
        $min = intdiv($seconds % 3600, 60);
        $sec = $seconds % 60;

        if ($hrs > 0) {
            return $sec > 0 ? "{$hrs}j {$min}m {$sec}d" : "{$hrs}j {$min}m";
        }
        if ($min > 0) {
            return "{$min}m {$sec}d";
        }

        return "{$sec}d";
    }

    /**
     * Bersihkan teks soal tanpa memotong isi soalnya agar dapat dibaca penuh.
     */
    private function formatFullQuestionText(?string $raw): string
    {
        $text = (string) ($raw ?? '');
        $text = preg_replace('/<\s*br\s*\/?>/i', "\n", $text);
        $text = preg_replace('/<\/(p|div|li|tr)>/i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\r\n|\r/", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    /**
     * =========================================================================
     * HALAMAN UTAMA: MONITORING HASIL TRYOUT, PERINGKAT & KELOLA PERCOBAAN
     * =========================================================================
     */
    public function index(Request $request)
    {
        $frame = $this->getFrameData();
        $actor = $frame['admin'];
        $scope = $this->resolveAccessibleScope($actor);

        // 1. Ambil daftar Tryout sesuai hak akses
        $tryoutsQuery = DB::table('tryouts')
            ->leftJoin('programs', 'tryouts.program_id', '=', 'programs.id')
            ->select(
                'tryouts.id',
                'tryouts.code',
                'tryouts.title',
                'tryouts.type',
                'tryouts.duration_minutes',
                'tryouts.total_questions',
                'tryouts.is_active',
                'programs.name as program_name'
            )
            ->orderBy('tryouts.id');

        if (!$scope['is_admin']) {
            if (empty($scope['allowed_tryout_ids'])) {
                return view('admin.pages.tryout-monitoring', array_merge($frame, [
                    'scope'                => $scope,
                    'tryoutCards'          => collect(),
                    'groupedTryoutOptions' => collect(),
                    'selectedPackageId'    => null,
                    'selectedTryout'       => null,
                    'categoryRules'        => collect(),
                    'globalStats'          => [
                        'total_tryouts'      => 0,
                        'total_participants' => 0,
                        'total_attempts'     => 0,
                        'finished_attempts'  => 0,
                        'pass_rate'          => 0,
                        'avg_score'          => 0,
                        'highest_score'      => 0,
                    ],
                    'tryoutSummary'        => null,
                    'categoryAnalytics'    => collect(),
                    'leaderboard'          => collect(),
                    'attemptsList'         => collect(),
                    'activeTab'            => 'leaderboard',
                ]));
            }
            $tryoutsQuery->whereIn('tryouts.id', $scope['allowed_tryout_ids']);
        }

        $accessibleTryouts = $tryoutsQuery->get();
        $accessibleIds     = $accessibleTryouts->pluck('id')->map(fn($v) => (int) $v)->all();

        // 2. Ringkasan cepat semua Tryout yang dapat diakses (1 query batch)
        $allAttemptsSummary = !empty($accessibleIds)
            ? DB::table('tryout_attempts')
            ->whereIn('tryout_id', $accessibleIds)
            ->select('id', 'user_id', 'tryout_id', 'total_score', 'is_passed', 'finished_at')
            ->get()
            : collect();

        $attemptsByTryout = $allAttemptsSummary->groupBy('tryout_id');

        $tryoutCards = $accessibleTryouts->map(function ($to) use ($attemptsByTryout, $scope) {
            $rows          = $attemptsByTryout->get($to->id, collect());
            $finishedRows  = $rows->filter(fn($r) => !is_null($r->finished_at));
            $uniqueUsers   = $finishedRows->pluck('user_id')->unique()->count();
            $passedCount   = $finishedRows->where('is_passed', 1)->count();
            $finishedCount = $finishedRows->count();

            $to->packages_list  = array_values($scope['tryout_packages_map'][$to->id] ?? []);
            $to->package_ids    = array_map('intval', array_keys($scope['tryout_packages_map'][$to->id] ?? []));
            $to->attempts_count = $rows->count();
            $to->finished_count = $finishedCount;
            $to->ongoing_count  = $rows->count() - $finishedCount;
            $to->unique_users   = $uniqueUsers;
            $to->passed_count   = $passedCount;
            $to->pass_rate      = $finishedCount > 0 ? round(($passedCount / $finishedCount) * 100, 1) : 0;
            $to->avg_score      = $finishedCount > 0 ? round($finishedRows->avg('total_score'), 1) : 0;
            $to->highest_score  = $finishedCount > 0 ? (int) $finishedRows->max('total_score') : 0;

            return $to;
        });

        $tryoutCardsById = $tryoutCards->keyBy('id');

        // 2B. Kelompokkan pilihan Tryout sesuai Paket (untuk Dropdown Select2 <optgroup> paling atas)
        $groupedTryoutOptions = collect();
        $assignedTryoutIds    = [];

        $orderedPackages = $scope['is_admin']
            ? $scope['packages_map']->values()
            : $scope['mentor_packages'];

        foreach ($orderedPackages as $pkg) {
            $tids       = $scope['package_tryout_map'][$pkg->id] ?? [];
            $pkgTryouts = collect($tids)
                ->map(fn($tid) => $tryoutCardsById->get($tid))
                ->filter()
                ->values();

            if ($pkgTryouts->isNotEmpty()) {
                foreach ($pkgTryouts as $pt) {
                    $assignedTryoutIds[] = (int) $pt->id;
                }
                $groupedTryoutOptions->push((object) [
                    'package_id'   => (int) $pkg->id,
                    'package_name' => $pkg->name,
                    'badge_text'   => $pkg->badge_text ?? null,
                    'type'         => $pkg->type ?? null,
                    'tryouts'      => $pkgTryouts,
                ]);
            }
        }

        // Khusus Admin: sertakan Tryout yang belum masuk ke paket manapun agar seluruh TO tetap bisa dipantau
        if ($scope['is_admin']) {
            $assignedTryoutIds = array_values(array_unique($assignedTryoutIds));
            $unassignedTryouts = $tryoutCards
                ->filter(fn($to) => !in_array((int) $to->id, $assignedTryoutIds, true))
                ->values();

            if ($unassignedTryouts->isNotEmpty()) {
                $groupedTryoutOptions->push((object) [
                    'package_id'   => 0,
                    'package_name' => 'Tryout Mandiri / Belum Masuk Paket',
                    'badge_text'   => null,
                    'type'         => 'unassigned',
                    'tryouts'      => $unassignedTryouts,
                ]);
            }
        }

        // Statistik Global Scope
        $allFinishedGlobal = $allAttemptsSummary->filter(fn($r) => !is_null($r->finished_at));
        $globalStats       = [
            'total_tryouts'      => $tryoutCards->count(),
            'total_participants' => $allAttemptsSummary->pluck('user_id')->unique()->count(),
            'total_attempts'     => $allAttemptsSummary->count(),
            'finished_attempts'  => $allFinishedGlobal->count(),
            'pass_rate'          => $allFinishedGlobal->count() > 0
                ? round(($allFinishedGlobal->where('is_passed', 1)->count() / $allFinishedGlobal->count()) * 100, 1)
                : 0,
            'avg_score'          => $allFinishedGlobal->count() > 0
                ? round($allFinishedGlobal->avg('total_score'), 1)
                : 0,
            'highest_score'      => $allFinishedGlobal->count() > 0
                ? (int) $allFinishedGlobal->max('total_score')
                : 0,
        ];

        // 3. Tentukan Tryout & Paket yang dipilih
        $requestedTryoutId  = $request->query('tryout_id');
        $requestedPackageId = $request->query('package_id');
        $selectedTryout     = null;
        $selectedPackageId  = is_numeric($requestedPackageId) ? (int) $requestedPackageId : null;

        if ($requestedTryoutId !== null && is_numeric($requestedTryoutId)) {
            $reqId = (int) $requestedTryoutId;
            if (!$this->canAccessTryout($actor, $reqId, $scope)) {
                ActivityLogger::logError(
                    errorType: 'access_denied',
                    message: "{$this->actorLabel($actor)} mencoba mengakses monitoring Tryout #{$reqId} di luar paket bimbingannya.",
                    httpStatus: 403,
                    featureModule: 'admin',
                    errorCode: 'TRYOUT_MONITOR_FORBIDDEN'
                );
                return redirect()->route('admin.tryout-monitoring.index')
                    ->with('error', 'Anda hanya dapat memantau Tryout dari paket tempat akun Anda terdaftar sebagai mentor.');
            }
            $selectedTryout = $tryoutCards->firstWhere('id', $reqId);
        }

        if (!$selectedTryout && $tryoutCards->isNotEmpty()) {
            // Prioritaskan TO yang sudah punya percobaan terbanyak agar langsung terlihat datanya
            $selectedTryout = $tryoutCards->sortByDesc('finished_count')->first() ?? $tryoutCards->first();
        }

        // Cocokkan selectedPackageId dengan grup yang memuat selectedTryout
        if ($selectedTryout) {
            $matchingGroup = null;
            if ($selectedPackageId !== null) {
                $matchingGroup = $groupedTryoutOptions->first(
                    fn($g) => (int) $g->package_id === $selectedPackageId && $g->tryouts->contains('id', $selectedTryout->id)
                );
            }
            if (!$matchingGroup) {
                $matchingGroup = $groupedTryoutOptions->first(
                    fn($g) => $g->tryouts->contains('id', $selectedTryout->id)
                );
            }
            $selectedPackageId = $matchingGroup ? (int) $matchingGroup->package_id : null;
        }

        $activeTab = in_array($request->query('tab'), ['leaderboard', 'attempts'], true)
            ? $request->query('tab')
            : 'leaderboard';

        if (!$selectedTryout) {
            return view('admin.pages.tryout-monitoring', array_merge($frame, [
                'scope'                => $scope,
                'tryoutCards'          => $tryoutCards,
                'groupedTryoutOptions' => $groupedTryoutOptions,
                'selectedPackageId'    => $selectedPackageId,
                'selectedTryout'       => null,
                'categoryRules'        => collect(),
                'globalStats'          => $globalStats,
                'tryoutSummary'        => null,
                'categoryAnalytics'    => collect(),
                'leaderboard'          => collect(),
                'attemptsList'         => collect(),
                'activeTab'            => $activeTab,
            ]));
        }

        // 4. Ambil aturan kategori & Passing Grade Tryout terpilih
        $categoryRules = Schema::hasTable('tryout_category_rules')
            ? DB::table('tryout_category_rules')
            ->where('tryout_id', $selectedTryout->id)
            ->orderBy('sort_order')
            ->get()
            : collect();

        $rulesByCat = $categoryRules->keyBy(fn($r) => strtoupper(trim((string) $r->category)));

        // 5. Ambil seluruh percobaan (attempts) pada Tryout terpilih beserta data user
        $rawAttempts = DB::table('tryout_attempts as ta')
            ->join('users as u', 'u.id', '=', 'ta.user_id')
            ->where('ta.tryout_id', $selectedTryout->id)
            ->select(
                'ta.id',
                'ta.user_id',
                'ta.tryout_id',
                'ta.started_at',
                'ta.finished_at',
                'ta.total_score',
                'ta.is_passed',
                'u.name as user_name',
                'u.email as user_email',
                'u.avatar as user_avatar',
                'u.role as user_role'
            )
            ->orderBy('ta.started_at', 'asc')
            ->orderBy('ta.id', 'asc')
            ->get();

        $attemptIds = $rawAttempts->pluck('id')->all();

        // 6. Hitung agregasi jawaban & waktu per attempt & per kategori (100% aman ONLY_FULL_GROUP_BY)
        $hasAnsCatCol = Schema::hasColumn('tryout_answers', 'category');
        $hasTimeCol   = Schema::hasColumn('tryout_answers', 'time_spent_seconds');
        $catStatsRows = collect();

        if (!empty($attemptIds)) {
            $statsQuery = DB::table('tryout_answers as ans')
                ->join('questions as q', 'q.id', '=', 'ans.question_id')
                ->whereIn('ans.tryout_attempt_id', $attemptIds)
                ->select(
                    'ans.tryout_attempt_id',
                    'q.category as q_category',
                    DB::raw('SUM(ans.score_earned) as cat_score'),
                    DB::raw('COUNT(*) as total_rows'),
                    DB::raw('SUM(CASE WHEN ans.question_option_id IS NOT NULL THEN 1 ELSE 0 END) as answered_count'),
                    DB::raw('SUM(CASE WHEN ans.score_earned >= 5 THEN 1 ELSE 0 END) as full_correct_count'),
                    DB::raw($hasTimeCol ? 'SUM(COALESCE(ans.time_spent_seconds, 0)) as total_time_sec' : '0 as total_time_sec')
                );

            if ($hasAnsCatCol) {
                $statsQuery->addSelect('ans.category as ans_category')
                    ->groupBy('ans.tryout_attempt_id', 'ans.category', 'q.category');
            } else {
                $statsQuery->groupBy('ans.tryout_attempt_id', 'q.category');
            }

            $mergedByAttempt = [];
            foreach ($statsQuery->get() as $row) {
                $aid    = (int) $row->tryout_attempt_id;
                $ansCat = $hasAnsCatCol ? trim((string) ($row->ans_category ?? '')) : '';
                $qCat   = trim((string) ($row->q_category ?? ''));
                $catKey = strtoupper($ansCat !== '' ? $ansCat : ($qCat !== '' ? $qCat : 'UMUM'));

                if (!isset($mergedByAttempt[$aid][$catKey])) {
                    $mergedByAttempt[$aid][$catKey] = (object) [
                        'tryout_attempt_id'  => $aid,
                        'cat_name'           => $catKey,
                        'cat_score'          => 0,
                        'total_rows'         => 0,
                        'answered_count'     => 0,
                        'full_correct_count' => 0,
                        'total_time_sec'     => 0,
                    ];
                }

                $bucket = $mergedByAttempt[$aid][$catKey];
                $bucket->cat_score          += (int) $row->cat_score;
                $bucket->total_rows         += (int) $row->total_rows;
                $bucket->answered_count     += (int) $row->answered_count;
                $bucket->full_correct_count += (int) $row->full_correct_count;
                $bucket->total_time_sec     += (int) $row->total_time_sec;
            }

            $catStatsRows = collect($mergedByAttempt)->map(fn($cats) => collect(array_values($cats)));
        }

        // Lengkapi daftar kategori aktif jika tryout_category_rules kosong
        if ($categoryRules->isEmpty() && $catStatsRows->isNotEmpty()) {
            $detectedCats  = $catStatsRows->flatten(1)->pluck('cat_name')->unique()->values();
            $categoryRules = $detectedCats->map(function ($cat, $idx) {
                $defaultPg = match ($cat) {
                    'TWK' => 65,
                    'TIU' => 80,
                    'TKP' => 166,
                    default => 0,
                };
                return (object) [
                    'category'      => $cat,
                    'display_quota' => 0,
                    'passing_grade' => $defaultPg,
                    'sort_order'    => $idx + 1,
                ];
            });
            $rulesByCat = $categoryRules->keyBy(fn($r) => strtoupper(trim((string) $r->category)));
        }

        // Hitung nomor urut percobaan per user (Percobaan #1, #2, dst.)
        $userAttemptCounter = [];

        $enrichedAttempts = $rawAttempts->map(function ($att) use (&$userAttemptCounter, $catStatsRows, $rulesByCat, $selectedTryout) {
            $uid                      = (int) $att->user_id;
            $userAttemptCounter[$uid] = ($userAttemptCounter[$uid] ?? 0) + 1;
            $att->attempt_number      = $userAttemptCounter[$uid];
            $att->attempt_color_index = (($att->attempt_number - 1) % 5) + 1;
            $att->is_finished         = !is_null($att->finished_at);

            $startCarbon = $att->started_at ? Carbon::parse($att->started_at) : null;
            $endCarbon   = $att->finished_at ? Carbon::parse($att->finished_at) : null;
            $durationSec = ($startCarbon && $endCarbon)
                ? max(0, (int) $startCarbon->diffInSeconds($endCarbon, false))
                : 0;

            $catRows       = $catStatsRows->get((int) $att->id, collect());
            $catScores     = [];
            $totalAnswered = 0;
            $totalRows     = 0;
            $totalCorrect  = 0;
            $sumAnswerTime = 0;
            $allCatPassed  = $rulesByCat->isNotEmpty();

            foreach ($rulesByCat as $catKey => $rule) {
                $matched = $catRows->firstWhere('cat_name', $catKey);
                $sc      = $matched ? (int) $matched->cat_score : 0;
                $pg      = (int) ($rule->passing_grade ?? 0);
                $passed  = $pg > 0 ? ($sc >= $pg) : true;
                $cTime   = $matched ? (int) $matched->total_time_sec : 0;
                $cRows   = $matched ? (int) $matched->total_rows : 0;

                if (!$passed) {
                    $allCatPassed = false;
                }

                $catScores[$catKey] = [
                    'score'          => $sc,
                    'passing_grade'  => $pg,
                    'is_passed'      => $passed,
                    'time_sec'       => $cTime,
                    'question_count' => $cRows,
                ];
            }

            foreach ($catRows as $cr) {
                $cKey = strtoupper((string) $cr->cat_name);
                if (!isset($catScores[$cKey])) {
                    $catScores[$cKey] = [
                        'score'          => (int) $cr->cat_score,
                        'passing_grade'  => 0,
                        'is_passed'      => true,
                        'time_sec'       => (int) $cr->total_time_sec,
                        'question_count' => (int) $cr->total_rows,
                    ];
                }
                $totalAnswered += (int) $cr->answered_count;
                $totalRows     += (int) $cr->total_rows;
                $totalCorrect  += (int) $cr->full_correct_count;
                $sumAnswerTime += (int) $cr->total_time_sec;
            }

            if ($durationSec <= 0 && $sumAnswerTime > 0) {
                $durationSec = $sumAnswerTime;
            }

            $qDenominator             = max($totalRows, (int) $selectedTryout->total_questions, 1);
            $att->category_scores     = $catScores;
            $att->answered_count      = $totalAnswered;
            $att->total_questions     = $qDenominator;
            $att->correct_count       = $totalCorrect;
            $att->accuracy_pct        = $totalRows > 0 ? round(($totalCorrect / $totalRows) * 100, 1) : 0;
            $att->duration_seconds    = $durationSec;
            $att->duration_label      = $att->is_finished ? $this->formatDuration($durationSec) : 'Berlangsung';
            $att->avg_speed_sec       = $totalAnswered > 0 ? round($sumAnswerTime / $totalAnswered, 1) : 0;
            $att->is_passed_effective = $att->is_finished && ((bool) $att->is_passed || ($rulesByCat->isNotEmpty() && $allCatPassed && $att->total_score > 0));
            $att->started_label       = $startCarbon ? $startCarbon->format('d M Y, H:i') : '-';
            $att->finished_label      = $endCarbon ? $endCarbon->format('d M Y, H:i') : 'Sedang dikerjakan';
            $att->started_timestamp   = $startCarbon ? $startCarbon->timestamp : 0;
            $att->finished_timestamp  = $endCarbon ? $endCarbon->timestamp : 0;
            $att->status_order        = !$att->is_finished ? 0 : ($att->is_passed ? 2 : 1);
            $att->initials            = strtoupper(mb_substr(trim((string) $att->user_name), 0, 2));

            return $att;
        });

        // 7. Susun Leaderboard / Perengkingan Peserta (1 baris = skor terbaik tiap user yang sudah selesai)
        $finishedAttempts = $enrichedAttempts->where('is_finished', true)->values();

        $leaderboard = $finishedAttempts
            ->groupBy('user_id')
            ->map(function ($userAttempts) {
                $sorted = $userAttempts->sort(function ($a, $b) {
                    return [
                        (int) $b->is_passed,
                        (int) $b->total_score,
                        (int) $a->duration_seconds,
                        (string) ($a->finished_at ?? ''),
                    ] <=> [
                        (int) $a->is_passed,
                        (int) $a->total_score,
                        (int) $b->duration_seconds,
                        (string) ($b->finished_at ?? ''),
                    ];
                })->values();

                $best   = clone $sorted->first();
                $first  = $userAttempts->sortBy('attempt_number')->first();
                $latest = $userAttempts->sortByDesc('attempt_number')->first();

                $best->user_attempts_count = $userAttempts->count();
                $best->first_score         = (int) ($first->total_score ?? 0);
                $best->latest_score        = (int) ($latest->total_score ?? 0);
                $best->score_improvement   = (int) $best->total_score - (int) $best->first_score;

                return $best;
            })
            ->sort(function ($a, $b) {
                return [
                    (int) $b->is_passed,
                    (int) $b->total_score,
                    (int) $a->duration_seconds,
                    (string) ($a->finished_at ?? ''),
                ] <=> [
                    (int) $a->is_passed,
                    (int) $a->total_score,
                    (int) $b->duration_seconds,
                    (string) ($b->finished_at ?? ''),
                ];
            })
            ->values()
            ->map(function ($row, $idx) {
                $row->rank = $idx + 1;
                return $row;
            });

        $rankByUserId   = $leaderboard->pluck('rank', 'user_id');
        $bestAttemptIds = $leaderboard->pluck('id')->all();

        $attemptsList = $enrichedAttempts
            ->sortByDesc(fn($a) => $a->finished_at ?? $a->started_at ?? '')
            ->values()
            ->map(function ($att) use ($rankByUserId, $bestAttemptIds) {
                $att->user_rank       = $rankByUserId[$att->user_id] ?? null;
                $att->is_best_attempt = in_array($att->id, $bestAttemptIds, true);
                return $att;
            });

        // 8. Analitik per Kategori pada Tryout Terpilih (termasuk rata-rata waktu habis per kategori)
        $categoryAnalytics = $categoryRules->map(function ($rule) use ($finishedAttempts) {
            $catKey  = strtoupper(trim((string) $rule->category));
            $pg      = (int) ($rule->passing_grade ?? 0);
            $scores  = $finishedAttempts->map(fn($a) => (int) ($a->category_scores[$catKey]['score'] ?? 0));
            $times   = $finishedAttempts->map(fn($a) => (int) ($a->category_scores[$catKey]['time_sec'] ?? 0));
            $qCounts = $finishedAttempts->map(fn($a) => (int) ($a->category_scores[$catKey]['question_count'] ?? 0));

            $cnt          = $scores->count();
            $passCnt      = $finishedAttempts->filter(fn($a) => (bool) ($a->category_scores[$catKey]['is_passed'] ?? false))->count();
            $avgTimeSec   = $cnt > 0 ? (int) round($times->avg()) : 0;
            $totalTimeAll = (int) $times->sum();
            $totalQAll    = (int) $qCounts->sum();
            $avgTimePerQ  = $totalQAll > 0 ? round($totalTimeAll / $totalQAll, 1) : 0;

            return (object) [
                'category'           => $catKey,
                'passing_grade'      => $pg,
                'display_quota'      => (int) ($rule->display_quota ?? 0),
                'avg_score'          => $cnt > 0 ? round($scores->avg(), 1) : 0,
                'max_score'          => $cnt > 0 ? (int) $scores->max() : 0,
                'min_score'          => $cnt > 0 ? (int) $scores->min() : 0,
                'passed_count'       => $passCnt,
                'total_count'        => $cnt,
                'pass_rate'          => $cnt > 0 ? round(($passCnt / $cnt) * 100, 1) : 0,
                'avg_time_sec'       => $avgTimeSec,
                'avg_time_label'     => $this->formatDuration($avgTimeSec),
                'avg_time_per_q_sec' => $avgTimePerQ,
            ];
        });

        // 9. Ringkasan Spesifik Tryout Terpilih
        $finishedCnt = $finishedAttempts->count();
        $passedCnt   = $finishedAttempts->where('is_passed', 1)->count();
        $ongoingCnt  = $enrichedAttempts->where('is_finished', false)->count();
        $failedCnt   = max(0, $finishedCnt - $passedCnt);

        $tryoutSummary = [
            'unique_participants' => $leaderboard->count(),
            'total_attempts'      => $enrichedAttempts->count(),
            'finished_attempts'   => $finishedCnt,
            'ongoing_attempts'    => $ongoingCnt,
            'passed_attempts'     => $passedCnt,
            'failed_attempts'     => $failedCnt,
            'passed_users'        => $leaderboard->where('is_passed', 1)->count(),
            'pass_rate_attempts'  => $finishedCnt > 0 ? round(($passedCnt / $finishedCnt) * 100, 1) : 0,
            'pass_rate_users'     => $leaderboard->count() > 0 ? round(($leaderboard->where('is_passed', 1)->count() / $leaderboard->count()) * 100, 1) : 0,
            'avg_score'           => $finishedCnt > 0 ? round($finishedAttempts->avg('total_score'), 1) : 0,
            'highest_score'       => $finishedCnt > 0 ? (int) $finishedAttempts->max('total_score') : 0,
            'lowest_score'        => $finishedCnt > 0 ? (int) $finishedAttempts->min('total_score') : 0,
            'avg_duration_label'  => $finishedCnt > 0 ? $this->formatDuration((int) round($finishedAttempts->avg('duration_seconds'))) : '0d',
        ];

        return view('admin.pages.tryout-monitoring', array_merge($frame, [
            'scope'                => $scope,
            'tryoutCards'          => $tryoutCards,
            'groupedTryoutOptions' => $groupedTryoutOptions,
            'selectedPackageId'    => $selectedPackageId,
            'selectedTryout'       => $selectedTryout,
            'categoryRules'        => $categoryRules,
            'globalStats'          => $globalStats,
            'tryoutSummary'        => $tryoutSummary,
            'categoryAnalytics'    => $categoryAnalytics,
            'leaderboard'          => $leaderboard,
            'attemptsList'         => $attemptsList,
            'activeTab'            => $activeTab,
        ]));
    }

    /**
     * =========================================================================
     * AJAX DETAIL RAPOR PERCOBAAN PESERTA (MODAL DETAIL XL UNTUK ADMIN & INSTRUKTUR)
     * =========================================================================
     */
    public function attemptDetail($attemptId)
    {
        $actor = $this->checkAdmin();
        $scope = $this->resolveAccessibleScope($actor);

        $attempt = DB::table('tryout_attempts as ta')
            ->join('users as u', 'u.id', '=', 'ta.user_id')
            ->join('tryouts as t', 't.id', '=', 'ta.tryout_id')
            ->where('ta.id', (int) $attemptId)
            ->select(
                'ta.*',
                'u.name as user_name',
                'u.email as user_email',
                't.code as tryout_code',
                't.title as tryout_title',
                't.duration_minutes',
                't.total_questions'
            )
            ->first();

        if (!$attempt) {
            return response()->json(['message' => 'Data percobaan tryout tidak ditemukan.'], 404);
        }

        if (!$this->canAccessTryout($actor, (int) $attempt->tryout_id, $scope)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "{$this->actorLabel($actor)} mencoba melihat detail attempt #{$attemptId} di luar paket bimbingannya.",
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'TRYOUT_MONITOR_DETAIL_FORBIDDEN'
            );
            return response()->json(['message' => 'Anda tidak memiliki izin melihat detail percobaan tryout ini.'], 403);
        }

        // Hitung nomor percobaan ke-berapa untuk user ini pada tryout terkait
        $attemptNumber = DB::table('tryout_attempts')
            ->where('user_id', $attempt->user_id)
            ->where('tryout_id', $attempt->tryout_id)
            ->where(function ($q) use ($attempt) {
                if ($attempt->started_at) {
                    $q->where('started_at', '<', $attempt->started_at)
                        ->orWhere(function ($q2) use ($attempt) {
                            $q2->where('started_at', $attempt->started_at)
                                ->where('id', '<=', $attempt->id);
                        });
                } else {
                    $q->where('id', '<=', $attempt->id);
                }
            })
            ->count();

        // Ambil jawaban peserta + metadata soal (lengkap tanpa dipotong) & topik
        $hasAnsCat   = Schema::hasColumn('tryout_answers', 'category');
        $hasAssigned = Schema::hasColumn('tryout_answers', 'assigned_number');
        $hasTime     = Schema::hasColumn('tryout_answers', 'time_spent_seconds');
        $hasDoubt    = Schema::hasColumn('tryout_answers', 'is_doubtful');
        $hasQImg     = Schema::hasColumn('questions', 'question_image');

        $answers = DB::table('tryout_answers as ans')
            ->join('questions as q', 'q.id', '=', 'ans.question_id')
            ->leftJoin('topics as tp', 'tp.id', '=', 'q.topic_id')
            ->where('ans.tryout_attempt_id', $attempt->id)
            ->select(
                'ans.id as answer_id',
                'ans.question_id',
                'ans.question_option_id',
                'ans.score_earned',
                $hasAnsCat ? 'ans.category as ans_category' : DB::raw('NULL as ans_category'),
                $hasAssigned ? 'ans.assigned_number' : DB::raw('NULL as assigned_number'),
                $hasTime ? 'ans.time_spent_seconds' : DB::raw('0 as time_spent_seconds'),
                $hasDoubt ? 'ans.is_doubtful' : DB::raw('0 as is_doubtful'),
                'q.question_number',
                'q.category as q_category',
                'q.chapter',
                'q.sub_chapter',
                'q.question_text',
                $hasQImg ? 'q.question_image' : DB::raw('NULL as question_image'),
                'q.ideal_time_seconds',
                'tp.name as topic_name'
            )
            ->orderByRaw($hasAssigned ? 'COALESCE(ans.assigned_number, q.question_number, ans.id) ASC' : 'COALESCE(q.question_number, ans.id) ASC')
            ->get();

        $questionIds = $answers->pluck('question_id')->unique()->values()->all();
        $optionsByQ  = !empty($questionIds)
            ? DB::table('question_options')
            ->whereIn('question_id', $questionIds)
            ->orderBy('option_label')
            ->get()
            ->groupBy('question_id')
            : collect();

        $rulesByCat = Schema::hasTable('tryout_category_rules')
            ? DB::table('tryout_category_rules')
            ->where('tryout_id', $attempt->tryout_id)
            ->orderBy('sort_order')
            ->get()
            ->keyBy(fn($r) => strtoupper(trim((string) $r->category)))
            : collect();

        $questionItems = $answers->values()->map(function ($row, $idx) use ($optionsByQ) {
            $opts        = $optionsByQ->get($row->question_id, collect());
            $maxWeight   = (int) ($opts->max('score_weight') ?? 5);
            $bestOpt     = $opts->sortByDesc('score_weight')->first();
            $selectedOpt = $opts->firstWhere('id', $row->question_option_id);

            $category = strtoupper(trim((string) ($row->ans_category ?: ($row->q_category ?: 'UMUM'))));
            $score    = (int) ($row->score_earned ?? 0);
            $idealSec = (int) ($row->ideal_time_seconds ?: 50);
            $spentSec = (int) ($row->time_spent_seconds ?? 0);

            $isAnswered = !is_null($row->question_option_id);
            $isCorrect  = $isAnswered && $maxWeight > 0 && $score >= $maxWeight;
            $isPartial  = $isAnswered && !$isCorrect && $score > 0;

            $status      = !$isAnswered ? 'empty' : ($isCorrect ? 'correct' : ($isPartial ? 'partial' : 'wrong'));
            $statusOrder = match ($status) {
                'correct' => 3,
                'partial' => 2,
                'wrong'   => 1,
                default   => 0,
            };

            $fullText = $this->formatFullQuestionText($row->question_text);

            return [
                'number'         => (int) ($row->assigned_number ?: ($row->question_number ?: ($idx + 1))),
                'category'       => $category,
                'chapter'        => trim((string) ($row->chapter ?: 'Umum')),
                'sub_chapter'    => trim((string) ($row->sub_chapter ?: ($row->topic_name ?: 'Sub-Bab Umum'))),
                'question_text'  => $fullText,
                'question_image' => $this->normalizeImageUrl($row->question_image ?? null),
                'selected_label' => $selectedOpt->option_label ?? '-',
                'selected_text'  => $selectedOpt ? $this->formatFullQuestionText($selectedOpt->option_text ?? '') : '',
                'correct_label'  => $bestOpt->option_label ?? '-',
                'correct_text'   => $bestOpt ? $this->formatFullQuestionText($bestOpt->option_text ?? '') : '',
                'score_earned'   => $score,
                'max_weight'     => $maxWeight,
                'time_spent'     => $spentSec,
                'ideal_time'     => $idealSec,
                'is_overtime'    => $spentSec > $idealSec,
                'is_doubtful'    => (bool) $row->is_doubtful,
                'status'         => $status,
                'status_order'   => $statusOrder,
            ];
        });

        // Rincian per kategori: Skor + PG + Total Waktu Habis + Rata-rata Waktu per Soal
        $catBreakdown = $questionItems->groupBy('category')->map(function ($items, $cat) use ($rulesByCat) {
            $rule         = $rulesByCat->get($cat);
            $pg           = $rule ? (int) $rule->passing_grade : 0;
            $scoreSum     = (int) $items->sum('score_earned');
            $maxSum       = max(1, (int) $items->sum('max_weight'));
            $correct      = $items->where('status', 'correct')->count();
            $total        = $items->count();
            $totalTimeSec = (int) $items->sum('time_spent');
            $avgTimePerQ  = $total > 0 ? round($totalTimeSec / $total, 1) : 0;

            return [
                'category'              => $cat,
                'score'                 => $scoreSum,
                'max_score'             => $maxSum,
                'passing_grade'         => $pg,
                'is_passed'             => $pg > 0 ? ($scoreSum >= $pg) : true,
                'correct_count'         => $correct,
                'total_questions'       => $total,
                'pct'                   => min(100, (int) round(($scoreSum / $maxSum) * 100)),
                'total_time_seconds'    => $totalTimeSec,
                'total_time_label'      => $this->formatDuration($totalTimeSec),
                'avg_time_per_question' => $avgTimePerQ,
            ];
        })->values();

        // Peta kompetensi per Sub-Bab (Urut dari Terlemah)
        $topicMap = $questionItems->groupBy(fn($i) => $i['category'] . '||' . $i['sub_chapter'])
            ->map(function ($items) {
                $first   = $items->first();
                $total   = $items->count();
                $correct = $items->where('status', 'correct')->count();
                $acc     = $total > 0 ? round(($correct / $total) * 100, 1) : 0;
                $avgTime = $total > 0 ? (int) round($items->avg('time_spent')) : 0;
                $label   = $acc >= 75 ? 'Unggul' : ($acc >= 50 ? 'Cukup' : 'Lemah');

                return [
                    'category'    => $first['category'],
                    'chapter'     => $first['chapter'],
                    'sub_chapter' => $first['sub_chapter'],
                    'correct'     => $correct,
                    'total'       => $total,
                    'accuracy'    => $acc,
                    'avg_time'    => $avgTime,
                    'status'      => $label,
                ];
            })
            ->sortBy('accuracy')
            ->values();

        $startC = $attempt->started_at ? Carbon::parse($attempt->started_at) : null;
        $endC   = $attempt->finished_at ? Carbon::parse($attempt->finished_at) : null;
        $durSec = ($startC && $endC) ? max(0, (int) $startC->diffInSeconds($endC, false)) : (int) $questionItems->sum('time_spent');

        $totalQ   = $questionItems->count();
        $correctQ = $questionItems->where('status', 'correct')->count();
        $maxScore = (int) $questionItems->sum('max_weight');

        return response()->json([
            'attempt' => [
                'id'                 => (int) $attempt->id,
                'attempt_number'     => max(1, (int) $attemptNumber),
                'user_name'          => $attempt->user_name,
                'user_email'         => $attempt->user_email,
                'tryout_code'        => $attempt->tryout_code,
                'tryout_title'       => $attempt->tryout_title,
                'total_score'        => (int) $attempt->total_score,
                'max_possible_score' => $maxScore,
                'is_passed'          => (bool) $attempt->is_passed,
                'is_finished'        => !is_null($attempt->finished_at),
                'started_at'         => $startC ? $startC->format('d M Y, H:i') : '-',
                'finished_at'        => $endC ? $endC->format('d M Y, H:i') : 'Sedang dikerjakan',
                'duration_label'     => $this->formatDuration($durSec),
                'accuracy_pct'       => $totalQ > 0 ? round(($correctQ / $totalQ) * 100, 1) : 0,
                'avg_speed_sec'      => $totalQ > 0 ? round($questionItems->avg('time_spent'), 1) : 0,
                'can_delete'         => $scope['is_admin'],
                'delete_url'         => $scope['is_admin'] ? route('admin.tryout-monitoring.attempt.delete', $attempt->id) : null,
            ],
            'counts' => [
                'total'    => $totalQ,
                'correct'  => $correctQ,
                'partial'  => $questionItems->where('status', 'partial')->count(),
                'wrong'    => $questionItems->where('status', 'wrong')->count(),
                'empty'    => $questionItems->where('status', 'empty')->count(),
                'doubtful' => $questionItems->where('is_doubtful', true)->count(),
                'overtime' => $questionItems->where('is_overtime', true)->count(),
            ],
            'categories' => $catBreakdown,
            'topics'     => $topicMap,
            'questions'  => $questionItems,
        ]);
    }

    /**
     * =========================================================================
     * EXPORT CSV PERINGKAT / RIWAYAT PERCOBAAN PER TRYOUT (ADMIN & INSTRUKTUR)
     * =========================================================================
     */
    public function exportCsv(Request $request, $tryoutId)
    {
        $actor    = $this->checkAdmin();
        $scope    = $this->resolveAccessibleScope($actor);
        $tryoutId = (int) $tryoutId;

        if (!$this->canAccessTryout($actor, $tryoutId, $scope)) {
            abort(403, 'Anda tidak memiliki izin mengekspor hasil tryout ini.');
        }

        $tryout = DB::table('tryouts')->where('id', $tryoutId)->first();
        if (!$tryout) {
            return back()->with('error', 'Master Tryout tidak ditemukan.');
        }

        $mode = $request->query('mode', 'leaderboard') === 'attempts' ? 'attempts' : 'leaderboard';

        $rules = Schema::hasTable('tryout_category_rules')
            ? DB::table('tryout_category_rules')
            ->where('tryout_id', $tryoutId)
            ->orderBy('sort_order')
            ->pluck('category')
            ->map(fn($c) => strtoupper(trim($c)))
            ->values()
            ->all()
            : [];

        $attempts = DB::table('tryout_attempts as ta')
            ->join('users as u', 'u.id', '=', 'ta.user_id')
            ->where('ta.tryout_id', $tryoutId)
            ->select('ta.*', 'u.name as user_name', 'u.email as user_email')
            ->orderByDesc('ta.is_passed')
            ->orderByDesc('ta.total_score')
            ->orderBy('ta.finished_at')
            ->get();

        $attemptIds   = $attempts->pluck('id')->all();
        $hasAnsCatCol = Schema::hasColumn('tryout_answers', 'category');
        $catScoresRaw = collect();

        // Agregasi skor kategori 100% aman ONLY_FULL_GROUP_BY
        if (!empty($attemptIds)) {
            $expQuery = DB::table('tryout_answers as ans')
                ->join('questions as q', 'q.id', '=', 'ans.question_id')
                ->whereIn('ans.tryout_attempt_id', $attemptIds)
                ->select(
                    'ans.tryout_attempt_id',
                    'q.category as q_category',
                    DB::raw('SUM(ans.score_earned) as cat_score')
                );

            if ($hasAnsCatCol) {
                $expQuery->addSelect('ans.category as ans_category')
                    ->groupBy('ans.tryout_attempt_id', 'ans.category', 'q.category');
            } else {
                $expQuery->groupBy('ans.tryout_attempt_id', 'q.category');
            }

            $mergedExp = [];
            foreach ($expQuery->get() as $row) {
                $aid    = (int) $row->tryout_attempt_id;
                $ansCat = $hasAnsCatCol ? trim((string) ($row->ans_category ?? '')) : '';
                $qCat   = trim((string) ($row->q_category ?? ''));
                $catKey = strtoupper($ansCat !== '' ? $ansCat : ($qCat !== '' ? $qCat : 'UMUM'));

                $mergedExp[$aid][$catKey] = ($mergedExp[$aid][$catKey] ?? 0) + (int) $row->cat_score;
            }

            $catScoresRaw = collect($mergedExp);
        }

        $rowsToExport = $attempts;
        if ($mode === 'leaderboard') {
            $rowsToExport = $attempts
                ->filter(fn($a) => !is_null($a->finished_at))
                ->groupBy('user_id')
                ->map(fn($grp) => $grp->first())
                ->values();
        }

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '-', $tryout->code);
        $filename = "hasil-{$safeCode}-{$mode}-" . date('Ymd-His') . '.csv';

        ActivityLogger::log(
            module: 'admin',
            action: 'export_tryout_monitoring',
            description: "{$this->actorLabel($actor)} mengekspor CSV ({$mode}) hasil Tryout [{$tryout->code}] {$tryout->title}.",
            subjectType: 'tryouts',
            subjectId: $tryoutId
        );

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($rowsToExport, $rules, $catScoresRaw, $mode) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            $headerCols = array_merge(
                [$mode === 'leaderboard' ? 'Peringkat' : 'ID Attempt', 'Nama Peserta', 'Email'],
                array_map(fn($c) => "Skor {$c}", $rules),
                ['Total Skor', 'Status PG', 'Waktu Mulai', 'Waktu Selesai']
            );
            fputcsv($out, $headerCols);

            foreach ($rowsToExport as $idx => $row) {
                $catMap = $catScoresRaw->get((int) $row->id, []);
                $line   = [
                    $mode === 'leaderboard' ? ($idx + 1) : $row->id,
                    $row->user_name,
                    $row->user_email,
                ];
                foreach ($rules as $cat) {
                    $line[] = (int) ($catMap[$cat] ?? 0);
                }
                $line[] = (int) $row->total_score;
                $line[] = is_null($row->finished_at) ? 'Sedang Ujian' : ($row->is_passed ? 'Lulus PG' : 'Belum Lulus PG');
                $line[] = $row->started_at ?? '-';
                $line[] = $row->finished_at ?? '-';
                fputcsv($out, $line);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * =========================================================================
     * HAPUS 1 PERCOBAAN TRYOUT PESERTA (KHUSUS ADMIN)
     * =========================================================================
     */
    public function deleteAttempt(Request $request, $attemptId)
    {
        $actor = $this->checkAdmin();
        if ($actor->role !== 'admin') {
            abort(403, 'Hanya Administrator yang dapat menghapus percobaan tryout peserta.');
        }

        $attempt = DB::table('tryout_attempts as ta')
            ->leftJoin('users as u', 'u.id', '=', 'ta.user_id')
            ->leftJoin('tryouts as t', 't.id', '=', 'ta.tryout_id')
            ->where('ta.id', (int) $attemptId)
            ->select('ta.*', 'u.name as user_name', 't.code as tryout_code', 't.title as tryout_title')
            ->first();

        if (!$attempt) {
            return back()->with('error', 'Data percobaan tryout tidak ditemukan.');
        }

        DB::beginTransaction();
        try {
            DB::table('tryout_answers')->where('tryout_attempt_id', $attempt->id)->delete();
            DB::table('tryout_attempts')->where('id', $attempt->id)->delete();

            $this->recalculateUserDiagnostics((int) $attempt->user_id);

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'delete_tryout_attempt',
                description: "Admin menghapus percobaan Tryout #{$attempt->id} milik {$attempt->user_name} pada [{$attempt->tryout_code}] (Skor: {$attempt->total_score}).",
                subjectType: 'tryout_attempts',
                subjectId: (int) $attempt->id,
                metadata: [
                    'user_id'     => (int) $attempt->user_id,
                    'tryout_id'   => (int) $attempt->tryout_id,
                    'total_score' => (int) $attempt->total_score,
                ]
            );

            return redirect()->route('admin.tryout-monitoring.index', [
                'tryout_id' => $attempt->tryout_id,
                'tab'       => 'attempts',
            ])->with('success', "Percobaan #{$attempt->id} milik {$attempt->user_name} berhasil dihapus dan peringkat diperbarui!");
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menghapus percobaan tryout: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_DELETE_ATTEMPT_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menghapus percobaan tryout: ' . $e->getMessage());
        }
    }

    /**
     * =========================================================================
     * HAPUS MASSAL PERCOBAAN TRYOUT PESERTA (KHUSUS ADMIN)
     * =========================================================================
     */
    public function bulkDeleteAttempts(Request $request)
    {
        $actor = $this->checkAdmin();
        if ($actor->role !== 'admin') {
            abort(403, 'Hanya Administrator yang dapat menghapus percobaan tryout secara massal.');
        }

        $ids      = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('attempt_ids', [])))));
        $tryoutId = $request->input('tryout_id');

        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu percobaan tryout yang ingin dihapus.');
        }

        $targets = DB::table('tryout_attempts')->whereIn('id', $ids)->get(['id', 'user_id', 'tryout_id']);
        if ($targets->isEmpty()) {
            return back()->with('error', 'Data percobaan tryout yang dipilih tidak ditemukan.');
        }

        $targetIds = $targets->pluck('id')->all();
        $userIds   = $targets->pluck('user_id')->unique()->all();

        DB::beginTransaction();
        try {
            DB::table('tryout_answers')->whereIn('tryout_attempt_id', $targetIds)->delete();
            $deleted = DB::table('tryout_attempts')->whereIn('id', $targetIds)->delete();

            foreach ($userIds as $uid) {
                $this->recalculateUserDiagnostics((int) $uid);
            }

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_delete_tryout_attempts',
                description: "Admin menghapus massal {$deleted} percobaan tryout (ID: " . implode(', ', $targetIds) . ').',
                subjectType: 'tryout_attempts',
                metadata: ['deleted_count' => $deleted, 'attempt_ids' => $targetIds, 'tryout_id' => $tryoutId]
            );

            $params = ['tab' => 'attempts'];
            if ($tryoutId) {
                $params['tryout_id'] = (int) $tryoutId;
            }

            return redirect()->route('admin.tryout-monitoring.index', $params)
                ->with('success', "Berhasil menghapus {$deleted} percobaan tryout dan menyinkronkan ulang peringkat!");
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menghapus massal percobaan tryout: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_BULK_DELETE_ATTEMPT_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menghapus percobaan terpilih: ' . $e->getMessage());
        }
    }

    /**
     * Sinkronisasi ulang tabel `competency_diagnostics` untuk 1 user setelah percobaan dihapus.
     */
    private function recalculateUserDiagnostics(int $userId): void
    {
        if (!Schema::hasTable('competency_diagnostics')) {
            return;
        }

        DB::table('competency_diagnostics')->where('user_id', $userId)->delete();

        $hasTime = Schema::hasColumn('tryout_answers', 'time_spent_seconds');

        $rows = DB::table('tryout_answers as ans')
            ->join('tryout_attempts as ta', 'ta.id', '=', 'ans.tryout_attempt_id')
            ->join('questions as q', 'q.id', '=', 'ans.question_id')
            ->leftJoin('topics as tp', 'tp.id', '=', 'q.topic_id')
            ->where('ta.user_id', $userId)
            ->whereNotNull('ta.finished_at')
            ->whereNotNull('q.topic_id')
            ->select(
                'q.topic_id',
                DB::raw("MAX(UPPER(COALESCE(NULLIF(q.category, ''), NULLIF(tp.category, ''), 'TIU'))) as category"),
                DB::raw("MAX(COALESCE(NULLIF(q.chapter, ''), NULLIF(tp.chapter, ''), 'Umum')) as chapter"),
                DB::raw("MAX(COALESCE(NULLIF(q.sub_chapter, ''), NULLIF(tp.name, ''), 'Sub Bab')) as sub_chapter"),
                DB::raw('COUNT(*) as total_answered'),
                DB::raw('SUM(CASE WHEN ans.score_earned >= 5 THEN 1 ELSE 0 END) as total_correct'),
                DB::raw($hasTime ? 'SUM(COALESCE(ans.time_spent_seconds, 0)) as total_time_seconds' : '0 as total_time_seconds')
            )
            ->groupBy('q.topic_id')
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        $hasDiagCategory = Schema::hasColumn('competency_diagnostics', 'category');
        $hasDiagTime     = Schema::hasColumn('competency_diagnostics', 'total_time_seconds');
        $now             = now();
        $insertBatch     = [];

        foreach ($rows as $r) {
            $totalAns  = max(1, (int) $r->total_answered);
            $totalCor  = (int) $r->total_correct;
            $totalTime = (int) $r->total_time_seconds;
            $acc       = round(($totalCor / $totalAns) * 100, 2);
            $avgTime   = round($totalTime / $totalAns, 2);
            $status    = $acc >= 75 ? 'Unggul' : ($acc >= 50 ? 'Cukup' : 'Lemah');

            $payload = [
                'user_id'             => $userId,
                'topic_id'            => (int) $r->topic_id,
                'total_answered'      => $totalAns,
                'total_correct'       => $totalCor,
                'accuracy_percentage' => $acc,
                'status_label'        => $status,
                'created_at'          => $now,
                'updated_at'          => $now,
            ];

            if ($hasDiagCategory) {
                $payload['category']    = $r->category;
                $payload['chapter']     = $r->chapter;
                $payload['sub_chapter'] = $r->sub_chapter;
            }
            if ($hasDiagTime) {
                $payload['total_time_seconds'] = $totalTime;
                $payload['avg_time_seconds']   = $avgTime;
            }

            $insertBatch[] = $payload;
        }

        if (!empty($insertBatch)) {
            DB::table('competency_diagnostics')->insert($insertBatch);
        }
    }
}

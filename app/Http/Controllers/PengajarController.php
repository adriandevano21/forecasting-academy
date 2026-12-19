<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PengajarController extends Controller
{
    /**
     * Ambil identitas pengajar aktif (mendukung role instructor & admin,
     * serta fallback mentor ID 2 saat pengujian lokal).
     */
    private function currentInstructor()
    {
        if (Auth::check()) {
            $user = Auth::user();
            if (in_array($user->role, ['instructor', 'admin'])) {
                return $user;
            }
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: 'Percobaan akses Portal Pengajar oleh akun non-instruktur.',
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'INSTRUCTOR_ROLE_REQUIRED'
            );
            abort(403, 'Akses ditolak. Halaman ini khusus Instruktur / Pengajar.');
        }

        return DB::table('users')->where('role', 'instructor')->first()
            ?? DB::table('users')->where('role', 'admin')->first()
            ?? (object) [
                'id'     => 2,
                'name'   => 'Budi Santoso, M.Stat (Mentor)',
                'email'  => 'budi.mentor@gmail.com',
                'role'   => 'instructor',
                'avatar' => null,
            ];
    }

    // =========================================================================
    // 1. HALAMAN RINGKASAN DASHBOARD PENGAJAR
    // =========================================================================
    public function index()
    {
        $instructor = $this->currentInstructor();

        $totalStudents  = DB::table('users')->where('role', 'student')->count();
        $totalTryouts   = DB::table('tryouts')->count();
        $totalQuestions = DB::table('questions')->count();

        $completedAttempts = DB::table('tryout_attempts')
            ->whereNotNull('finished_at');

        $totalAttemptsDone    = (clone $completedAttempts)->count();
        $totalAttemptsOngoing = DB::table('tryout_attempts')->whereNull('finished_at')->count();
        $avgScore             = round((float) ((clone $completedAttempts)->avg('total_score') ?? 0), 1);
        $passedCount          = (clone $completedAttempts)->where('is_passed', 1)->count();
        $passRate             = $totalAttemptsDone > 0 ? round(($passedCount / $totalAttemptsDone) * 100, 1) : 0;

        // 8 Sesi Tryout Siswa Terbaru
        $recentAttempts = DB::table('tryout_attempts as ta')
            ->join('users as u', 'u.id', '=', 'ta.user_id')
            ->join('tryouts as t', 't.id', '=', 'ta.tryout_id')
            ->select(
                'ta.*',
                'u.name as student_name',
                'u.email as student_email',
                'u.avatar as student_avatar',
                't.title as tryout_title',
                't.code as tryout_code'
            )
            ->orderByDesc('ta.id')
            ->limit(8)
            ->get();

        // Topik yang Paling Banyak Dilemahkan Siswa (Competency Diagnostics)
        $weakTopics = DB::table('competency_diagnostics as cd')
            ->join('topics as top', 'top.id', '=', 'cd.topic_id')
            ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
            ->select(
                'top.id as topic_id',
                'top.name as topic_name',
                'sub.name as subject_name',
                DB::raw('COUNT(cd.id) as student_records'),
                DB::raw("SUM(CASE WHEN cd.status_label = 'Lemah' THEN 1 ELSE 0 END) as weak_count"),
                DB::raw('ROUND(AVG(cd.accuracy_percentage), 1) as avg_accuracy'),
                DB::raw('ROUND(AVG(cd.avg_time_seconds), 0) as avg_speed')
            )
            ->groupBy('top.id', 'top.name', 'sub.name')
            ->orderByDesc('weak_count')
            ->orderBy('avg_accuracy')
            ->limit(6)
            ->get();

        // Distribusi Jumlah Soal per Kategori
        $hasCategoryCol = Schema::hasColumn('questions', 'category');
        if ($hasCategoryCol) {
            $questionDistribution = DB::table('questions')
                ->select(DB::raw("COALESCE(NULLIF(category, ''), 'LAINNYA') as category"), DB::raw('COUNT(*) as total'))
                ->groupBy('category')
                ->orderByDesc('total')
                ->get();
        } else {
            $questionDistribution = DB::table('questions as q')
                ->join('topics as t', 't.id', '=', 'q.topic_id')
                ->join('subjects as s', 's.id', '=', 't.subject_id')
                ->select('s.name as category', DB::raw('COUNT(*) as total'))
                ->groupBy('s.name')
                ->get();
        }

        $stats = [
            'total_students'   => $totalStudents,
            'total_tryouts'    => $totalTryouts,
            'total_questions'  => $totalQuestions,
            'attempts_done'    => $totalAttemptsDone,
            'attempts_ongoing' => $totalAttemptsOngoing,
            'avg_score'        => $avgScore,
            'pass_rate'        => $passRate,
        ];

        return view('pengajar.dashboard', compact(
            'instructor',
            'stats',
            'recentAttempts',
            'weakTopics',
            'questionDistribution'
        ));
    }

    // =========================================================================
    // 2. HALAMAN CEK HASIL SEMUA SISWA & RAPOR KOMPETENSI
    // =========================================================================
    public function hasilSiswa(Request $request)
    {
        $instructor = $this->currentInstructor();

        $filterStudent = $request->query('student_id', 'all');
        $filterTryout  = $request->query('tryout_id', 'all');
        $filterStatus  = $request->query('status', 'all'); // all | passed | failed | ongoing
        $search        = trim((string) $request->query('q', ''));
        $activeSubTab  = $request->query('view', 'attempts'); // attempts | diagnostics

        $students = DB::table('users')
            ->where('role', 'student')
            ->orderBy('name')
            ->get();

        $tryouts = DB::table('tryouts')
            ->orderBy('id')
            ->get();

        $query = DB::table('tryout_attempts as ta')
            ->join('users as u', 'u.id', '=', 'ta.user_id')
            ->join('tryouts as t', 't.id', '=', 'ta.tryout_id')
            ->select(
                'ta.*',
                'u.name as student_name',
                'u.email as student_email',
                'u.avatar as student_avatar',
                't.title as tryout_title',
                't.code as tryout_code',
                't.total_questions as tryout_total_questions',
                't.duration_minutes'
            );

        if ($filterStudent !== 'all' && is_numeric($filterStudent)) {
            $query->where('ta.user_id', (int) $filterStudent);
        }

        if ($filterTryout !== 'all' && is_numeric($filterTryout)) {
            $query->where('ta.tryout_id', (int) $filterTryout);
        }

        if ($filterStatus === 'passed') {
            $query->whereNotNull('ta.finished_at')->where('ta.is_passed', 1);
        } elseif ($filterStatus === 'failed') {
            $query->whereNotNull('ta.finished_at')->where('ta.is_passed', 0);
        } elseif ($filterStatus === 'ongoing') {
            $query->whereNull('ta.finished_at');
        }

        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->where('u.name', 'like', "%{$search}%")
                    ->orWhere('u.email', 'like', "%{$search}%")
                    ->orWhere('t.title', 'like', "%{$search}%")
                    ->orWhere('t.code', 'like', "%{$search}%");
            });
        }

        $attempts = $query->orderByDesc('ta.id')->get();

        $attemptIds  = $attempts->pluck('id')->toArray();
        $answerStats = collect();
        if (!empty($attemptIds)) {
            $answerStats = DB::table('tryout_answers')
                ->whereIn('tryout_attempt_id', $attemptIds)
                ->select(
                    'tryout_attempt_id',
                    DB::raw('COUNT(*) as total_logged'),
                    DB::raw('SUM(CASE WHEN question_option_id IS NOT NULL THEN 1 ELSE 0 END) as answered_count'),
                    DB::raw('SUM(time_spent_seconds) as total_time_seconds'),
                    DB::raw('SUM(CASE WHEN is_doubtful = 1 THEN 1 ELSE 0 END) as doubtful_count')
                )
                ->groupBy('tryout_attempt_id')
                ->get()
                ->keyBy('tryout_attempt_id');
        }

        foreach ($attempts as $att) {
            $st                      = $answerStats->get($att->id);
            $att->answered_count     = $st ? (int) $st->answered_count : 0;
            $att->total_time_seconds = $st ? (int) $st->total_time_seconds : 0;
            $att->doubtful_count     = $st ? (int) $st->doubtful_count : 0;
            $att->is_ongoing         = is_null($att->finished_at);
        }

        $diagQuery = DB::table('competency_diagnostics as cd')
            ->join('users as u', 'u.id', '=', 'cd.user_id')
            ->join('topics as top', 'top.id', '=', 'cd.topic_id')
            ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
            ->select(
                'cd.*',
                'u.name as student_name',
                'u.email as student_email',
                'top.name as topic_name',
                'sub.name as subject_name',
                'sub.code as subject_code'
            );

        if ($filterStudent !== 'all' && is_numeric($filterStudent)) {
            $diagQuery->where('cd.user_id', (int) $filterStudent);
        }
        if ($search !== '') {
            $diagQuery->where(function ($sub) use ($search) {
                $sub->where('u.name', 'like', "%{$search}%")
                    ->orWhere('top.name', 'like', "%{$search}%");
            });
        }

        $diagnostics  = $diagQuery->orderByDesc('cd.updated_at')->get();
        $doneFiltered = $attempts->where('is_ongoing', false);

        $summary = [
            'total'   => $attempts->count(),
            'passed'  => $doneFiltered->where('is_passed', 1)->count(),
            'failed'  => $doneFiltered->where('is_passed', 0)->count(),
            'ongoing' => $attempts->where('is_ongoing', true)->count(),
            'avg'     => $doneFiltered->count() > 0 ? round($doneFiltered->avg('total_score'), 1) : 0,
        ];

        return view('pengajar.hasil-siswa', compact(
            'instructor',
            'students',
            'tryouts',
            'attempts',
            'diagnostics',
            'summary',
            'filterStudent',
            'filterTryout',
            'filterStatus',
            'search',
            'activeSubTab'
        ));
    }

    // =========================================================================
    // 3. DETAIL ANALISIS 1 SESI TRYOUT SISWA (HALAMAN PENUH)
    // =========================================================================
    public function detailHasil($attemptId)
    {
        $instructor = $this->currentInstructor();
        $payload    = $this->buildAttemptAnalysis($attemptId);

        if (!$payload) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Pengajar membuka detail hasil tryout siswa yang tidak ditemukan (Attempt #{$attemptId}).",
                httpStatus: 404,
                featureModule: 'diagnostic',
                errorCode: 'INSTRUCTOR_ATTEMPT_NOT_FOUND'
            );
            abort(404, 'Data hasil tryout siswa tidak ditemukan.');
        }

        ActivityLogger::log(
            module: 'diagnostic',
            action: 'instructor_view_student_result',
            description: "Pengajar meninjau hasil tryout siswa {$payload['attempt']->student_name} (Attempt #{$attemptId}).",
            subjectType: 'tryout_attempts',
            subjectId: (int) $attemptId
        );

        $tryouts = DB::table('tryouts')->orderBy('id')->get();
        $topics  = $this->getTopicsList();

        return view('pengajar.detail-hasil', array_merge($payload, [
            'instructor' => $instructor,
            'tryouts'    => $tryouts,
            'topics'     => $topics,
        ]));
    }

    // =========================================================================
    // 4. API JSON QUICK PREVIEW HASIL SISWA (UNTUK MODAL SWEETALERT2)
    // =========================================================================
    public function detailHasilJson($attemptId)
    {
        $this->currentInstructor();
        $payload = $this->buildAttemptAnalysis($attemptId);

        if (!$payload) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Quick preview hasil siswa gagal: Attempt #{$attemptId} tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'diagnostic',
                errorCode: 'INSTRUCTOR_ATTEMPT_JSON_NOT_FOUND'
            );
            return response()->json(['success' => false, 'message' => 'Data sesi tidak ditemukan.'], 404);
        }

        return response()->json([
            'success'            => true,
            'attempt'            => $payload['attempt'],
            'metrics'            => $payload['metrics'],
            'category_breakdown' => $payload['categoryBreakdown'],
            'topic_summary'      => $payload['topicSummary'],
            'detail_url'         => route('pengajar.hasil-siswa.detail', $attemptId),
        ]);
    }

    /**
     * Helper penyusun data analisis mendalam untuk 1 sesi siswa.
     */
    private function buildAttemptAnalysis($attemptId): ?array
    {
        $attempt = DB::table('tryout_attempts as ta')
            ->join('users as u', 'u.id', '=', 'ta.user_id')
            ->join('tryouts as t', 't.id', '=', 'ta.tryout_id')
            ->select(
                'ta.*',
                'u.name as student_name',
                'u.email as student_email',
                'u.avatar as student_avatar',
                't.title as tryout_title',
                't.code as tryout_code',
                't.type as tryout_type',
                't.duration_minutes',
                't.total_questions'
            )
            ->where('ta.id', $attemptId)
            ->first();

        if (!$attempt) {
            return null;
        }

        $hasAnsCategory = Schema::hasColumn('tryout_answers', 'category');
        $hasAssignedNum = Schema::hasColumn('tryout_answers', 'assigned_number');
        $hasQCategory   = Schema::hasColumn('questions', 'category');
        $hasQChapter    = Schema::hasColumn('questions', 'chapter');
        $hasQSubChapter = Schema::hasColumn('questions', 'sub_chapter');
        $hasQNumber     = Schema::hasColumn('questions', 'question_number');
        $hasDiscImage   = Schema::hasColumn('questions', 'discussion_image');

        $selects = [
            'ans.id as answer_id',
            'ans.question_id',
            'ans.question_option_id as selected_option_id',
            'ans.score_earned',
            'ans.time_spent_seconds',
            'ans.visit_count',
            'ans.is_doubtful',
            'q.question_text',
            'q.question_image',
            'q.ideal_time_seconds',
            'q.discussion_text',
            'q.discussion_video_url',
            'q.topic_id',
            'top.name as topic_name',
            'sub.name as subject_name',
            'sub.code as subject_code',
        ];

        $selects[] = $hasAnsCategory ? 'ans.category as ans_category' : DB::raw('NULL as ans_category');
        $selects[] = $hasAssignedNum ? 'ans.assigned_number' : DB::raw('NULL as assigned_number');
        $selects[] = $hasQCategory   ? 'q.category as q_category' : DB::raw('NULL as q_category');
        $selects[] = $hasQChapter    ? 'q.chapter' : DB::raw('NULL as chapter');
        $selects[] = $hasQSubChapter ? 'q.sub_chapter' : DB::raw('NULL as sub_chapter');
        $selects[] = $hasQNumber     ? 'q.question_number' : DB::raw('NULL as question_number');
        $selects[] = $hasDiscImage   ? 'q.discussion_image' : DB::raw('NULL as discussion_image');

        $rawAnswers = DB::table('tryout_answers as ans')
            ->join('questions as q', 'q.id', '=', 'ans.question_id')
            ->leftJoin('topics as top', 'top.id', '=', 'q.topic_id')
            ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
            ->select($selects)
            ->where('ans.tryout_attempt_id', $attempt->id)
            ->orderByRaw(($hasAssignedNum ? 'COALESCE(ans.assigned_number, ' : 'COALESCE(') . ($hasQNumber ? 'q.question_number, ' : '') . 'ans.id) ASC')
            ->get();

        $questionIds       = $rawAnswers->pluck('question_id')->unique()->filter()->values();
        $optionsByQuestion = $questionIds->isNotEmpty()
            ? DB::table('question_options')->whereIn('question_id', $questionIds)->orderBy('option_label')->get()->groupBy('question_id')
            : collect();

        $questionLogs = $rawAnswers->values()->map(function ($row, $idx) use ($optionsByQuestion) {
            $options        = $optionsByQuestion->get($row->question_id, collect());
            $maxWeight      = (int) ($options->max('score_weight') ?? 5);
            $correctOption  = $options->sortByDesc('score_weight')->first();
            $selectedOption = $options->firstWhere('id', $row->selected_option_id);

            $category     = strtoupper($row->ans_category ?: ($row->q_category ?: ($row->subject_code ?: 'TIU')));
            $idealSeconds = (int) ($row->ideal_time_seconds ?: 54);
            $spentSeconds = (int) ($row->time_spent_seconds ?: 0);
            $scoreEarned  = (int) ($row->score_earned ?: 0);

            $isAnswered = !is_null($row->selected_option_id);
            $isCorrect  = $isAnswered && ($scoreEarned >= $maxWeight && $maxWeight > 0);
            $isPartial  = $isAnswered && !$isCorrect && ($scoreEarned > 0);

            $row->display_number     = $row->assigned_number ?: ($row->question_number ?: ($idx + 1));
            $row->category           = $category;
            $row->chapter            = $row->chapter ?: ($row->subject_name ?: 'Materi Utama');
            $row->sub_chapter        = $row->sub_chapter ?: ($row->topic_name ?: 'Sub-Topik');
            $row->ideal_time_seconds = $idealSeconds;
            $row->time_spent_seconds = $spentSeconds;
            $row->visit_count        = max(1, (int) $row->visit_count);
            $row->is_doubtful        = (bool) $row->is_doubtful;
            $row->is_overtime        = $spentSeconds > $idealSeconds;
            $row->is_answered        = $isAnswered;
            $row->is_answer_correct  = $isCorrect;
            $row->is_partial         = $isPartial;
            $row->max_weight         = $maxWeight;
            $row->answer_status      = !$isAnswered ? 'empty' : ($isCorrect ? 'correct' : ($isPartial ? 'partial' : 'wrong'));
            $row->options            = $options;
            $row->selected_option    = $selectedOption;
            $row->correct_option     = $correctOption;

            return $row;
        });

        $categoryRules = collect();
        if (Schema::hasTable('tryout_category_rules')) {
            $categoryRules = DB::table('tryout_category_rules')
                ->where('tryout_id', $attempt->tryout_id)
                ->orderBy('sort_order')
                ->get()
                ->keyBy(fn ($r) => strtoupper($r->category));
        }

        $categoryBreakdown = $questionLogs->groupBy('category')->map(function ($items, $cat) use ($categoryRules) {
            $rule     = $categoryRules->get(strtoupper($cat));
            $pg       = $rule ? (int) $rule->passing_grade : ($cat === 'TWK' ? 65 : ($cat === 'TIU' ? 80 : ($cat === 'TKP' ? 166 : 65)));
            $earned   = (int) $items->sum('score_earned');
            $maxScore = (int) $items->sum('max_weight') ?: ($items->count() * 5);

            return (object) [
                'category'        => $cat,
                'score_earned'    => $earned,
                'max_score'       => $maxScore,
                'passing_grade'   => $pg,
                'is_passed'       => $earned >= $pg,
                'correct_count'   => $items->where('is_answer_correct', true)->count(),
                'total_questions' => $items->count(),
                'avg_time'        => $items->count() > 0 ? round($items->avg('time_spent_seconds')) : 0,
                'percentage'      => $maxScore > 0 ? min(100, round(($earned / $maxScore) * 100)) : 0,
            ];
        })->values();

        $topicSummary = $questionLogs->groupBy('topic_id')->map(function ($items) {
            $first = $items->first();
            $total = $items->count();
            $cor   = $items->where('is_answer_correct', true)->count();
            $acc   = $total > 0 ? round(($cor / $total) * 100, 1) : 0;
            $label = $acc >= 75 ? 'Unggul' : ($acc >= 50 ? 'Cukup' : 'Lemah');

            return (object) [
                'category'            => $first->category,
                'chapter'             => $first->chapter,
                'topic_name'          => $first->sub_chapter ?: $first->topic_name,
                'total_answered'      => $total,
                'total_correct'       => $cor,
                'accuracy_percentage' => $acc,
                'avg_time_seconds'    => $total > 0 ? round($items->avg('time_spent_seconds')) : 0,
                'status_label'        => $label,
            ];
        })->values();

        $totalQ       = $questionLogs->count();
        $totalTimeSec = (int) $questionLogs->sum('time_spent_seconds');

        $metrics = [
            'total_questions'    => $totalQ,
            'total_answered'     => $questionLogs->where('is_answered', true)->count(),
            'total_correct'      => $questionLogs->where('is_answer_correct', true)->count(),
            'total_partial'      => $questionLogs->where('is_partial', true)->count(),
            'total_wrong'        => $questionLogs->where('answer_status', 'wrong')->count(),
            'total_empty'        => $questionLogs->where('answer_status', 'empty')->count(),
            'accuracy'           => $totalQ > 0 ? round(($questionLogs->where('is_answer_correct', true)->count() / $totalQ) * 100) : 0,
            'avg_speed'          => $totalQ > 0 ? round($questionLogs->avg('time_spent_seconds')) : 0,
            'total_time_minutes' => round($totalTimeSec / 60, 1),
            'overtime_count'     => $questionLogs->where('is_overtime', true)->count(),
            'doubtful_count'     => $questionLogs->where('is_doubtful', true)->count(),
        ];

        return compact('attempt', 'questionLogs', 'categoryBreakdown', 'topicSummary', 'metrics');
    }

    // =========================================================================
    // 5. HALAMAN BANK SOAL & EDIT SOAL TRYOUT
    // =========================================================================
    public function bankSoal(Request $request)
    {
        $instructor = $this->currentInstructor();

        $selectedTryoutId = $request->query('tryout_id', 'all');
        $selectedCategory = $request->query('category', 'all');
        $selectedChapter  = $request->query('chapter', 'all');
        $selectedTopicId  = $request->query('topic_id', 'all');
        $search           = trim((string) $request->query('q', ''));

        $tryouts = DB::table('tryouts')->orderBy('id')->get();
        $topics  = $this->getTopicsList();

        $hasPivotTable  = Schema::hasTable('tryout_questions');
        $hasCategoryCol = Schema::hasColumn('questions', 'category');
        $hasChapterCol  = Schema::hasColumn('questions', 'chapter');
        $hasQNumberCol  = Schema::hasColumn('questions', 'question_number');

        $qQuery = DB::table('questions as q')
            ->leftJoin('tryouts as t', 'q.tryout_id', '=', 't.id')
            ->leftJoin('topics as top', 'q.topic_id', '=', 'top.id')
            ->leftJoin('subjects as sub', 'top.subject_id', '=', 'sub.id')
            ->select(
                'q.*',
                't.code as direct_tryout_code',
                't.title as direct_tryout_title',
                'top.name as topic_name',
                'sub.code as subject_code',
                'sub.name as subject_name'
            );

        if ($selectedTryoutId !== 'all' && is_numeric($selectedTryoutId)) {
            $pivotIds = $hasPivotTable
                ? DB::table('tryout_questions')->where('tryout_id', (int) $selectedTryoutId)->pluck('question_id')->toArray()
                : [];

            $qQuery->where(function ($sub) use ($selectedTryoutId, $pivotIds) {
                $sub->where('q.tryout_id', (int) $selectedTryoutId);
                if (!empty($pivotIds)) {
                    $sub->orWhereIn('q.id', $pivotIds);
                }
            });
        }

        if ($selectedCategory !== 'all' && $selectedCategory !== '') {
            if ($hasCategoryCol) {
                $qQuery->where('q.category', $selectedCategory);
            } else {
                $qQuery->where('sub.code', $selectedCategory);
            }
        }

        if ($selectedChapter !== 'all' && $selectedChapter !== '' && $hasChapterCol) {
            $qQuery->where('q.chapter', $selectedChapter);
        }

        if ($selectedTopicId !== 'all' && is_numeric($selectedTopicId)) {
            $qQuery->where('q.topic_id', (int) $selectedTopicId);
        }

        if ($search !== '') {
            $qQuery->where(function ($sub) use ($search, $hasChapterCol) {
                $sub->where('q.question_text', 'like', "%{$search}%")
                    ->orWhere('q.discussion_text', 'like', "%{$search}%")
                    ->orWhere('top.name', 'like', "%{$search}%");
                if ($hasChapterCol) {
                    $sub->orWhere('q.chapter', 'like', "%{$search}%")
                        ->orWhere('q.sub_chapter', 'like', "%{$search}%");
                }
            });
        }

        if ($hasQNumberCol) {
            $qQuery->orderBy('q.tryout_id')->orderBy('q.question_number')->orderByDesc('q.id');
        } else {
            $qQuery->orderByDesc('q.id');
        }

        $questions = $qQuery->get();

        $qIds       = $questions->pluck('id')->toArray();
        $allOptions = !empty($qIds)
            ? DB::table('question_options')->whereIn('question_id', $qIds)->orderBy('option_label')->get()->groupBy('question_id')
            : collect();

        $tryoutMap       = $tryouts->keyBy('id');
        $pivotByQuestion = ($hasPivotTable && !empty($qIds))
            ? DB::table('tryout_questions')->whereIn('question_id', $qIds)->get()->groupBy('question_id')
            : collect();

        foreach ($questions as $q) {
            $q->options             = $allOptions->get($q->id, collect())->values();
            $q->best_option         = $q->options->sortByDesc('score_weight')->first();
            $q->display_category    = strtoupper(($q->category ?? null) ?: ($q->subject_code ?: 'TIU'));
            $q->display_chapter     = ($q->chapter ?? null) ?: ($q->subject_name ?: 'Umum');
            $q->display_sub_chapter = ($q->sub_chapter ?? null) ?: ($q->topic_name ?: 'Topik Umum');

            $codes = [];
            if ($q->tryout_id && isset($tryoutMap[$q->tryout_id])) {
                $codes[] = $tryoutMap[$q->tryout_id]->code ?: ('TO-' . $q->tryout_id);
            }
            if (isset($pivotByQuestion[$q->id])) {
                foreach ($pivotByQuestion[$q->id] as $pv) {
                    if (isset($tryoutMap[$pv->tryout_id])) {
                        $c = $tryoutMap[$pv->tryout_id]->code ?: ('TO-' . $pv->tryout_id);
                        if (!in_array($c, $codes)) {
                            $codes[] = $c;
                        }
                    }
                }
            }
            $q->tryout_badges = $codes;
        }

        $chapterList = $hasChapterCol
            ? DB::table('questions')->whereNotNull('chapter')->where('chapter', '!=', '')->distinct()->orderBy('chapter')->pluck('chapter')
            : collect();

        $nextNumber = $hasQNumberCol ? (((int) DB::table('questions')->max('question_number')) + 1) : ($questions->count() + 1);

        return view('pengajar.bank-soal', compact(
            'instructor',
            'tryouts',
            'topics',
            'questions',
            'chapterList',
            'selectedTryoutId',
            'selectedCategory',
            'selectedChapter',
            'selectedTopicId',
            'search',
            'nextNumber'
        ));
    }

    // =========================================================================
    // 6. API JSON DETAIL 1 SOAL + OPSI A-E (UNTUK EDIT / PREVIEW SWEETALERT2)
    // =========================================================================
    public function getQuestionJson($id)
    {
        $this->currentInstructor();

        $question = DB::table('questions as q')
            ->leftJoin('topics as top', 'top.id', '=', 'q.topic_id')
            ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
            ->leftJoin('tryouts as t', 't.id', '=', 'q.tryout_id')
            ->select(
                'q.*',
                'top.name as topic_name',
                'sub.code as subject_code',
                't.code as tryout_code',
                't.title as tryout_title'
            )
            ->where('q.id', $id)
            ->first();

        if (!$question) {
            ActivityLogger::logError(
                errorType: 'not_found',
                message: "Pengajar meminta detail soal #{$id} yang tidak ditemukan.",
                httpStatus: 404,
                featureModule: 'tryout_cat',
                errorCode: 'QUESTION_NOT_FOUND'
            );
            return response()->json(['success' => false, 'message' => 'Soal tidak ditemukan.'], 404);
        }

        $options = DB::table('question_options')
            ->where('question_id', $id)
            ->orderBy('option_label')
            ->get()
            ->keyBy('option_label');

        $formattedOptions = [];
        foreach (['A', 'B', 'C', 'D', 'E'] as $lbl) {
            $opt                    = $options->get($lbl);
            $formattedOptions[$lbl] = [
                'option_label' => $lbl,
                'option_text'  => $opt->option_text ?? '',
                'option_image' => $opt->option_image ?? '',
                'score_weight' => $opt ? (int) $opt->score_weight : 0,
            ];
        }

        $linkedTryoutId = $question->tryout_id;
        if (!$linkedTryoutId && Schema::hasTable('tryout_questions')) {
            $linkedTryoutId = DB::table('tryout_questions')->where('question_id', $id)->value('tryout_id');
        }

        return response()->json([
            'success'  => true,
            'question' => [
                'id'                   => $question->id,
                'tryout_id'            => $linkedTryoutId,
                'tryout_code'          => $question->tryout_code,
                'tryout_title'         => $question->tryout_title,
                'topic_id'             => $question->topic_id,
                'topic_name'           => $question->topic_name,
                'category'             => strtoupper(($question->category ?? null) ?: ($question->subject_code ?: 'TIU')),
                'chapter'              => $question->chapter ?? '',
                'sub_chapter'          => ($question->sub_chapter ?? null) ?: ($question->topic_name ?? ''),
                'question_number'      => $question->question_number ?? 1,
                'question_text'        => $question->question_text,
                'question_image'       => $question->question_image ?? '',
                'ideal_time_seconds'   => $question->ideal_time_seconds ?? 54,
                'discussion_text'      => $question->discussion_text ?? '',
                'discussion_image'     => $question->discussion_image ?? '',
                'discussion_video_url' => $question->discussion_video_url ?? '',
            ],
            'options' => $formattedOptions,
        ]);
    }

    // =========================================================================
    // 7. SIMPAN TAMBAH / EDIT SOAL + OPSI A-E + SINKRON PIVOT TRYOUT
    // =========================================================================
    public function saveQuestion(Request $request)
    {
        $this->currentInstructor();

        $request->validate([
            'topic_id'           => 'required|integer',
            'question_text'      => 'required|string',
            'ideal_time_seconds' => 'nullable|integer|min:5|max:600',
            'question_number'    => 'nullable|integer|min:1',
        ]);

        DB::beginTransaction();
        try {
            $id    = $request->input('id');
            $topic = DB::table('topics')->where('id', $request->input('topic_id'))->first();

            $category   = strtoupper(trim((string) ($request->input('category') ?: ($topic->category ?? 'TIU'))));
            $chapter    = trim((string) ($request->input('chapter') ?: ($topic->chapter ?? 'Kemampuan Umum')));
            $subChapter = trim((string) ($request->input('sub_chapter') ?: ($topic->name ?? 'Sub Bab Umum')));
            $tryoutId   = $request->filled('tryout_id') ? (int) $request->input('tryout_id') : null;
            $qNumber    = (int) $request->input('question_number', 1);

            $qData = [
                'tryout_id'            => $tryoutId,
                'topic_id'             => (int) $request->input('topic_id'),
                'question_text'        => $request->input('question_text'),
                'question_image'       => $request->input('question_image') ?: null,
                'ideal_time_seconds'   => (int) $request->input('ideal_time_seconds', 54),
                'discussion_text'      => $request->input('discussion_text') ?: null,
                'discussion_video_url' => $request->input('discussion_video_url') ?: null,
                'updated_at'           => now(),
            ];

            if (Schema::hasColumn('questions', 'category')) {
                $qData['category'] = $category;
            }
            if (Schema::hasColumn('questions', 'chapter')) {
                $qData['chapter'] = $chapter;
            }
            if (Schema::hasColumn('questions', 'sub_chapter')) {
                $qData['sub_chapter'] = $subChapter;
            }
            if (Schema::hasColumn('questions', 'question_number')) {
                $qData['question_number'] = $qNumber;
            }
            if (Schema::hasColumn('questions', 'discussion_image')) {
                $qData['discussion_image'] = $request->input('discussion_image') ?: null;
            }

            if ($id) {
                DB::table('questions')->where('id', $id)->update($qData);
                $questionId = (int) $id;
            } else {
                $qData['created_at'] = now();
                $questionId = DB::table('questions')->insertGetId($qData);
            }

            // Simpan 5 Opsi Jawaban (A - E)
            $hasOptionImage = Schema::hasColumn('question_options', 'option_image');
            foreach (['A', 'B', 'C', 'D', 'E'] as $lbl) {
                $optText   = trim((string) $request->input("option_text_{$lbl}", ''));
                $optImg    = trim((string) $request->input("option_image_{$lbl}", ''));
                $optWeight = max(0, min(5, (int) $request->input("score_weight_{$lbl}", 0)));

                $existingOpt = DB::table('question_options')
                    ->where('question_id', $questionId)
                    ->where('option_label', $lbl)
                    ->first();

                $optPayload = [
                    'option_text'  => $optText !== '' ? $optText : "Opsi {$lbl}",
                    'score_weight' => $optWeight,
                    'updated_at'   => now(),
                ];
                if ($hasOptionImage) {
                    $optPayload['option_image'] = $optImg !== '' ? $optImg : null;
                }

                if ($existingOpt) {
                    DB::table('question_options')->where('id', $existingOpt->id)->update($optPayload);
                } else {
                    $optPayload['question_id']  = $questionId;
                    $optPayload['option_label'] = $lbl;
                    $optPayload['created_at']   = now();
                    DB::table('question_options')->insert($optPayload);
                }
            }

            // Sinkronisasi ke pivot tryout_questions & tryout_category_rules
            if ($tryoutId && Schema::hasTable('tryout_questions')) {
                $ruleSort = Schema::hasTable('tryout_category_rules')
                    ? DB::table('tryout_category_rules')->where('tryout_id', $tryoutId)->where('category', $category)->value('sort_order')
                    : null;

                $catSortOrder = $ruleSort ?? match ($category) {
                    'TWK' => 1,
                    'TIU' => 2,
                    'TKP' => 3,
                    'MTK' => 4,
                    default => 5,
                };

                $existsPivot = DB::table('tryout_questions')
                    ->where('tryout_id', $tryoutId)
                    ->where('question_id', $questionId)
                    ->first();

                if ($existsPivot) {
                    DB::table('tryout_questions')->where('id', $existsPivot->id)->update([
                        'category'            => $category,
                        'category_sort_order' => $catSortOrder,
                        'question_number'     => $qNumber,
                        'updated_at'          => now(),
                    ]);
                } else {
                    DB::table('tryout_questions')->insert([
                        'tryout_id'           => $tryoutId,
                        'question_id'         => $questionId,
                        'category'            => $category,
                        'category_sort_order' => $catSortOrder,
                        'question_number'     => $qNumber,
                        'created_at'          => now(),
                        'updated_at'          => now(),
                    ]);
                }

                if (Schema::hasColumn('tryouts', 'total_pool_questions')) {
                    $poolCount = DB::table('tryout_questions')->where('tryout_id', $tryoutId)->count();
                    DB::table('tryouts')->where('id', $tryoutId)->update(['total_pool_questions' => $poolCount]);
                }

                if (Schema::hasTable('tryout_category_rules')) {
                    $catPoolCount = DB::table('tryout_questions')
                        ->where('tryout_id', $tryoutId)
                        ->where('category', $category)
                        ->count();
                    DB::table('tryout_category_rules')
                        ->where('tryout_id', $tryoutId)
                        ->where('category', $category)
                        ->update(['available_pool_count' => $catPoolCount]);
                }
            }

            DB::commit();

            ActivityLogger::log(
                module: 'tryout',
                action: $id ? 'instructor_update_question' : 'instructor_create_question',
                description: 'Pengajar ' . ($id ? 'memperbarui' : 'menambahkan') . " soal #{$questionId} (Kategori: {$category}, No: {$qNumber}).",
                subjectType: 'questions',
                subjectId: $questionId,
                metadata: ['tryout_id' => $tryoutId, 'category' => $category]
            );

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success'     => true,
                    'question_id' => $questionId,
                    'message'     => $id ? 'Perubahan soal & kunci jawaban berhasil disimpan!' : 'Soal baru berhasil ditambahkan ke bank soal!',
                ]);
            }

            return redirect()->back()->with('success', 'Soal berhasil disimpan!');
        } catch (\Throwable $e) {
            DB::rollBack();

            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Pengajar gagal menyimpan soal: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'tryout_cat',
                errorCode: 'INSTRUCTOR_SAVE_QUESTION_FAILED',
                exception: $e
            );

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan soal: ' . $e->getMessage(),
                ], 500);
            }

            return redirect()->back()->with('error', 'Gagal menyimpan soal: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 8. HAPUS SOAL DARI BANK SOAL
    // =========================================================================
    public function deleteQuestion(Request $request, $id)
    {
        $this->currentInstructor();

        DB::beginTransaction();
        try {
            DB::table('question_options')->where('question_id', $id)->delete();
            if (Schema::hasTable('tryout_questions')) {
                DB::table('tryout_questions')->where('question_id', $id)->delete();
            }
            DB::table('questions')->where('id', $id)->delete();
            DB::commit();

            ActivityLogger::log(
                module: 'tryout',
                action: 'instructor_delete_question',
                description: "Pengajar menghapus soal #{$id} dari Bank Soal.",
                subjectType: 'questions',
                subjectId: (int) $id
            );

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'message' => 'Soal berhasil dihapus dari bank soal.']);
            }
            return redirect()->back()->with('success', 'Soal berhasil dihapus.');
        } catch (\Throwable $e) {
            DB::rollBack();

            ActivityLogger::logError(
                errorType: 'server_exception',
                message: "Pengajar gagal menghapus soal #{$id}: " . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'tryout_cat',
                errorCode: 'INSTRUCTOR_DELETE_QUESTION_FAILED',
                exception: $e
            );

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Gagal menghapus soal: ' . $e->getMessage()], 500);
            }
            return redirect()->back()->with('error', 'Gagal menghapus soal.');
        }
    }

    private function getTopicsList()
    {
        return DB::table('topics as top')
            ->leftJoin('subjects as sub', 'sub.id', '=', 'top.subject_id')
            ->select('top.*', 'sub.name as subject_name', 'sub.code as subject_code')
            ->orderBy('top.id')
            ->get();
    }
}
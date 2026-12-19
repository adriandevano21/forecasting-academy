<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    private function checkAdmin()
    {
        if (!Auth::check() || Auth::user()->role !== 'admin') {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: 'Percobaan akses Panel Admin (/control-admin) oleh akun non-admin.',
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'ADMIN_ROLE_REQUIRED'
            );
            abort(403, 'Halaman ini khusus untuk Administrator Forecasting Academy.');
        }

        return Auth::user();
    }

    /**
     * Data bersama untuk Template Frame (Navbar, Header, Footer)
     */
    private function getFrameData(): array
    {
        return [
            'admin'     => $this->checkAdmin(),
            'navCounts' => [
                'tryouts'          => DB::table('tryouts')->count(),
                'questions'        => DB::table('questions')->count(),
                'materials'        => DB::table('materials')->count(),
                'packages'         => DB::table('packages')->count(),
                'users'            => DB::table('users')->count(),
                'pendingTrx'       => DB::table('transactions')->where('payment_status', 'pending')->count(),
                'unresolvedErrors' => DB::table('access_error_logs')->where('is_resolved', 0)->count(),
            ],
        ];
    }

    /**
     * Helper melengkapi data Tryout (category_rules & kolam soal)
     */
    private function getEnrichedTryouts()
    {
        $tryouts = DB::table('tryouts')
            ->leftJoin('programs', 'tryouts.program_id', '=', 'programs.id')
            ->select('tryouts.*', 'programs.name as program_name')
            ->orderBy('tryouts.id')
            ->get();

        $allRules  = DB::table('tryout_category_rules')->orderBy('sort_order')->get()->groupBy('tryout_id');
        $allPivots = DB::table('tryout_questions')->orderBy('category_sort_order')->orderBy('question_number')->get()->groupBy('tryout_id');
        $directCnt = DB::table('questions')->select('tryout_id', DB::raw('count(*) as cnt'))->whereNotNull('tryout_id')->groupBy('tryout_id')->pluck('cnt', 'tryout_id');

        foreach ($tryouts as $to) {
            $to->category_rules         = $allRules->get($to->id, collect())->values()->toArray();
            $pivots                     = $allPivots->get($to->id, collect());
            $to->pivot_question_ids     = $pivots->pluck('question_id')->toArray();
            $to->actual_questions_count = $pivots->count() > 0 ? $pivots->count() : ($directCnt[$to->id] ?? 0);
        }

        return $tryouts;
    }

    // =========================================================================
    // HALAMAN 1: OVERVIEW
    // =========================================================================
    public function overview()
    {
        $frame   = $this->getFrameData();
        $tryouts = $this->getEnrichedTryouts();
        $today   = Carbon::today();

        $paidTrx = DB::table('transactions')->where('payment_status', 'paid');
        $summary = [
            'tryouts'        => $tryouts->count(),
            'totalQuestions' => $frame['navCounts']['questions'],
            'packages'       => $frame['navCounts']['packages'],
            'paidTrx'        => (clone $paidTrx)->count(),
            'revenue'        => (clone $paidTrx)->sum('total_amount'),
            'students'       => DB::table('users')->where('role', 'student')->count(),
        ];

        $activitySummary = [
            'total_activities'  => DB::table('user_activity_logs')->count(),
            'today_activities'  => DB::table('user_activity_logs')->whereDate('created_at', $today)->count(),
            'today_logins'      => DB::table('user_activity_logs')->whereIn('action', ['login_google', 'login_manual'])->whereDate('created_at', $today)->count(),
            'today_tryouts'     => DB::table('user_activity_logs')->whereIn('action', ['tryout_started', 'tryout_submitted'])->whereDate('created_at', $today)->count(),
            'today_checkouts'   => DB::table('user_activity_logs')->whereIn('action', ['checkout_package', 'payment_verified', 'payment_manual_activated'])->whereDate('created_at', $today)->count(),
            'total_errors'      => DB::table('access_error_logs')->count(),
            'unresolved_errors' => $frame['navCounts']['unresolvedErrors'],
            'today_errors'      => DB::table('access_error_logs')->whereDate('created_at', $today)->count(),
        ];

        return view('admin.pages.overview', array_merge($frame, [
            'summary'         => $summary,
            'activitySummary' => $activitySummary,
            'tryouts'         => $tryouts,
        ]));
    }

    // =========================================================================
    // HALAMAN 2: MASTER TRYOUT & ATURAN KUOTA KATEGORI
    // =========================================================================
    public function tryouts()
    {
        $frame            = $this->getFrameData();
        $tryouts          = $this->getEnrichedTryouts();
        $programs         = DB::table('programs')->orderBy('sort_order')->get();
        $allQuestionsPool = DB::table('questions')
            ->select('id', 'tryout_id', 'topic_id', 'category', 'chapter', 'sub_chapter', 'question_number', 'question_text')
            ->orderBy('category')
            ->orderBy('question_number')
            ->get();

        return view('admin.pages.tryouts', array_merge($frame, [
            'tryouts'          => $tryouts,
            'programs'         => $programs,
            'allQuestionsPool' => $allQuestionsPool,
        ]));
    }

    // =========================================================================
    // HALAMAN 3: BANK SOAL TERPUSAT
    // =========================================================================
    public function questions(Request $request)
    {
        $frame   = $this->getFrameData();
        $tryouts = $this->getEnrichedTryouts();
        $topics  = DB::table('topics')
            ->leftJoin('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->select('topics.*', 'subjects.name as subject_name', 'subjects.code as subject_code')
            ->orderBy('topics.category')
            ->orderBy('topics.chapter')
            ->get();

        $selectedTryoutId = $request->query('tryout_id', 'all');
        $selectedCategory = $request->query('category', 'all');
        $selectedChapter  = $request->query('chapter', 'all');
        $selectedTopicId  = $request->query('topic_id', 'all');

        $qQuery = DB::table('questions')
            ->leftJoin('tryouts', 'questions.tryout_id', '=', 'tryouts.id')
            ->leftJoin('topics', 'questions.topic_id', '=', 'topics.id')
            ->select('questions.*', 'tryouts.code as tryout_code', 'topics.name as topic_name');

        if ($selectedTryoutId !== 'all' && !empty($selectedTryoutId)) {
            $pivotIds = DB::table('tryout_questions')->where('tryout_id', (int) $selectedTryoutId)->pluck('question_id')->toArray();
            $qQuery->where(function ($sub) use ($selectedTryoutId, $pivotIds) {
                $sub->where('questions.tryout_id', (int) $selectedTryoutId);
                if (!empty($pivotIds)) {
                    $sub->orWhereIn('questions.id', $pivotIds);
                }
            });
        }
        if ($selectedCategory !== 'all' && !empty($selectedCategory)) {
            $qQuery->where('questions.category', $selectedCategory);
        }
        if ($selectedChapter !== 'all' && !empty($selectedChapter)) {
            $qQuery->where('questions.chapter', $selectedChapter);
        }
        if ($selectedTopicId !== 'all' && !empty($selectedTopicId)) {
            $qQuery->where('questions.topic_id', (int) $selectedTopicId);
        }

        $questions       = $qQuery->orderBy('questions.tryout_id')->orderBy('questions.question_number')->orderBy('questions.id')->get();
        $allOptions      = DB::table('question_options')->orderBy('option_label')->get()->groupBy('question_id');
        $tryoutMap       = $tryouts->keyBy('id');
        $pivotByQuestion = DB::table('tryout_questions')->get()->groupBy('question_id');

        foreach ($questions as $q) {
            $q->options    = $allOptions->get($q->id, collect())->values();
            $assignedCodes = [];
            if ($q->tryout_id && isset($tryoutMap[$q->tryout_id])) {
                $assignedCodes[] = $tryoutMap[$q->tryout_id]->code;
            }
            if (isset($pivotByQuestion[$q->id])) {
                foreach ($pivotByQuestion[$q->id] as $pv) {
                    if (isset($tryoutMap[$pv->tryout_id]) && !in_array($tryoutMap[$pv->tryout_id]->code, $assignedCodes)) {
                        $assignedCodes[] = $tryoutMap[$pv->tryout_id]->code;
                    }
                }
            }
            $q->tryout_code = !empty($assignedCodes) ? implode(', ', $assignedCodes) : 'BANK UMUM';
        }

        if ($selectedTryoutId !== 'all' && is_numeric($selectedTryoutId)) {
            $maxPivot  = DB::table('tryout_questions')->where('tryout_id', (int) $selectedTryoutId)->max('question_number');
            $maxDirect = DB::table('questions')->where('tryout_id', (int) $selectedTryoutId)->max('question_number');
            $nextQuestionNumber = max((int) $maxPivot, (int) $maxDirect) + 1;
        } else {
            $nextQuestionNumber = ((int) DB::table('questions')->max('question_number')) + 1;
        }

        $chapterList = DB::table('questions')->select('chapter')->whereNotNull('chapter')->where('chapter', '!=', '')->distinct()->pluck('chapter');

        return view('admin.pages.questions', array_merge($frame, [
            'tryouts'            => $tryouts,
            'topics'             => $topics,
            'questions'          => $questions,
            'chapterList'        => $chapterList,
            'selectedTryoutId'   => $selectedTryoutId,
            'selectedCategory'   => $selectedCategory,
            'selectedChapter'    => $selectedChapter,
            'selectedTopicId'    => $selectedTopicId,
            'nextQuestionNumber' => $nextQuestionNumber,
        ]));
    }

    // =========================================================================
    // HALAMAN 4: VIDEO MATERI & MODUL PDF
    // =========================================================================
    public function materials()
    {
        $frame     = $this->getFrameData();
        $materials = DB::table('materials')
            ->leftJoin('topics', 'materials.topic_id', '=', 'topics.id')
            ->leftJoin('users', 'materials.instructor_id', '=', 'users.id')
            ->select('materials.*', 'topics.name as topic_name', 'users.name as instructor_name')
            ->orderBy('materials.id')
            ->get();

        $topics      = DB::table('topics')->orderBy('category')->orderBy('chapter')->get();
        $instructors = DB::table('users')->whereIn('role', ['instructor', 'admin'])->orderBy('name')->get();

        return view('admin.pages.materials', array_merge($frame, [
            'materials'   => $materials,
            'topics'      => $topics,
            'instructors' => $instructors,
        ]));
    }

    // =========================================================================
    // HALAMAN 5: PAKET BELAJAR & BUNDLING
    // =========================================================================
    public function packages()
    {
        $frame          = $this->getFrameData();
        $packages       = DB::table('packages')->orderBy('sort_order')->get();
        $tryouts        = $this->getEnrichedTryouts();
        $materials      = DB::table('materials')->orderBy('id')->get();
        $mentors        = DB::table('users')->where('role', 'instructor')->orderBy('name')->get();
        $packageItems   = DB::table('package_items')->get()->groupBy('package_id');
        $tryoutMap      = $tryouts->keyBy('id');
        $materialsKeyed = $materials->keyBy('id');
        $mentorsKeyed   = $mentors->keyBy('id');

        foreach ($packages as $pkg) {
            $items           = $packageItems->get($pkg->id, collect());
            $pkg->tryout_ids = $items->where('item_type', 'tryout')->pluck('item_id')->values()->toArray();
            $pkg->video_ids  = $items->where('item_type', 'video')->pluck('item_id')->values()->toArray();
            $pkg->pdf_ids    = $items->whereIn('item_type', ['pdf', 'material'])->pluck('item_id')->values()->toArray();
            $pkg->mentor_ids = $items->where('item_type', 'private_1on1')->pluck('item_id')->values()->toArray();

            $pkg->bundled_tryouts = collect($pkg->tryout_ids)->map(fn($id) => isset($tryoutMap[$id]) ? "[{$tryoutMap[$id]->code}] {$tryoutMap[$id]->title}" : null)->filter()->values()->toArray();
            $pkg->bundled_videos  = collect($pkg->video_ids)->map(fn($id) => $materialsKeyed[$id]->title ?? null)->filter()->values()->toArray();
            $pkg->bundled_pdfs    = collect($pkg->pdf_ids)->map(fn($id) => $materialsKeyed[$id]->title ?? null)->filter()->values()->toArray();
            $pkg->bundled_mentors = collect($pkg->mentor_ids)->map(fn($id) => $mentorsKeyed[$id]->name ?? null)->filter()->values()->toArray();
        }

        return view('admin.pages.packages', array_merge($frame, [
            'packages'  => $packages,
            'tryouts'   => $tryouts,
            'materials' => $materials,
            'mentors'   => $mentors,
        ]));
    }

    // =========================================================================
    // HALAMAN 6: KURIKULUM (PROGRAM, MATA UJI, BAB & SUB-BAB)
    // =========================================================================
    public function curriculum()
    {
        $frame    = $this->getFrameData();
        $programs = DB::table('programs')->orderBy('sort_order')->get();
        $subjects = DB::table('subjects')
            ->leftJoin('programs', 'subjects.program_id', '=', 'programs.id')
            ->select('subjects.*', 'programs.name as program_name')
            ->orderBy('subjects.id')
            ->get();
        $topics = DB::table('topics')
            ->leftJoin('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->select('topics.*', 'subjects.name as subject_name', 'subjects.code as subject_code')
            ->orderBy('topics.category')
            ->orderBy('topics.chapter')
            ->get();

        return view('admin.pages.curriculum', array_merge($frame, [
            'programs' => $programs,
            'subjects' => $subjects,
            'topics'   => $topics,
        ]));
    }

    // =========================================================================
    // HALAMAN 7: CMS BERANDA
    // =========================================================================
    public function cms()
    {
        $frame           = $this->getFrameData();
        $siteSettings    = DB::table('site_settings')->orderBy('group')->orderBy('sort_order')->get();
        $landingMenus    = DB::table('landing_menus')->orderBy('location')->orderBy('sort_order')->get();
        $landingFeatures = DB::table('landing_features')->orderBy('sort_order')->get();

        return view('admin.pages.cms', array_merge($frame, [
            'siteSettings'    => $siteSettings,
            'landingMenus'    => $landingMenus,
            'landingFeatures' => $landingFeatures,
        ]));
    }

    // =========================================================================
    // HALAMAN 8: MANAJEMEN PENGGUNA
    // =========================================================================
    public function users()
    {
        $frame = $this->getFrameData();
        $users = DB::table('users')->orderBy('id')->get();

        return view('admin.pages.users', array_merge($frame, [
            'users' => $users,
        ]));
    }

    // =========================================================================
    // HALAMAN 9: TRANSAKSI & HAK AKSES
    // =========================================================================
    public function transactions()
    {
        $frame        = $this->getFrameData();
        $transactions = DB::table('transactions')
            ->leftJoin('users', 'transactions.user_id', '=', 'users.id')
            ->leftJoin('packages', 'transactions.package_id', '=', 'packages.id')
            ->select('transactions.*', 'users.name as user_name', 'packages.name as package_name')
            ->orderByDesc('transactions.id')
            ->get();

        $userAccesses = DB::table('user_accesses')
            ->leftJoin('users', 'user_accesses.user_id', '=', 'users.id')
            ->leftJoin('packages', 'user_accesses.package_id', '=', 'packages.id')
            ->select('user_accesses.*', 'users.name as user_name', 'packages.name as package_name')
            ->orderByDesc('user_accesses.id')
            ->get();

        $users    = DB::table('users')->orderBy('name')->get();
        $packages = DB::table('packages')->orderBy('sort_order')->get();

        return view('admin.pages.transactions', array_merge($frame, [
            'transactions' => $transactions,
            'userAccesses' => $userAccesses,
            'users'        => $users,
            'packages'     => $packages,
        ]));
    }

    // =========================================================================
    // HALAMAN 10: HASIL & RAPOR DIAGNOSTIK
    // =========================================================================
    public function results()
    {
        $frame       = $this->getFrameData();
        $diagnostics = DB::table('competency_diagnostics')
            ->leftJoin('users', 'competency_diagnostics.user_id', '=', 'users.id')
            ->leftJoin('topics', 'competency_diagnostics.topic_id', '=', 'topics.id')
            ->select('competency_diagnostics.*', 'users.name as user_name', 'topics.name as topic_name')
            ->orderByDesc('competency_diagnostics.id')
            ->get();

        $users  = DB::table('users')->orderBy('name')->get();
        $topics = DB::table('topics')->orderBy('category')->orderBy('chapter')->get();

        return view('admin.pages.results', array_merge($frame, [
            'diagnostics' => $diagnostics,
            'users'       => $users,
            'topics'      => $topics,
        ]));
    }

    // =========================================================================
    // HALAMAN 11: REKAP LOG AKTIVITAS USER & ERROR AKSES SEMUA FITUR
    // =========================================================================
    public function activityLogs(Request $request)
    {
        $frame = $this->getFrameData();

        $activeSubtab = $request->query('log_subtab', 'activities');
        $logModule    = $request->query('log_module', 'all');
        $logUserId    = $request->query('log_user_id', 'all');
        $logDateFrom  = $request->query('log_date_from', '');
        $logDateTo    = $request->query('log_date_to', '');
        $errFeature   = $request->query('err_feature', 'all');
        $errType      = $request->query('err_type', 'all');
        $errStatus    = $request->query('err_status', 'all');

        // 1. Log Aktivitas User (200 terbaru sesuai filter)
        $actQuery = DB::table('user_activity_logs')
            ->leftJoin('users', 'user_activity_logs.user_id', '=', 'users.id')
            ->select(
                'user_activity_logs.*',
                'users.name as user_name',
                'users.email as user_email'
            );

        if ($logModule !== 'all' && $logModule !== '') {
            $actQuery->where('user_activity_logs.module', $logModule);
        }
        if ($logUserId !== 'all' && is_numeric($logUserId)) {
            $actQuery->where('user_activity_logs.user_id', (int) $logUserId);
        }
        if ($logDateFrom !== '') {
            $actQuery->whereDate('user_activity_logs.created_at', '>=', $logDateFrom);
        }
        if ($logDateTo !== '') {
            $actQuery->whereDate('user_activity_logs.created_at', '<=', $logDateTo);
        }

        $activityLogs = $actQuery->orderByDesc('user_activity_logs.id')->limit(200)->get();

        // 2. Log Error Akses Fitur (200 terbaru sesuai filter)
        $errQuery = DB::table('access_error_logs')
            ->leftJoin('users', 'access_error_logs.user_id', '=', 'users.id')
            ->leftJoin('users as resolvers', 'access_error_logs.resolved_by', '=', 'resolvers.id')
            ->select(
                'access_error_logs.*',
                'users.name as user_name',
                'users.email as user_email',
                'resolvers.name as resolver_name'
            );

        if ($errFeature !== 'all' && $errFeature !== '') {
            $errQuery->where('access_error_logs.feature_module', $errFeature);
        }
        if ($errType !== 'all' && $errType !== '') {
            $errQuery->where('access_error_logs.error_type', $errType);
        }
        if ($errStatus === 'open') {
            $errQuery->where('access_error_logs.is_resolved', 0);
        } elseif ($errStatus === 'resolved') {
            $errQuery->where('access_error_logs.is_resolved', 1);
        }
        if ($logDateFrom !== '') {
            $errQuery->whereDate('access_error_logs.created_at', '>=', $logDateFrom);
        }
        if ($logDateTo !== '') {
            $errQuery->whereDate('access_error_logs.created_at', '<=', $logDateTo);
        }

        $errorLogs = $errQuery->orderByDesc('access_error_logs.id')->limit(200)->get();

        // 3. Rekap Statistik Hari Ini & Keseluruhan
        $today = Carbon::today();
        $activitySummary = [
            'total_activities'  => DB::table('user_activity_logs')->count(),
            'today_activities'  => DB::table('user_activity_logs')->whereDate('created_at', $today)->count(),
            'today_logins'      => DB::table('user_activity_logs')->whereIn('action', ['login_google', 'login_manual'])->whereDate('created_at', $today)->count(),
            'today_tryouts'     => DB::table('user_activity_logs')->whereIn('action', ['tryout_started', 'tryout_submitted'])->whereDate('created_at', $today)->count(),
            'today_checkouts'   => DB::table('user_activity_logs')->whereIn('action', ['checkout_package', 'payment_verified', 'payment_manual_activated'])->whereDate('created_at', $today)->count(),
            'total_errors'      => DB::table('access_error_logs')->count(),
            'unresolved_errors' => DB::table('access_error_logs')->where('is_resolved', 0)->count(),
            'today_errors'      => DB::table('access_error_logs')->whereDate('created_at', $today)->count(),
        ];

        // 4. Rekap Aktivitas per Modul
        $activityRecapByModule = DB::table('user_activity_logs')
            ->select(
                'module',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today_total')
            )
            ->groupBy('module')
            ->orderByDesc('total')
            ->get();

        // 5. Rekap Error Akses per Fitur
        $errorRecapByFeature = DB::table('access_error_logs')
            ->select(
                'feature_module',
                DB::raw('COUNT(*) as total_errors'),
                DB::raw('SUM(CASE WHEN is_resolved = 0 THEN 1 ELSE 0 END) as open_errors'),
                DB::raw('SUM(CASE WHEN http_status = 403 THEN 1 ELSE 0 END) as count_403'),
                DB::raw('SUM(CASE WHEN http_status = 404 THEN 1 ELSE 0 END) as count_404'),
                DB::raw('SUM(CASE WHEN http_status >= 500 THEN 1 ELSE 0 END) as count_500'),
                DB::raw('MAX(created_at) as last_error_at')
            )
            ->groupBy('feature_module')
            ->orderByDesc('open_errors')
            ->orderByDesc('total_errors')
            ->get();

        $users = DB::table('users')->orderBy('name')->get(['id', 'name', 'email', 'role']);

        return view('admin.pages.activity-logs', array_merge($frame, [
            'activeSubtab'          => $activeSubtab,
            'activitySummary'       => $activitySummary,
            'activityLogs'          => $activityLogs,
            'errorLogs'             => $errorLogs,
            'activityRecapByModule' => $activityRecapByModule,
            'errorRecapByFeature'   => $errorRecapByFeature,
            'users'                 => $users,
            'logFilters'            => [
                'log_module'    => $logModule,
                'log_user_id'   => $logUserId,
                'log_date_from' => $logDateFrom,
                'log_date_to'   => $logDateTo,
                'err_feature'   => $errFeature,
                'err_type'      => $errType,
                'err_status'    => $errStatus,
            ],
        ]));
    }

    public function toggleResolveError(Request $request, $id)
    {
        $admin = $this->checkAdmin();
        $err   = DB::table('access_error_logs')->where('id', (int) $id)->first();

        if (!$err) {
            return back()->with('error', 'Data log error tidak ditemukan.');
        }

        $newStatus = $err->is_resolved ? 0 : 1;
        DB::table('access_error_logs')->where('id', $err->id)->update([
            'is_resolved' => $newStatus,
            'resolved_by' => $newStatus ? $admin->id : null,
            'resolved_at' => $newStatus ? now() : null,
        ]);

        ActivityLogger::log(
            module: 'admin',
            action: $newStatus ? 'resolve_error_log' : 'reopen_error_log',
            description: ($newStatus ? 'Menandai selesai' : 'Membuka kembali') . " log error #{$err->id} ({$err->feature_module} - HTTP {$err->http_status}).",
            subjectType: 'access_error_logs',
            subjectId: (int) $err->id
        );

        return redirect()->route('admin.logs.index', ['log_subtab' => 'errors'])
            ->with('success', 'Status penanganan error berhasil diperbarui.');
    }

    public function exportLogs(string $type)
    {
        $this->checkAdmin();

        $filename = $type === 'errors'
            ? 'rekap-error-akses-' . date('Ymd-His') . '.csv'
            : 'rekap-aktivitas-user-' . date('Ymd-His') . '.csv';

        ActivityLogger::log(
            module: 'admin',
            action: 'export_logs',
            description: "Admin mengunduh file export CSV log ({$type}).",
            metadata: ['export_type' => $type, 'filename' => $filename]
        );

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($type) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            if ($type === 'errors') {
                fputcsv($out, ['ID', 'Waktu', 'User', 'Role', 'Fitur', 'Tipe Error', 'HTTP', 'Kode', 'Pesan Error', 'URL', 'IP', 'Status']);
                $rows = DB::table('access_error_logs')
                    ->leftJoin('users', 'access_error_logs.user_id', '=', 'users.id')
                    ->select('access_error_logs.*', 'users.name as user_name')
                    ->orderByDesc('access_error_logs.id')
                    ->limit(2000)
                    ->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id, $r->created_at, $r->user_name ?? 'Guest', $r->user_role,
                        $r->feature_module, $r->error_type, $r->http_status, $r->error_code,
                        $r->error_message, $r->url, $r->ip_address,
                        $r->is_resolved ? 'Resolved' : 'Open',
                    ]);
                }
            } else {
                fputcsv($out, ['ID', 'Waktu', 'User', 'Role', 'Modul', 'Aksi', 'Deskripsi', 'Method', 'HTTP', 'Durasi (ms)', 'URL', 'IP']);
                $rows = DB::table('user_activity_logs')
                    ->leftJoin('users', 'user_activity_logs.user_id', '=', 'users.id')
                    ->select('user_activity_logs.*', 'users.name as user_name')
                    ->orderByDesc('user_activity_logs.id')
                    ->limit(2000)
                    ->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id, $r->created_at, $r->user_name ?? 'Guest', $r->user_role,
                        $r->module, $r->action, $r->description, $r->http_method,
                        $r->status_code, $r->duration_ms, $r->url, $r->ip_address,
                    ]);
                }
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function pruneLogs(Request $request)
    {
        $this->checkAdmin();
        $days   = max(7, (int) $request->input('days', 30));
        $cutoff = now()->subDays($days);

        $deletedAct = DB::table('user_activity_logs')->where('created_at', '<', $cutoff)->delete();
        $deletedErr = DB::table('access_error_logs')->where('is_resolved', 1)->where('created_at', '<', $cutoff)->delete();

        ActivityLogger::log(
            module: 'admin',
            action: 'prune_logs',
            description: "Membersihkan log lama (>{$days} hari): {$deletedAct} log aktivitas & {$deletedErr} log error resolved dihapus.",
            metadata: ['days' => $days, 'deleted_activities' => $deletedAct, 'deleted_errors' => $deletedErr]
        );

        return redirect()->route('admin.logs.index')
            ->with('success', "Berhasil membersihkan {$deletedAct} log aktivitas dan {$deletedErr} error terselesaikan (> {$days} hari).");
    }

    // =========================================================================
    // CRUD HANDLERS (SIMPAN / UPDATE)
    // =========================================================================
    public function saveTryout(Request $request)
    {
        $this->checkAdmin();

        $request->validate([
            'code'             => 'required|string|max:50',
            'title'            => 'required|string|max:255',
            'duration_minutes' => 'required|integer|min:1',
        ]);

        DB::beginTransaction();
        try {
            $id             = $request->input('id');
            $ruleCategories = $request->input('rule_category', []);
            $rulePools      = $request->input('rule_pool', []);
            $ruleQuotas     = $request->input('rule_quota', []);
            $rulePgs        = $request->input('rule_pg', []);
            $ruleSorts      = $request->input('rule_sort', []);
            $ruleRandoms    = $request->input('rule_random', []);

            $calculatedPool    = 0;
            $calculatedDisplay = 0;
            $validRules        = [];

            foreach ($ruleCategories as $idx => $cat) {
                $catClean = strtoupper(trim((string) $cat));
                if ($catClean === '') continue;

                $pool  = (int) ($rulePools[$idx] ?? 0);
                $quota = (int) ($ruleQuotas[$idx] ?? 0);
                $pg    = (int) ($rulePgs[$idx] ?? 0);
                $sort  = (int) ($ruleSorts[$idx] ?? ($idx + 1));
                $rand  = isset($ruleRandoms[$idx]) ? (int) $ruleRandoms[$idx] : 1;

                $calculatedPool    += $pool;
                $calculatedDisplay += $quota;
                $validRules[] = [
                    'category'             => $catClean,
                    'available_pool_count' => $pool,
                    'display_quota'        => $quota,
                    'passing_grade'        => $pg,
                    'sort_order'           => $sort,
                    'is_randomized'        => $rand ? 1 : 0,
                ];
            }

            $data = [
                'program_id'                 => $request->input('program_id'),
                'title'                      => $request->input('title'),
                'code'                       => strtoupper(trim($request->input('code'))),
                'type'                       => $request->input('type', 'full_skd'),
                'duration_minutes'           => (int) $request->input('duration_minutes', 60),
                'total_pool_questions'       => $calculatedPool > 0 ? $calculatedPool : (int) $request->input('total_pool_questions', 20),
                'total_questions'            => $calculatedDisplay > 0 ? $calculatedDisplay : (int) $request->input('total_questions', 20),
                'is_randomized_per_category' => $request->has('is_randomized_per_category') ? 1 : 0,
                'instruction'                => $request->input('instruction'),
                'is_active'                  => $request->has('is_active') ? 1 : 0,
                'updated_at'                 => now(),
            ];

            if ($id) {
                DB::table('tryouts')->where('id', $id)->update($data);
                $tryoutId = (int) $id;
            } else {
                $data['created_at'] = now();
                $tryoutId = DB::table('tryouts')->insertGetId($data);
            }

            DB::table('tryout_category_rules')->where('tryout_id', $tryoutId)->delete();
            $categorySortMap = [];
            foreach ($validRules as $r) {
                $categorySortMap[$r['category']] = $r['sort_order'];
                DB::table('tryout_category_rules')->insert(array_merge($r, [
                    'tryout_id'  => $tryoutId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
            }

            if ($request->has('sync_pool_questions')) {
                $selectedQuestionIds = $request->input('pool_question_ids', []);
                DB::table('tryout_questions')->where('tryout_id', $tryoutId)->delete();

                if (!empty($selectedQuestionIds)) {
                    $qRows = DB::table('questions')->whereIn('id', $selectedQuestionIds)->get()->keyBy('id');
                    $num   = 1;
                    foreach ($selectedQuestionIds as $qid) {
                        if (!isset($qRows[$qid])) continue;
                        $qObj     = $qRows[$qid];
                        $catName  = strtoupper($qObj->category ?: 'TIU');
                        $catOrder = $categorySortMap[$catName] ?? match ($catName) {
                            'TWK' => 1, 'TIU' => 2, 'TKP' => 3, 'MTK' => 4, default => 5,
                        };
                        DB::table('tryout_questions')->insert([
                            'tryout_id'           => $tryoutId,
                            'question_id'         => $qObj->id,
                            'category'            => $catName,
                            'category_sort_order' => $catOrder,
                            'question_number'     => $num++,
                            'created_at'          => now(),
                            'updated_at'          => now(),
                        ]);
                    }

                    $actualCounts = DB::table('tryout_questions')->select('category', DB::raw('count(*) as total'))
                        ->where('tryout_id', $tryoutId)->groupBy('category')->pluck('total', 'category');
                    foreach ($actualCounts as $catKey => $cnt) {
                        DB::table('tryout_category_rules')->where('tryout_id', $tryoutId)->where('category', $catKey)
                            ->update(['available_pool_count' => $cnt]);
                    }
                    $newTotalPool = DB::table('tryout_questions')->where('tryout_id', $tryoutId)->count();
                    if ($newTotalPool > 0) {
                        DB::table('tryouts')->where('id', $tryoutId)->update(['total_pool_questions' => $newTotalPool]);
                    }
                }
            }

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: $id ? 'update_tryout' : 'create_tryout',
                description: ($id ? 'Memperbarui' : 'Menambahkan') . " Master Tryout [{$data['code']}] {$data['title']}.",
                subjectType: 'tryouts',
                subjectId: $tryoutId,
                metadata: ['code' => $data['code'], 'total_questions' => $data['total_questions']]
            );

            return redirect()->route('admin.tryouts.index')->with('success', 'Master Tryout, Aturan Kuota & Kolam Soal berhasil disimpan!');
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menyimpan Master Tryout: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_SAVE_TRYOUT_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menyimpan Tryout: ' . $e->getMessage());
        }
    }

    public function saveQuestion(Request $request)
    {
        $this->checkAdmin();

        $request->validate([
            'topic_id'        => 'required|integer',
            'question_number' => 'required|integer|min:1',
            'question_text'   => 'required|string',
        ]);

        DB::beginTransaction();
        try {
            $id         = $request->input('id');
            $topic      = DB::table('topics')->where('id', $request->input('topic_id'))->first();
            $category   = strtoupper(trim($request->input('category') ?: ($topic->category ?? 'TIU')));
            $chapter    = trim($request->input('chapter') ?: ($topic->chapter ?? 'Kemampuan Umum'));
            $subChapter = trim($request->input('sub_chapter') ?: ($topic->name ?? 'Sub Bab Umum'));
            $tryoutId   = $request->filled('tryout_id') ? (int) $request->input('tryout_id') : null;

            $qData = [
                'tryout_id'            => $tryoutId,
                'topic_id'             => (int) $request->input('topic_id'),
                'category'             => $category,
                'chapter'              => $chapter,
                'sub_chapter'          => $subChapter,
                'question_number'      => (int) $request->input('question_number', 1),
                'question_text'        => $request->input('question_text'),
                'question_image'       => $request->input('question_image') ?: null,
                'ideal_time_seconds'   => (int) $request->input('ideal_time_seconds', 50),
                'discussion_text'      => $request->input('discussion_text') ?: null,
                'discussion_image'     => $request->input('discussion_image') ?: null,
                'discussion_video_url' => $request->input('discussion_video_url') ?: null,
                'updated_at'           => now(),
            ];

            if ($id) {
                DB::table('questions')->where('id', $id)->update($qData);
                $questionId = (int) $id;
            } else {
                $qData['created_at'] = now();
                $questionId = DB::table('questions')->insertGetId($qData);
            }

            foreach (['A', 'B', 'C', 'D', 'E'] as $lbl) {
                $existingOpt = DB::table('question_options')->where('question_id', $questionId)->where('option_label', $lbl)->first();
                $optPayload  = [
                    'option_text'  => $request->input("option_text_{$lbl}") ?? 'Opsi ' . $lbl,
                    'option_image' => $request->input("option_image_{$lbl}") ?: null,
                    'score_weight' => max(0, min(5, (int) $request->input("score_weight_{$lbl}", 0))),
                    'updated_at'   => now(),
                ];

                if ($existingOpt) {
                    DB::table('question_options')->where('id', $existingOpt->id)->update($optPayload);
                } else {
                    DB::table('question_options')->insert(array_merge($optPayload, [
                        'question_id'  => $questionId,
                        'option_label' => $lbl,
                        'created_at'   => now(),
                    ]));
                }
            }

            if ($tryoutId) {
                $ruleSort     = DB::table('tryout_category_rules')->where('tryout_id', $tryoutId)->where('category', $category)->value('sort_order');
                $catSortOrder = $ruleSort ?? match ($category) {
                    'TWK' => 1, 'TIU' => 2, 'TKP' => 3, 'MTK' => 4, default => 5,
                };
                $existsPivot = DB::table('tryout_questions')->where('tryout_id', $tryoutId)->where('question_id', $questionId)->first();
                if ($existsPivot) {
                    DB::table('tryout_questions')->where('id', $existsPivot->id)->update([
                        'category'            => $category,
                        'category_sort_order' => $catSortOrder,
                        'question_number'     => (int) $request->input('question_number', 1),
                        'updated_at'          => now(),
                    ]);
                } else {
                    DB::table('tryout_questions')->insert([
                        'tryout_id'           => $tryoutId,
                        'question_id'         => $questionId,
                        'category'            => $category,
                        'category_sort_order' => $catSortOrder,
                        'question_number'     => (int) $request->input('question_number', 1),
                        'created_at'          => now(),
                        'updated_at'          => now(),
                    ]);
                }

                $poolCount = DB::table('tryout_questions')->where('tryout_id', $tryoutId)->count();
                DB::table('tryouts')->where('id', $tryoutId)->update(['total_pool_questions' => $poolCount]);

                $catPoolCount = DB::table('tryout_questions')->where('tryout_id', $tryoutId)->where('category', $category)->count();
                DB::table('tryout_category_rules')->where('tryout_id', $tryoutId)->where('category', $category)->update(['available_pool_count' => $catPoolCount]);
            }

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: $id ? 'update_question' : 'create_question',
                description: ($id ? 'Memperbarui' : 'Menambahkan') . " butir soal #{$questionId} (Kategori: {$category}, No: {$qData['question_number']}).",
                subjectType: 'questions',
                subjectId: $questionId,
                metadata: ['tryout_id' => $tryoutId, 'category' => $category]
            );

            return back()->with('success', 'Butir soal, gambar & opsi jawaban A–E berhasil disimpan!');
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menyimpan soal di Bank Soal Admin: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_SAVE_QUESTION_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menyimpan soal: ' . $e->getMessage());
        }
    }

    public function saveMaterial(Request $request)
    {
        $this->checkAdmin();

        $request->validate(['topic_id' => 'required|integer', 'title' => 'required|string|max:255', 'content_url' => 'required|string']);
        $id    = $request->input('id');
        $topic = DB::table('topics')->where('id', $request->input('topic_id'))->first();

        $data = [
            'topic_id'        => (int) $request->input('topic_id'),
            'instructor_id'   => $request->input('instructor_id') ?: null,
            'category'        => strtoupper(trim($request->input('category') ?: ($topic->category ?? 'TIU'))),
            'chapter'         => trim($request->input('chapter') ?: ($topic->chapter ?? 'Kemampuan Umum')),
            'sub_chapter'     => trim($request->input('sub_chapter') ?: ($topic->name ?? 'Sub Bab')),
            'title'           => $request->input('title'),
            'type'            => $request->input('type', 'video'),
            'content_url'     => $request->input('content_url'),
            'duration'        => (int) $request->input('duration', 600),
            'is_free_preview' => $request->has('is_free_preview') ? 1 : 0,
            'updated_at'      => now(),
        ];

        if ($id) {
            DB::table('materials')->where('id', $id)->update($data);
            $matId = (int) $id;
        } else {
            $data['created_at'] = now();
            $matId = DB::table('materials')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_material' : 'create_material',
            description: ($id ? 'Memperbarui' : 'Menambahkan') . " materi ({$data['type']}): {$data['title']}.",
            subjectType: 'materials',
            subjectId: $matId
        );

        return redirect()->route('admin.materials.index')->with('success', 'Materi pembelajaran berhasil disimpan!');
    }

    public function savePackage(Request $request)
    {
        $this->checkAdmin();

        $request->validate(['name' => 'required|string|max:255', 'price' => 'required|numeric|min:0']);

        DB::beginTransaction();
        try {
            $id            = $request->input('id');
            $featuresLines = array_values(array_filter(array_map('trim', explode("\n", (string) $request->input('features_text', '')))));

            $data = [
                'name'                   => $request->input('name'),
                'slug'                   => Str::slug($request->input('name')) . '-' . Str::lower(Str::random(4)),
                'type'                   => $request->input('type', 'bundling'),
                'badge_text'             => $request->input('badge_text'),
                'short_description'      => $request->input('short_description'),
                'features'               => json_encode($featuresLines),
                'private_sessions_count' => (int) $request->input('private_sessions_count', 0),
                'price'                  => (int) $request->input('price', 0),
                'discount_price'         => $request->filled('discount_price') ? (int) $request->input('discount_price') : null,
                'active_period_days'     => (int) $request->input('active_period_days', 365),
                'is_featured'            => $request->has('is_featured') ? 1 : 0,
                'show_on_homepage'       => $request->has('show_on_homepage') ? 1 : 0,
                'sort_order'             => (int) $request->input('sort_order', 1),
                'updated_at'             => now(),
            ];

            if ($id) {
                unset($data['slug']);
                DB::table('packages')->where('id', $id)->update($data);
                $packageId = (int) $id;
            } else {
                $data['created_at'] = now();
                $packageId = DB::table('packages')->insertGetId($data);
            }

            DB::table('package_items')->where('package_id', $packageId)->delete();

            foreach ($request->input('tryout_ids', []) as $tid) {
                DB::table('package_items')->insert(['package_id' => $packageId, 'item_type' => 'tryout', 'item_id' => (int) $tid, 'custom_note' => 'Akses Tryout CAT', 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($request->input('video_ids', []) as $vid) {
                DB::table('package_items')->insert(['package_id' => $packageId, 'item_type' => 'video', 'item_id' => (int) $vid, 'custom_note' => 'Video Pembelajaran', 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($request->input('pdf_ids', []) as $pid) {
                DB::table('package_items')->insert(['package_id' => $packageId, 'item_type' => 'pdf', 'item_id' => (int) $pid, 'custom_note' => 'Modul PDF', 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($request->input('mentor_ids', []) as $mid) {
                DB::table('package_items')->insert(['package_id' => $packageId, 'item_type' => 'private_1on1', 'item_id' => (int) $mid, 'custom_note' => $data['private_sessions_count'] . 'x Sesi Private 1-on-1', 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: $id ? 'update_package' : 'create_package',
                description: ($id ? 'Memperbarui' : 'Menambahkan') . " Paket Belajar: {$data['name']} (Rp" . number_format($data['price'], 0, ',', '.') . ").",
                subjectType: 'packages',
                subjectId: $packageId
            );

            return redirect()->route('admin.packages.index')->with('success', 'Paket Belajar & Isi Bundling berhasil disimpan!');
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menyimpan Paket Belajar: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_SAVE_PACKAGE_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menyimpan paket: ' . $e->getMessage());
        }
    }

    public function saveProgram(Request $request)
    {
        $this->checkAdmin();

        $id   = $request->input('id');
        $data = [
            'name'              => $request->input('name'),
            'slug'              => Str::slug($request->input('name')),
            'badge_text'        => $request->input('badge_text'),
            'description'       => $request->input('description'),
            'custom_stat_label' => $request->input('custom_stat_label'),
            'show_on_homepage'  => $request->has('show_on_homepage') ? 1 : 0,
            'sort_order'        => (int) $request->input('sort_order', 1),
            'updated_at'        => now(),
        ];
        if ($id) {
            DB::table('programs')->where('id', $id)->update($data);
            $progId = (int) $id;
        } else {
            $data['created_at'] = now();
            $progId = DB::table('programs')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_program' : 'create_program',
            description: ($id ? 'Memperbarui' : 'Menambahkan') . " Program: {$data['name']}.",
            subjectType: 'programs',
            subjectId: $progId
        );

        return redirect()->route('admin.curriculum.index')->with('success', 'Program berhasil disimpan!');
    }

    public function saveSubject(Request $request)
    {
        $this->checkAdmin();

        $id   = $request->input('id');
        $data = [
            'program_id'    => (int) $request->input('program_id'),
            'name'          => $request->input('name'),
            'code'          => strtoupper(trim($request->input('code', 'TIU'))),
            'passing_grade' => (int) $request->input('passing_grade', 65),
            'is_displayed'  => $request->has('is_displayed') ? 1 : 0,
            'updated_at'    => now(),
        ];
        if ($id) {
            DB::table('subjects')->where('id', $id)->update($data);
            $subjId = (int) $id;
        } else {
            $data['created_at'] = now();
            $subjId = DB::table('subjects')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_subject' : 'create_subject',
            description: ($id ? 'Memperbarui' : 'Menambahkan') . " Mata Uji: [{$data['code']}] {$data['name']}.",
            subjectType: 'subjects',
            subjectId: $subjId
        );

        return redirect()->route('admin.curriculum.index')->with('success', 'Mata Uji berhasil disimpan!');
    }

    public function saveTopic(Request $request)
    {
        $this->checkAdmin();

        $id      = $request->input('id');
        $subject = DB::table('subjects')->where('id', $request->input('subject_id'))->first();
        $data    = [
            'subject_id'  => (int) $request->input('subject_id'),
            'category'    => strtoupper(trim($request->input('category') ?: ($subject->code ?? 'TIU'))),
            'chapter'     => trim($request->input('chapter', 'Kemampuan Umum')),
            'name'        => trim($request->input('name')),
            'description' => $request->input('description'),
            'updated_at'  => now(),
        ];
        if ($id) {
            DB::table('topics')->where('id', $id)->update($data);
            $topicId = (int) $id;
        } else {
            $data['created_at'] = now();
            $topicId = DB::table('topics')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_topic' : 'create_topic',
            description: ($id ? 'Memperbarui' : 'Menambahkan') . " Topik: {$data['name']} ({$data['category']}).",
            subjectType: 'topics',
            subjectId: $topicId
        );

        return redirect()->route('admin.curriculum.index')->with('success', 'Bab & Sub-Bab berhasil disimpan!');
    }

    public function saveSetting(Request $request)
    {
        $this->checkAdmin();

        $id   = $request->input('id');
        $data = [
            'key'          => $request->input('key'),
            'group'        => $request->input('group', 'general'),
            'label'        => $request->input('label'),
            'type'         => $request->input('type', 'text'),
            'value'        => $request->input('value'),
            'is_displayed' => $request->has('is_displayed') ? 1 : 0,
            'sort_order'   => (int) $request->input('sort_order', 1),
            'updated_at'   => now(),
        ];
        if ($id) {
            DB::table('site_settings')->where('id', $id)->update($data);
            $setId = (int) $id;
        } else {
            $data['created_at'] = now();
            $setId = DB::table('site_settings')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_site_setting' : 'create_site_setting',
            description: ($id ? 'Memperbarui' : 'Menambahkan') . " Pengaturan Beranda: {$data['key']}.",
            subjectType: 'site_settings',
            subjectId: $setId
        );

        return redirect()->route('admin.cms.index')->with('success', 'Pengaturan Beranda berhasil disimpan!');
    }

    public function saveMenu(Request $request)
    {
        $this->checkAdmin();

        $id   = $request->input('id');
        $data = [
            'title'        => $request->input('title'),
            'url'          => $request->input('url'),
            'location'     => $request->input('location', 'navbar'),
            'is_displayed' => $request->has('is_displayed') ? 1 : 0,
            'sort_order'   => (int) $request->input('sort_order', 1),
            'updated_at'   => now(),
        ];
        if ($id) {
            DB::table('landing_menus')->where('id', $id)->update($data);
            $menuId = (int) $id;
        } else {
            $data['created_at'] = now();
            $menuId = DB::table('landing_menus')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_landing_menu' : 'create_landing_menu',
            description: ($id ? 'Memperbarui' : 'Menambahkan') . " Menu Navigasi: {$data['title']}.",
            subjectType: 'landing_menus',
            subjectId: $menuId
        );

        return redirect()->route('admin.cms.index')->with('success', 'Menu Navigasi berhasil disimpan!');
    }

    public function saveFeature(Request $request)
    {
        $this->checkAdmin();

        $id   = $request->input('id');
        $data = [
            'title'        => $request->input('title'),
            'description'  => $request->input('description'),
            'icon_key'     => $request->input('icon_key', 'chart'),
            'color_theme'  => $request->input('color_theme', 'blue'),
            'is_displayed' => $request->has('is_displayed') ? 1 : 0,
            'sort_order'   => (int) $request->input('sort_order', 1),
            'updated_at'   => now(),
        ];
        if ($id) {
            DB::table('landing_features')->where('id', $id)->update($data);
            $featId = (int) $id;
        } else {
            $data['created_at'] = now();
            $featId = DB::table('landing_features')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_landing_feature' : 'create_landing_feature',
            description: ($id ? 'Memperbarui' : 'Menambahkan') . " Fitur Unggulan: {$data['title']}.",
            subjectType: 'landing_features',
            subjectId: $featId
        );

        return redirect()->route('admin.cms.index')->with('success', 'Fitur Unggulan berhasil disimpan!');
    }

    public function saveUser(Request $request)
    {
        $this->checkAdmin();

        $id   = $request->input('id');
        $data = [
            'name'       => $request->input('name'),
            'email'      => $request->input('email'),
            'role'       => $request->input('role', 'student'),
            'updated_at' => now(),
        ];
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->input('password'));
        } elseif (!$id) {
            $data['password'] = Hash::make('password123');
        }
        if ($id) {
            DB::table('users')->where('id', $id)->update($data);
            $userId = (int) $id;
        } else {
            $data['created_at'] = now();
            $userId = DB::table('users')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_user' : 'create_user',
            description: ($id ? 'Memperbarui' : 'Menambahkan') . " akun pengguna {$data['name']} ({$data['email']} - role: {$data['role']}).",
            subjectType: 'users',
            subjectId: $userId
        );

        return redirect()->route('admin.users.index')->with('success', 'Data pengguna berhasil disimpan!');
    }

    public function saveTransaction(Request $request)
    {
        $this->checkAdmin();

        $id     = $request->input('id');
        $status = $request->input('payment_status', 'paid');
        $data   = [
            'user_id'        => (int) $request->input('user_id'),
            'package_id'     => (int) $request->input('package_id'),
            'total_amount'   => (int) $request->input('total_amount', 0),
            'payment_status' => $status,
            'paid_at'        => $status === 'paid' ? now() : null,
            'updated_at'     => now(),
        ];
        if ($id) {
            DB::table('transactions')->where('id', $id)->update($data);
            $trxId = (int) $id;
        } else {
            $data['invoice_code'] = 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(4));
            $data['created_at']   = now();
            $trxId = DB::table('transactions')->insertGetId($data);
        }
        if ($status === 'paid') {
            $pkg  = DB::table('packages')->where('id', $data['package_id'])->first();
            $days = $pkg->active_period_days ?? 365;
            DB::table('user_accesses')->updateOrInsert(
                ['user_id' => $data['user_id'], 'package_id' => $data['package_id']],
                ['expires_at' => now()->addDays($days), 'is_active' => 1, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        ActivityLogger::log(
            module: 'transaction',
            action: $id ? 'admin_update_transaction' : 'admin_create_transaction',
            description: "Admin menyimpan transaksi #{$trxId} (User #{$data['user_id']}, Paket #{$data['package_id']}, Status: {$status}).",
            subjectType: 'transactions',
            subjectId: $trxId,
            metadata: ['target_user_id' => $data['user_id'], 'package_id' => $data['package_id'], 'status' => $status, 'total_amount' => $data['total_amount']]
        );

        return redirect()->route('admin.transactions.index')->with('success', 'Transaksi berhasil disimpan!');
    }

    public function saveAccess(Request $request)
    {
        $this->checkAdmin();

        $id   = $request->input('id');
        $data = [
            'user_id'    => (int) $request->input('user_id'),
            'package_id' => (int) $request->input('package_id'),
            'expires_at' => $request->input('expires_at'),
            'is_active'  => 1,
            'updated_at' => now(),
        ];
        if ($id) {
            DB::table('user_accesses')->where('id', $id)->update($data);
            $accId = (int) $id;
        } else {
            $data['created_at'] = now();
            $accId = DB::table('user_accesses')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'package',
            action: $id ? 'admin_update_access' : 'admin_grant_access',
            description: "Admin mengatur hak akses Paket #{$data['package_id']} untuk User #{$data['user_id']} (Expired: {$data['expires_at']}).",
            subjectType: 'user_accesses',
            subjectId: $accId
        );

        return redirect()->route('admin.transactions.index')->with('success', 'Hak akses paket berhasil disimpan!');
    }

    public function saveDiagnostic(Request $request)
    {
        $this->checkAdmin();

        $id        = $request->input('id');
        $topic     = DB::table('topics')->where('id', $request->input('topic_id'))->first();
        $totalAns  = max(1, (int) $request->input('total_answered', 20));
        $totalCor  = (int) $request->input('total_correct', 15);
        $totalTime = (int) $request->input('total_time_seconds', 800);
        $acc       = round(($totalCor / $totalAns) * 100, 2);
        $avgTime   = round($totalTime / $totalAns, 2);

        $data = [
            'user_id'             => (int) $request->input('user_id'),
            'topic_id'            => (int) $request->input('topic_id'),
            'category'            => strtoupper(trim($request->input('category') ?: ($topic->category ?? 'TIU'))),
            'chapter'             => trim($request->input('chapter') ?: ($topic->chapter ?? 'Kemampuan Umum')),
            'sub_chapter'         => trim($request->input('sub_chapter') ?: ($topic->name ?? 'Sub Bab')),
            'total_answered'      => $totalAns,
            'total_correct'       => $totalCor,
            'total_time_seconds'  => $totalTime,
            'accuracy_percentage' => $acc,
            'avg_time_seconds'    => $avgTime,
            'status_label'        => $request->input('status_label') ?: ($acc >= 75 ? 'Unggul' : ($acc >= 50 ? 'Cukup' : 'Lemah')),
            'updated_at'          => now(),
        ];
        if ($id) {
            DB::table('competency_diagnostics')->where('id', $id)->update($data);
            $diagId = (int) $id;
        } else {
            $data['created_at'] = now();
            $diagId = DB::table('competency_diagnostics')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_diagnostic' : 'create_diagnostic',
            description: "Admin menyimpan Competency Diagnostic #{$diagId} untuk User #{$data['user_id']} (Akurasi: {$acc}%).",
            subjectType: 'competency_diagnostics',
            subjectId: $diagId
        );

        return redirect()->route('admin.results.index')->with('success', 'Data Competency Diagnostic berhasil disimpan!');
    }

    public function toggleStatus($table, $id, $column)
    {
        $this->checkAdmin();

        $allowed = ['tryouts', 'materials', 'packages', 'programs', 'subjects', 'site_settings', 'landing_menus', 'landing_features', 'user_accesses'];
        if (!in_array($table, $allowed)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "Percobaan toggle status pada tabel yang tidak diizinkan: {$table}.",
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'INVALID_TOGGLE_TABLE'
            );
            return back()->with('error', 'Tabel tidak diizinkan.');
        }

        $record = DB::table($table)->where('id', $id)->first();
        if ($record && isset($record->{$column})) {
            $newVal = $record->{$column} ? 0 : 1;
            DB::table($table)->where('id', $id)->update([$column => $newVal, 'updated_at' => now()]);

            ActivityLogger::log(
                module: 'admin',
                action: 'toggle_status',
                description: "Mengubah {$table}.{$column} pada ID #{$id} menjadi {$newVal}.",
                subjectType: $table,
                subjectId: (int) $id
            );
        }
        return back()->with('success', 'Status berhasil diperbarui!');
    }

    public function deleteRecord($table, $id)
    {
        $this->checkAdmin();

        $allowed = ['tryouts', 'questions', 'materials', 'packages', 'programs', 'subjects', 'topics', 'site_settings', 'landing_menus', 'landing_features', 'users', 'transactions', 'user_accesses', 'competency_diagnostics'];
        if (!in_array($table, $allowed)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "Percobaan hapus data pada tabel tidak valid: {$table}.",
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'INVALID_DELETE_TABLE'
            );
            return back()->with('error', 'Tabel tidak valid.');
        }

        DB::beginTransaction();
        try {
            if ($table === 'questions') {
                DB::table('question_options')->where('question_id', $id)->delete();
                DB::table('tryout_questions')->where('question_id', $id)->delete();
            } elseif ($table === 'tryouts') {
                DB::table('tryout_category_rules')->where('tryout_id', $id)->delete();
                DB::table('tryout_questions')->where('tryout_id', $id)->delete();
            } elseif ($table === 'packages') {
                DB::table('package_items')->where('package_id', $id)->delete();
            }
            DB::table($table)->where('id', $id)->delete();
            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'delete_record',
                description: "Menghapus permanen data pada tabel {$table} dengan ID #{$id}.",
                subjectType: $table,
                subjectId: (int) $id
            );

            return back()->with('success', 'Data berhasil dihapus secara permanen!');
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: "Gagal menghapus data {$table} #{$id}: " . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_DELETE_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menghapus data: ' . $e->getMessage());
        }
    }
}
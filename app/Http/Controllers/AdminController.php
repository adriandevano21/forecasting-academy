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
    /**
     * Role yang diizinkan mengakses Panel Control Center (/control-admin).
     */
    protected const PANEL_ROLES = ['admin', 'instructor'];

    /**
     * Daftar tabel akademik yang diizinkan untuk aksi Universal Toggle & Delete oleh Instruktur.
     */
    protected const INSTRUCTOR_TOGGLE_TABLES = ['tryouts', 'materials', 'programs', 'subjects'];
    protected const INSTRUCTOR_DELETE_TABLES = ['tryouts', 'questions', 'materials', 'programs', 'subjects', 'topics'];

    /**
     * Validasi otorisasi role Admin & Pengajar.
     */
    protected function checkAdmin()
    {
        if (!Auth::check() || !in_array(Auth::user()->role, self::PANEL_ROLES, true)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: 'Percobaan akses Panel Control Center (/control-admin) oleh akun tanpa hak akses.',
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'ADMIN_ROLE_REQUIRED'
            );
            abort(403, 'Halaman ini khusus untuk Administrator & Pengajar Forecasting Academy.');
        }

        return Auth::user();
    }

    /**
     * Label aktor untuk pencatatan ActivityLogger agar aktivitas Admin & Pengajar tetap terbedakan.
     */
    protected function actorLabel($user): string
    {
        return ($user->role ?? 'admin') === 'instructor' ? 'Pengajar' : 'Admin';
    }

    /**
     * Data bersama untuk Template Frame (Navbar, Header, Footer).
     */
    protected function getFrameData(): array
    {
        $user = $this->checkAdmin();

        return [
            'admin'      => $user,
            'isAdmin'    => $user->role === 'admin',
            'isPengajar' => $user->role === 'instructor',
            'navCounts'  => [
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
     * Helper melengkapi data Tryout (category_rules & kolam soal).
     */
    protected function getEnrichedTryouts()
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
    // HALAMAN 2: PAKET BELAJAR & BUNDLING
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

            $pkg->bundled_tryouts = collect($pkg->tryout_ids)->map(fn ($id) => isset($tryoutMap[$id]) ? "[{$tryoutMap[$id]->code}] {$tryoutMap[$id]->title}" : null)->filter()->values()->toArray();
            $pkg->bundled_videos  = collect($pkg->video_ids)->map(fn ($id) => $materialsKeyed[$id]->title ?? null)->filter()->values()->toArray();
            $pkg->bundled_pdfs    = collect($pkg->pdf_ids)->map(fn ($id) => $materialsKeyed[$id]->title ?? null)->filter()->values()->toArray();
            $pkg->bundled_mentors = collect($pkg->mentor_ids)->map(fn ($id) => $mentorsKeyed[$id]->name ?? null)->filter()->values()->toArray();
        }

        return view('admin.pages.packages', array_merge($frame, [
            'packages'  => $packages,
            'tryouts'   => $tryouts,
            'materials' => $materials,
            'mentors'   => $mentors,
        ]));
    }

    public function savePackage(Request $request)
    {
        $actor = $this->checkAdmin();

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
                $packageId          = DB::table('packages')->insertGetId($data);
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
                description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Paket Belajar: {$data['name']} (Rp" . number_format($data['price'], 0, ',', '.') . ').',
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

    // =========================================================================
    // HALAMAN 3: CMS BERANDA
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

    public function saveSetting(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $setId              = DB::table('site_settings')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_site_setting' : 'create_site_setting',
            description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Pengaturan Beranda: {$data['key']}.",
            subjectType: 'site_settings',
            subjectId: $setId
        );

        return redirect()->route('admin.cms.index')->with('success', 'Pengaturan Beranda berhasil disimpan!');
    }

    public function saveMenu(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $menuId             = DB::table('landing_menus')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_landing_menu' : 'create_landing_menu',
            description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Menu Navigasi: {$data['title']}.",
            subjectType: 'landing_menus',
            subjectId: $menuId
        );

        return redirect()->route('admin.cms.index')->with('success', 'Menu Navigasi berhasil disimpan!');
    }

    public function saveFeature(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $featId             = DB::table('landing_features')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_landing_feature' : 'create_landing_feature',
            description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Fitur Unggulan: {$data['title']}.",
            subjectType: 'landing_features',
            subjectId: $featId
        );

        return redirect()->route('admin.cms.index')->with('success', 'Fitur Unggulan berhasil disimpan!');
    }

    // =========================================================================
    // HALAMAN 4: MANAJEMEN PENGGUNA
    // =========================================================================
    public function users()
    {
        $frame = $this->getFrameData();
        $users = DB::table('users')->orderBy('id')->get();

        return view('admin.pages.users', array_merge($frame, [
            'users' => $users,
        ]));
    }

    public function saveUser(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $userId             = DB::table('users')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_user' : 'create_user',
            description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " akun pengguna {$data['name']} ({$data['email']} - role: {$data['role']}).",
            subjectType: 'users',
            subjectId: $userId
        );

        return redirect()->route('admin.users.index')->with('success', 'Data pengguna berhasil disimpan!');
    }

    // =========================================================================
    // HALAMAN 5: TRANSAKSI & HAK AKSES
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

    public function saveTransaction(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $trxId                = DB::table('transactions')->insertGetId($data);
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
            description: "{$this->actorLabel($actor)} menyimpan transaksi #{$trxId} (User #{$data['user_id']}, Paket #{$data['package_id']}, Status: {$status}).",
            subjectType: 'transactions',
            subjectId: $trxId,
            metadata: ['target_user_id' => $data['user_id'], 'package_id' => $data['package_id'], 'status' => $status, 'total_amount' => $data['total_amount']]
        );

        return redirect()->route('admin.transactions.index')->with('success', 'Transaksi berhasil disimpan!');
    }

    public function saveAccess(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $accId              = DB::table('user_accesses')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'package',
            action: $id ? 'admin_update_access' : 'admin_grant_access',
            description: "{$this->actorLabel($actor)} mengatur hak akses Paket #{$data['package_id']} untuk User #{$data['user_id']} (Expired: {$data['expires_at']}).",
            subjectType: 'user_accesses',
            subjectId: $accId
        );

        return redirect()->route('admin.transactions.index')->with('success', 'Hak akses paket berhasil disimpan!');
    }

    // =========================================================================
    // HALAMAN 6: HASIL & RAPOR DIAGNOSTIK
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

    public function saveDiagnostic(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $diagId             = DB::table('competency_diagnostics')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_diagnostic' : 'create_diagnostic',
            description: "{$this->actorLabel($actor)} menyimpan Competency Diagnostic #{$diagId} untuk User #{$data['user_id']} (Akurasi: {$acc}%).",
            subjectType: 'competency_diagnostics',
            subjectId: $diagId
        );

        return redirect()->route('admin.results.index')->with('success', 'Data Competency Diagnostic berhasil disimpan!');
    }

    // =========================================================================
    // HALAMAN 7: REKAP LOG AKTIVITAS USER & ERROR AKSES SEMUA FITUR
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

        $today           = Carbon::today();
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

        $activityRecapByModule = DB::table('user_activity_logs')
            ->select(
                'module',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today_total')
            )
            ->groupBy('module')
            ->orderByDesc('total')
            ->get();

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
        $actor = $this->checkAdmin();
        $err   = DB::table('access_error_logs')->where('id', (int) $id)->first();

        if (!$err) {
            return back()->with('error', 'Data log error tidak ditemukan.');
        }

        $newStatus = $err->is_resolved ? 0 : 1;
        DB::table('access_error_logs')->where('id', $err->id)->update([
            'is_resolved' => $newStatus,
            'resolved_by' => $newStatus ? $actor->id : null,
            'resolved_at' => $newStatus ? now() : null,
        ]);

        ActivityLogger::log(
            module: 'admin',
            action: $newStatus ? 'resolve_error_log' : 'reopen_error_log',
            description: "{$this->actorLabel($actor)} " . ($newStatus ? 'menandai selesai' : 'membuka kembali') . " log error #{$err->id} ({$err->feature_module} - HTTP {$err->http_status}).",
            subjectType: 'access_error_logs',
            subjectId: (int) $err->id
        );

        return redirect()->route('admin.logs.index', ['log_subtab' => 'errors'])
            ->with('success', 'Status penanganan error berhasil diperbarui.');
    }

    public function exportLogs(string $type)
    {
        $actor = $this->checkAdmin();

        $filename = $type === 'errors'
            ? 'rekap-error-akses-' . date('Ymd-His') . '.csv'
            : 'rekap-aktivitas-user-' . date('Ymd-His') . '.csv';

        ActivityLogger::log(
            module: 'admin',
            action: 'export_logs',
            description: "{$this->actorLabel($actor)} mengunduh file export CSV log ({$type}).",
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
        $actor  = $this->checkAdmin();
        $days   = max(7, (int) $request->input('days', 30));
        $cutoff = now()->subDays($days);

        $deletedAct = DB::table('user_activity_logs')->where('created_at', '<', $cutoff)->delete();
        $deletedErr = DB::table('access_error_logs')->where('is_resolved', 1)->where('created_at', '<', $cutoff)->delete();

        ActivityLogger::log(
            module: 'admin',
            action: 'prune_logs',
            description: "{$this->actorLabel($actor)} membersihkan log lama (>{$days} hari): {$deletedAct} log aktivitas & {$deletedErr} log error resolved dihapus.",
            metadata: ['days' => $days, 'deleted_activities' => $deletedAct, 'deleted_errors' => $deletedErr]
        );

        return redirect()->route('admin.logs.index')
            ->with('success', "Berhasil membersihkan {$deletedAct} log aktivitas dan {$deletedErr} error terselesaikan (> {$days} hari).");
    }

    // =========================================================================
    // UNIVERSAL TOGGLE & DELETE (DIBATASI PER ROLE)
    // =========================================================================
    public function toggleStatus($table, $id, $column)
    {
        $actor = $this->checkAdmin();

        $allowed = ($actor->role === 'instructor')
            ? self::INSTRUCTOR_TOGGLE_TABLES
            : ['tryouts', 'materials', 'packages', 'programs', 'subjects', 'site_settings', 'landing_menus', 'landing_features', 'user_accesses'];

        if (!in_array($table, $allowed, true)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "{$this->actorLabel($actor)} mencoba toggle status pada tabel yang tidak diizinkan: {$table}.",
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'INVALID_TOGGLE_TABLE'
            );
            return back()->with('error', 'Anda tidak memiliki izin mengubah status pada tabel tersebut.');
        }

        $record = DB::table($table)->where('id', $id)->first();
        if ($record && isset($record->{$column})) {
            $newVal = $record->{$column} ? 0 : 1;
            DB::table($table)->where('id', $id)->update([$column => $newVal, 'updated_at' => now()]);

            ActivityLogger::log(
                module: 'admin',
                action: 'toggle_status',
                description: "{$this->actorLabel($actor)} mengubah {$table}.{$column} pada ID #{$id} menjadi {$newVal}.",
                subjectType: $table,
                subjectId: (int) $id
            );
        }

        return back()->with('success', 'Status berhasil diperbarui!');
    }

    public function deleteRecord($table, $id)
    {
        $actor = $this->checkAdmin();

        $allowed = ($actor->role === 'instructor')
            ? self::INSTRUCTOR_DELETE_TABLES
            : ['tryouts', 'questions', 'materials', 'packages', 'programs', 'subjects', 'topics', 'site_settings', 'landing_menus', 'landing_features', 'users', 'transactions', 'user_accesses', 'competency_diagnostics'];

        if (!in_array($table, $allowed, true)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "{$this->actorLabel($actor)} mencoba menghapus data pada tabel yang tidak diizinkan: {$table}.",
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'INVALID_DELETE_TABLE'
            );
            return back()->with('error', 'Anda tidak memiliki izin menghapus data pada tabel tersebut.');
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
                description: "{$this->actorLabel($actor)} menghapus permanen data pada tabel {$table} dengan ID #{$id}.",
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
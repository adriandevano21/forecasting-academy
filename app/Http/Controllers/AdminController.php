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
     * Daftar email internal/testing yang dikecualikan dari rekap & daftar Activity Logs.
     */
    protected const EXCLUDED_LOG_EMAILS = [
        'adrian2106ok@gmail.com',
        'siswa@gmail.com',
        'pengajar@gmail.com',
    ];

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
     * Konversi link gambar (termasuk Google Drive /file/d/.../view?usp=sharing)
     * menjadi URL gambar langsung agar dapat tampil pada tag <img>, sambil tetap
     * mendukung URL eksternal normal, base64 data URI, dan path file lokal.
     */
    private function normalizeImageUrl(?string $rawUrl): ?string
    {
        $url = trim((string) ($rawUrl ?? ''));
        if ($url === '') {
            return null;
        }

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
     * Ambil daftar user_id yang dikecualikan dari rekap & tabel Activity Logs.
     */
    protected function getExcludedLogUserIds(): array
    {
        static $cachedIds = null;

        if ($cachedIds === null) {
            $emails = array_map('strtolower', self::EXCLUDED_LOG_EMAILS);
            $cachedIds = DB::table('users')
                ->whereIn(DB::raw('LOWER(email)'), $emails)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->toArray();
        }

        return $cachedIds;
    }

    /**
     * Terapkan filter pengecualian user_id pada query log (tetap mempertahankan Guest / user_id NULL).
     */
    protected function applyLogExclusion($query, string $tableAlias, array $excludedUserIds)
    {
        if (empty($excludedUserIds)) {
            return $query;
        }

        return $query->where(function ($q) use ($tableAlias, $excludedUserIds) {
            $q->whereNull("{$tableAlias}.user_id")
                ->orWhereNotIn("{$tableAlias}.user_id", $excludedUserIds);
        });
    }

    /**
     * Ringkas User-Agent menjadi label Browser + OS agar mudah dibaca di tabel log.
     */
    protected function summarizeUserAgent(?string $ua): string
    {
        if (!$ua) {
            return 'Tidak diketahui';
        }

        $browser = 'Browser Lain';
        if (stripos($ua, 'Edg/') !== false || stripos($ua, 'Edge') !== false) {
            $browser = 'Edge';
        } elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) {
            $browser = 'Opera';
        } elseif (stripos($ua, 'Chrome') !== false && stripos($ua, 'Chromium') === false) {
            $browser = 'Chrome';
        } elseif (stripos($ua, 'Firefox') !== false) {
            $browser = 'Firefox';
        } elseif (stripos($ua, 'Safari') !== false && stripos($ua, 'Chrome') === false) {
            $browser = 'Safari';
        } elseif (stripos($ua, 'Postman') !== false || stripos($ua, 'curl') !== false) {
            $browser = 'API/Bot';
        }

        $os = 'Desktop';
        if (stripos($ua, 'Android') !== false) {
            $os = 'Android';
        } elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) {
            $os = 'iOS';
        } elseif (stripos($ua, 'Windows') !== false) {
            $os = 'Windows';
        } elseif (stripos($ua, 'Mac OS') !== false || stripos($ua, 'Macintosh') !== false) {
            $os = 'macOS';
        } elseif (stripos($ua, 'Linux') !== false) {
            $os = 'Linux';
        }

        return "{$browser} · {$os}";
    }

    /**
     * Data bersama untuk Template Frame (Navbar, Header, Footer).
     */
    protected function getFrameData(): array
    {
        $user        = $this->checkAdmin();
        $excludedIds = $this->getExcludedLogUserIds();

        $unresolvedErrorsQuery = DB::table('access_error_logs')->where('is_resolved', 0);
        $this->applyLogExclusion($unresolvedErrorsQuery, 'access_error_logs', $excludedIds);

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
                'unresolvedErrors' => $unresolvedErrorsQuery->count(),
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
        $frame       = $this->getFrameData();
        $tryouts     = $this->getEnrichedTryouts();
        $today       = Carbon::today();
        $excludedIds = $this->getExcludedLogUserIds();

        $paidTrx = DB::table('transactions')->where('payment_status', 'paid');
        $summary = [
            'tryouts'        => $tryouts->count(),
            'totalQuestions' => $frame['navCounts']['questions'],
            'packages'       => $frame['navCounts']['packages'],
            'paidTrx'        => (clone $paidTrx)->count(),
            'revenue'        => (clone $paidTrx)->sum('total_amount'),
            'students'       => DB::table('users')->where('role', 'student')->count(),
        ];

        $baseAct = $this->applyLogExclusion(DB::table('user_activity_logs'), 'user_activity_logs', $excludedIds);
        $baseErr = $this->applyLogExclusion(DB::table('access_error_logs'), 'access_error_logs', $excludedIds);

        $activitySummary = [
            'total_activities'  => (clone $baseAct)->count(),
            'today_activities'  => (clone $baseAct)->whereDate('created_at', $today)->count(),
            'today_logins'      => (clone $baseAct)->whereIn('action', ['login_google', 'login_manual'])->whereDate('created_at', $today)->count(),
            'today_tryouts'     => (clone $baseAct)->whereIn('action', ['tryout_started', 'tryout_submitted'])->whereDate('created_at', $today)->count(),
            'today_checkouts'   => (clone $baseAct)->whereIn('action', ['checkout_package', 'payment_verified', 'payment_manual_activated'])->whereDate('created_at', $today)->count(),
            'total_errors'      => (clone $baseErr)->count(),
            'unresolved_errors' => $frame['navCounts']['unresolvedErrors'],
            'today_errors'      => (clone $baseErr)->whereDate('created_at', $today)->count(),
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
        $packages       = DB::table('packages')->orderBy('sort_order')->orderBy('id')->get();
        $tryouts        = $this->getEnrichedTryouts();
        $materials      = DB::table('materials')->orderBy('category')->orderBy('id')->get();
        $mentors        = DB::table('users')->where('role', 'instructor')->orderBy('name')->get();
        $packageItems   = DB::table('package_items')->get()->groupBy('package_id');
        $tryoutMap      = $tryouts->keyBy('id');
        $materialsKeyed = $materials->keyBy('id');
        $mentorsKeyed   = $mentors->keyBy('id');
        $now            = now();

        $pkgStats = [
            'total'          => $packages->count(),
            'homepage'       => 0,
            'available'      => 0,
            'full_or_closed' => 0,
        ];

        foreach ($packages as $pkg) {
            $items           = $packageItems->get($pkg->id, collect());
            $pkg->tryout_ids = $items->where('item_type', 'tryout')->pluck('item_id')->map(fn ($v) => (int) $v)->values()->toArray();
            $pkg->video_ids  = $items->where('item_type', 'video')->pluck('item_id')->map(fn ($v) => (int) $v)->values()->toArray();
            $pkg->pdf_ids    = $items->whereIn('item_type', ['pdf', 'material'])->pluck('item_id')->map(fn ($v) => (int) $v)->values()->toArray();
            $pkg->mentor_ids = $items->where('item_type', 'private_1on1')->pluck('item_id')->map(fn ($v) => (int) $v)->values()->toArray();

            $pkg->bundled_tryouts = collect($pkg->tryout_ids)->map(fn ($id) => isset($tryoutMap[$id]) ? "[{$tryoutMap[$id]->code}] {$tryoutMap[$id]->title}" : null)->filter()->values()->toArray();
            $pkg->bundled_videos  = collect($pkg->video_ids)->map(fn ($id) => $materialsKeyed[$id]->title ?? null)->filter()->values()->toArray();
            $pkg->bundled_pdfs    = collect($pkg->pdf_ids)->map(fn ($id) => $materialsKeyed[$id]->title ?? null)->filter()->values()->toArray();
            $pkg->bundled_mentors = collect($pkg->mentor_ids)->map(fn ($id) => $mentorsKeyed[$id]->name ?? null)->filter()->values()->toArray();

            // Normalisasi kolom baru `packages` (termasuk konversi otomatis link Google Drive)
            $thumbRaw           = trim((string) ($pkg->thumbnail ?? ''));
            $pkg->thumbnail     = $thumbRaw !== '' ? $thumbRaw : null;
            $pkg->thumbnail_url = $this->normalizeImageUrl($pkg->thumbnail);

            $pkg->is_full        = (bool) ($pkg->is_full ?? false);
            $pkg->max_quota      = (isset($pkg->max_quota) && $pkg->max_quota !== null && (int) $pkg->max_quota > 0)
                ? (int) $pkg->max_quota
                : null;
            $pkg->enrolled_count = max(0, (int) ($pkg->enrolled_count ?? 0));
            $pkg->full_note      = $pkg->full_note ?? null;

            $openAt  = !empty($pkg->registration_open_at) ? Carbon::parse($pkg->registration_open_at) : null;
            $closeAt = !empty($pkg->registration_close_at) ? Carbon::parse($pkg->registration_close_at) : null;

            $pkg->registration_open_at_input  = $openAt ? $openAt->format('Y-m-d\TH:i') : '';
            $pkg->registration_close_at_input = $closeAt ? $closeAt->format('Y-m-d\TH:i') : '';
            $pkg->registration_open_label     = $openAt ? $openAt->format('d M Y, H:i') : null;
            $pkg->registration_close_label    = $closeAt ? $closeAt->format('d M Y, H:i') : null;

            // Evaluasi jadwal pendaftaran
            $scheduleState = 'always';
            if ($openAt && $now->lt($openAt)) {
                $scheduleState = 'upcoming';
            } elseif ($closeAt && $now->gt($closeAt)) {
                $scheduleState = 'closed';
            } elseif ($openAt || $closeAt) {
                $scheduleState = 'open';
            }
            $pkg->schedule_state = $scheduleState;

            // Evaluasi kuota & status ketersediaan
            $pkg->quota_pct       = $pkg->max_quota ? min(100, (int) round(($pkg->enrolled_count / $pkg->max_quota) * 100)) : null;
            $pkg->remaining_quota = $pkg->max_quota ? max(0, $pkg->max_quota - $pkg->enrolled_count) : null;
            $isQuotaReached       = $pkg->max_quota !== null && $pkg->enrolled_count >= $pkg->max_quota;

            if ($pkg->is_full || $isQuotaReached) {
                $pkg->quota_status = 'full';
            } elseif (in_array($scheduleState, ['upcoming', 'closed'], true)) {
                $pkg->quota_status = 'scheduled_closed';
            } elseif ($pkg->remaining_quota !== null && ($pkg->quota_pct >= 80 || $pkg->remaining_quota <= 5)) {
                $pkg->quota_status = 'nearly_full';
            } else {
                $pkg->quota_status = 'available';
            }

            // Diskon persentase
            $pkg->discount_pct = ($pkg->discount_price && $pkg->price > 0 && $pkg->discount_price < $pkg->price)
                ? (int) round((($pkg->price - $pkg->discount_price) / $pkg->price) * 100)
                : 0;

            // KPI counter
            if ($pkg->show_on_homepage) {
                $pkgStats['homepage']++;
            }
            if (in_array($pkg->quota_status, ['full', 'scheduled_closed'], true)) {
                $pkgStats['full_or_closed']++;
            } else {
                $pkgStats['available']++;
            }
        }

        // Opsi kategori unik untuk filter Select2 di dalam Studio Bundling Modal
        $tryoutPrograms  = $tryouts->pluck('program_name')->filter()->unique()->sort()->values();
        $videoCategories = $materials->where('type', 'video')->pluck('category')->filter()->map(fn ($c) => strtoupper($c))->unique()->sort()->values();
        $pdfCategories   = $materials->whereIn('type', ['pdf', 'text'])->pluck('category')->filter()->map(fn ($c) => strtoupper($c))->unique()->sort()->values();

        return view('admin.pages.packages', array_merge($frame, [
            'packages'        => $packages,
            'pkgStats'        => $pkgStats,
            'tryouts'         => $tryouts,
            'materials'       => $materials,
            'mentors'         => $mentors,
            'tryoutPrograms'  => $tryoutPrograms,
            'videoCategories' => $videoCategories,
            'pdfCategories'   => $pdfCategories,
        ]));
    }

    public function savePackage(Request $request)
    {
        $actor = $this->checkAdmin();

        $request->validate([
            'name'                   => 'required|string|max:255',
            'type'                   => 'required|in:to_materi,to_full,bundling,custom,private_1on1',
            'price'                  => 'required|numeric|min:0',
            'discount_price'         => 'nullable|numeric|min:0',
            'active_period_days'     => 'nullable|integer|min:1',
            'sort_order'             => 'nullable|integer|min:0',
            'private_sessions_count' => 'nullable|integer|min:0',
            'thumbnail'              => 'nullable|string|max:255',
            'thumbnail_file'         => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'max_quota'              => 'nullable|integer|min:1',
            'enrolled_count'         => 'nullable|integer|min:0',
            'full_note'              => 'nullable|string|max:255',
            'registration_open_at'   => 'nullable|date',
            'registration_close_at'  => 'nullable|date|after_or_equal:registration_open_at',
        ], [
            'registration_close_at.after_or_equal' => 'Waktu tutup pendaftaran tidak boleh lebih awal dari waktu buka pendaftaran.',
            'thumbnail_file.image'                 => 'File thumbnail harus berupa gambar (JPG, PNG, atau WEBP).',
            'thumbnail_file.max'                   => 'Ukuran gambar thumbnail maksimal 2 MB.',
        ]);

        DB::beginTransaction();
        try {
            $id            = $request->input('id');
            $existing      = $id ? DB::table('packages')->where('id', $id)->first() : null;
            $featuresLines = array_values(array_filter(array_map('trim', explode("\n", (string) $request->input('features_text', '')))));

            // Pengelolaan Thumbnail (prioritas upload file -> input URL/path -> hapus jika dicentang)
            $thumbnailPath = $request->filled('thumbnail') ? trim((string) $request->input('thumbnail')) : ($existing->thumbnail ?? null);

            if ($request->boolean('remove_thumbnail')) {
                $thumbnailPath = null;
            }

            if ($request->hasFile('thumbnail_file')) {
                $file = $request->file('thumbnail_file');
                $dir  = public_path('uploads/packages');
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $ext      = strtolower($file->getClientOriginalExtension() ?: 'png');
                $filename = 'pkg-' . time() . '-' . Str::lower(Str::random(6)) . '.' . $ext;
                $file->move($dir, $filename);
                $thumbnailPath = 'uploads/packages/' . $filename;
            }

            $discountPrice = $request->filled('discount_price') && (int) $request->input('discount_price') > 0
                ? (int) $request->input('discount_price')
                : null;

            $maxQuota = $request->filled('max_quota') && (int) $request->input('max_quota') > 0
                ? (int) $request->input('max_quota')
                : null;

            $openAt = $request->filled('registration_open_at')
                ? Carbon::parse($request->input('registration_open_at'))->format('Y-m-d H:i:s')
                : null;

            $closeAt = $request->filled('registration_close_at')
                ? Carbon::parse($request->input('registration_close_at'))->format('Y-m-d H:i:s')
                : null;

            $data = [
                'name'                   => trim((string) $request->input('name')),
                'thumbnail'              => $thumbnailPath,
                'slug'                   => Str::slug($request->input('name')) . '-' . Str::lower(Str::random(4)),
                'type'                   => $request->input('type', 'bundling'),
                'badge_text'             => $request->filled('badge_text') ? trim((string) $request->input('badge_text')) : null,
                'short_description'      => $request->filled('short_description') ? trim((string) $request->input('short_description')) : null,
                'features'               => json_encode($featuresLines, JSON_UNESCAPED_UNICODE),
                'private_sessions_count' => max(0, (int) $request->input('private_sessions_count', 0)),
                'price'                  => max(0, (int) $request->input('price', 0)),
                'discount_price'         => $discountPrice,
                'active_period_days'     => max(1, (int) $request->input('active_period_days', 365)),
                'is_full'                => $request->has('is_full') ? 1 : 0,
                'max_quota'              => $maxQuota,
                'enrolled_count'         => max(0, (int) $request->input('enrolled_count', 0)),
                'full_note'              => $request->filled('full_note') ? trim((string) $request->input('full_note')) : null,
                'registration_open_at'   => $openAt,
                'registration_close_at'  => $closeAt,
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

            $now         = now();
            $insertItems = [];

            foreach (array_unique(array_map('intval', (array) $request->input('tryout_ids', []))) as $tid) {
                if ($tid > 0) {
                    $insertItems[] = ['package_id' => $packageId, 'item_type' => 'tryout', 'item_id' => $tid, 'custom_note' => 'Akses Tryout CAT', 'created_at' => $now, 'updated_at' => $now];
                }
            }
            foreach (array_unique(array_map('intval', (array) $request->input('video_ids', []))) as $vid) {
                if ($vid > 0) {
                    $insertItems[] = ['package_id' => $packageId, 'item_type' => 'video', 'item_id' => $vid, 'custom_note' => 'Video Pembelajaran', 'created_at' => $now, 'updated_at' => $now];
                }
            }
            foreach (array_unique(array_map('intval', (array) $request->input('pdf_ids', []))) as $pid) {
                if ($pid > 0) {
                    $insertItems[] = ['package_id' => $packageId, 'item_type' => 'pdf', 'item_id' => $pid, 'custom_note' => 'Modul PDF', 'created_at' => $now, 'updated_at' => $now];
                }
            }
            foreach (array_unique(array_map('intval', (array) $request->input('mentor_ids', []))) as $mid) {
                if ($mid > 0) {
                    $insertItems[] = ['package_id' => $packageId, 'item_type' => 'private_1on1', 'item_id' => $mid, 'custom_note' => $data['private_sessions_count'] . 'x Sesi Private 1-on-1', 'created_at' => $now, 'updated_at' => $now];
                }
            }

            if (!empty($insertItems)) {
                DB::table('package_items')->insert($insertItems);
            }

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: $id ? 'update_package' : 'create_package',
                description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Paket Belajar: {$data['name']} (Rp" . number_format($data['price'], 0, ',', '.') . ', Full: ' . ($data['is_full'] ? 'Ya' : 'Tidak') . ', Kuota: ' . ($data['max_quota'] ? "{$data['enrolled_count']}/{$data['max_quota']}" : 'Unlimited') . ').',
                subjectType: 'packages',
                subjectId: $packageId
            );

            return redirect()->route('admin.packages.index')->with('success', 'Paket Belajar, Isi Bundling & Pengaturan Kuota berhasil disimpan!');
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
        $frame       = $this->getFrameData();
        $excludedIds = $this->getExcludedLogUserIds();

        // Parameter Filter
        $activeSubtab = $request->query('log_subtab', 'activities');
        $logModule    = $request->query('log_module', 'all');
        $logAction    = $request->query('log_action', 'all');
        $logRole      = $request->query('log_role', 'all');
        $logUserId    = $request->query('log_user_id', 'all');
        $logHttpGroup = $request->query('log_http_group', 'all');
        $logDateFrom  = $request->query('log_date_from', '');
        $logDateTo    = $request->query('log_date_to', '');
        $logLimit     = (int) $request->query('log_limit', 200);
        if (!in_array($logLimit, [50, 100, 200, 500], true)) {
            $logLimit = 200;
        }

        $errFeature = $request->query('err_feature', 'all');
        $errType    = $request->query('err_type', 'all');
        $errStatus  = $request->query('err_status', 'all');
        $errHttp    = $request->query('err_http', 'all');
        $errUserId  = $request->query('err_user_id', 'all');

        // 1. Query Daftar Log Aktivitas (mengecualikan 3 email internal/testing)
        $actQuery = DB::table('user_activity_logs as ual')
            ->leftJoin('users as u', 'ual.user_id', '=', 'u.id')
            ->select(
                'ual.*',
                'u.name as user_name',
                'u.email as user_email'
            );

        $this->applyLogExclusion($actQuery, 'ual', $excludedIds);

        if ($logModule !== 'all' && $logModule !== '') {
            $actQuery->where('ual.module', $logModule);
        }
        if ($logAction !== 'all' && $logAction !== '') {
            $actQuery->where('ual.action', $logAction);
        }
        if ($logRole !== 'all' && $logRole !== '') {
            $actQuery->where('ual.user_role', $logRole);
        }
        if ($logUserId === 'guest') {
            $actQuery->whereNull('ual.user_id');
        } elseif ($logUserId !== 'all' && is_numeric($logUserId)) {
            $actQuery->where('ual.user_id', (int) $logUserId);
        }
        if ($logHttpGroup === '2xx') {
            $actQuery->whereBetween('ual.status_code', [200, 299]);
        } elseif ($logHttpGroup === '3xx') {
            $actQuery->whereBetween('ual.status_code', [300, 399]);
        } elseif ($logHttpGroup === '4xx') {
            $actQuery->whereBetween('ual.status_code', [400, 499]);
        } elseif ($logHttpGroup === '5xx') {
            $actQuery->where('ual.status_code', '>=', 500);
        }
        if ($logDateFrom !== '') {
            $actQuery->whereDate('ual.created_at', '>=', $logDateFrom);
        }
        if ($logDateTo !== '') {
            $actQuery->whereDate('ual.created_at', '<=', $logDateTo);
        }

        $activityLogs = $actQuery->orderByDesc('ual.id')->limit($logLimit)->get()->map(function ($row) {
            $row->device_summary = $this->summarizeUserAgent($row->user_agent ?? null);
            return $row;
        });

        // 2. Query Daftar Log Error Akses (mengecualikan 3 email internal/testing)
        $errQuery = DB::table('access_error_logs as ael')
            ->leftJoin('users as u', 'ael.user_id', '=', 'u.id')
            ->leftJoin('users as resolvers', 'ael.resolved_by', '=', 'resolvers.id')
            ->select(
                'ael.*',
                'u.name as user_name',
                'u.email as user_email',
                'resolvers.name as resolver_name'
            );

        $this->applyLogExclusion($errQuery, 'ael', $excludedIds);

        if ($errFeature !== 'all' && $errFeature !== '') {
            $errQuery->where('ael.feature_module', $errFeature);
        }
        if ($errType !== 'all' && $errType !== '') {
            $errQuery->where('ael.error_type', $errType);
        }
        if ($errStatus === 'open') {
            $errQuery->where('ael.is_resolved', 0);
        } elseif ($errStatus === 'resolved') {
            $errQuery->where('ael.is_resolved', 1);
        }
        if ($errHttp === '500+') {
            $errQuery->where('ael.http_status', '>=', 500);
        } elseif ($errHttp !== 'all' && is_numeric($errHttp)) {
            $errQuery->where('ael.http_status', (int) $errHttp);
        }
        if ($errUserId === 'guest') {
            $errQuery->whereNull('ael.user_id');
        } elseif ($errUserId !== 'all' && is_numeric($errUserId)) {
            $errQuery->where('ael.user_id', (int) $errUserId);
        }
        if ($logDateFrom !== '') {
            $errQuery->whereDate('ael.created_at', '>=', $logDateFrom);
        }
        if ($logDateTo !== '') {
            $errQuery->whereDate('ael.created_at', '<=', $logDateTo);
        }

        $errorLogs = $errQuery->orderByDesc('ael.id')->limit($logLimit)->get()->map(function ($row) {
            $row->device_summary = $this->summarizeUserAgent($row->user_agent ?? null);
            return $row;
        });

        // 3. KPI Ringkasan & Performa (semua mengecualikan 3 email internal/testing)
        $today     = Carbon::today();
        $yesterday = Carbon::yesterday();
        $todayStr  = $today->toDateString();
        $weekStart = Carbon::today()->subDays(6)->startOfDay();

        $baseAct = $this->applyLogExclusion(DB::table('user_activity_logs as ual'), 'ual', $excludedIds);
        $baseErr = $this->applyLogExclusion(DB::table('access_error_logs as ael'), 'ael', $excludedIds);

        $totalActivities     = (clone $baseAct)->count();
        $todayActivities     = (clone $baseAct)->whereDate('ual.created_at', $today)->count();
        $yesterdayActivities = (clone $baseAct)->whereDate('ual.created_at', $yesterday)->count();
        $weekActivities      = (clone $baseAct)->where('ual.created_at', '>=', $weekStart)->count();

        $totalErrors      = (clone $baseErr)->count();
        $unresolvedErrors = (clone $baseErr)->where('ael.is_resolved', 0)->count();
        $resolvedErrors   = max(0, $totalErrors - $unresolvedErrors);
        $todayErrors      = (clone $baseErr)->whereDate('ael.created_at', $today)->count();
        $critical500Open  = (clone $baseErr)->where('ael.is_resolved', 0)->where('ael.http_status', '>=', 500)->count();

        $todayTotalEvents = $todayActivities + $todayErrors;
        $errorRateToday   = $todayTotalEvents > 0 ? round(($todayErrors / $todayTotalEvents) * 100, 1) : 0.0;
        $todayGrowthDiff  = $todayActivities - $yesterdayActivities;

        $avgDurationMs     = round((float) ((clone $baseAct)->whereNotNull('ual.duration_ms')->avg('ual.duration_ms') ?? 0));
        $slowRequestsCount = (clone $baseAct)->where('ual.duration_ms', '>=', 1000)->count();

        $activitySummary = [
            'total_activities'     => $totalActivities,
            'today_activities'     => $todayActivities,
            'yesterday_activities' => $yesterdayActivities,
            'today_growth_diff'    => $todayGrowthDiff,
            'week_activities'      => $weekActivities,
            'active_users_today'   => (clone $baseAct)->whereDate('ual.created_at', $today)->whereNotNull('ual.user_id')->distinct()->count('ual.user_id'),
            'unique_ips_today'     => (clone $baseAct)->whereDate('ual.created_at', $today)->whereNotNull('ual.ip_address')->distinct()->count('ual.ip_address'),
            'today_logins'         => (clone $baseAct)->whereIn('ual.action', ['login_google', 'login_manual'])->whereDate('ual.created_at', $today)->count(),
            'today_tryouts'        => (clone $baseAct)->whereIn('ual.action', ['tryout_started', 'tryout_submitted'])->whereDate('ual.created_at', $today)->count(),
            'today_checkouts'      => (clone $baseAct)->whereIn('ual.action', ['checkout_package', 'payment_verified', 'payment_manual_activated'])->whereDate('ual.created_at', $today)->count(),
            'avg_duration_ms'      => $avgDurationMs,
            'slow_requests_count'  => $slowRequestsCount,
            'total_errors'         => $totalErrors,
            'unresolved_errors'    => $unresolvedErrors,
            'resolved_errors'      => $resolvedErrors,
            'today_errors'         => $todayErrors,
            'critical_500_open'    => $critical500Open,
            'error_rate_today'     => $errorRateToday,
        ];

        // 4. Rekap Aktivitas per Modul (strict-mode safe, mengecualikan 3 email)
        $activityRecapByModule = (clone $baseAct)
            ->select(
                'ual.module',
                DB::raw('COUNT(*) as total'),
                DB::raw('COUNT(DISTINCT ual.user_id) as unique_users'),
                DB::raw('ROUND(AVG(ual.duration_ms)) as avg_duration_ms'),
                DB::raw('MAX(ual.created_at) as last_activity_at')
            )
            ->selectRaw('SUM(CASE WHEN DATE(ual.created_at) = ? THEN 1 ELSE 0 END) as today_total', [$todayStr])
            ->groupBy('ual.module')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) use ($totalActivities) {
                $row->share_pct = $totalActivities > 0 ? round(($row->total / $totalActivities) * 100, 1) : 0;
                return $row;
            });

        // 5. Rekap Error Akses per Fitur (strict-mode safe, mengecualikan 3 email)
        $errorRecapByFeature = (clone $baseErr)
            ->select(
                'ael.feature_module',
                DB::raw('COUNT(*) as total_errors'),
                DB::raw('SUM(CASE WHEN ael.is_resolved = 0 THEN 1 ELSE 0 END) as open_errors'),
                DB::raw('SUM(CASE WHEN ael.is_resolved = 1 THEN 1 ELSE 0 END) as resolved_errors'),
                DB::raw('SUM(CASE WHEN ael.http_status = 403 THEN 1 ELSE 0 END) as count_403'),
                DB::raw('SUM(CASE WHEN ael.http_status = 404 THEN 1 ELSE 0 END) as count_404'),
                DB::raw('SUM(CASE WHEN ael.http_status >= 500 THEN 1 ELSE 0 END) as count_500'),
                DB::raw('MAX(ael.created_at) as last_error_at')
            )
            ->groupBy('ael.feature_module')
            ->orderByDesc('open_errors')
            ->orderByDesc('total_errors')
            ->get();

        // 6. Rekap Top 8 Pengguna Paling Aktif (mengecualikan 3 email internal/testing & Guest)
        $topActiveUsersQuery = DB::table('user_activity_logs as ual')
            ->join('users as u', 'ual.user_id', '=', 'u.id')
            ->select(
                'ual.user_id',
                'u.name as user_name',
                'u.email as user_email',
                'u.role as user_role',
                DB::raw('COUNT(*) as total_actions'),
                DB::raw("SUM(CASE WHEN ual.action IN ('tryout_started', 'tryout_submitted') THEN 1 ELSE 0 END) as tryout_actions"),
                DB::raw('MAX(ual.created_at) as last_seen_at')
            )
            ->selectRaw('SUM(CASE WHEN DATE(ual.created_at) = ? THEN 1 ELSE 0 END) as today_actions', [$todayStr]);

        if (!empty($excludedIds)) {
            $topActiveUsersQuery->whereNotIn('ual.user_id', $excludedIds);
        }

        $topActiveUsers = $topActiveUsersQuery
            ->groupBy('ual.user_id', 'u.name', 'u.email', 'u.role')
            ->orderByDesc('total_actions')
            ->limit(8)
            ->get();

        // 7. Rekap Top 8 Aksi Terpopuler (mengecualikan 3 email)
        $topActions = (clone $baseAct)
            ->select(
                'ual.module',
                'ual.action',
                DB::raw('COUNT(*) as total'),
                DB::raw('ROUND(AVG(ual.duration_ms)) as avg_duration_ms')
            )
            ->selectRaw('SUM(CASE WHEN DATE(ual.created_at) = ? THEN 1 ELSE 0 END) as today_total', [$todayStr])
            ->groupBy('ual.module', 'ual.action')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        // 8. Tren 7 Hari Terakhir (Aktivitas vs Error)
        $actTrendMap = (clone $baseAct)
            ->where('ual.created_at', '>=', $weekStart)
            ->selectRaw('DATE(ual.created_at) as log_date, COUNT(*) as total')
            ->groupBy(DB::raw('DATE(ual.created_at)'))
            ->pluck('total', 'log_date');

        $errTrendMap = (clone $baseErr)
            ->where('ael.created_at', '>=', $weekStart)
            ->selectRaw('DATE(ael.created_at) as log_date, COUNT(*) as total')
            ->groupBy(DB::raw('DATE(ael.created_at)'))
            ->pluck('total', 'log_date');

        $dailyTrend  = [];
        $maxTrendVal = 1;
        for ($i = 6; $i >= 0; $i--) {
            $d           = Carbon::today()->subDays($i);
            $key         = $d->toDateString();
            $actCount    = (int) ($actTrendMap[$key] ?? 0);
            $errCount    = (int) ($errTrendMap[$key] ?? 0);
            $maxTrendVal = max($maxTrendVal, $actCount, $errCount);

            $dailyTrend[] = [
                'date'       => $key,
                'label'      => $d->format('d M'),
                'day_short'  => $d->locale('id')->isoFormat('ddd'),
                'is_today'   => $i === 0,
                'activities' => $actCount,
                'errors'     => $errCount,
            ];
        }

        // 9. Opsi Dropdown Select2 (Users tanpa 3 email internal/testing)
        $usersQuery = DB::table('users')->orderBy('name');
        if (!empty($excludedIds)) {
            $usersQuery->whereNotIn('id', $excludedIds);
        }
        $users = $usersQuery->get(['id', 'name', 'email', 'role']);

        $defaultModules   = ['auth', 'beranda', 'dashboard', 'tryout', 'tryout_cat', 'material', 'psikotes', 'package', 'package_payment', 'transaction', 'diagnostic', 'settings', 'admin', 'system'];
        $dbModules        = (clone $baseAct)->distinct()->pluck('ual.module')->filter()->toArray();
        $availableModules = array_values(array_unique(array_merge($defaultModules, $dbModules)));
        sort($availableModules);

        $availableActions = (clone $baseAct)
            ->distinct()
            ->orderBy('ual.action')
            ->pluck('ual.action')
            ->filter()
            ->values()
            ->toArray();

        $defaultFeatures   = ['auth', 'beranda', 'dashboard', 'tryout_cat', 'material', 'psikotes', 'package_payment', 'diagnostic', 'settings', 'admin', 'system'];
        $dbFeatures        = (clone $baseErr)->distinct()->pluck('ael.feature_module')->filter()->toArray();
        $availableFeatures = array_values(array_unique(array_merge($defaultFeatures, $dbFeatures)));
        sort($availableFeatures);

        $availableErrorTypes = ['auth_error', 'access_denied', 'not_found', 'validation_error', 'csrf_expired', 'rate_limit', 'server_exception', 'client_ajax_error'];

        return view('admin.pages.activity-logs', array_merge($frame, [
            'activeSubtab'          => $activeSubtab,
            'activitySummary'       => $activitySummary,
            'activityLogs'          => $activityLogs,
            'errorLogs'             => $errorLogs,
            'activityRecapByModule' => $activityRecapByModule,
            'errorRecapByFeature'   => $errorRecapByFeature,
            'topActiveUsers'        => $topActiveUsers,
            'topActions'            => $topActions,
            'dailyTrend'            => $dailyTrend,
            'maxTrendVal'           => $maxTrendVal,
            'users'                 => $users,
            'excludedEmails'        => self::EXCLUDED_LOG_EMAILS,
            'excludedUsersCount'    => count($excludedIds),
            'availableModules'      => $availableModules,
            'availableActions'      => $availableActions,
            'availableFeatures'     => $availableFeatures,
            'availableErrorTypes'   => $availableErrorTypes,
            'logFilters'            => [
                'log_module'     => $logModule,
                'log_action'     => $logAction,
                'log_role'       => $logRole,
                'log_user_id'    => $logUserId,
                'log_http_group' => $logHttpGroup,
                'log_date_from'  => $logDateFrom,
                'log_date_to'    => $logDateTo,
                'log_limit'      => $logLimit,
                'err_feature'    => $errFeature,
                'err_type'       => $errType,
                'err_status'     => $errStatus,
                'err_http'       => $errHttp,
                'err_user_id'    => $errUserId,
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
        $actor       = $this->checkAdmin();
        $excludedIds = $this->getExcludedLogUserIds();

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

        $callback = function () use ($type, $excludedIds) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            if ($type === 'errors') {
                fputcsv($out, ['ID', 'Waktu', 'User', 'Email', 'Role', 'Fitur', 'Tipe Error', 'HTTP', 'Kode', 'Pesan Error', 'URL', 'IP', 'Status']);
                $query = DB::table('access_error_logs as ael')
                    ->leftJoin('users as u', 'ael.user_id', '=', 'u.id')
                    ->select('ael.*', 'u.name as user_name', 'u.email as user_email');
                $this->applyLogExclusion($query, 'ael', $excludedIds);

                $rows = $query->orderByDesc('ael.id')->limit(2000)->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id, $r->created_at, $r->user_name ?? 'Guest', $r->user_email ?? '-', $r->user_role,
                        $r->feature_module, $r->error_type, $r->http_status, $r->error_code,
                        $r->error_message, $r->url, $r->ip_address,
                        $r->is_resolved ? 'Resolved' : 'Open',
                    ]);
                }
            } else {
                fputcsv($out, ['ID', 'Waktu', 'User', 'Email', 'Role', 'Modul', 'Aksi', 'Deskripsi', 'Method', 'HTTP', 'Durasi (ms)', 'URL', 'IP']);
                $query = DB::table('user_activity_logs as ual')
                    ->leftJoin('users as u', 'ual.user_id', '=', 'u.id')
                    ->select('ual.*', 'u.name as user_name', 'u.email as user_email');
                $this->applyLogExclusion($query, 'ual', $excludedIds);

                $rows = $query->orderByDesc('ual.id')->limit(2000)->get();

                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id, $r->created_at, $r->user_name ?? 'Guest', $r->user_email ?? '-', $r->user_role,
                        $r->module, $r->action, $r->description, $r->http_method,
                        $r->status_code, $r->duration_ms, $r->url, $r->ip_address,
                    ]);
                }
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Hapus log berdasarkan pilihan:
     * 1) delete_mode = 'selected' : hapus baris yang dicentang checkbox (activities / errors)
     * 2) delete_mode = 'criteria' : hapus massal berdasarkan pilihan target, rentang waktu, modul, & user
     */
    public function pruneLogs(Request $request)
    {
        $actor       = $this->checkAdmin();
        $excludedIds = $this->getExcludedLogUserIds();
        $deleteMode  = $request->input('delete_mode', 'criteria');
        $returnTab   = $request->input('return_subtab', 'activities');

        // MODE 1: HAPUS BARIS TERPILIH (CHECKBOX)
        if ($deleteMode === 'selected') {
            $target = $request->input('selected_target', 'activities');
            $ids    = collect((array) $request->input('selected_ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->toArray();

            if (empty($ids)) {
                return redirect()->route('admin.logs.index', ['log_subtab' => $target === 'errors' ? 'errors' : 'activities'])
                    ->with('error', 'Pilih minimal satu baris log terlebih dahulu sebelum menghapus.');
            }

            $table   = $target === 'errors' ? 'access_error_logs' : 'user_activity_logs';
            $deleted = DB::table($table)->whereIn('id', $ids)->delete();

            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_delete_selected_logs',
                description: "{$this->actorLabel($actor)} menghapus {$deleted} baris terpilih pada tabel {$table}.",
                metadata: ['table' => $table, 'deleted_count' => $deleted, 'selected_count' => count($ids)]
            );

            $label = $target === 'errors' ? 'log error akses' : 'log aktivitas user';
            return redirect()->route('admin.logs.index', ['log_subtab' => $target === 'errors' ? 'errors' : 'activities'])
                ->with('success', "Berhasil menghapus {$deleted} {$label} yang dipilih.");
        }

        // MODE 2: HAPUS SEMUA BERDASARKAN PILIHAN KRITERIA
        $deleteTarget    = $request->input('delete_target', 'both_resolved');
        $deleteRange     = $request->input('delete_range', '');
        $deleteModule    = $request->input('delete_module', 'all');
        $deleteUserScope = $request->input('delete_user_scope', 'all');

        // Kompatibilitas jika hanya parameter `days` dikirim
        if ($deleteRange === '' && $request->filled('days')) {
            $days        = max(1, (int) $request->input('days', 30));
            $deleteRange = 'older_' . $days;
        }
        if ($deleteRange === '') {
            $deleteRange = 'older_30';
        }

        $applyRangeAndScope = function ($query, string $moduleCol) use ($deleteRange, $deleteModule, $deleteUserScope, $excludedIds) {
            if ($deleteRange === 'today') {
                $query->whereDate('created_at', Carbon::today());
            } elseif (str_starts_with($deleteRange, 'older_')) {
                $days = max(1, (int) str_replace('older_', '', $deleteRange));
                $query->where('created_at', '<', now()->subDays($days));
            }
            // Jika $deleteRange === 'all', tidak ada filter tanggal (hapus semua sesuai kriteria lain)

            if ($deleteModule !== 'all' && $deleteModule !== '') {
                $query->where($moduleCol, $deleteModule);
            }

            if ($deleteUserScope === 'excluded_only') {
                if (empty($excludedIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('user_id', $excludedIds);
                }
            } elseif ($deleteUserScope === 'guest') {
                $query->whereNull('user_id');
            } elseif ($deleteUserScope !== 'all' && is_numeric($deleteUserScope)) {
                $query->where('user_id', (int) $deleteUserScope);
            }
        };

        $deletedAct = 0;
        $deletedErr = 0;

        DB::beginTransaction();
        try {
            if (in_array($deleteTarget, ['activities', 'both_resolved', 'all_logs'], true)) {
                $qAct = DB::table('user_activity_logs');
                $applyRangeAndScope($qAct, 'module');
                $deletedAct = $qAct->delete();
            }

            if (in_array($deleteTarget, ['errors_resolved', 'errors_open', 'errors_all', 'both_resolved', 'all_logs'], true)) {
                $qErr = DB::table('access_error_logs');
                if (in_array($deleteTarget, ['errors_resolved', 'both_resolved'], true)) {
                    $qErr->where('is_resolved', 1);
                } elseif ($deleteTarget === 'errors_open') {
                    $qErr->where('is_resolved', 0);
                }
                $applyRangeAndScope($qErr, 'feature_module');
                $deletedErr = $qErr->delete();
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal membersihkan log berdasarkan pilihan: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_PRUNE_LOGS_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menghapus log: ' . $e->getMessage());
        }

        ActivityLogger::log(
            module: 'admin',
            action: 'prune_logs_by_choice',
            description: "{$this->actorLabel($actor)} menghapus log berdasarkan pilihan (target: {$deleteTarget}, rentang: {$deleteRange}, modul: {$deleteModule}, user: {$deleteUserScope}): {$deletedAct} aktivitas & {$deletedErr} error dihapus.",
            metadata: [
                'delete_target'      => $deleteTarget,
                'delete_range'       => $deleteRange,
                'delete_module'      => $deleteModule,
                'delete_user_scope'  => $deleteUserScope,
                'deleted_activities' => $deletedAct,
                'deleted_errors'     => $deletedErr,
            ]
        );

        $targetTab = in_array($deleteTarget, ['errors_resolved', 'errors_open', 'errors_all'], true)
            ? 'errors'
            : $returnTab;

        return redirect()->route('admin.logs.index', ['log_subtab' => $targetTab])
            ->with('success', "Pembersihan selesai: {$deletedAct} log aktivitas dan {$deletedErr} log error berhasil dihapus sesuai pilihan.");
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

        $allowedColumns = [
            'is_active',
            'is_displayed',
            'show_on_homepage',
            'is_featured',
            'is_full',
            'is_free_preview',
            'is_randomized_per_category',
        ];

        if (!in_array($table, $allowed, true) || !in_array($column, $allowedColumns, true)) {
            ActivityLogger::logError(
                errorType: 'access_denied',
                message: "{$this->actorLabel($actor)} mencoba toggle status yang tidak diizinkan: {$table}.{$column}.",
                httpStatus: 403,
                featureModule: 'admin',
                errorCode: 'INVALID_TOGGLE_TABLE'
            );
            return back()->with('error', 'Anda tidak memiliki izin mengubah status pada kolom/tabel tersebut.');
        }

        $record = DB::table($table)->where('id', $id)->first();
        if ($record && property_exists($record, $column)) {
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
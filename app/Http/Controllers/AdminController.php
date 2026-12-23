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
     * Saat ini Pengajar (instructor) disamakan penuh dengan Admin (admin).
     */
    private const PANEL_ROLES = ['admin', 'instructor'];

    /**
     * Validasi otorisasi role Admin & Pengajar.
     */
    private function checkAdmin()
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
    private function actorLabel($user): string
    {
        return ($user->role ?? 'admin') === 'instructor' ? 'Pengajar' : 'Admin';
    }

    /**
     * Data bersama untuk Template Frame (Navbar, Header, Footer).
     */
    private function getFrameData(): array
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
    // HALAMAN 2: MASTER TRYOUT, ATURAN KUOTA & STUDIO PENYUSUNAN PER KATEGORI
    // =========================================================================
    public function tryouts(Request $request)
    {
        $frame    = $this->getFrameData();
        $tryouts  = $this->getEnrichedTryouts();
        $programs = DB::table('programs')->orderBy('sort_order')->get();

        $allQuestionsRaw = DB::table('questions')
            ->leftJoin('topics', 'questions.topic_id', '=', 'topics.id')
            ->select(
                'questions.id',
                'questions.tryout_id',
                'questions.topic_id',
                'questions.category',
                'questions.chapter',
                'questions.sub_chapter',
                'questions.question_number',
                'questions.question_text',
                'questions.question_image',
                'questions.ideal_time_seconds',
                'questions.discussion_text',
                'questions.discussion_image',
                'questions.discussion_video_url',
                'topics.name as topic_name'
            )
            ->orderBy('questions.category')
            ->orderBy('questions.chapter')
            ->orderBy('questions.sub_chapter')
            ->orderBy('questions.id')
            ->get();

        $questionIds = $allQuestionsRaw->pluck('id')->all();
        $optionsByQ  = !empty($questionIds)
            ? DB::table('question_options')
                ->whereIn('question_id', $questionIds)
                ->orderBy('option_label')
                ->get()
                ->groupBy('question_id')
            : collect();

        $allPivots = DB::table('tryout_questions')
            ->orderBy('category_sort_order')
            ->orderBy('question_number')
            ->orderBy('id')
            ->get();

        $pivotsByTryout   = $allPivots->groupBy('tryout_id');
        $pivotsByQuestion = $allPivots->groupBy('question_id');
        $tryoutMap        = $tryouts->keyBy('id');

        // Lengkapi Bank Soal dengan Opsi A–E, Kunci Jawaban & Daftar Tryout Pemakai
        $allQuestionsPool = $allQuestionsRaw->map(function ($q) use ($optionsByQ, $pivotsByQuestion, $tryoutMap) {
            $opts      = $optionsByQ->get($q->id, collect())->values();
            $maxWeight = (int) ($opts->max('score_weight') ?? 0);
            $keyLabels = $opts->where('score_weight', $maxWeight)
                ->where('score_weight', '>', 0)
                ->pluck('option_label')
                ->implode(', ');

            $usedTryoutIds   = [];
            $usedTryoutCodes = [];

            if ($q->tryout_id && isset($tryoutMap[$q->tryout_id])) {
                $usedTryoutIds[]   = (int) $q->tryout_id;
                $usedTryoutCodes[] = $tryoutMap[$q->tryout_id]->code;
            }

            foreach ($pivotsByQuestion->get($q->id, collect()) as $pv) {
                $tid = (int) $pv->tryout_id;
                if (!in_array($tid, $usedTryoutIds, true) && isset($tryoutMap[$tid])) {
                    $usedTryoutIds[]   = $tid;
                    $usedTryoutCodes[] = $tryoutMap[$tid]->code;
                }
            }

            $q->category          = strtoupper(trim((string) ($q->category ?: 'TIU')));
            $q->chapter           = trim((string) ($q->chapter ?: 'Tanpa Bab'));
            $q->sub_chapter       = trim((string) ($q->sub_chapter ?: ($q->topic_name ?: 'Sub-Bab Umum')));
            $q->options           = $opts->map(fn ($op) => [
                'label'        => $op->option_label,
                'text'         => $op->option_text,
                'image'        => $op->option_image,
                'score_weight' => (int) $op->score_weight,
            ])->values()->all();
            $q->max_weight        = $maxWeight;
            $q->key_labels        = $keyLabels;
            $q->used_tryout_ids   = $usedTryoutIds;
            $q->used_tryout_codes = $usedTryoutCodes;
            $q->is_used_anywhere  = count($usedTryoutIds) > 0;

            return $q;
        })->values();

        $questionsById = $allQuestionsPool->keyBy('id');

        // Kelompokkan Soal per Tryout -> per Kategori (sesuai urutan tryout_category_rules)
        $readyCount      = 0;
        $incompleteCount = 0;

        foreach ($tryouts as $to) {
            $pivots = $pivotsByTryout->get($to->id, collect());

            // Sumber soal terpasang: prioritas pivot `tryout_questions`, fallback `questions.tryout_id`
            $attachedItems = collect();
            if ($pivots->count() > 0) {
                foreach ($pivots as $pv) {
                    if (!isset($questionsById[$pv->question_id])) {
                        continue;
                    }
                    $qClone                    = clone $questionsById[$pv->question_id];
                    $qClone->assigned_category = strtoupper(trim((string) ($pv->category ?: $qClone->category)));
                    $qClone->pivot_number      = (int) $pv->question_number;
                    $qClone->pivot_sort_order  = (int) $pv->category_sort_order;
                    $attachedItems->push($qClone);
                }
            } else {
                $directItems = $allQuestionsPool->where('tryout_id', $to->id)->values();
                $num         = 1;
                foreach ($directItems as $dq) {
                    $qClone                    = clone $dq;
                    $qClone->assigned_category = $dq->category;
                    $qClone->pivot_number      = $dq->question_number ?: $num;
                    $qClone->pivot_sort_order  = 99;
                    $attachedItems->push($qClone);
                    $num++;
                }
            }

            $groupedByCat = $attachedItems->groupBy('assigned_category');
            $rules        = collect($to->category_rules)->sortBy('sort_order')->values();

            $categoryGroups = [];
            $handledCats    = [];
            $allRulesMet    = $rules->count() > 0;
            $totalQuota     = 0;
            $totalShortage  = 0;

            foreach ($rules as $rl) {
                $catKey        = strtoupper(trim((string) $rl->category));
                $handledCats[] = $catKey;

                $catItems = $groupedByCat->get($catKey, collect())->values();
                $poolCnt  = $catItems->count();
                $quota    = (int) $rl->display_quota;
                $shortage = max(0, $quota - $poolCnt);
                $met      = $quota > 0 ? ($poolCnt >= $quota) : ($poolCnt > 0);
                $pct      = $quota > 0 ? min(100, (int) round(($poolCnt / $quota) * 100)) : ($poolCnt > 0 ? 100 : 0);

                if (!$met) {
                    $allRulesMet = false;
                }

                $totalQuota    += $quota;
                $totalShortage += $shortage;

                $categoryGroups[] = (object) [
                    'category'      => $catKey,
                    'sort_order'    => (int) $rl->sort_order,
                    'display_quota' => $quota,
                    'passing_grade' => (int) $rl->passing_grade,
                    'is_randomized' => (bool) $rl->is_randomized,
                    'has_rule'      => true,
                    'pool_count'    => $poolCnt,
                    'shortage'      => $shortage,
                    'is_fulfilled'  => $met,
                    'progress_pct'  => $pct,
                    'questions'     => $catItems,
                ];
            }

            // Jika ada soal terpasang di kategori yang belum terdaftar di `tryout_category_rules`
            foreach ($groupedByCat as $catKey => $catItems) {
                if (in_array($catKey, $handledCats, true)) {
                    continue;
                }
                $categoryGroups[] = (object) [
                    'category'      => $catKey,
                    'sort_order'    => count($categoryGroups) + 1,
                    'display_quota' => 0,
                    'passing_grade' => 0,
                    'is_randomized' => false,
                    'has_rule'      => false,
                    'pool_count'    => $catItems->count(),
                    'shortage'      => 0,
                    'is_fulfilled'  => false,
                    'progress_pct'  => 100,
                    'questions'     => $catItems->values(),
                ];
            }

            $to->category_groups        = $categoryGroups;
            $to->actual_questions_count = $attachedItems->count();
            $to->effective_question_ids = $attachedItems->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $to->total_quota_sum        = $totalQuota > 0 ? $totalQuota : (int) $to->total_questions;
            $to->total_shortage         = $totalShortage;

            if ($to->actual_questions_count === 0) {
                $to->readiness_status = 'empty';
                $incompleteCount++;
            } elseif ($allRulesMet && $totalShortage === 0) {
                $to->readiness_status = 'ready';
                $readyCount++;
            } else {
                $to->readiness_status = 'incomplete';
                $incompleteCount++;
            }
        }

        $tryoutStats = [
            'total_tryouts'         => $tryouts->count(),
            'active_tryouts'        => $tryouts->where('is_active', 1)->count(),
            'ready_tryouts'         => $readyCount,
            'incomplete_tryouts'    => $incompleteCount,
            'total_bank_questions'  => $allQuestionsPool->count(),
            'unused_bank_questions' => $allQuestionsPool->where('is_used_anywhere', false)->count(),
        ];

        $poolChapters = $allQuestionsPool->pluck('chapter')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        // Payload ringan untuk Tryout Composer JS
        $composerTryoutsPayload = $tryouts->map(fn ($to) => [
            'id'                         => (int) $to->id,
            'code'                       => $to->code,
            'title'                      => $to->title,
            'program_id'                 => (int) $to->program_id,
            'program_name'               => $to->program_name ?? 'Umum',
            'type'                       => $to->type,
            'duration_minutes'           => (int) $to->duration_minutes,
            'total_pool_questions'       => (int) $to->total_pool_questions,
            'total_questions'            => (int) $to->total_questions,
            'instruction'                => $to->instruction,
            'is_active'                  => (bool) $to->is_active,
            'is_randomized_per_category' => (bool) ($to->is_randomized_per_category ?? true),
            'category_rules'             => $to->category_rules,
            'question_ids'               => $to->effective_question_ids,
            'sync_url'                   => route('admin.tryouts.sync-questions', $to->id),
        ])->keyBy('id')->toArray();

        $composerBankPayload = $allQuestionsPool->map(fn ($q) => [
            'id'                   => (int) $q->id,
            'category'             => $q->category,
            'chapter'              => $q->chapter,
            'sub_chapter'          => $q->sub_chapter,
            'question_text'        => $q->question_text,
            'question_image'       => $q->question_image,
            'ideal_time_seconds'   => (int) $q->ideal_time_seconds,
            'discussion_text'      => $q->discussion_text,
            'discussion_image'     => $q->discussion_image,
            'discussion_video_url' => $q->discussion_video_url,
            'options'              => $q->options,
            'key_labels'           => $q->key_labels,
            'max_weight'           => (int) $q->max_weight,
            'used_tryout_ids'      => $q->used_tryout_ids,
            'used_tryout_codes'    => $q->used_tryout_codes,
            'is_used_anywhere'     => (bool) $q->is_used_anywhere,
        ])->values()->all();

        $focusTryoutId = $request->query('focus_tryout');
        $focusCategory = strtoupper(trim((string) $request->query('focus_category', '')));

        return view('admin.pages.tryouts', array_merge($frame, [
            'tryouts'                => $tryouts,
            'programs'               => $programs,
            'allQuestionsPool'       => $allQuestionsPool,
            'poolChapters'           => $poolChapters,
            'tryoutStats'            => $tryoutStats,
            'composerTryoutsPayload' => $composerTryoutsPayload,
            'composerBankPayload'    => $composerBankPayload,
            'focusTryoutId'          => $focusTryoutId,
            'focusCategory'          => $focusCategory,
        ]));
    }

    // =========================================================================
    // SINKRONISASI SUSUNAN SOAL TRYOUT DARI COMPOSER (PER KATEGORI & URUTAN)
    // =========================================================================
    public function syncTryoutQuestions(Request $request, $id)
    {
        $actor  = $this->checkAdmin();
        $tryout = DB::table('tryouts')->where('id', (int) $id)->first();
        if (!$tryout) {
            return redirect()->route('admin.tryouts.index')->with('error', 'Master Tryout tidak ditemukan.');
        }

        $rawIds = $request->input('question_ids_json');
        if (is_string($rawIds)) {
            $decoded     = json_decode($rawIds, true);
            $selectedIds = is_array($decoded) ? $decoded : [];
        } else {
            $selectedIds = $request->input('pool_question_ids', []);
        }

        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $selectedIds))));
        $focusCat    = strtoupper(trim((string) $request->input('focus_category', '')));

        DB::beginTransaction();
        try {
            $now   = now();
            $rules = DB::table('tryout_category_rules')
                ->where('tryout_id', $tryout->id)
                ->orderBy('sort_order')
                ->get();

            $categorySortMap = [];
            foreach ($rules as $rl) {
                $categorySortMap[strtoupper(trim((string) $rl->category))] = (int) $rl->sort_order;
            }

            DB::table('tryout_questions')->where('tryout_id', $tryout->id)->delete();

            // Pastikan legacy direct questions.tryout_id yang sudah dicabut tidak muncul sebagai fallback
            if (empty($selectedIds)) {
                DB::table('questions')->where('tryout_id', $tryout->id)->update(['tryout_id' => null]);
            }

            $qRows = !empty($selectedIds)
                ? DB::table('questions')->whereIn('id', $selectedIds)->get()->keyBy('id')
                : collect();

            // Susun soal mengikuti urutan kategori di `tryout_category_rules`, mempertahankan urutan pilihan
            $orderedPayload = [];
            foreach ($selectedIds as $orderIdx => $qid) {
                if (!isset($qRows[$qid])) {
                    continue;
                }
                $qObj     = $qRows[$qid];
                $catName  = strtoupper(trim((string) ($qObj->category ?: 'TIU')));
                $catOrder = $categorySortMap[$catName] ?? match ($catName) {
                    'TWK' => 1, 'TIU' => 2, 'TKP' => 3, 'MTK' => 4, default => 5,
                };

                $orderedPayload[] = [
                    'question_id'         => (int) $qObj->id,
                    'category'            => $catName,
                    'category_sort_order' => $catOrder,
                    'user_order'          => $orderIdx,
                ];
            }

            usort($orderedPayload, function ($a, $b) {
                return [$a['category_sort_order'], $a['user_order']] <=> [$b['category_sort_order'], $b['user_order']];
            });

            $insertBatch = [];
            $catCounts   = [];
            $num         = 1;

            foreach ($orderedPayload as $item) {
                $catCounts[$item['category']] = ($catCounts[$item['category']] ?? 0) + 1;
                $insertBatch[] = [
                    'tryout_id'           => $tryout->id,
                    'question_id'         => $item['question_id'],
                    'category'            => $item['category'],
                    'category_sort_order' => $item['category_sort_order'],
                    'question_number'     => $num++,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ];
            }

            if (!empty($insertBatch)) {
                DB::table('tryout_questions')->insert($insertBatch);
            }

            // Sinkronkan jumlah pool aktual pada setiap aturan kategori
            foreach ($rules as $rl) {
                $catKey = strtoupper(trim((string) $rl->category));
                DB::table('tryout_category_rules')
                    ->where('id', $rl->id)
                    ->update([
                        'available_pool_count' => (int) ($catCounts[$catKey] ?? 0),
                        'updated_at'           => $now,
                    ]);
            }

            DB::table('tryouts')->where('id', $tryout->id)->update([
                'total_pool_questions' => count($insertBatch),
                'updated_at'           => $now,
            ]);

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'sync_tryout_questions',
                description: "{$this->actorLabel($actor)} menyusun ulang kolam soal Tryout [{$tryout->code}] {$tryout->title}: total " . count($insertBatch) . ' soal.',
                subjectType: 'tryouts',
                subjectId: (int) $tryout->id,
                metadata: ['total_pool' => count($insertBatch), 'by_category' => $catCounts]
            );

            $redirectParams = ['focus_tryout' => $tryout->id];
            if ($focusCat !== '') {
                $redirectParams['focus_category'] = $focusCat;
            }

            return redirect()->route('admin.tryouts.index', $redirectParams)
                ->with('success', "Susunan kolam soal [{$tryout->code}] berhasil diperbarui (" . count($insertBatch) . ' soal terpasang)!');
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menyinkronkan kolam soal Tryout: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_SYNC_TRYOUT_QUESTIONS_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menyimpan susunan soal: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // LEPAS 1 SOAL SECARA CEPAT DARI KOLAM TRYOUT
    // =========================================================================
    public function detachTryoutQuestion(Request $request, $tryoutId, $questionId)
    {
        $actor  = $this->checkAdmin();
        $tryout = DB::table('tryouts')->where('id', (int) $tryoutId)->first();
        if (!$tryout) {
            return back()->with('error', 'Master Tryout tidak ditemukan.');
        }

        $focusCat = strtoupper(trim((string) $request->input('focus_category', '')));

        DB::beginTransaction();
        try {
            $now = now();

            $deletedPivot = DB::table('tryout_questions')
                ->where('tryout_id', $tryout->id)
                ->where('question_id', (int) $questionId)
                ->delete();

            // Lepas juga relasi langsung jika masih menunjuk ke tryout ini
            DB::table('questions')
                ->where('id', (int) $questionId)
                ->where('tryout_id', $tryout->id)
                ->update(['tryout_id' => null, 'updated_at' => $now]);

            // Rapikan penomoran ulang di pivot
            $remaining = DB::table('tryout_questions')
                ->where('tryout_id', $tryout->id)
                ->orderBy('category_sort_order')
                ->orderBy('question_number')
                ->orderBy('id')
                ->get();

            $catCounts = [];
            $num       = 1;
            foreach ($remaining as $row) {
                $catKey             = strtoupper(trim((string) $row->category));
                $catCounts[$catKey] = ($catCounts[$catKey] ?? 0) + 1;
                if ((int) $row->question_number !== $num) {
                    DB::table('tryout_questions')->where('id', $row->id)->update(['question_number' => $num]);
                }
                $num++;
            }

            $rules = DB::table('tryout_category_rules')->where('tryout_id', $tryout->id)->get();
            foreach ($rules as $rl) {
                $catKey = strtoupper(trim((string) $rl->category));
                DB::table('tryout_category_rules')->where('id', $rl->id)->update([
                    'available_pool_count' => (int) ($catCounts[$catKey] ?? 0),
                    'updated_at'           => $now,
                ]);
            }

            DB::table('tryouts')->where('id', $tryout->id)->update([
                'total_pool_questions' => $remaining->count(),
                'updated_at'           => $now,
            ]);

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'detach_tryout_question',
                description: "{$this->actorLabel($actor)} melepas soal #{$questionId} dari Tryout [{$tryout->code}] (deleted pivot: {$deletedPivot}).",
                subjectType: 'tryouts',
                subjectId: (int) $tryout->id,
                metadata: ['question_id' => (int) $questionId]
            );

            $redirectParams = ['focus_tryout' => $tryout->id];
            if ($focusCat !== '') {
                $redirectParams['focus_category'] = $focusCat;
            }

            return redirect()->route('admin.tryouts.index', $redirectParams)
                ->with('success', "Soal #{$questionId} berhasil dilepas dari Tryout [{$tryout->code}]. Soal tetap tersimpan di Bank Soal.");
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal melepas soal dari Tryout: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_DETACH_TRYOUT_QUESTION_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal melepas soal: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // HALAMAN 3: BANK SOAL TERPUSAT (TERKELOMPOK + STATUS PEMAKAIAN TRYOUT)
    // =========================================================================
    public function questions(Request $request)
    {
        $frame = $this->getFrameData();

        $topics = DB::table('topics')
            ->leftJoin('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->select('topics.*', 'subjects.name as subject_name', 'subjects.code as subject_code')
            ->orderBy('topics.category')
            ->orderBy('topics.chapter')
            ->orderBy('topics.name')
            ->get();

        $tryouts = DB::table('tryouts')
            ->orderBy('id')
            ->get();

        $allPivots     = DB::table('tryout_questions')->get();
        $pivotsByTo    = $allPivots->groupBy('tryout_id');
        $pivotsByQ     = $allPivots->groupBy('question_id');
        $directQCounts = DB::table('questions')
            ->select('tryout_id', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('tryout_id')
            ->groupBy('tryout_id')
            ->pluck('cnt', 'tryout_id');

        foreach ($tryouts as $to) {
            $pivotCount                 = $pivotsByTo->get($to->id, collect())->count();
            $to->actual_questions_count = $pivotCount > 0 ? $pivotCount : (int) ($directQCounts[$to->id] ?? 0);
        }

        $selectedTryoutId = $request->query('tryout_id', 'all');
        $selectedCategory = $request->query('category', 'all');
        $selectedChapter  = $request->query('chapter', 'all');
        $selectedTopicId  = $request->query('topic_id', 'all');
        $selectedUsage    = $request->query('usage_status', 'all');
        $selectedGroupBy  = $request->query('group_by', 'category_chapter');

        $qQuery = DB::table('questions')
            ->leftJoin('topics', 'questions.topic_id', '=', 'topics.id')
            ->select(
                'questions.*',
                'topics.name as topic_name'
            );

        if ($selectedTryoutId !== 'all' && is_numeric($selectedTryoutId)) {
            $pivotIds = DB::table('tryout_questions')
                ->where('tryout_id', (int) $selectedTryoutId)
                ->pluck('question_id')
                ->toArray();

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

        if ($selectedTopicId !== 'all' && is_numeric($selectedTopicId)) {
            $qQuery->where('questions.topic_id', (int) $selectedTopicId);
        }

        $questions = $qQuery
            ->orderBy('questions.category')
            ->orderBy('questions.chapter')
            ->orderBy('questions.sub_chapter')
            ->orderBy('questions.question_number')
            ->orderBy('questions.id')
            ->get();

        $questionIds = $questions->pluck('id')->all();
        $optionsByQ  = !empty($questionIds)
            ? DB::table('question_options')
                ->whereIn('question_id', $questionIds)
                ->orderBy('option_label')
                ->get()
                ->groupBy('question_id')
            : collect();

        $tryoutMap = $tryouts->keyBy('id');

        $questions = $questions->map(function ($q) use ($optionsByQ, $tryoutMap, $pivotsByQ) {
            $q->options     = $optionsByQ->get($q->id, collect())->values();
            $q->category    = strtoupper(trim($q->category ?: 'TIU'));
            $q->chapter     = trim($q->chapter ?: 'Tanpa Bab');
            $q->sub_chapter = trim($q->sub_chapter ?: ($q->topic_name ?: 'Sub-Bab Umum'));

            $usedTryouts = [];
            $seenIds     = [];

            if ($q->tryout_id && isset($tryoutMap[$q->tryout_id])) {
                $t             = $tryoutMap[$q->tryout_id];
                $seenIds[]     = (int) $t->id;
                $usedTryouts[] = (object) [
                    'id'              => (int) $t->id,
                    'code'            => $t->code,
                    'title'           => $t->title,
                    'question_number' => $q->question_number,
                    'source'          => 'direct',
                ];
            }

            foreach ($pivotsByQ->get($q->id, collect()) as $pv) {
                $tid = (int) $pv->tryout_id;
                if (!in_array($tid, $seenIds, true) && isset($tryoutMap[$tid])) {
                    $t             = $tryoutMap[$tid];
                    $seenIds[]     = $tid;
                    $usedTryouts[] = (object) [
                        'id'              => $tid,
                        'code'            => $t->code,
                        'title'           => $t->title,
                        'question_number' => $pv->question_number,
                        'source'          => 'pivot',
                    ];
                }
            }

            $q->used_tryouts          = $usedTryouts;
            $q->used_tryouts_count    = count($usedTryouts);
            $q->is_used_in_tryout     = count($usedTryouts) > 0;
            $q->assigned_tryout_codes = array_map(fn ($item) => $item->code, $usedTryouts);
            $q->tryout_code           = !empty($q->assigned_tryout_codes)
                ? implode(', ', $q->assigned_tryout_codes)
                : 'BANK UMUM';

            return $q;
        });

        if ($selectedUsage === 'used') {
            $questions = $questions->filter(fn ($q) => $q->is_used_in_tryout)->values();
        } elseif ($selectedUsage === 'unused') {
            $questions = $questions->filter(fn ($q) => !$q->is_used_in_tryout)->values();
        }

        $questionStats = [
            'total'       => $questions->count(),
            'used'        => $questions->where('is_used_in_tryout', true)->count(),
            'unused'      => $questions->where('is_used_in_tryout', false)->count(),
            'by_category' => $questions->groupBy('category')->map->count()->toArray(),
        ];

        $groupedQuestions = collect();
        if ($selectedGroupBy === 'sub_chapter') {
            $groupedQuestions = $questions->groupBy(function ($q) {
                return $q->category . '|||' . $q->chapter . '|||' . $q->sub_chapter;
            })->map(function ($items) {
                $first = $items->first();
                return (object) [
                    'key'      => md5($first->category . $first->chapter . $first->sub_chapter),
                    'category' => $first->category,
                    'title'    => $first->sub_chapter,
                    'subtitle' => 'Bab: ' . $first->chapter,
                    'count'    => $items->count(),
                    'used_cnt' => $items->where('is_used_in_tryout', true)->count(),
                    'items'    => $items->values(),
                ];
            })->values();
        } elseif ($selectedGroupBy === 'category_chapter') {
            $groupedQuestions = $questions->groupBy(function ($q) {
                return $q->category . '|||' . $q->chapter;
            })->map(function ($items) {
                $first       = $items->first();
                $subChapters = $items->pluck('sub_chapter')->unique()->values();
                return (object) [
                    'key'      => md5($first->category . $first->chapter),
                    'category' => $first->category,
                    'title'    => $first->chapter,
                    'subtitle' => $subChapters->count() . ' Sub-Bab: ' . $subChapters->take(3)->implode(', ') . ($subChapters->count() > 3 ? ', dst.' : ''),
                    'count'    => $items->count(),
                    'used_cnt' => $items->where('is_used_in_tryout', true)->count(),
                    'items'    => $items->values(),
                ];
            })->values();
        }

        if ($selectedTryoutId !== 'all' && is_numeric($selectedTryoutId)) {
            $maxPivot           = DB::table('tryout_questions')->where('tryout_id', (int) $selectedTryoutId)->max('question_number');
            $maxDirect          = DB::table('questions')->where('tryout_id', (int) $selectedTryoutId)->max('question_number');
            $nextQuestionNumber = max((int) $maxPivot, (int) $maxDirect) + 1;
        } else {
            $nextQuestionNumber = ((int) DB::table('questions')->max('question_number')) + 1;
        }

        $chapterList = DB::table('questions')
            ->select('chapter')
            ->whereNotNull('chapter')
            ->where('chapter', '!=', '')
            ->distinct()
            ->orderBy('chapter')
            ->pluck('chapter');

        return view('admin.pages.questions', array_merge($frame, compact(
            'tryouts',
            'topics',
            'questions',
            'groupedQuestions',
            'questionStats',
            'chapterList',
            'selectedTryoutId',
            'selectedCategory',
            'selectedChapter',
            'selectedTopicId',
            'selectedUsage',
            'selectedGroupBy',
            'nextQuestionNumber'
        )));
    }

    // =========================================================================
    // IMPORT MASSAL SOAL DARI COPY-PASTE SPREADSHEET (15 KOLOM, 1x SUBMIT)
    // =========================================================================
    public function bulkImportQuestions(Request $request)
    {
        $actor = $this->checkAdmin();

        $request->validate([
            'rows_json'          => 'required|string',
            'tryout_id'          => 'nullable|integer',
            'default_topic_id'   => 'nullable|integer',
            'ideal_time_seconds' => 'nullable|integer|min:5|max:600',
        ]);

        $rows = json_decode($request->input('rows_json'), true);
        if (!is_array($rows) || count($rows) === 0) {
            return back()->with('error', 'Data spreadsheet kosong atau format tidak valid.');
        }

        $targetTryoutId  = $request->filled('tryout_id') ? (int) $request->input('tryout_id') : null;
        $defaultTopicId  = $request->filled('default_topic_id') ? (int) $request->input('default_topic_id') : null;
        $defaultIdealSec = (int) $request->input('ideal_time_seconds', 50);
        $autoCreateTopic = $request->boolean('auto_create_topic', true);

        $subjectsByCode = DB::table('subjects')
            ->get()
            ->keyBy(fn ($s) => strtoupper(trim((string) $s->code)));
        $fallbackSubjectId = (int) (DB::table('subjects')->orderBy('id')->value('id') ?? 1);

        $existingTopics = DB::table('topics')->get();
        $topicLookup    = [];
        foreach ($existingTopics as $tp) {
            $kFull    = strtolower(trim($tp->category . '|' . $tp->chapter . '|' . $tp->name));
            $kCatName = strtolower(trim($tp->category . '|' . $tp->name));
            $kName    = strtolower(trim($tp->name));

            $topicLookup[$kFull]    = (int) $tp->id;
            $topicLookup[$kCatName] = $topicLookup[$kCatName] ?? (int) $tp->id;
            $topicLookup[$kName]    = $topicLookup[$kName] ?? (int) $tp->id;
        }

        $fallbackTopicId = $defaultTopicId ?: (int) (optional($existingTopics->first())->id ?? 0);

        $ruleSortMap = [];
        if ($targetTryoutId) {
            $ruleSortMap = DB::table('tryout_category_rules')
                ->where('tryout_id', $targetTryoutId)
                ->pluck('sort_order', 'category')
                ->mapWithKeys(fn ($v, $k) => [strtoupper(trim($k)) => (int) $v])
                ->toArray();

            $maxPivot   = (int) DB::table('tryout_questions')->where('tryout_id', $targetTryoutId)->max('question_number');
            $maxDirect  = (int) DB::table('questions')->where('tryout_id', $targetTryoutId)->max('question_number');
            $nextNumber = max($maxPivot, $maxDirect) + 1;
        } else {
            $nextNumber = ((int) DB::table('questions')->max('question_number')) + 1;
        }

        DB::beginTransaction();
        try {
            $now           = now();
            $insertedCount = 0;
            $skippedCount  = 0;
            $createdTopics = 0;
            $affectedCats  = [];

            foreach ($rows as $row) {
                $questionText = trim((string) ($row['question_text'] ?? ''));
                if ($questionText === '') {
                    $skippedCount++;
                    continue;
                }

                $category = strtoupper(trim((string) ($row['category'] ?? 'TIU')));
                if ($category === '') {
                    $category = 'TIU';
                }
                $chapter    = trim((string) ($row['chapter'] ?? 'Kemampuan Umum')) ?: 'Kemampuan Umum';
                $subChapter = trim((string) ($row['sub_chapter'] ?? 'Sub-Bab Umum')) ?: 'Sub-Bab Umum';
                $discussion = trim((string) ($row['discussion_text'] ?? ''));

                $kFull    = strtolower($category . '|' . $chapter . '|' . $subChapter);
                $kCatName = strtolower($category . '|' . $subChapter);
                $kName    = strtolower($subChapter);

                $topicId = $topicLookup[$kFull]
                    ?? $topicLookup[$kCatName]
                    ?? $topicLookup[$kName]
                    ?? null;

                if (!$topicId && $autoCreateTopic) {
                    $subjectId = isset($subjectsByCode[$category])
                        ? (int) $subjectsByCode[$category]->id
                        : $fallbackSubjectId;

                    $topicId = DB::table('topics')->insertGetId([
                        'subject_id'  => $subjectId,
                        'category'    => $category,
                        'chapter'     => $chapter,
                        'name'        => $subChapter,
                        'description' => "Sub-bab {$subChapter} ({$chapter})",
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ]);

                    $topicLookup[$kFull]    = $topicId;
                    $topicLookup[$kCatName] = $topicId;
                    $topicLookup[$kName]    = $topicId;
                    $createdTopics++;
                }

                if (!$topicId) {
                    $topicId = $fallbackTopicId;
                }

                $currentNumber = $nextNumber++;

                $questionId = DB::table('questions')->insertGetId([
                    'tryout_id'            => $targetTryoutId,
                    'topic_id'             => $topicId,
                    'category'             => $category,
                    'chapter'              => $chapter,
                    'sub_chapter'          => $subChapter,
                    'question_number'      => $currentNumber,
                    'question_text'        => $questionText,
                    'question_image'       => null,
                    'ideal_time_seconds'   => $defaultIdealSec,
                    'discussion_text'      => $discussion !== '' ? $discussion : null,
                    'discussion_image'     => null,
                    'discussion_video_url' => null,
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);

                $optionsBatch = [];
                foreach (['A', 'B', 'C', 'D', 'E'] as $lbl) {
                    $optText   = trim((string) ($row["option_{$lbl}"] ?? ''));
                    $rawWeight = $row["weight_{$lbl}"] ?? 0;
                    $weight    = max(0, min(5, (int) preg_replace('/[^0-9\-]/', '', (string) $rawWeight)));

                    $optionsBatch[] = [
                        'question_id'  => $questionId,
                        'option_label' => $lbl,
                        'option_text'  => $optText !== '' ? $optText : "Opsi {$lbl}",
                        'option_image' => null,
                        'score_weight' => $weight,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ];
                }
                DB::table('question_options')->insert($optionsBatch);

                if ($targetTryoutId) {
                    $catOrder = $ruleSortMap[$category] ?? match ($category) {
                        'TWK'   => 1,
                        'TIU'   => 2,
                        'TKP'   => 3,
                        'MTK'   => 4,
                        default => 5,
                    };

                    DB::table('tryout_questions')->insert([
                        'tryout_id'           => $targetTryoutId,
                        'question_id'         => $questionId,
                        'category'            => $category,
                        'category_sort_order' => $catOrder,
                        'question_number'     => $currentNumber,
                        'created_at'          => $now,
                        'updated_at'          => $now,
                    ]);

                    $affectedCats[$category] = true;
                }

                $insertedCount++;
            }

            if ($targetTryoutId && $insertedCount > 0) {
                $poolCount = DB::table('tryout_questions')->where('tryout_id', $targetTryoutId)->count();
                DB::table('tryouts')->where('id', $targetTryoutId)->update([
                    'total_pool_questions' => $poolCount,
                    'updated_at'           => $now,
                ]);

                foreach (array_keys($affectedCats) as $catKey) {
                    $catPoolCount = DB::table('tryout_questions')
                        ->where('tryout_id', $targetTryoutId)
                        ->where('category', $catKey)
                        ->count();

                    DB::table('tryout_category_rules')
                        ->where('tryout_id', $targetTryoutId)
                        ->where('category', $catKey)
                        ->update(['available_pool_count' => $catPoolCount]);
                }
            }

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_import_questions',
                description: "{$this->actorLabel($actor)} mengimpor massal {$insertedCount} soal dari spreadsheet" . ($targetTryoutId ? " ke Tryout #{$targetTryoutId}" : ' ke Bank Soal Umum') . '.',
                subjectType: 'questions',
                metadata: [
                    'inserted'       => $insertedCount,
                    'skipped'        => $skippedCount,
                    'created_topics' => $createdTopics,
                    'tryout_id'      => $targetTryoutId,
                ]
            );

            $msg = "Berhasil mengimpor {$insertedCount} soal sekaligus beserta opsi A–E!";
            if ($createdTopics > 0) {
                $msg .= " ({$createdTopics} sub-bab baru otomatis dibuat di kurikulum).";
            }
            if ($skippedCount > 0) {
                $msg .= " {$skippedCount} baris kosong dilewati.";
            }

            $redirectParams = $targetTryoutId ? ['tryout_id' => $targetTryoutId] : [];
            return redirect()->route('admin.questions.index', $redirectParams)->with('success', $msg);
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal mengimpor massal soal dari spreadsheet: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_BULK_IMPORT_QUESTIONS_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal mengimpor soal dari spreadsheet: ' . $e->getMessage());
        }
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
    // CRUD HANDLERS (SIMPAN / UPDATE)
    // =========================================================================
    public function saveTryout(Request $request)
    {
        $actor = $this->checkAdmin();

        $request->validate([
            'code'             => 'required|string|max:50',
            'title'            => 'required|string|max:255',
            'duration_minutes' => 'required|integer|min:1',
        ]);

        DB::beginTransaction();
        try {
            $now            = now();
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
            $seenCategories    = [];

            foreach ($ruleCategories as $idx => $cat) {
                $catClean = strtoupper(trim((string) $cat));
                if ($catClean === '' || in_array($catClean, $seenCategories, true)) {
                    continue;
                }
                $seenCategories[] = $catClean;

                $pool  = max(0, (int) ($rulePools[$idx] ?? 0));
                $quota = max(1, (int) ($ruleQuotas[$idx] ?? 1));
                $pg    = max(0, (int) ($rulePgs[$idx] ?? 0));
                $sort  = max(1, (int) ($ruleSorts[$idx] ?? ($idx + 1)));
                $rand  = isset($ruleRandoms[$idx]) ? (int) $ruleRandoms[$idx] : 1;

                $calculatedPool    += $pool;
                $calculatedDisplay += $quota;
                $validRules[]       = [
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
                'title'                      => trim((string) $request->input('title')),
                'code'                       => strtoupper(trim((string) $request->input('code'))),
                'type'                       => $request->input('type', 'full_skd'),
                'duration_minutes'           => (int) $request->input('duration_minutes', 60),
                'total_pool_questions'       => $calculatedPool > 0 ? $calculatedPool : (int) $request->input('total_pool_questions', 0),
                'total_questions'            => $calculatedDisplay > 0 ? $calculatedDisplay : (int) $request->input('total_questions', 20),
                'is_randomized_per_category' => $request->has('is_randomized_per_category') ? 1 : 0,
                'instruction'                => $request->input('instruction'),
                'is_active'                  => $request->has('is_active') ? 1 : 0,
                'updated_at'                 => $now,
            ];

            if ($id) {
                DB::table('tryouts')->where('id', (int) $id)->update($data);
                $tryoutId = (int) $id;
            } else {
                $data['created_at'] = $now;
                $tryoutId           = DB::table('tryouts')->insertGetId($data);
            }

            DB::table('tryout_category_rules')->where('tryout_id', $tryoutId)->delete();
            $categorySortMap = [];
            foreach ($validRules as $r) {
                $categorySortMap[$r['category']] = $r['sort_order'];
                DB::table('tryout_category_rules')->insert(array_merge($r, [
                    'tryout_id'  => $tryoutId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }

            if ($request->boolean('sync_pool_questions')) {
                $selectedQuestionIds = $request->input('pool_question_ids', []);
                DB::table('tryout_questions')->where('tryout_id', $tryoutId)->delete();

                if (!empty($selectedQuestionIds)) {
                    $qRows = DB::table('questions')->whereIn('id', $selectedQuestionIds)->get()->keyBy('id');
                    $num   = 1;
                    foreach ($selectedQuestionIds as $qid) {
                        if (!isset($qRows[$qid])) {
                            continue;
                        }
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
                            'created_at'          => $now,
                            'updated_at'          => $now,
                        ]);
                    }
                }
            } else {
                // Pertahankan soal yang sudah ada, namun selaraskan urutan kategori & hitung ulang pool aktual
                foreach ($categorySortMap as $catKey => $sortOrd) {
                    DB::table('tryout_questions')
                        ->where('tryout_id', $tryoutId)
                        ->where('category', $catKey)
                        ->update(['category_sort_order' => $sortOrd, 'updated_at' => $now]);
                }
            }

            $actualCounts = DB::table('tryout_questions')
                ->select('category', DB::raw('count(*) as total'))
                ->where('tryout_id', $tryoutId)
                ->groupBy('category')
                ->pluck('total', 'category');

            foreach ($validRules as $r) {
                DB::table('tryout_category_rules')
                    ->where('tryout_id', $tryoutId)
                    ->where('category', $r['category'])
                    ->update(['available_pool_count' => (int) ($actualCounts[$r['category']] ?? 0)]);
            }

            $newTotalPool = DB::table('tryout_questions')->where('tryout_id', $tryoutId)->count();
            DB::table('tryouts')->where('id', $tryoutId)->update([
                'total_pool_questions' => $newTotalPool,
                'updated_at'           => $now,
            ]);

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: $id ? 'update_tryout' : 'create_tryout',
                description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Master Tryout [{$data['code']}] {$data['title']}.",
                subjectType: 'tryouts',
                subjectId: $tryoutId,
                metadata: ['code' => $data['code'], 'total_questions' => $data['total_questions']]
            );

            return redirect()->route('admin.tryouts.index', ['focus_tryout' => $tryoutId])
                ->with('success', "Master Tryout [{$data['code']}] & Aturan Kategori berhasil disimpan!");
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
        $actor = $this->checkAdmin();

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
                $questionId          = DB::table('questions')->insertGetId($qData);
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
                description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " butir soal #{$questionId} (Kategori: {$category}, No: {$qData['question_number']}).",
                subjectType: 'questions',
                subjectId: $questionId,
                metadata: ['tryout_id' => $tryoutId, 'category' => $category]
            );

            return back()->with('success', 'Butir soal, gambar & opsi jawaban A–E berhasil disimpan!');
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menyimpan soal di Bank Soal: ' . $e->getMessage(),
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
        $actor = $this->checkAdmin();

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
            $matId              = DB::table('materials')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_material' : 'create_material',
            description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " materi ({$data['type']}): {$data['title']}.",
            subjectType: 'materials',
            subjectId: $matId
        );

        return redirect()->route('admin.materials.index')->with('success', 'Materi pembelajaran berhasil disimpan!');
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

    public function saveProgram(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $progId             = DB::table('programs')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_program' : 'create_program',
            description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Program: {$data['name']}.",
            subjectType: 'programs',
            subjectId: $progId
        );

        return redirect()->route('admin.curriculum.index')->with('success', 'Program berhasil disimpan!');
    }

    public function saveSubject(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $subjId             = DB::table('subjects')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_subject' : 'create_subject',
            description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Mata Uji: [{$data['code']}] {$data['name']}.",
            subjectType: 'subjects',
            subjectId: $subjId
        );

        return redirect()->route('admin.curriculum.index')->with('success', 'Mata Uji berhasil disimpan!');
    }

    public function saveTopic(Request $request)
    {
        $actor = $this->checkAdmin();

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
            $topicId            = DB::table('topics')->insertGetId($data);
        }

        ActivityLogger::log(
            module: 'admin',
            action: $id ? 'update_topic' : 'create_topic',
            description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Topik: {$data['name']} ({$data['category']}).",
            subjectType: 'topics',
            subjectId: $topicId
        );

        return redirect()->route('admin.curriculum.index')->with('success', 'Bab & Sub-Bab berhasil disimpan!');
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

    public function toggleStatus($table, $id, $column)
    {
        $actor = $this->checkAdmin();

        $allowed = ['tryouts', 'materials', 'packages', 'programs', 'subjects', 'site_settings', 'landing_menus', 'landing_features', 'user_accesses'];
        if (!in_array($table, $allowed, true)) {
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

        $allowed = ['tryouts', 'questions', 'materials', 'packages', 'programs', 'subjects', 'topics', 'site_settings', 'landing_menus', 'landing_features', 'users', 'transactions', 'user_accesses', 'competency_diagnostics'];
        if (!in_array($table, $allowed, true)) {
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
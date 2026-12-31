<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminTryoutController extends AdminAcademicController
{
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

        // Lengkapi Bank Soal dengan Opsi A-E, Kunci Jawaban, URL Gambar Siap Tampil & Daftar Tryout Pemakai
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

            $q->category             = strtoupper(trim((string) ($q->category ?: 'TIU')));
            $q->chapter              = trim((string) ($q->chapter ?: 'Tanpa Bab'));
            $q->sub_chapter          = trim((string) ($q->sub_chapter ?: ($q->topic_name ?: 'Sub-Bab Umum')));
            $q->question_image       = $this->nullableValue($q->question_image ?? null);
            $q->discussion_image     = $this->nullableValue($q->discussion_image ?? null);
            $q->discussion_text      = $this->nullableValue($q->discussion_text ?? null);
            $q->discussion_video_url = $this->nullableValue($q->discussion_video_url ?? null);
            $q->question_image_url   = $this->normalizeImageUrl($q->question_image);
            $q->discussion_image_url = $this->normalizeImageUrl($q->discussion_image);
            $q->options              = $opts->map(fn($op) => [
                'label'        => $op->option_label,
                'text'         => $op->option_text,
                'image'        => $this->normalizeImageUrl($op->option_image ?? null),
                'raw_image'    => $this->nullableValue($op->option_image ?? null),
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
            $to->effective_question_ids = $attachedItems->pluck('id')->map(fn($id) => (int) $id)->values()->all();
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
        $composerTryoutsPayload = $tryouts->map(fn($to) => [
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

        $composerBankPayload = $allQuestionsPool->map(fn($q) => [
            'id'                   => (int) $q->id,
            'category'             => $q->category,
            'chapter'              => $q->chapter,
            'sub_chapter'          => $q->sub_chapter,
            'question_text'        => $q->question_text,
            'question_image'       => $q->question_image_url,
            'ideal_time_seconds'   => (int) $q->ideal_time_seconds,
            'discussion_text'      => $q->discussion_text,
            'discussion_image'     => $q->discussion_image_url,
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
                            'TWK' => 1,
                            'TIU' => 2,
                            'TKP' => 3,
                            'MTK' => 4,
                            default => 5,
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
                    'TWK' => 1,
                    'TIU' => 2,
                    'TKP' => 3,
                    'MTK' => 4,
                    default => 5,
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
}

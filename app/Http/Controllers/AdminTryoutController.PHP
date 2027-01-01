<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminTryoutController extends AdminAcademicController
{
    /**
     * Klasifikasikan record tryout ke grup 'latihan' atau 'tryout'
     * tanpa perlu menambah kolom baru di database.
     */
    private function resolvePackageGroup(object $tryout): string
    {
        $type  = strtolower(trim((string) ($tryout->type ?? '')));
        $title = strtolower(trim((string) ($tryout->title ?? '')));
        $code  = strtoupper(trim((string) ($tryout->code ?? '')));

        if (
            $type === 'per_materi'
            || str_contains($title, 'latihan')
            || str_contains($title, 'drill')
            || str_starts_with($code, 'LAT')
            || str_starts_with($code, 'DRL')
        ) {
            return 'latihan';
        }

        return 'tryout';
    }

    /**
     * Ekstrak nama sub-bab dari judul berpola "... - [Nama Sub-Bab]".
     */
    private function extractBracketSubChapter(?string $title): ?string
    {
        if (!$title) {
            return null;
        }
        if (preg_match('/\[([^\]]+)\]/', $title, $m)) {
            $clean = trim($m[1]);
            return $clean !== '' ? $clean : null;
        }
        return null;
    }

    /**
     * Bangun seluruh dataset Studio Tryout (dipakai untuk render halaman penuh maupun AJAX refresh).
     */
    private function buildStudioData(?int $focusTryoutId = null, string $focusCategory = ''): array
    {
        $tryouts  = $this->getEnrichedTryouts();
        $programs = DB::table('programs')->orderBy('sort_order')->get();

        $topicsRaw = DB::table('topics')
            ->leftJoin('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->select(
                'topics.id',
                'topics.category',
                'topics.chapter',
                'topics.name',
                'subjects.code as subject_code'
            )
            ->orderBy('topics.category')
            ->orderBy('topics.chapter')
            ->orderBy('topics.name')
            ->get();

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

        // Lengkapi Bank Soal dengan Opsi A-E, Kunci Jawaban, URL Gambar & Daftar Tryout Pemakai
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

        // Kelompokkan Soal per Tryout -> per Kategori + deteksi grup (tryout vs latihan) & sub-bab
        $readyCount      = 0;
        $incompleteCount = 0;
        $maxPackageNum   = 0;

        foreach ($tryouts as $to) {
            $to->package_group        = $this->resolvePackageGroup($to);
            $to->detected_sub_chapter = $this->extractBracketSubChapter($to->title);

            if ($to->package_group === 'tryout' && preg_match('/paket\s*(\d+)/i', (string) $to->title, $pm)) {
                $maxPackageNum = max($maxPackageNum, (int) $pm[1]);
            }

            $pivots = $pivotsByTryout->get($to->id, collect());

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

            $attachedSubChapters = $attachedItems->pluck('sub_chapter')->filter()->unique()->values()->all();
            if ($to->detected_sub_chapter && !in_array($to->detected_sub_chapter, $attachedSubChapters, true)) {
                array_unshift($attachedSubChapters, $to->detected_sub_chapter);
            }

            $to->sub_chapters           = array_values(array_unique($attachedSubChapters));
            $to->categories_list        = collect($categoryGroups)->pluck('category')->filter()->unique()->values()->all();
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

        $tryoutOnlyList  = $tryouts->where('package_group', 'tryout')->values();
        $latihanOnlyList = $tryouts->where('package_group', 'latihan')->values();

        $groupedSections = [
            'tryout'  => $tryoutOnlyList,
            'latihan' => $latihanOnlyList,
        ];

        $tryoutStats = [
            'total_tryouts'         => $tryouts->count(),
            'tryout_only_count'     => $tryoutOnlyList->count(),
            'latihan_only_count'    => $latihanOnlyList->count(),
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

        // Hitung jumlah soal tersedia di Bank Soal per (category||sub_chapter) untuk info di Modal Bulk
        $bankCountByCatSub = [];
        foreach ($allQuestionsPool as $q) {
            $k = strtolower($q->category . '||' . $q->sub_chapter);
            $bankCountByCatSub[$k] = ($bankCountByCatSub[$k] ?? 0) + 1;
        }

        // Gabungkan katalog Sub-Bab dari tabel `topics` + `questions` + judul latihan
        $subChapterCatalog = [];
        $pushSubChapter    = function (string $cat, string $chap, string $sub) use (&$subChapterCatalog, $bankCountByCatSub) {
            $catClean  = strtoupper(trim($cat ?: 'TIU'));
            $chapClean = trim($chap ?: 'Umum');
            $subClean  = trim($sub);
            if ($subClean === '') {
                return;
            }
            $key = strtolower($catClean . '||' . $subClean);
            if (!isset($subChapterCatalog[$key])) {
                $subChapterCatalog[$key] = [
                    'category'        => $catClean,
                    'chapter'         => $chapClean,
                    'sub_chapter'     => $subClean,
                    'available_count' => (int) ($bankCountByCatSub[$key] ?? 0),
                ];
            }
        };

        foreach ($topicsRaw as $tp) {
            $pushSubChapter(
                (string) ($tp->category ?: ($tp->subject_code ?: 'TIU')),
                (string) ($tp->chapter ?: 'Umum'),
                (string) $tp->name
            );
        }
        foreach ($allQuestionsPool as $q) {
            $pushSubChapter($q->category, $q->chapter, $q->sub_chapter);
        }
        foreach ($tryouts as $to) {
            if ($to->detected_sub_chapter) {
                $firstCat = $to->categories_list[0] ?? 'TIU';
                $pushSubChapter($firstCat, 'Latihan Terdaftar', $to->detected_sub_chapter);
            }
        }

        $templateTopics = collect(array_values($subChapterCatalog))
            ->sortBy(fn($item) => $item['category'] . '|' . $item['chapter'] . '|' . $item['sub_chapter'])
            ->values();

        $poolSubChaptersByCat = $templateTopics
            ->groupBy('category')
            ->map(fn($items) => $items->pluck('sub_chapter')->unique()->values())
            ->toArray();

        $composerTryoutsPayload = $tryouts->map(fn($to) => [
            'id'                         => (int) $to->id,
            'code'                       => $to->code,
            'title'                      => $to->title,
            'program_id'                 => (int) $to->program_id,
            'program_name'               => $to->program_name ?? 'Umum',
            'type'                       => $to->type,
            'package_group'              => $to->package_group,
            'detected_sub_chapter'       => $to->detected_sub_chapter,
            'sub_chapters'               => $to->sub_chapters,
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

        $nextTryoutPackageNum = $maxPackageNum > 0 ? ($maxPackageNum + 1) : ($tryoutOnlyList->count() + 1);

        return [
            'tryouts'                => $tryouts,
            'groupedSections'        => $groupedSections,
            'programs'               => $programs,
            'allQuestionsPool'       => $allQuestionsPool,
            'poolChapters'           => $poolChapters,
            'poolSubChaptersByCat'   => $poolSubChaptersByCat,
            'templateTopics'         => $templateTopics->all(),
            'tryoutStats'            => $tryoutStats,
            'composerTryoutsPayload' => $composerTryoutsPayload,
            'composerBankPayload'    => $composerBankPayload,
            'nextTryoutPackageNum'   => $nextTryoutPackageNum,
            'focusTryoutId'          => $focusTryoutId,
            'focusCategory'          => strtoupper(trim($focusCategory)),
        ];
    }

    /**
     * Format payload JSON untuk refresh UI AJAX tanpa reload.
     */
    private function buildAjaxStudioPayload(?int $focusTryoutId = null, string $focusCategory = ''): array
    {
        $studio = $this->buildStudioData($focusTryoutId, $focusCategory);

        $htmlCards = view('admin.pages.partials.tryouts-list', [
            'tryouts'         => $studio['tryouts'],
            'groupedSections' => $studio['groupedSections'],
            'focusTryoutId'   => $studio['focusTryoutId'],
            'focusCategory'   => $studio['focusCategory'],
        ])->render();

        return [
            'stats'               => $studio['tryoutStats'],
            'composer_tryouts'    => $studio['composerTryoutsPayload'],
            'composer_bank'       => $studio['composerBankPayload'],
            'template_topics'     => $studio['templateTopics'],
            'sub_chapters_by_cat' => $studio['poolSubChaptersByCat'],
            'next_package_num'    => $studio['nextTryoutPackageNum'],
            'focus_tryout_id'     => $studio['focusTryoutId'],
            'focus_category'      => $studio['focusCategory'],
            'html_cards'          => $htmlCards,
        ];
    }

    public function tryouts(Request $request)
    {
        $focusTryoutId = $request->filled('focus_tryout') ? (int) $request->query('focus_tryout') : null;
        $focusCategory = strtoupper(trim((string) $request->query('focus_category', '')));

        if ($request->boolean('partial') || ($request->ajax() && $request->wantsJson())) {
            return response()->json([
                'success' => true,
                'studio'  => $this->buildAjaxStudioPayload($focusTryoutId, $focusCategory),
            ]);
        }

        $frame  = $this->getFrameData();
        $studio = $this->buildStudioData($focusTryoutId, $focusCategory);

        return view('admin.pages.tryouts', array_merge($frame, $studio));
    }

    public function saveTryout(Request $request)
    {
        // Tangani pembuatan banyak Tryout / Latihan sekaligus tanpa perlu route tambahan
        if ($request->boolean('bulk_mode')) {
            return $this->saveBulkTryouts($request);
        }

        $actor  = $this->checkAdmin();
        $isAjax = $request->expectsJson() || $request->ajax();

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

            $msg = "Paket [{$data['code']}] & Aturan Kategori berhasil disimpan!";

            if ($isAjax) {
                return response()->json([
                    'success'         => true,
                    'message'         => $msg,
                    'focus_tryout_id' => $tryoutId,
                    'studio'          => $this->buildAjaxStudioPayload($tryoutId),
                ]);
            }

            return redirect()->route('admin.tryouts.index', ['focus_tryout' => $tryoutId])
                ->with('success', $msg);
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

            if ($isAjax) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan paket: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Gagal menyimpan Tryout: ' . $e->getMessage());
        }
    }

    /**
     * Buat banyak Paket Tryout dan/atau Latihan Soal sekaligus dalam 1 transaksi (AJAX).
     */
    public function saveBulkTryouts(Request $request)
    {
        $actor  = $this->checkAdmin();
        $isAjax = $request->expectsJson() || $request->ajax();

        $rawItems = $request->input('items_json');
        $items    = is_string($rawItems) ? json_decode($rawItems, true) : $request->input('items', []);

        if (!is_array($items) || count($items) === 0) {
            $err = 'Daftar antrean masih kosong. Tambahkan minimal 1 Tryout atau Latihan terlebih dahulu.';
            return $isAjax
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->with('error', $err);
        }

        if (count($items) > 100) {
            $err = 'Maksimal 100 paket dapat dibuat dalam sekali penyimpanan.';
            return $isAjax
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->with('error', $err);
        }

        $defaultProgramId = (int) (DB::table('programs')->orderBy('sort_order')->value('id') ?? 1);
        $globalActive     = $request->boolean('all_active', true);
        $globalRandCat    = $request->boolean('all_randomized', true);

        // Siapkan pool soal ringan untuk keperluan Auto-Tarik Soal jika dicentang pada baris
        $usedQuestionIdsGlobal = DB::table('tryout_questions')
            ->distinct()
            ->pluck('question_id')
            ->map(fn($qid) => (int) $qid)
            ->flip()
            ->all();

        $bankQuestions = DB::table('questions')
            ->leftJoin('topics', 'questions.topic_id', '=', 'topics.id')
            ->select(
                'questions.id',
                'questions.tryout_id',
                'questions.category',
                'questions.sub_chapter',
                'topics.name as topic_name'
            )
            ->orderBy('questions.id')
            ->get()
            ->map(function ($q) use ($usedQuestionIdsGlobal) {
                $q->cat_norm = strtoupper(trim((string) ($q->category ?: 'TIU')));
                $q->sub_norm = strtolower(trim((string) ($q->sub_chapter ?: ($q->topic_name ?: ''))));
                $q->is_used  = !empty($q->tryout_id) || isset($usedQuestionIdsGlobal[(int) $q->id]);
                return $q;
            });

        $usedInBatch = [];

        DB::beginTransaction();
        try {
            $now                  = now();
            $createdIds           = [];
            $createdCodes         = [];
            $totalAutoAttached    = 0;
            $allowedTypes         = ['full_skd', 'per_materi', 'psikologi_koran', 'hafal_denah'];
            $existingCodesLookup  = DB::table('tryouts')
                ->pluck('code')
                ->map(fn($c) => strtoupper(trim((string) $c)))
                ->flip()
                ->all();

            foreach ($items as $idx => $item) {
                $rowNo = $idx + 1;
                if (!is_array($item)) {
                    continue;
                }

                $code  = strtoupper(trim((string) ($item['code'] ?? '')));
                $title = trim((string) ($item['title'] ?? ''));

                if ($code === '' || $title === '') {
                    DB::rollBack();
                    $err = "Baris #{$rowNo}: Kode Paket dan Judul wajib diisi.";
                    return $isAjax
                        ? response()->json(['success' => false, 'message' => $err], 422)
                        : back()->with('error', $err);
                }

                // Hindari bentrok kode persis sama bila membuat banyak paket sekaligus
                if (isset($existingCodesLookup[$code])) {
                    $baseCode = substr($code, 0, 44);
                    $suffix   = 2;
                    while (isset($existingCodesLookup[$baseCode . '-' . $suffix])) {
                        $suffix++;
                    }
                    $code = $baseCode . '-' . $suffix;
                }
                $existingCodesLookup[$code] = true;

                $programId = (int) ($item['program_id'] ?? $defaultProgramId);
                if ($programId <= 0) {
                    $programId = $defaultProgramId;
                }

                $type = trim((string) ($item['type'] ?? 'per_materi'));
                if (!in_array($type, $allowedTypes, true)) {
                    $type = 'per_materi';
                }

                $duration = max(1, (int) ($item['duration_minutes'] ?? 20));
                $inst     = isset($item['instruction']) ? trim((string) $item['instruction']) : null;
                $isActive = array_key_exists('is_active', $item) ? (bool) $item['is_active'] : $globalActive;
                $isRand   = array_key_exists('is_randomized_per_category', $item) ? (bool) $item['is_randomized_per_category'] : $globalRandCat;

                $rawRules       = is_array($item['rules'] ?? null) ? $item['rules'] : [];
                $validRules     = [];
                $seenCategories = [];
                $totalDisplay   = 0;

                foreach ($rawRules as $rIdx => $rl) {
                    if (!is_array($rl)) {
                        continue;
                    }
                    $catClean = strtoupper(trim((string) ($rl['category'] ?? '')));
                    if ($catClean === '' || in_array($catClean, $seenCategories, true)) {
                        continue;
                    }
                    $seenCategories[] = $catClean;

                    $quota = max(1, (int) ($rl['display_quota'] ?? 15));
                    $pg    = max(0, (int) ($rl['passing_grade'] ?? 0));
                    $sort  = max(1, (int) ($rl['sort_order'] ?? ($rIdx + 1)));
                    $rand  = array_key_exists('is_randomized', $rl) ? ((int) $rl['is_randomized'] ? 1 : 0) : 1;

                    $totalDisplay += $quota;
                    $validRules[]  = [
                        'category'             => $catClean,
                        'available_pool_count' => 0,
                        'display_quota'        => $quota,
                        'passing_grade'        => $pg,
                        'sort_order'           => $sort,
                        'is_randomized'        => $rand,
                    ];
                }

                // Fallback minimal 1 aturan kategori jika kosong
                if (empty($validRules)) {
                    $fallbackCat   = strtoupper(trim((string) ($item['category'] ?? 'TIU'))) ?: 'TIU';
                    $fallbackQuota = max(1, (int) ($item['display_quota'] ?? 15));
                    $fallbackPg    = max(0, (int) ($item['passing_grade'] ?? 0));
                    $totalDisplay  = $fallbackQuota;
                    $validRules[]  = [
                        'category'             => $fallbackCat,
                        'available_pool_count' => 0,
                        'display_quota'        => $fallbackQuota,
                        'passing_grade'        => $fallbackPg,
                        'sort_order'           => 1,
                        'is_randomized'        => 1,
                    ];
                }

                $tryoutId = DB::table('tryouts')->insertGetId([
                    'program_id'                 => $programId,
                    'title'                      => $title,
                    'code'                       => $code,
                    'type'                       => $type,
                    'duration_minutes'           => $duration,
                    'total_pool_questions'       => 0,
                    'total_questions'            => $totalDisplay,
                    'is_randomized_per_category' => $isRand ? 1 : 0,
                    'instruction'                => $inst !== '' ? $inst : null,
                    'is_active'                  => $isActive ? 1 : 0,
                    'created_at'                 => $now,
                    'updated_at'                 => $now,
                ]);

                $autoAttach    = !empty($item['auto_attach']);
                $targetSub     = trim((string) ($item['sub_chapter'] ?? ($this->extractBracketSubChapter($title) ?? '')));
                $targetSubNorm = strtolower($targetSub);

                $pivotInsert = [];
                $qNum        = 1;

                foreach ($validRules as $r) {
                    $attachedForCat = 0;

                    if ($autoAttach) {
                        $catKey     = $r['category'];
                        $needQuota  = $r['display_quota'];
                        $candidates = $bankQuestions->filter(function ($q) use ($catKey, $targetSubNorm) {
                            if ($q->cat_norm !== $catKey) {
                                return false;
                            }
                            if ($targetSubNorm !== '') {
                                return $q->sub_norm === $targetSubNorm || str_contains($q->sub_norm, $targetSubNorm);
                            }
                            return true;
                        })->sortBy(function ($q) use ($usedInBatch) {
                            $inBatch = isset($usedInBatch[(int) $q->id]) ? 1 : 0;
                            $wasUsed = $q->is_used ? 1 : 0;
                            return ($inBatch * 2) + $wasUsed;
                        })->take($needQuota);

                        foreach ($candidates as $cq) {
                            $pivotInsert[] = [
                                'tryout_id'           => $tryoutId,
                                'question_id'         => (int) $cq->id,
                                'category'            => $catKey,
                                'category_sort_order' => $r['sort_order'],
                                'question_number'     => $qNum++,
                                'created_at'          => $now,
                                'updated_at'          => $now,
                            ];
                            $usedInBatch[(int) $cq->id] = true;
                            $attachedForCat++;
                            $totalAutoAttached++;
                        }
                    }

                    DB::table('tryout_category_rules')->insert(array_merge($r, [
                        'tryout_id'            => $tryoutId,
                        'available_pool_count' => $attachedForCat,
                        'created_at'           => $now,
                        'updated_at'           => $now,
                    ]));
                }

                if (!empty($pivotInsert)) {
                    DB::table('tryout_questions')->insert($pivotInsert);
                    DB::table('tryouts')->where('id', $tryoutId)->update([
                        'total_pool_questions' => count($pivotInsert),
                        'updated_at'           => $now,
                    ]);
                }

                $createdIds[]   = $tryoutId;
                $createdCodes[] = $code;
            }

            if (empty($createdIds)) {
                DB::rollBack();
                $err = 'Tidak ada baris valid yang dapat disimpan.';
                return $isAjax
                    ? response()->json(['success' => false, 'message' => $err], 422)
                    : back()->with('error', $err);
            }

            DB::commit();

            $createdCount = count($createdIds);
            $focusId      = (int) $createdIds[0];

            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_create_tryouts',
                description: "{$this->actorLabel($actor)} membuat {$createdCount} paket Tryout/Latihan sekaligus (" . implode(', ', array_slice($createdCodes, 0, 8)) . ($createdCount > 8 ? ', ...' : '') . ').',
                subjectType: 'tryouts',
                subjectId: $focusId,
                metadata: [
                    'created_count'       => $createdCount,
                    'created_ids'         => $createdIds,
                    'total_auto_attached' => $totalAutoAttached,
                ]
            );

            $msg = "Berhasil membuat {$createdCount} paket Tryout/Latihan sekaligus!"
                . ($totalAutoAttached > 0 ? " ({$totalAutoAttached} soal otomatis terpasang dari Bank Soal)" : '');

            if ($isAjax) {
                return response()->json([
                    'success'         => true,
                    'message'         => $msg,
                    'created_count'   => $createdCount,
                    'created_ids'     => $createdIds,
                    'focus_tryout_id' => $focusId,
                    'studio'          => $this->buildAjaxStudioPayload($focusId),
                ]);
            }

            return redirect()->route('admin.tryouts.index', ['focus_tryout' => $focusId])->with('success', $msg);
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal membuat paket Tryout/Latihan massal: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_BULK_CREATE_TRYOUTS_FAILED',
                exception: $e
            );

            if ($isAjax) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan paket massal: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Gagal menyimpan paket massal: ' . $e->getMessage());
        }
    }

    public function syncTryoutQuestions(Request $request, $id)
    {
        $actor  = $this->checkAdmin();
        $isAjax = $request->expectsJson() || $request->ajax();

        $tryout = DB::table('tryouts')->where('id', (int) $id)->first();
        if (!$tryout) {
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => 'Master Tryout tidak ditemukan.'], 404);
            }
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

            if (empty($selectedIds)) {
                DB::table('questions')->where('tryout_id', $tryout->id)->update(['tryout_id' => null]);
            }

            $qRows = !empty($selectedIds)
                ? DB::table('questions')->whereIn('id', $selectedIds)->get()->keyBy('id')
                : collect();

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

            $msg = "Susunan kolam soal [{$tryout->code}] diperbarui (" . count($insertBatch) . ' soal terpasang)!';

            if ($isAjax) {
                return response()->json([
                    'success'         => true,
                    'message'         => $msg,
                    'focus_tryout_id' => (int) $tryout->id,
                    'focus_category'  => $focusCat,
                    'studio'          => $this->buildAjaxStudioPayload((int) $tryout->id, $focusCat),
                ]);
            }

            $redirectParams = ['focus_tryout' => $tryout->id];
            if ($focusCat !== '') {
                $redirectParams['focus_category'] = $focusCat;
            }

            return redirect()->route('admin.tryouts.index', $redirectParams)->with('success', $msg);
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

            if ($isAjax) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan susunan soal: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Gagal menyimpan susunan soal: ' . $e->getMessage());
        }
    }

    public function detachTryoutQuestion(Request $request, $tryoutId, $questionId)
    {
        $actor  = $this->checkAdmin();
        $isAjax = $request->expectsJson() || $request->ajax();

        $tryout = DB::table('tryouts')->where('id', (int) $tryoutId)->first();
        if (!$tryout) {
            if ($isAjax) {
                return response()->json(['success' => false, 'message' => 'Master Tryout tidak ditemukan.'], 404);
            }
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

            DB::table('questions')
                ->where('id', (int) $questionId)
                ->where('tryout_id', $tryout->id)
                ->update(['tryout_id' => null, 'updated_at' => $now]);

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

            $msg = "Soal #{$questionId} berhasil dilepas dari [{$tryout->code}]. Soal tetap tersimpan di Bank Soal.";

            if ($isAjax) {
                return response()->json([
                    'success'         => true,
                    'message'         => $msg,
                    'focus_tryout_id' => (int) $tryout->id,
                    'focus_category'  => $focusCat,
                    'studio'          => $this->buildAjaxStudioPayload((int) $tryout->id, $focusCat),
                ]);
            }

            $redirectParams = ['focus_tryout' => $tryout->id];
            if ($focusCat !== '') {
                $redirectParams['focus_category'] = $focusCat;
            }

            return redirect()->route('admin.tryouts.index', $redirectParams)->with('success', $msg);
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

            if ($isAjax) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal melepas soal: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Gagal melepas soal: ' . $e->getMessage());
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminAcademicController extends AdminController
{
    /**
     * Ubah isian kosong atau tanda strip ("-", "–", "—") menjadi NULL.
     */
    private function nullableValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || in_array($trimmed, ['-', '–', '—'], true)) {
            return null;
        }

        return $trimmed;
    }

    /**
     * Normalisasi URL gambar (soal, opsi A-E, pembahasan) agar link Google Drive
     * (/file/d/.../view) maupun path lokal bisa langsung tampil di tag <img>.
     */
    private function normalizeImageUrl(?string $url): ?string
    {
        $url = $this->nullableValue($url);
        if ($url === null) {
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

        // Jika path lokal (misal: storage/questions/soal1.png)
        return asset(ltrim($url, '/'));
    }

    // =========================================================================
    // 1. MASTER TRYOUT, ATURAN KUOTA & STUDIO PENYUSUNAN PER KATEGORI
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
            $q->options              = $opts->map(fn ($op) => [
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
    // 2. BANK SOAL TERPUSAT, IMPORT MASSAL 17 KOLOM & HAPUS MASSAL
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
                ->map(function ($op) {
                    $op->option_image     = $this->nullableValue($op->option_image ?? null);
                    $op->option_image_url = $this->normalizeImageUrl($op->option_image);
                    return $op;
                })
                ->groupBy('question_id')
            : collect();

        $tryoutMap = $tryouts->keyBy('id');

        $questions = $questions->map(function ($q) use ($optionsByQ, $tryoutMap, $pivotsByQ) {
            $q->options              = $optionsByQ->get($q->id, collect())->values();
            $q->category             = strtoupper(trim($q->category ?: 'TIU'));
            $q->chapter              = trim($q->chapter ?: 'Tanpa Bab');
            $q->sub_chapter          = trim($q->sub_chapter ?: ($q->topic_name ?: 'Sub-Bab Umum'));
            $q->question_image       = $this->nullableValue($q->question_image ?? null);
            $q->discussion_text      = $this->nullableValue($q->discussion_text ?? null);
            $q->discussion_image     = $this->nullableValue($q->discussion_image ?? null);
            $q->discussion_video_url = $this->nullableValue($q->discussion_video_url ?? null);
            $q->question_image_url   = $this->normalizeImageUrl($q->question_image);
            $q->discussion_image_url = $this->normalizeImageUrl($q->discussion_image);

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
            $category   = strtoupper(trim((string) ($this->nullableValue($request->input('category')) ?: ($topic->category ?? 'TIU'))));
            $chapter    = $this->nullableValue($request->input('chapter')) ?: ($topic->chapter ?? 'Kemampuan Umum');
            $subChapter = $this->nullableValue($request->input('sub_chapter')) ?: ($topic->name ?? 'Sub Bab Umum');
            $tryoutId   = $request->filled('tryout_id') ? (int) $request->input('tryout_id') : null;

            $qImage = $this->nullableValue($request->input('question_image'));
            $dText  = $this->nullableValue($request->input('discussion_text'));
            $dImage = $this->nullableValue($request->input('discussion_image'));
            $dVideo = $this->nullableValue($request->input('discussion_video_url'));

            $qData = [
                'tryout_id'            => $tryoutId,
                'topic_id'             => (int) $request->input('topic_id'),
                'category'             => $category,
                'chapter'              => $chapter,
                'sub_chapter'          => $subChapter,
                'question_number'      => (int) $request->input('question_number', 1),
                'question_text'        => trim((string) $request->input('question_text')),
                'question_image'       => $qImage,
                'ideal_time_seconds'   => (int) $request->input('ideal_time_seconds', 50),
                'discussion_text'      => $dText,
                'discussion_image'     => $dImage,
                'discussion_video_url' => $dVideo,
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
                $existingOpt = DB::table('question_options')
                    ->where('question_id', $questionId)
                    ->where('option_label', $lbl)
                    ->first();

                $optText    = $this->nullableValue($request->input("option_text_{$lbl}"));
                $optImg     = $this->nullableValue($request->input("option_image_{$lbl}"));
                $optPayload = [
                    'option_text'  => $optText ?? '',
                    'option_image' => $optImg,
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
                $questionText = $this->nullableValue($row['question_text'] ?? null);
                if ($questionText === null) {
                    $skippedCount++;
                    continue;
                }

                $rawCategory = $this->nullableValue($row['category'] ?? null);
                $category    = strtoupper($rawCategory ?? 'TIU');
                $chapter     = $this->nullableValue($row['chapter'] ?? null) ?? 'Kemampuan Umum';
                $subChapter  = $this->nullableValue($row['sub_chapter'] ?? null) ?? 'Sub-Bab Umum';

                // Isian "-" atau kosong otomatis di-NULL-kan
                $discussion      = $this->nullableValue($row['discussion_text'] ?? null);
                $questionImage   = $this->nullableValue($row['question_image'] ?? null);
                $discussionImage = $this->nullableValue($row['discussion_image'] ?? null);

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
                    'question_image'       => $questionImage,
                    'ideal_time_seconds'   => $defaultIdealSec,
                    'discussion_text'      => $discussion,
                    'discussion_image'     => $discussionImage,
                    'discussion_video_url' => null,
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);

                $optionsBatch = [];
                foreach (['A', 'B', 'C', 'D', 'E'] as $lbl) {
                    $optText   = $this->nullableValue($row["option_{$lbl}"] ?? null);
                    $rawWeight = $row["weight_{$lbl}"] ?? 0;
                    $cleanW    = preg_replace('/[^0-9\-]/', '', (string) $rawWeight);
                    $weight    = ($cleanW === '' || $cleanW === '-') ? 0 : max(0, min(5, (int) $cleanW));

                    $optionsBatch[] = [
                        'question_id'  => $questionId,
                        'option_label' => $lbl,
                        'option_text'  => $optText ?? '',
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
                description: "{$this->actorLabel($actor)} mengimpor massal {$insertedCount} soal dari spreadsheet (17 kolom)" . ($targetTryoutId ? " ke Tryout #{$targetTryoutId}" : ' ke Bank Soal Umum') . '.',
                subjectType: 'questions',
                metadata: [
                    'inserted'       => $insertedCount,
                    'skipped'        => $skippedCount,
                    'created_topics' => $createdTopics,
                    'tryout_id'      => $targetTryoutId,
                ]
            );

            $msg = "Berhasil mengimpor {$insertedCount} soal sekaligus beserta opsi A–E & lampiran gambar!";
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

    /**
     * Hapus beberapa soal terpilih sekaligus dan sinkronkan ulang kolam soal tryout terdampak.
     */
    public function bulkDeleteQuestions(Request $request)
    {
        $actor = $this->checkAdmin();

        $rawJson = $request->input('question_ids_json');
        if (is_string($rawJson) && trim($rawJson) !== '') {
            $decoded = json_decode($rawJson, true);
            $rawIds  = is_array($decoded) ? $decoded : [];
        } else {
            $rawIds = $request->input('question_ids', []);
        }

        $questionIds = array_values(array_unique(array_filter(array_map('intval', (array) $rawIds), fn ($v) => $v > 0)));

        if (empty($questionIds)) {
            return back()->with('error', 'Pilih minimal satu soal yang ingin dihapus.');
        }

        DB::beginTransaction();
        try {
            $now = now();

            // Kumpulkan seluruh tryout yang terdampak agar jumlah kolam soal & penomoran tetap sinkron
            $affectedTryoutIds = array_values(array_unique(array_merge(
                DB::table('tryout_questions')
                    ->whereIn('question_id', $questionIds)
                    ->pluck('tryout_id')
                    ->map(fn ($id) => (int) $id)
                    ->all(),
                DB::table('questions')
                    ->whereIn('id', $questionIds)
                    ->whereNotNull('tryout_id')
                    ->pluck('tryout_id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
            )));

            DB::table('question_options')->whereIn('question_id', $questionIds)->delete();
            DB::table('tryout_questions')->whereIn('question_id', $questionIds)->delete();
            $deletedCount = DB::table('questions')->whereIn('id', $questionIds)->delete();

            // Sinkronkan ulang setiap tryout yang terdampak
            foreach ($affectedTryoutIds as $tid) {
                $remaining = DB::table('tryout_questions')
                    ->where('tryout_id', $tid)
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
                        DB::table('tryout_questions')
                            ->where('id', $row->id)
                            ->update(['question_number' => $num, 'updated_at' => $now]);
                    }
                    $num++;
                }

                $rules = DB::table('tryout_category_rules')->where('tryout_id', $tid)->get();
                foreach ($rules as $rl) {
                    $catKey = strtoupper(trim((string) $rl->category));
                    DB::table('tryout_category_rules')
                        ->where('id', $rl->id)
                        ->update([
                            'available_pool_count' => (int) ($catCounts[$catKey] ?? 0),
                            'updated_at'           => $now,
                        ]);
                }

                DB::table('tryouts')->where('id', $tid)->update([
                    'total_pool_questions' => $remaining->count(),
                    'updated_at'           => $now,
                ]);
            }

            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_delete_questions',
                description: "{$this->actorLabel($actor)} menghapus massal {$deletedCount} butir soal dari Bank Soal.",
                subjectType: 'questions',
                metadata: [
                    'deleted_count'       => $deletedCount,
                    'question_ids'        => $questionIds,
                    'affected_tryout_ids' => $affectedTryoutIds,
                ]
            );

            return back()->with('success', "Berhasil menghapus {$deletedCount} soal terpilih dari Bank Soal!");
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menghapus massal soal di Bank Soal: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_BULK_DELETE_QUESTIONS_FAILED',
                exception: $e
            );
            return back()->with('error', 'Gagal menghapus soal terpilih: ' . $e->getMessage());
        }
    }

    // =========================================================================
    // 3. VIDEO MATERI & MODUL PDF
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

    public function saveMaterial(Request $request)
    {
        $actor = $this->checkAdmin();

        $request->validate([
            'topic_id'    => 'required|integer',
            'title'       => 'required|string|max:255',
            'content_url' => 'required|string',
        ]);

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

    // =========================================================================
    // 4. KURIKULUM (PROGRAM, MATA UJI, BAB & SUB-BAB) — AJAX & BULK INSERT
    // =========================================================================

    /**
     * Kumpulkan seluruh dataset Kurikulum beserta statistik & metadata relasi
     * agar halaman Blade maupun refresh AJAX selalu sinkron 100%.
     */
    private function buildCurriculumPayload(): array
    {
        $subjectsPerProgram = DB::table('subjects')
            ->select('program_id', DB::raw('COUNT(*) as total'))
            ->groupBy('program_id')
            ->pluck('total', 'program_id');

        $tryoutsPerProgram = DB::table('tryouts')
            ->select('program_id', DB::raw('COUNT(*) as total'))
            ->whereNotNull('program_id')
            ->groupBy('program_id')
            ->pluck('total', 'program_id');

        $topicsPerSubject = DB::table('topics')
            ->select('subject_id', DB::raw('COUNT(*) as total'))
            ->groupBy('subject_id')
            ->pluck('total', 'subject_id');

        $questionsPerTopic = DB::table('questions')
            ->select('topic_id', DB::raw('COUNT(*) as total'))
            ->whereNotNull('topic_id')
            ->groupBy('topic_id')
            ->pluck('total', 'topic_id');

        $materialsPerTopic = DB::table('materials')
            ->select('topic_id', DB::raw('COUNT(*) as total'))
            ->whereNotNull('topic_id')
            ->groupBy('topic_id')
            ->pluck('total', 'topic_id');

        $programs = DB::table('programs')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function ($pr) use ($subjectsPerProgram, $tryoutsPerProgram) {
                $pr->id               = (int) $pr->id;
                $pr->sort_order       = (int) ($pr->sort_order ?? 1);
                $pr->show_on_homepage = (bool) ($pr->show_on_homepage ?? false);
                $pr->subjects_count   = (int) ($subjectsPerProgram[$pr->id] ?? 0);
                $pr->tryouts_count    = (int) ($tryoutsPerProgram[$pr->id] ?? 0);
                return $pr;
            })
            ->values();

        $subjects = DB::table('subjects')
            ->leftJoin('programs', 'subjects.program_id', '=', 'programs.id')
            ->select('subjects.*', 'programs.name as program_name')
            ->orderBy('subjects.program_id')
            ->orderBy('subjects.id')
            ->get()
            ->map(function ($sb) use ($topicsPerSubject) {
                $sb->id            = (int) $sb->id;
                $sb->program_id    = (int) $sb->program_id;
                $sb->code          = strtoupper(trim((string) ($sb->code ?: 'TIU')));
                $sb->passing_grade = (int) ($sb->passing_grade ?? 0);
                $sb->is_displayed  = (bool) ($sb->is_displayed ?? true);
                $sb->topics_count  = (int) ($topicsPerSubject[$sb->id] ?? 0);
                return $sb;
            })
            ->values();

        $topics = DB::table('topics')
            ->leftJoin('subjects', 'topics.subject_id', '=', 'subjects.id')
            ->leftJoin('programs', 'subjects.program_id', '=', 'programs.id')
            ->select(
                'topics.*',
                'subjects.name as subject_name',
                'subjects.code as subject_code',
                'subjects.program_id as program_id',
                'programs.name as program_name'
            )
            ->orderBy('topics.category')
            ->orderBy('topics.chapter')
            ->orderBy('topics.name')
            ->orderBy('topics.id')
            ->get()
            ->map(function ($tp) use ($questionsPerTopic, $materialsPerTopic) {
                $tp->id              = (int) $tp->id;
                $tp->subject_id      = (int) $tp->subject_id;
                $tp->program_id      = $tp->program_id ? (int) $tp->program_id : null;
                $tp->category        = strtoupper(trim((string) ($tp->category ?: ($tp->subject_code ?: 'TIU'))));
                $tp->chapter         = trim((string) ($tp->chapter ?: 'Kemampuan Umum'));
                $tp->questions_count = (int) ($questionsPerTopic[$tp->id] ?? 0);
                $tp->materials_count = (int) ($materialsPerTopic[$tp->id] ?? 0);
                return $tp;
            })
            ->values();

        $defaultCategories = ['TWK', 'TIU', 'TKP', 'MTK', 'PSIKOTES'];
        $categories        = collect($defaultCategories)
            ->merge($subjects->pluck('code'))
            ->merge($topics->pluck('category'))
            ->map(fn ($c) => strtoupper(trim((string) $c)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $chapters = $topics
            ->pluck('chapter')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $stats = [
            'total_programs'     => $programs->count(),
            'homepage_programs'  => $programs->where('show_on_homepage', true)->count(),
            'total_subjects'     => $subjects->count(),
            'displayed_subjects' => $subjects->where('is_displayed', true)->count(),
            'total_topics'       => $topics->count(),
            'total_chapters'     => count($chapters),
            'total_questions'    => (int) $topics->sum('questions_count'),
            'total_materials'    => (int) $topics->sum('materials_count'),
        ];

        return [
            'programs'   => $programs,
            'subjects'   => $subjects,
            'topics'     => $topics,
            'categories' => $categories,
            'chapters'   => $chapters,
            'stats'      => $stats,
        ];
    }

    /**
     * Cek apakah request menginginkan response JSON (AJAX / Fetch).
     */
    private function wantsCurriculumJson(Request $request): bool
    {
        return $request->expectsJson() || $request->ajax() || $request->boolean('as_json');
    }

    /**
     * Halaman Utama Kurikulum (Program, Mata Uji, Bab & Sub-Bab).
     */
    public function curriculum()
    {
        $frame   = $this->getFrameData();
        $payload = $this->buildCurriculumPayload();

        return view('admin.pages.curriculum', array_merge($frame, $payload, [
            'curriculumPayload' => $payload,
        ]));
    }

    /**
     * Endpoint JSON untuk refresh data Kurikulum secara real-time via AJAX.
     */
    public function curriculumData()
    {
        $this->checkAdmin();

        return response()->json([
            'success' => true,
            'data'    => $this->buildCurriculumPayload(),
        ]);
    }

    /**
     * Simpan 1 Program (Insert / Update) — Mendukung AJAX JSON & Form Submit biasa.
     */
    public function saveProgram(Request $request)
    {
        $actor = $this->checkAdmin();

        $validated = $request->validate([
            'id'                => 'nullable|integer|exists:programs,id',
            'name'              => 'required|string|max:180',
            'badge_text'        => 'nullable|string|max:100',
            'description'       => 'nullable|string|max:1000',
            'custom_stat_label' => 'nullable|string|max:120',
            'sort_order'        => 'nullable|integer|min:0|max:9999',
        ]);

        try {
            $id   = $validated['id'] ?? null;
            $name = trim($validated['name']);
            $now  = now();

            $showOnHomepage = $request->has('show_on_homepage')
                ? ($request->boolean('show_on_homepage') ? 1 : 0)
                : 0;

            $data = [
                'name'              => $name,
                'slug'              => Str::slug($name),
                'badge_text'        => $this->nullableValue($request->input('badge_text')),
                'description'       => $this->nullableValue($request->input('description')),
                'custom_stat_label' => $this->nullableValue($request->input('custom_stat_label')),
                'show_on_homepage'  => $showOnHomepage,
                'sort_order'        => max(1, (int) ($request->input('sort_order') ?: 1)),
                'updated_at'        => $now,
            ];

            if ($id) {
                DB::table('programs')->where('id', (int) $id)->update($data);
                $progId = (int) $id;
            } else {
                $data['created_at'] = $now;
                $progId             = DB::table('programs')->insertGetId($data);
            }

            ActivityLogger::log(
                module: 'admin',
                action: $id ? 'update_program' : 'create_program',
                description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Program: {$data['name']}.",
                subjectType: 'programs',
                subjectId: $progId
            );

            $message = $id
                ? "Program \"{$data['name']}\" berhasil diperbarui!"
                : "Program \"{$data['name']}\" berhasil ditambahkan!";

            if ($this->wantsCurriculumJson($request)) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'id'      => $progId,
                    'data'    => $this->buildCurriculumPayload(),
                ]);
            }

            return redirect()->route('admin.curriculum.index')->with('success', $message);
        } catch (\Throwable $e) {
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menyimpan Program: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_SAVE_PROGRAM_FAILED',
                exception: $e
            );

            if ($this->wantsCurriculumJson($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan Program: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Gagal menyimpan Program: ' . $e->getMessage());
        }
    }

    /**
     * Bulk Insert beberapa Program sekaligus via AJAX.
     */
    public function bulkSavePrograms(Request $request)
    {
        $actor = $this->checkAdmin();

        $rows = $request->input('rows');
        if (is_string($rows)) {
            $rows = json_decode($rows, true);
        }

        if (!is_array($rows) || empty($rows)) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal masukkan satu baris Program yang valid.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $now           = now();
            $nextSort      = ((int) DB::table('programs')->max('sort_order')) + 1;
            $insertedIds   = [];
            $insertedNames = [];
            $skippedCount  = 0;

            foreach ($rows as $row) {
                $name = $this->nullableValue($row['name'] ?? null);
                if ($name === null) {
                    $skippedCount++;
                    continue;
                }

                $sortOrder = isset($row['sort_order']) && is_numeric($row['sort_order']) && (int) $row['sort_order'] > 0
                    ? (int) $row['sort_order']
                    : $nextSort++;

                $showHome = array_key_exists('show_on_homepage', $row)
                    ? (filter_var($row['show_on_homepage'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0)
                    : 1;

                $id = DB::table('programs')->insertGetId([
                    'name'              => Str::limit($name, 180, ''),
                    'slug'              => Str::slug($name),
                    'badge_text'        => $this->nullableValue($row['badge_text'] ?? null),
                    'description'       => $this->nullableValue($row['description'] ?? null),
                    'custom_stat_label' => $this->nullableValue($row['custom_stat_label'] ?? null),
                    'show_on_homepage'  => $showHome,
                    'sort_order'        => $sortOrder,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);

                $insertedIds[]   = $id;
                $insertedNames[] = $name;
            }

            if (empty($insertedIds)) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada baris Program yang diisi. Mohon lengkapi nama program.',
                ], 422);
            }

            DB::commit();

            $count = count($insertedIds);
            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_create_programs',
                description: "{$this->actorLabel($actor)} menambahkan massal {$count} Program sekaligus (" . implode(', ', array_slice($insertedNames, 0, 5)) . ($count > 5 ? ', dst.' : '') . ').',
                subjectType: 'programs',
                metadata: ['inserted_count' => $count, 'ids' => $insertedIds]
            );

            $msg = "Berhasil menambahkan {$count} Program sekaligus!";
            if ($skippedCount > 0) {
                $msg .= " ({$skippedCount} baris kosong dilewati).";
            }

            return response()->json([
                'success'        => true,
                'message'        => $msg,
                'inserted_count' => $count,
                'data'           => $this->buildCurriculumPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal bulk insert Program: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_BULK_SAVE_PROGRAMS_FAILED',
                exception: $e
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan massal Program: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Simpan 1 Mata Uji (Insert / Update) — Mendukung AJAX JSON & Form Submit biasa.
     */
    public function saveSubject(Request $request)
    {
        $actor = $this->checkAdmin();

        $validated = $request->validate([
            'id'            => 'nullable|integer|exists:subjects,id',
            'program_id'    => 'required|integer|exists:programs,id',
            'name'          => 'required|string|max:180',
            'code'          => 'required|string|max:30',
            'passing_grade' => 'required|integer|min:0|max:1000',
        ]);

        try {
            $id  = $validated['id'] ?? null;
            $now = now();

            $isDisplayed = $request->has('is_displayed')
                ? ($request->boolean('is_displayed') ? 1 : 0)
                : 0;

            $data = [
                'program_id'    => (int) $validated['program_id'],
                'name'          => trim($validated['name']),
                'code'          => strtoupper(trim($validated['code'])),
                'passing_grade' => (int) $validated['passing_grade'],
                'is_displayed'  => $isDisplayed,
                'updated_at'    => $now,
            ];

            if ($id) {
                DB::table('subjects')->where('id', (int) $id)->update($data);
                $subjId = (int) $id;
            } else {
                $data['created_at'] = $now;
                $subjId             = DB::table('subjects')->insertGetId($data);
            }

            ActivityLogger::log(
                module: 'admin',
                action: $id ? 'update_subject' : 'create_subject',
                description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Mata Uji: [{$data['code']}] {$data['name']}.",
                subjectType: 'subjects',
                subjectId: $subjId
            );

            $message = $id
                ? "Mata Uji [{$data['code']}] {$data['name']} berhasil diperbarui!"
                : "Mata Uji [{$data['code']}] {$data['name']} berhasil ditambahkan!";

            if ($this->wantsCurriculumJson($request)) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'id'      => $subjId,
                    'data'    => $this->buildCurriculumPayload(),
                ]);
            }

            return redirect()->route('admin.curriculum.index')->with('success', $message);
        } catch (\Throwable $e) {
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menyimpan Mata Uji: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_SAVE_SUBJECT_FAILED',
                exception: $e
            );

            if ($this->wantsCurriculumJson($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan Mata Uji: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Gagal menyimpan Mata Uji: ' . $e->getMessage());
        }
    }

    /**
     * Bulk Insert beberapa Mata Uji sekaligus via AJAX.
     */
    public function bulkSaveSubjects(Request $request)
    {
        $actor = $this->checkAdmin();

        $rows = $request->input('rows');
        if (is_string($rows)) {
            $rows = json_decode($rows, true);
        }

        if (!is_array($rows) || empty($rows)) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal masukkan satu baris Mata Uji yang valid.',
            ], 422);
        }

        $defaultProgramId = $request->filled('default_program_id') ? (int) $request->input('default_program_id') : null;
        $validProgramIds  = DB::table('programs')->pluck('id')->map(fn ($id) => (int) $id)->all();

        DB::beginTransaction();
        try {
            $now          = now();
            $insertedIds  = [];
            $skippedCount = 0;

            foreach ($rows as $idx => $row) {
                $name = $this->nullableValue($row['name'] ?? null);
                if ($name === null) {
                    $skippedCount++;
                    continue;
                }

                $programId = isset($row['program_id']) && is_numeric($row['program_id'])
                    ? (int) $row['program_id']
                    : $defaultProgramId;

                if (!$programId || !in_array($programId, $validProgramIds, true)) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Baris #' . ($idx + 1) . ' ("' . $name . '") belum memilih Program yang valid.',
                    ], 422);
                }

                $code         = strtoupper($this->nullableValue($row['code'] ?? null) ?? 'TIU');
                $passingGrade = isset($row['passing_grade']) && is_numeric($row['passing_grade'])
                    ? max(0, (int) $row['passing_grade'])
                    : 65;
                $isDisplayed  = array_key_exists('is_displayed', $row)
                    ? (filter_var($row['is_displayed'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0)
                    : 1;

                $insertedIds[] = DB::table('subjects')->insertGetId([
                    'program_id'    => $programId,
                    'name'          => Str::limit($name, 180, ''),
                    'code'          => Str::limit($code, 30, ''),
                    'passing_grade' => $passingGrade,
                    'is_displayed'  => $isDisplayed,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
            }

            if (empty($insertedIds)) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada baris Mata Uji yang diisi. Mohon lengkapi nama mata uji.',
                ], 422);
            }

            DB::commit();

            $count = count($insertedIds);
            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_create_subjects',
                description: "{$this->actorLabel($actor)} menambahkan massal {$count} Mata Uji sekaligus.",
                subjectType: 'subjects',
                metadata: ['inserted_count' => $count, 'ids' => $insertedIds]
            );

            $msg = "Berhasil menambahkan {$count} Mata Uji sekaligus!";
            if ($skippedCount > 0) {
                $msg .= " ({$skippedCount} baris kosong dilewati).";
            }

            return response()->json([
                'success'        => true,
                'message'        => $msg,
                'inserted_count' => $count,
                'data'           => $this->buildCurriculumPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal bulk insert Mata Uji: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_BULK_SAVE_SUBJECTS_FAILED',
                exception: $e
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan massal Mata Uji: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Simpan 1 Bab & Sub-Bab (Insert / Update) — Mendukung AJAX JSON & Form Submit biasa.
     */
    public function saveTopic(Request $request)
    {
        $actor = $this->checkAdmin();

        $validated = $request->validate([
            'id'          => 'nullable|integer|exists:topics,id',
            'subject_id'  => 'required|integer|exists:subjects,id',
            'category'    => 'nullable|string|max:30',
            'chapter'     => 'required|string|max:180',
            'name'        => 'required|string|max:200',
            'description' => 'nullable|string|max:1000',
        ]);

        try {
            $id      = $validated['id'] ?? null;
            $subject = DB::table('subjects')->where('id', (int) $validated['subject_id'])->first();
            $now     = now();

            $category = strtoupper(trim((string) ($this->nullableValue($request->input('category')) ?: ($subject->code ?? 'TIU'))));

            $data = [
                'subject_id'  => (int) $validated['subject_id'],
                'category'    => $category,
                'chapter'     => trim($validated['chapter']),
                'name'        => trim($validated['name']),
                'description' => $this->nullableValue($request->input('description')),
                'updated_at'  => $now,
            ];

            if ($id) {
                DB::table('topics')->where('id', (int) $id)->update($data);
                $topicId = (int) $id;
            } else {
                $data['created_at'] = $now;
                $topicId            = DB::table('topics')->insertGetId($data);
            }

            ActivityLogger::log(
                module: 'admin',
                action: $id ? 'update_topic' : 'create_topic',
                description: "{$this->actorLabel($actor)} " . ($id ? 'memperbarui' : 'menambahkan') . " Topik: {$data['name']} ({$data['category']} - {$data['chapter']}).",
                subjectType: 'topics',
                subjectId: $topicId
            );

            $message = $id
                ? "Sub-Bab \"{$data['name']}\" berhasil diperbarui!"
                : "Sub-Bab \"{$data['name']}\" berhasil ditambahkan!";

            if ($this->wantsCurriculumJson($request)) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'id'      => $topicId,
                    'data'    => $this->buildCurriculumPayload(),
                ]);
            }

            return redirect()->route('admin.curriculum.index')->with('success', $message);
        } catch (\Throwable $e) {
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal menyimpan Topik/Sub-Bab: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_SAVE_TOPIC_FAILED',
                exception: $e
            );

            if ($this->wantsCurriculumJson($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menyimpan Bab & Sub-Bab: ' . $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Gagal menyimpan Bab & Sub-Bab: ' . $e->getMessage());
        }
    }

    /**
     * Bulk Insert beberapa Bab & Sub-Bab sekaligus via AJAX.
     * Mendukung nilai default Mata Uji, Kategori, dan Bab dari header form
     * maupun nilai spesifik per baris.
     */
    public function bulkSaveTopics(Request $request)
    {
        $actor = $this->checkAdmin();

        $rows = $request->input('rows');
        if (is_string($rows)) {
            $rows = json_decode($rows, true);
        }

        if (!is_array($rows) || empty($rows)) {
            return response()->json([
                'success' => false,
                'message' => 'Minimal masukkan satu baris Bab & Sub-Bab yang valid.',
            ], 422);
        }

        $defaultSubjectId = $request->filled('default_subject_id') ? (int) $request->input('default_subject_id') : null;
        $defaultCategory  = $this->nullableValue($request->input('default_category'));
        $defaultChapter   = $this->nullableValue($request->input('default_chapter'));

        $subjectsMap = DB::table('subjects')->get()->keyBy('id');

        DB::beginTransaction();
        try {
            $now          = now();
            $insertedIds  = [];
            $skippedCount = 0;

            foreach ($rows as $idx => $row) {
                $name = $this->nullableValue($row['name'] ?? null);
                if ($name === null) {
                    $skippedCount++;
                    continue;
                }

                $subjectId = isset($row['subject_id']) && is_numeric($row['subject_id'])
                    ? (int) $row['subject_id']
                    : $defaultSubjectId;

                if (!$subjectId || !isset($subjectsMap[$subjectId])) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Baris #' . ($idx + 1) . ' ("' . $name . '") belum memilih Mata Uji yang valid.',
                    ], 422);
                }

                $subjectObj = $subjectsMap[$subjectId];
                $chapter    = $this->nullableValue($row['chapter'] ?? null) ?? $defaultChapter;
                if ($chapter === null) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Baris #' . ($idx + 1) . ' ("' . $name . '") wajib memiliki Nama Bab.',
                    ], 422);
                }

                $category = strtoupper(
                    $this->nullableValue($row['category'] ?? null)
                    ?? $defaultCategory
                    ?? ($subjectObj->code ?: 'TIU')
                );

                $insertedIds[] = DB::table('topics')->insertGetId([
                    'subject_id'  => $subjectId,
                    'category'    => Str::limit($category, 30, ''),
                    'chapter'     => Str::limit($chapter, 180, ''),
                    'name'        => Str::limit($name, 200, ''),
                    'description' => $this->nullableValue($row['description'] ?? null),
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }

            if (empty($insertedIds)) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada baris Sub-Bab yang diisi. Mohon lengkapi nama sub-bab.',
                ], 422);
            }

            DB::commit();

            $count = count($insertedIds);
            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_create_topics',
                description: "{$this->actorLabel($actor)} menambahkan massal {$count} Sub-Bab sekaligus di Kurikulum.",
                subjectType: 'topics',
                metadata: ['inserted_count' => $count, 'ids' => $insertedIds]
            );

            $msg = "Berhasil menambahkan {$count} Bab & Sub-Bab sekaligus!";
            if ($skippedCount > 0) {
                $msg .= " ({$skippedCount} baris kosong dilewati).";
            }

            return response()->json([
                'success'        => true,
                'message'        => $msg,
                'inserted_count' => $count,
                'data'           => $this->buildCurriculumPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: 'Gagal bulk insert Bab & Sub-Bab: ' . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_BULK_SAVE_TOPICS_FAILED',
                exception: $e
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan massal Bab & Sub-Bab: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Toggle status On/Off untuk Program (show_on_homepage) & Mata Uji (is_displayed) via AJAX.
     */
    public function toggleCurriculumStatus(Request $request, string $table, int $id, string $column)
    {
        $actor = $this->checkAdmin();

        $allowedMap = [
            'programs' => ['show_on_homepage'],
            'subjects' => ['is_displayed'],
        ];

        if (!isset($allowedMap[$table]) || !in_array($column, $allowedMap[$table], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Target tabel atau kolom toggle tidak diizinkan.',
            ], 422);
        }

        $record = DB::table($table)->where('id', $id)->first();
        if (!$record) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak ditemukan.',
            ], 404);
        }

        $newValue = $record->{$column} ? 0 : 1;

        DB::table($table)->where('id', $id)->update([
            $column      => $newValue,
            'updated_at' => now(),
        ]);

        ActivityLogger::log(
            module: 'admin',
            action: 'toggle_curriculum_status',
            description: "{$this->actorLabel($actor)} mengubah {$table}#{$id} ({$column}) menjadi " . ($newValue ? 'Aktif' : 'Nonaktif') . '.',
            subjectType: $table,
            subjectId: $id
        );

        return response()->json([
            'success'   => true,
            'message'   => 'Status tampilan berhasil diperbarui!',
            'new_value' => (bool) $newValue,
            'data'      => $this->buildCurriculumPayload(),
        ]);
    }

    /**
     * Cek apakah suatu entitas kurikulum masih terikat relasi agar penghapusan aman.
     */
    private function checkCurriculumDeleteConstraint(string $table, int $id): ?string
    {
        if ($table === 'programs') {
            $subjCount   = DB::table('subjects')->where('program_id', $id)->count();
            $tryoutCount = DB::table('tryouts')->where('program_id', $id)->count();
            if ($subjCount > 0 || $tryoutCount > 0) {
                $parts = [];
                if ($subjCount > 0) {
                    $parts[] = "{$subjCount} Mata Uji";
                }
                if ($tryoutCount > 0) {
                    $parts[] = "{$tryoutCount} Tryout";
                }
                return 'Masih digunakan oleh ' . implode(' & ', $parts) . '.';
            }
        } elseif ($table === 'subjects') {
            $topicCount = DB::table('topics')->where('subject_id', $id)->count();
            if ($topicCount > 0) {
                return "Masih memiliki {$topicCount} Bab & Sub-Bab.";
            }
        } elseif ($table === 'topics') {
            $qCount   = DB::table('questions')->where('topic_id', $id)->count();
            $matCount = DB::table('materials')->where('topic_id', $id)->count();
            if ($qCount > 0 || $matCount > 0) {
                $parts = [];
                if ($qCount > 0) {
                    $parts[] = "{$qCount} Soal";
                }
                if ($matCount > 0) {
                    $parts[] = "{$matCount} Materi";
                }
                return 'Masih terhubung ke ' . implode(' & ', $parts) . '.';
            }
        }

        return null;
    }

    /**
     * Hapus 1 record Kurikulum (programs / subjects / topics) via AJAX dengan validasi relasi.
     */
    public function deleteCurriculumRecord(Request $request, string $table, int $id)
    {
        $actor = $this->checkAdmin();

        if (!in_array($table, ['programs', 'subjects', 'topics'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Tabel kurikulum tidak valid.',
            ], 422);
        }

        $record = DB::table($table)->where('id', $id)->first();
        if (!$record) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak ditemukan atau sudah dihapus.',
            ], 404);
        }

        $constraintReason = $this->checkCurriculumDeleteConstraint($table, $id);
        if ($constraintReason !== null) {
            return response()->json([
                'success' => false,
                'message' => "Tidak dapat menghapus \"{$record->name}\": {$constraintReason}",
            ], 422);
        }

        DB::beginTransaction();
        try {
            if ($table === 'topics') {
                DB::table('competency_diagnostics')->where('topic_id', $id)->delete();
            }

            DB::table($table)->where('id', $id)->delete();
            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'delete_curriculum_' . $table,
                description: "{$this->actorLabel($actor)} menghapus data {$table}#{$id} ({$record->name}).",
                subjectType: $table,
                subjectId: $id
            );

            return response()->json([
                'success' => true,
                'message' => "Data \"{$record->name}\" berhasil dihapus!",
                'data'    => $this->buildCurriculumPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: "Gagal menghapus {$table}#{$id}: " . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_DELETE_CURRICULUM_FAILED',
                exception: $e
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Hapus massal beberapa data Kurikulum terpilih via AJAX (programs / subjects / topics).
     */
    public function bulkDeleteCurriculum(Request $request)
    {
        $actor = $this->checkAdmin();

        $table = (string) $request->input('table', '');
        if (!in_array($table, ['programs', 'subjects', 'topics'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Target tabel kurikulum tidak valid.',
            ], 422);
        }

        $rawIds = $request->input('ids', []);
        if (is_string($rawIds)) {
            $rawIds = json_decode($rawIds, true) ?: [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $rawIds), fn ($v) => $v > 0)));

        if (empty($ids)) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih minimal satu data yang ingin dihapus.',
            ], 422);
        }

        $records      = DB::table($table)->whereIn('id', $ids)->get()->keyBy('id');
        $deletableIds = [];
        $blockedNotes = [];

        foreach ($ids as $id) {
            if (!isset($records[$id])) {
                continue;
            }
            $reason = $this->checkCurriculumDeleteConstraint($table, $id);
            if ($reason !== null) {
                $blockedNotes[] = $records[$id]->name . ' (' . $reason . ')';
            } else {
                $deletableIds[] = $id;
            }
        }

        if (empty($deletableIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Semua data terpilih tidak dapat dihapus karena masih terikat relasi: ' . implode('; ', array_slice($blockedNotes, 0, 3)),
            ], 422);
        }

        DB::beginTransaction();
        try {
            if ($table === 'topics') {
                DB::table('competency_diagnostics')->whereIn('topic_id', $deletableIds)->delete();
            }

            $deletedCount = DB::table($table)->whereIn('id', $deletableIds)->delete();
            DB::commit();

            ActivityLogger::log(
                module: 'admin',
                action: 'bulk_delete_curriculum_' . $table,
                description: "{$this->actorLabel($actor)} menghapus massal {$deletedCount} data pada {$table}.",
                subjectType: $table,
                metadata: [
                    'deleted_ids'   => $deletableIds,
                    'blocked_count' => count($blockedNotes),
                ]
            );

            $msg = "Berhasil menghapus {$deletedCount} data terpilih!";
            if (!empty($blockedNotes)) {
                $msg .= ' ' . count($blockedNotes) . ' data dilewati karena masih memiliki relasi aktif.';
            }

            return response()->json([
                'success'       => true,
                'message'       => $msg,
                'deleted_count' => $deletedCount,
                'blocked_count' => count($blockedNotes),
                'data'          => $this->buildCurriculumPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            ActivityLogger::logError(
                errorType: 'server_exception',
                message: "Gagal bulk delete {$table}: " . $e->getMessage(),
                httpStatus: 500,
                featureModule: 'admin',
                errorCode: 'ADMIN_BULK_DELETE_CURRICULUM_FAILED',
                exception: $e
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data terpilih: ' . $e->getMessage(),
            ], 500);
        }
    }
}
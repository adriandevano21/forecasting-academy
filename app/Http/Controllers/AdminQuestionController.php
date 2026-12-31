<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminQuestionController extends AdminAcademicController
{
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
}
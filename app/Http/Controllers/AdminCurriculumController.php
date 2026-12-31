<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminCurriculumController extends AdminAcademicController
{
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
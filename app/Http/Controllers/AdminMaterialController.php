<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminMaterialController extends AdminAcademicController
{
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
}
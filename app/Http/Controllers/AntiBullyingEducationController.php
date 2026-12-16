<?php

namespace App\Http\Controllers;

use App\Models\AntiBullyingLesson;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AntiBullyingEducationController extends Controller
{
    private const CATEGORIES = [
        'dasar' => 'Mengenal Perundungan',
        'dampak' => 'Dampak Perundungan',
        'pencegahan' => 'Pencegahan',
        'saksi' => 'Peran Saksi',
        'digital' => 'Perundungan Digital',
        'pelaporan' => 'Mencari Bantuan dan Melapor',
    ];

    public function adminIndex(Request $request): View
    {
        abort_unless($request->user()->status === 'approved' && in_array($request->user()->role, ['admin', 'guru_bk'], true), 403);

        return view('admin.anti-bullying-education.index', [
            'lessons' => AntiBullyingLesson::query()->with('creator')->latest()->paginate(15),
            'categories' => self::CATEGORIES,
            'isAdmin' => $request->user()->role === 'admin',
        ]);
    }

    public function create(): View
    {
        return view('admin.anti-bullying-education.form', [
            'lesson' => null, 'categories' => self::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $lesson = AntiBullyingLesson::create($data + [
            'status' => 'draft',
            'created_by_user_id' => $request->user()->id,
        ]);
        $this->audit($request, $lesson, 'anti_bullying.lesson_created', [], [
            'title' => $lesson->title, 'category' => $lesson->category, 'status' => $lesson->status,
        ]);

        return redirect()->route('admin.anti-bullying-education.index')
            ->with('success', 'Materi edukasi berhasil disimpan sebagai draf.');
    }

    public function edit(AntiBullyingLesson $lesson): View
    {
        return view('admin.anti-bullying-education.form', [
            'lesson' => $lesson, 'categories' => self::CATEGORIES,
        ]);
    }

    public function update(Request $request, AntiBullyingLesson $lesson): RedirectResponse
    {
        $data = $this->validated($request);
        $old = $lesson->only(['title', 'category', 'target_grade', 'content', 'status']);
        $lesson->fill($data);
        $lesson->updated_by_user_id = $request->user()->id;
        $lesson->save();
        $this->audit($request, $lesson, 'anti_bullying.lesson_updated', $old,
            $lesson->only(['title', 'category', 'target_grade', 'content', 'status']));

        return redirect()->route('admin.anti-bullying-education.index')
            ->with('success', 'Materi berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, AntiBullyingLesson $lesson): RedirectResponse
    {
        $old = $lesson->status;
        $lesson->status = $old === 'published' ? 'draft' : 'published';
        $lesson->updated_by_user_id = $request->user()->id;
        $lesson->save();
        $this->audit($request, $lesson, 'anti_bullying.lesson_status_changed',
            ['status' => $old], ['status' => $lesson->status]);

        return back()->with('success', 'Status publikasi materi diperbarui.');
    }

    public function studentIndex(Request $request): View
    {
        $student = $request->user()->student;
        $grade = $student?->classHistories()
            ->where('status', 'active')
            ->with('schoolClass')
            ->latest('start_date')
            ->first()?->schoolClass?->grade;
        $lessons = AntiBullyingLesson::query()
            ->where('status', 'published')
            ->where(function ($query) use ($grade) {
                $query->where('target_grade', 'all');
                if ($grade) {
                    $query->orWhere('target_grade', $grade);
                }
            })
            ->latest()
            ->get();

        return view('student.anti-bullying-education.index', [
            'lessons' => $lessons,
            'categories' => self::CATEGORIES,
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'category' => ['required', 'in:'.implode(',', array_keys(self::CATEGORIES))],
            'target_grade' => ['required', 'in:all,VII,VIII,IX'],
            'content' => ['required', 'string', 'min:30', 'max:30000'],
        ]);
    }

    private function audit(Request $request, AntiBullyingLesson $lesson, string $event, array $old, array $new): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => AntiBullyingLesson::class,
            'subject_id' => $lesson->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}

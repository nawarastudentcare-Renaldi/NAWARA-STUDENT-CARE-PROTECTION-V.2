<?php

namespace App\Http\Controllers;

use App\Models\AntiBullyingLesson;
use App\Models\AntiBullyingDeclaration;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AntiBullyingEducationController extends Controller
{
    private const DECLARATION_VERSION = '2026.1';
    private const DECLARATION_TEXT = [
        'Menghormati dan menghargai setiap teman tanpa membeda-bedakan.',
        'Tidak melakukan perundungan, baik secara fisik, verbal, sosial, maupun digital.',
        'Tidak ikut menertawakan, mendukung, atau menyebarkan tindakan perundungan.',
        'Berani peduli dan membantu teman yang mengalami perundungan dengan cara yang aman.',
        'Melaporkan tindakan perundungan kepada Guru BK atau pihak sekolah.',
        'Menjaga lingkungan sekolah agar aman, nyaman, dan penuh persaudaraan.',
    ];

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
        $this->authorizeEditor($request);

        return view('admin.anti-bullying-education.index', [
            'lessons' => AntiBullyingLesson::query()->with('creator')->latest()->paginate(15),
            'categories' => self::CATEGORIES,
            'isAdmin' => $request->user()->role === 'admin',
            'declarations' => AntiBullyingDeclaration::query()->with('user.student')->latest('accepted_at')->paginate(20, ['*'], 'declarations_page'),
            'declarationCount' => AntiBullyingDeclaration::query()->where('declaration_version', self::DECLARATION_VERSION)->count(),
            'declarationStudentCount' => AntiBullyingDeclaration::query()->where('declaration_version', self::DECLARATION_VERSION)->distinct('user_id')->count('user_id'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeEditor($request);
        return view('admin.anti-bullying-education.form', ['lesson' => null, 'categories' => self::CATEGORIES, 'isAdmin' => $request->user()->role === 'admin']);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeEditor($request);
        $data = $this->validated($request);
        $imagePath = $request->file('image')?->store('anti-bullying-lessons', 'public');

        try {
            $lesson = AntiBullyingLesson::create($data + [
                'status' => 'draft',
                'created_by_user_id' => $request->user()->id,
                'image_path' => $imagePath,
            ]);
            $this->audit($request, $lesson, 'anti_bullying.lesson_created', [], [
                'title' => $lesson->title, 'category' => $lesson->category,
                'status' => $lesson->status, 'has_image' => $imagePath !== null,
            ]);
        } catch (\Throwable $exception) {
            if ($imagePath) Storage::disk('public')->delete($imagePath);
            throw $exception;
        }
        return redirect()->route($request->user()->role === 'admin' ? 'admin.anti-bullying-education.index' : 'guru-bk.anti-bullying-education.index')->with('success', 'Materi edukasi berhasil disimpan sebagai draf.');
    }

    public function edit(Request $request, AntiBullyingLesson $lesson): View
    {
        $this->authorizeEditor($request);
        return view('admin.anti-bullying-education.form', ['lesson' => $lesson, 'categories' => self::CATEGORIES, 'isAdmin' => auth()->user()->role === 'admin']);
    }

    public function update(Request $request, AntiBullyingLesson $lesson): RedirectResponse
    {
        $this->authorizeEditor($request);
        $data = $this->validated($request);
        $oldImagePath = $lesson->image_path;
        $newImagePath = $request->file('image')?->store('anti-bullying-lessons', 'public');
        $old = $lesson->only(['title', 'category', 'target_grade', 'content', 'status', 'image_path']);

        try {
            $lesson->fill($data);
            if ($newImagePath) $lesson->image_path = $newImagePath;
            $lesson->updated_by_user_id = $request->user()->id;
            $lesson->save();
            $this->audit($request, $lesson, 'anti_bullying.lesson_updated', $old,
                $lesson->only(['title', 'category', 'target_grade', 'content', 'status', 'image_path']));
        } catch (\Throwable $exception) {
            if ($newImagePath) Storage::disk('public')->delete($newImagePath);
            throw $exception;
        }

        if ($newImagePath && $oldImagePath) Storage::disk('public')->delete($oldImagePath);
        return redirect()->route($request->user()->role === 'admin' ? 'admin.anti-bullying-education.index' : 'guru-bk.anti-bullying-education.index')->with('success', 'Materi berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, AntiBullyingLesson $lesson): RedirectResponse
    {
        $this->authorizeEditor($request);
        $old = $lesson->status;
        $lesson->status = $old === 'published' ? 'draft' : 'published';
        $lesson->updated_by_user_id = $request->user()->id;
        $lesson->save();
        $this->audit($request, $lesson, 'anti_bullying.lesson_status_changed', ['status' => $old], ['status' => $lesson->status]);
        return redirect()->route($request->user()->role === 'admin' ? 'admin.anti-bullying-education.index' : 'guru-bk.anti-bullying-education.index')->with('success', 'Status publikasi materi diperbarui.');
    }

    public function studentIndex(Request $request): View
    {
        $student = $this->activeStudent($request);
        $grade = $student->classHistories()->where('status', 'active')->with('schoolClass')->latest('start_date')->first()?->schoolClass?->grade_level;
        $lessons = AntiBullyingLesson::query()->where('status', 'published')
            ->where(function ($query) use ($grade) {
                $query->where('target_grade', 'all');
                if ($grade) $query->orWhere('target_grade', $grade);
            })->latest()->get();

        return view('student.anti-bullying-education.index', [
            'lessons' => $lessons, 'categories' => self::CATEGORIES,
            'declaration' => AntiBullyingDeclaration::query()->where('user_id', $request->user()->id)->where('declaration_version', self::DECLARATION_VERSION)->first(),
            'declarationItems' => self::DECLARATION_TEXT,
        ]);
    }

    public function acceptDeclaration(Request $request): RedirectResponse
    {
        $student = $this->activeStudent($request);
        $request->validate(['commitment' => ['required', 'accepted']]);

        $className = $student->classHistories()
            ->where('status', 'active')
            ->with('schoolClass')
            ->latest('start_date')
            ->first()?->schoolClass?->name;

        DB::transaction(function () use ($request, $className): void {
            $request->user()->newQuery()
                ->whereKey($request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            $declaration = AntiBullyingDeclaration::query()
                ->where('user_id', $request->user()->id)
                ->where('declaration_version', self::DECLARATION_VERSION)
                ->first();

            if ($declaration) {
                return;
            }

            $declaration = AntiBullyingDeclaration::create([
                'user_id' => $request->user()->id,
                'declaration_version' => self::DECLARATION_VERSION,
                'declaration_text' => implode("\n", array_map(
                    fn ($item, $index) => ($index + 1).'. '.$item,
                    self::DECLARATION_TEXT,
                    array_keys(self::DECLARATION_TEXT)
                )),
                'class_name' => $className,
                'accepted_at' => now(),
            ]);

            $this->audit($request, $declaration, 'anti_bullying.declaration_accepted', [], [
                'declaration_version' => self::DECLARATION_VERSION,
                'class_name' => $className,
                'accepted_at' => $declaration->accepted_at->toIso8601String(),
            ]);
        });

        return redirect()->route('student.anti-bullying-education.index')
            ->with('success', 'Terima kasih. Komitmen Sahabat Anti-Bullying NAWARA telah tercatat.');
    }

    public function declarationResults(Request $request): View
    {
        $this->authorizeEditor($request);
        $declarations = AntiBullyingDeclaration::query()
            ->with('user.student')
            ->where('declaration_version', self::DECLARATION_VERSION)
            ->latest('accepted_at')
            ->paginate(25);

        $summary = [
            'total' => (clone $declarations)->total(),
            'version' => self::DECLARATION_VERSION,
        ];

        $byClass = AntiBullyingDeclaration::query()
            ->where('declaration_version', self::DECLARATION_VERSION)
            ->selectRaw("COALESCE(class_name, 'Belum ditempatkan') as class_name, COUNT(DISTINCT user_id) as total")
            ->groupBy('class_name')
            ->orderBy('class_name')
            ->get();

        return view('admin.anti-bullying-education.declaration-results', compact('declarations', 'summary', 'byClass'));
    }

    private function activeStudent(Request $request)
    {
        $user = $request->user();
        $student = $user?->student;

        abort_unless(
            $user
                && $user->role === 'student'
                && $user->status === 'approved'
                && $student
                && $student->enrollment_status === 'active',
            403
        );

        return $student;
    }

    private function authorizeEditor(Request $request): void
    {
        $user = $request->user();

        abort_unless(
            $user
                && $user->status === 'approved'
                && in_array($user->role, ['admin', 'guru_bk'], true),
            403
        );

        if ($user->role === 'guru_bk') {
            abort_unless(
                $user->staffProfile?->employment_status === 'active',
                403,
                'Akses hanya tersedia bagi Guru BK dengan profil kepegawaian aktif.'
            );
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'category' => ['required', 'in:'.implode(',', array_keys(self::CATEGORIES))],
            'target_grade' => ['required', 'in:all,VII,VIII,IX'],
            'content' => ['required', 'string', 'min:30', 'max:30000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1536'],
        ]);
    }

    private function audit(Request $request, $subject, string $event, array $old, array $new): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => get_class($subject),
            'subject_id' => $subject->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}

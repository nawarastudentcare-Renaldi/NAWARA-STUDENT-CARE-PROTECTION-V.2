<?php

namespace App\Http\Controllers;

use App\Models\AntiBullyingLesson;
use App\Models\AntiBullyingDeclaration;
use App\Models\AntiBullyingDeclarationVersion;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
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
        $this->authorizeEditor($request);

        $activeVersion = AntiBullyingDeclarationVersion::query()->where('status', 'published')->latest('published_at')->first();

        return view('admin.anti-bullying-education.index', [
            'lessons' => AntiBullyingLesson::query()->with('creator')->latest()->paginate(15),
            'categories' => self::CATEGORIES,
            'isAdmin' => $request->user()->role === 'admin',
            'activeVersion' => $activeVersion,
            'draftVersions' => AntiBullyingDeclarationVersion::query()->where('status', 'draft')->latest()->get(),
            'versionHistory' => AntiBullyingDeclarationVersion::query()->latest('created_at')->limit(10)->get(),
            'declarationCount' => $activeVersion ? AntiBullyingDeclaration::query()->where('declaration_version', $activeVersion->version)->count() : 0,
            'declarationStudentCount' => $activeVersion ? AntiBullyingDeclaration::query()->where('declaration_version', $activeVersion->version)->distinct('user_id')->count('user_id') : 0,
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
        unset($data['image']); // Berkas diproses terpisah, bukan atribut model.
        $imagePath = $request->file('image')?->store('anti-bullying-lessons', 'public');

        try {
            DB::transaction(function () use ($request, $data, $imagePath): void {
                $lesson = AntiBullyingLesson::create($data + [
                    'status' => 'draft',
                    'created_by_user_id' => $request->user()->id,
                    'image_path' => $imagePath,
                ]);
                $this->audit($request, $lesson, 'anti_bullying.lesson_created', [], [
                    'title' => $lesson->title, 'category' => $lesson->category,
                    'status' => $lesson->status, 'has_image' => $imagePath !== null,
                ]);
            });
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
        unset($data['image']); // Berkas diproses terpisah, bukan atribut model.
        $newImagePath = $request->file('image')?->store('anti-bullying-lessons', 'public');
        $oldImagePath = null;

        try {
            DB::transaction(function () use ($request, $lesson, $data, $newImagePath, &$oldImagePath): void {
                $lockedLesson = AntiBullyingLesson::query()->lockForUpdate()->findOrFail($lesson->id);
                $oldImagePath = $lockedLesson->image_path;
                $old = $lockedLesson->only(['title', 'category', 'target_grade', 'status']);
                $contentChanged = array_key_exists('content', $data)
                    && $data['content'] !== $lockedLesson->content;

                $lockedLesson->fill($data);
                // Every content edit returns the lesson to draft for review before republication.
                $lockedLesson->status = 'draft';
                if ($newImagePath) $lockedLesson->image_path = $newImagePath;
                $lockedLesson->updated_by_user_id = $request->user()->id;
                $lockedLesson->save();
                $this->audit($request, $lockedLesson, 'anti_bullying.lesson_updated', $old,
                    $lockedLesson->only(['title', 'category', 'target_grade', 'status']) + [
                        'content_changed' => $contentChanged,
                        'image_changed' => $newImagePath !== null,
                    ]);
            });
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
        DB::transaction(function () use ($request, $lesson): void {
            $lockedLesson = AntiBullyingLesson::query()->lockForUpdate()->findOrFail($lesson->id);
            $old = $lockedLesson->status;

            if (! in_array($old, ['draft', 'published'], true)) {
                abort(409, 'Status materi tidak valid untuk diubah.');
            }

            $lockedLesson->status = $old === 'published' ? 'draft' : 'published';
            $lockedLesson->updated_by_user_id = $request->user()->id;
            $lockedLesson->save();

            $this->audit($request, $lockedLesson, 'anti_bullying.lesson_status_changed',
                ['status' => $old], ['status' => $lockedLesson->status]);
        });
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

        $activeVersion = AntiBullyingDeclarationVersion::query()->where('status', 'published')->latest('published_at')->first();

        return view('student.anti-bullying-education.index', [
            'lessons' => $lessons, 'categories' => self::CATEGORIES,
            'activeVersion' => $activeVersion,
            'declaration' => $activeVersion ? AntiBullyingDeclaration::query()->where('user_id', $request->user()->id)->where('declaration_version', $activeVersion->version)->first() : null,
            'declarationItems' => $activeVersion?->items ?? [],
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
            // Lock the published version so acceptance cannot race with publication.
            $activeVersion = AntiBullyingDeclarationVersion::query()
                ->where('status', 'published')
                ->latest('published_at')
                ->lockForUpdate()
                ->first();
            abort_unless($activeVersion, 404, 'Deklarasi belum diterbitkan.');

            $request->user()->newQuery()
                ->whereKey($request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            $declaration = AntiBullyingDeclaration::query()
                ->where('user_id', $request->user()->id)
                ->where('declaration_version', $activeVersion->version)
                ->first();

            if ($declaration) {
                return;
            }

            $declaration = AntiBullyingDeclaration::create([
                'user_id' => $request->user()->id,
                'declaration_version' => $activeVersion->version,
                'declaration_text' => $activeVersion->title."\n\n".implode("\n", array_map(
                    fn ($item, $index) => ($index + 1).'. '.$item,
                    $activeVersion->items,
                    array_keys($activeVersion->items)
                )),
                'class_name' => $className,
                'accepted_at' => now(),
            ]);

            $this->audit($request, $declaration, 'anti_bullying.declaration_accepted', [], [
                'declaration_version' => $activeVersion->version,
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
        $activeVersion = AntiBullyingDeclarationVersion::query()->where('status', 'published')->latest('published_at')->first();
        $versions = AntiBullyingDeclarationVersion::query()
            ->whereIn('status', ['published', 'archived'])
            ->orderByDesc('published_at')
            ->pluck('version');
        $version = $request->query('version', $activeVersion?->version);

        abort_unless(
            $version === null || (is_string($version) && $versions->contains($version)),
            404
        );

        $selectedVersion = $version
            ? AntiBullyingDeclarationVersion::query()->where('version', $version)->firstOrFail()
            : null;

        $declarations = AntiBullyingDeclaration::query()
            ->with('user.student')
            ->when(
                $version,
                fn ($query) => $query->where('declaration_version', $version),
                fn ($query) => $query->whereRaw('1 = 0')
            )
            ->latest('accepted_at')
            ->paginate(25)
            ->withQueryString();

        $summary = [
            'total' => (clone $declarations)->total(),
            'version' => $version ?? 'Belum diterbitkan',
        ];

        if ($selectedVersion) {
            $this->audit($request, $selectedVersion, 'anti_bullying.declaration_results_viewed', [], [
                'version' => $selectedVersion->version,
                'page' => $declarations->currentPage(),
                'per_page' => $declarations->perPage(),
                'total_records' => $declarations->total(),
            ]);
        }

        $byClass = AntiBullyingDeclaration::query()
            ->when(
                $version,
                fn ($query) => $query->where('declaration_version', $version),
                fn ($query) => $query->whereRaw('1 = 0')
            )
            ->selectRaw("COALESCE(class_name, 'Belum ditempatkan') as class_name, COUNT(DISTINCT user_id) as total")
            ->groupBy('class_name')
            ->orderBy('class_name')
            ->get();

        return view('admin.anti-bullying-education.declaration-results', compact('declarations', 'summary', 'byClass', 'versions'));
    }


    public function storeDeclarationDraft(Request $request): RedirectResponse
    {
        $this->authorizeEditor($request);
        $data = $request->validate([
            'version' => ['required', 'string', 'max:30', 'regex:/^[0-9]{4}\\.[0-9]+$/', 'unique:anti_bullying_declaration_versions,version'],
            'title' => ['required', 'string', 'max:180'],
            'items' => ['required', 'array', 'min:3', 'max:10'],
            'items.*' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $version = AntiBullyingDeclarationVersion::create([
            'version' => $data['version'],
            'title' => $data['title'],
            'items' => array_values($data['items']),
            'status' => 'draft',
            'created_by_user_id' => $request->user()->id,
        ]);

        $this->audit($request, $version, 'anti_bullying.declaration_version_drafted', [], [
            'version' => $version->version, 'title' => $version->title, 'item_count' => count($version->items),
        ]);

        return redirect()->back()->with('success', 'Draf deklarasi berhasil disimpan. Periksa kembali sebelum diterbitkan.');
    }

    public function publishDeclarationVersion(Request $request, AntiBullyingDeclarationVersion $version): RedirectResponse
    {
        $this->authorizeEditor($request);

        DB::transaction(function () use ($request, $version): void {
            // Lock the complete version set in a stable order. Locking only the
            // current published row leaves a race when no version is published yet.
            $lockedVersions = AntiBullyingDeclarationVersion::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $locked = $lockedVersions->firstWhere('id', $version->id);
            abort_unless($locked && $locked->status === 'draft', 422, 'Hanya draf yang dapat diterbitkan.');

            $previouslyPublished = $lockedVersions->where('status', 'published');

            foreach ($previouslyPublished as $previousVersion) {
                $previousStatus = $previousVersion->status;
                $previousPublishedAt = $previousVersion->published_at;

                $previousVersion->status = 'archived';
                $previousVersion->save();

                $this->audit($request, $previousVersion, 'anti_bullying.declaration_version_archived', [
                    'status' => $previousStatus,
                    'published_at' => $previousPublishedAt?->toIso8601String(),
                ], [
                    'status' => 'archived',
                    'version' => $previousVersion->version,
                ]);
            }

            $old = $locked->only(['status', 'published_at']);
            $locked->status = 'published';
            $locked->published_at = now();
            $locked->save();

            $this->audit($request, $locked, 'anti_bullying.declaration_version_published', $old, [
                'status' => $locked->status,
                'published_at' => $locked->published_at->toIso8601String(),
                'version' => $locked->version,
            ]);
        });

        return redirect()->back()->with('success', 'Versi deklarasi berhasil diterbitkan. Murid akan diminta menyatakan komitmen pada versi baru.');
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
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:max_width=4000,max_height=4000', 'max:1536'],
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

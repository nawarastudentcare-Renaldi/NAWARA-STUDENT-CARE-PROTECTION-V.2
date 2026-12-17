<?php

namespace App\Http\Controllers;

use App\Models\AntiBullyingLesson;
use App\Models\AntiBullyingDeclaration;
use App\Models\AntiBullyingQuizAttempt;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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

    private const QUIZ = [
        1 => ['question' => 'Apa yang sebaiknya kamu lakukan jika melihat teman dirundung?', 'options' => ['Ikut menertawakan', 'Merekam dan menyebarkan', 'Mencari bantuan orang dewasa tepercaya dan membantu dengan aman', 'Berpura-pura tidak melihat'], 'answer' => 2, 'explanation' => 'Utamakan keselamatan, dampingi korban bila aman, dan laporkan kepada orang dewasa tepercaya.'],
        2 => ['question' => 'Manakah yang termasuk perundungan?', 'options' => ['Mengajak teman belajar', 'Menghina atau mengucilkan seseorang berulang kali untuk menyakiti', 'Memberi saran dengan sopan', 'Bermain bersama atas persetujuan'], 'answer' => 1, 'explanation' => 'Perundungan dapat berupa tindakan menyakiti, merendahkan, mengintimidasi, atau mengucilkan.'],
        3 => ['question' => 'Apa salah satu dampak perundungan bagi korban?', 'options' => ['Selalu menjadi lebih kuat', 'Tidak pernah berpengaruh', 'Dapat merasa takut, cemas, dan kehilangan rasa aman', 'Pasti meningkatkan prestasi'], 'answer' => 2, 'explanation' => 'Dampak dapat berbeda pada setiap anak, termasuk dampak psikologis dan pendidikan.'],
        4 => ['question' => 'Jika menerima pesan yang mempermalukan teman di grup, apa tindakan yang tepat?', 'options' => ['Meneruskan ke grup lain', 'Memberi komentar yang menyakitkan', 'Tidak ikut menyebarkan, simpan bukti bila aman, dan laporkan', 'Membuat meme tentang korban'], 'answer' => 2, 'explanation' => 'Jangan memperluas penyebaran. Laporkan konten dan cari bantuan.'],
        5 => ['question' => 'Siapa yang dapat kamu hubungi saat mengalami perundungan?', 'options' => ['Guru BK, wali kelas, orang tua, atau orang dewasa tepercaya', 'Tidak seorang pun', 'Akun anonim yang tidak dikenal', 'Pelaku untuk membalas dendam'], 'answer' => 0, 'explanation' => 'Kamu berhak mendapat pertolongan. Jangan menghadapi kekerasan sendirian.'],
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

        $declaration = AntiBullyingDeclaration::query()
            ->where('user_id', $request->user()->id)
            ->where('declaration_version', self::DECLARATION_VERSION)
            ->first();

        if (!$declaration) {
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
        }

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

        return view('admin.anti-bullying-education.declaration-results', compact('declarations', 'summary'));
    }

    public function quiz(Request $request): View
    {
        $this->activeStudent($request);
        $questions = self::QUIZ;
        foreach ($questions as &$question) unset($question['answer']);
        unset($question);
        return view('student.anti-bullying-education.quiz', [
            'questions' => $questions,
            'latestAttempt' => AntiBullyingQuizAttempt::query()->where('user_id', $request->user()->id)->latest('completed_at')->first(),
        ]);
    }

    public function submitQuiz(Request $request): RedirectResponse
    {
        $this->activeStudent($request);
        $data = $request->validate([
            'answers' => ['required', 'array', 'size:5'],
            'answers.1' => ['required', 'integer', 'between:0,3'],
            'answers.2' => ['required', 'integer', 'between:0,3'],
            'answers.3' => ['required', 'integer', 'between:0,3'],
            'answers.4' => ['required', 'integer', 'between:0,3'],
            'answers.5' => ['required', 'integer', 'between:0,3'],
        ]);

        $score = 0;
        $review = [];
        foreach (self::QUIZ as $number => $question) {
            $correct = (int) $data['answers'][$number] === $question['answer'];
            if ($correct) $score++;
            $review[$number] = ['correct' => $correct, 'explanation' => $question['explanation']];
        }

        $attempt = AntiBullyingQuizAttempt::create([
            'user_id' => $request->user()->id, 'score' => $score,
            'total_questions' => count(self::QUIZ), 'answers' => $review, 'completed_at' => now(),
        ]);
        $this->audit($request, $attempt, 'anti_bullying.quiz_completed', [], ['score' => $score, 'total_questions' => count(self::QUIZ)]);
        return redirect()->route('student.anti-bullying-education.quiz')->with('quiz_result', [
            'score' => $score, 'total' => count(self::QUIZ), 'review' => $review,
        ]);
    }

    public function quizResults(Request $request): View
    {
        $this->authorizeEditor($request);

        $attempts = AntiBullyingQuizAttempt::query()->with('user.student')
            ->latest('completed_at')->paginate(25);

        $summary = AntiBullyingQuizAttempt::query()
            ->selectRaw('COUNT(*) as attempt_count, COUNT(DISTINCT user_id) as student_count')
            ->first();

        // The class and overall averages use each student's latest attempt only,
        // so repeated practice does not inflate the number of learners or skew class comparisons.
        $latestAttempts = AntiBullyingQuizAttempt::query()
            ->whereRaw("anti_bullying_quiz_attempts.id = (
                SELECT latest.id
                FROM anti_bullying_quiz_attempts as latest
                WHERE latest.user_id = anti_bullying_quiz_attempts.user_id
                ORDER BY latest.completed_at DESC, latest.id DESC
                LIMIT 1
            )");

        $summary->average_percentage = (clone $latestAttempts)
            ->selectRaw('AVG(score * 100.0 / NULLIF(total_questions, 0)) as average_percentage')
            ->value('average_percentage');

        $byClass = (clone $latestAttempts)
            ->leftJoin('users', 'users.id', '=', 'anti_bullying_quiz_attempts.user_id')
            ->leftJoin('students', 'students.user_id', '=', 'users.id')
            ->leftJoin('student_class_histories', function ($join) {
                $join->on('student_class_histories.student_id', '=', 'students.id')
                    ->where('student_class_histories.status', '=', 'active');
            })
            ->leftJoin('school_classes', 'school_classes.id', '=', 'student_class_histories.school_class_id')
            ->selectRaw("school_classes.id as class_id, COALESCE(school_classes.name, 'Belum ditempatkan') as class_name, COUNT(anti_bullying_quiz_attempts.id) as attempts, COUNT(DISTINCT users.id) as students, AVG(anti_bullying_quiz_attempts.score * 100.0 / NULLIF(anti_bullying_quiz_attempts.total_questions, 0)) as average_percentage")
            ->groupBy('school_classes.id', 'school_classes.name')
            ->orderByRaw('school_classes.name IS NULL')
            ->orderBy('school_classes.name')
            ->get();

        return view('admin.anti-bullying-education.quiz-results', [
            'attempts' => $attempts,
            'summary' => $summary,
            'byClass' => $byClass,
        ]);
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

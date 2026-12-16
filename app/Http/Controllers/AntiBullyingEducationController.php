<?php

namespace App\Http\Controllers;

use App\Models\AntiBullyingLesson;
use App\Models\AntiBullyingQuizAttempt;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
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

    private const QUIZ = [
        1 => ['question' => 'Apa yang sebaiknya kamu lakukan jika melihat teman dirundung?', 'options' => ['Ikut menertawakan', 'Merekam dan menyebarkan', 'Mencari bantuan orang dewasa tepercaya dan membantu dengan aman', 'Berpura-pura tidak melihat'], 'answer' => 2, 'explanation' => 'Utamakan keselamatan, dampingi korban bila aman, dan laporkan kepada orang dewasa tepercaya.'],
        2 => ['question' => 'Manakah yang termasuk perundungan?', 'options' => ['Mengajak teman belajar', 'Menghina atau mengucilkan seseorang berulang kali untuk menyakiti', 'Memberi saran dengan sopan', 'Bermain bersama atas persetujuan'], 'answer' => 1, 'explanation' => 'Perundungan dapat berupa tindakan menyakiti, merendahkan, mengintimidasi, atau mengucilkan.'],
        3 => ['question' => 'Apa salah satu dampak perundungan bagi korban?', 'options' => ['Selalu menjadi lebih kuat', 'Tidak pernah berpengaruh', 'Dapat merasa takut, cemas, dan kehilangan rasa aman', 'Pasti meningkatkan prestasi'], 'answer' => 2, 'explanation' => 'Dampak dapat berbeda pada setiap anak, termasuk dampak psikologis dan pendidikan.'],
        4 => ['question' => 'Jika menerima pesan yang mempermalukan teman di grup, apa tindakan yang tepat?', 'options' => ['Meneruskan ke grup lain', 'Memberi komentar yang menyakitkan', 'Tidak ikut menyebarkan, simpan bukti bila aman, dan laporkan', 'Membuat meme tentang korban'], 'answer' => 2, 'explanation' => 'Jangan memperluas penyebaran. Laporkan konten dan cari bantuan.'],
        5 => ['question' => 'Siapa yang dapat kamu hubungi saat mengalami perundungan?', 'options' => ['Guru BK, wali kelas, orang tua, atau orang dewasa tepercaya', 'Tidak seorang pun', 'Akun anonim yang tidak dikenal', 'Pelaku untuk membalas dendam'], 'answer' => 0, 'explanation' => 'Kamu berhak mendapat pertolongan. Jangan menghadapi kekerasan sendirian.'],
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
        abort_unless(auth()->user()?->status === 'approved' && in_array(auth()->user()?->role, ['admin', 'guru_bk'], true), 403);
        return view('admin.anti-bullying-education.form', ['lesson' => null, 'categories' => self::CATEGORIES, 'isAdmin' => auth()->user()->role === 'admin']);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->status === 'approved' && in_array($request->user()->role, ['admin', 'guru_bk'], true), 403);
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

    public function edit(AntiBullyingLesson $lesson): View
    {
        abort_unless(auth()->user()?->status === 'approved' && in_array(auth()->user()?->role, ['admin', 'guru_bk'], true), 403);
        return view('admin.anti-bullying-education.form', ['lesson' => $lesson, 'categories' => self::CATEGORIES, 'isAdmin' => auth()->user()->role === 'admin']);
    }

    public function update(Request $request, AntiBullyingLesson $lesson): RedirectResponse
    {
        abort_unless($request->user()->status === 'approved' && in_array($request->user()->role, ['admin', 'guru_bk'], true), 403);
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
        abort_unless($request->user()->status === 'approved' && in_array($request->user()->role, ['admin', 'guru_bk'], true), 403);
        $old = $lesson->status;
        $lesson->status = $old === 'published' ? 'draft' : 'published';
        $lesson->updated_by_user_id = $request->user()->id;
        $lesson->save();
        $this->audit($request, $lesson, 'anti_bullying.lesson_status_changed', ['status' => $old], ['status' => $lesson->status]);
        return redirect()->route($request->user()->role === 'admin' ? 'admin.anti-bullying-education.index' : 'guru-bk.anti-bullying-education.index')->with('success', 'Status publikasi materi diperbarui.');
    }

    public function studentIndex(Request $request): View
    {
        abort_unless($request->user()->role === 'student' && $request->user()->status === 'approved' && $request->user()->student, 403);
        $student = $request->user()->student;
        $grade = $student->classHistories()->where('status', 'active')->with('schoolClass')->latest('start_date')->first()?->schoolClass?->grade_level;
        $lessons = AntiBullyingLesson::query()->where('status', 'published')
            ->where(function ($query) use ($grade) {
                $query->where('target_grade', 'all');
                if ($grade) $query->orWhere('target_grade', $grade);
            })->latest()->get();

        return view('student.anti-bullying-education.index', [
            'lessons' => $lessons, 'categories' => self::CATEGORIES,
            'latestAttempt' => AntiBullyingQuizAttempt::query()->where('user_id', $request->user()->id)->latest('completed_at')->first(),
        ]);
    }

    public function quiz(Request $request): View
    {
        abort_unless($request->user()->role === 'student' && $request->user()->status === 'approved' && $request->user()->student, 403);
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
        abort_unless($request->user()->role === 'student' && $request->user()->status === 'approved' && $request->user()->student, 403);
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
        abort_unless($request->user()->status === 'approved' && in_array($request->user()->role, ['admin', 'guru_bk'], true), 403);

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

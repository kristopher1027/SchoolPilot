<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\CbtAssessment;
use App\Models\Tenant\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CbtStudentAttemptController extends Controller
{
    public function show(Request $request, string $school, int $assessmentId): View|RedirectResponse
    {
        $student = $this->student($request, $school);
        $assessment = CbtAssessment::on('tenant_sqlite')->whereKey($assessmentId)
            ->where('class_id', $student->class_id)->where('status', 'published')->firstOrFail();

        $attempt = DB::connection('tenant_sqlite')->table('cbt_student_attempts')
            ->where('cbt_assessment_id', $assessment->id)
            ->where('student_id', $student->id)
            ->first();

        if ($attempt && $attempt->status === 'submitted') {
            return redirect('/school/' . $school . '/cbt/student')
                ->with('info', 'You have already submitted this examination.');
        }

        if (! $attempt) {
            abort_if($assessment->starts_at && now()->lt($assessment->starts_at), 403, 'This examination has not started yet.');
            abort_if($assessment->ends_at && now()->greaterThanOrEqualTo($assessment->ends_at), 403, 'This examination is closed.');
            $attempt = DB::connection('tenant_sqlite')->transaction(function () use ($assessment, $student) {
                $locked = CbtAssessment::on('tenant_sqlite')->whereKey($assessment->id)->lockForUpdate()->firstOrFail();
                abort_unless($locked->status === 'published', 404);

                $startedAt = now();
                $durationEnd = $startedAt->copy()->addMinutes((int) $locked->duration_minutes);
                $assessmentEnd = $locked->ends_at;
                $expiresAt = $assessmentEnd && $assessmentEnd->lt($durationEnd) ? $assessmentEnd : $durationEnd;

                $id = DB::connection('tenant_sqlite')->table('cbt_student_attempts')->insertGetId([
                    'cbt_assessment_id' => $locked->id,
                    'student_id' => $student->id,
                    'started_at' => $startedAt,
                    'expires_at' => $expiresAt,
                    'status' => 'in_progress',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return DB::connection('tenant_sqlite')->table('cbt_student_attempts')->where('id', $id)->first();
            });
        }

        if (now()->greaterThanOrEqualTo($attempt->expires_at)) {
            $this->finalize((int) $attempt->id);
            return redirect('/school/' . $school . '/cbt/student')->with('info', 'Your examination time has ended and your answers were submitted.');
        }

        $questions = DB::connection('tenant_sqlite')->table('cbt_assessment_questions')
            ->join('cbt_questions', 'cbt_questions.id', '=', 'cbt_assessment_questions.cbt_question_id')
            ->where('cbt_assessment_questions.cbt_assessment_id', $assessment->id)
            ->where('cbt_questions.is_active', true)
            ->orderBy('cbt_assessment_questions.position')
            ->get([
                'cbt_questions.id', 'cbt_questions.question_type', 'cbt_questions.prompt',
                'cbt_questions.options', 'cbt_assessment_questions.position', 'cbt_assessment_questions.marks',
            ]);

        if ($assessment->shuffle_questions) {
            $questions = $questions->shuffle()->values();
        }

        $answers = DB::connection('tenant_sqlite')->table('cbt_student_answers')
            ->where('cbt_student_attempt_id', $attempt->id)
            ->pluck('answer_text', 'cbt_question_id');

        return view('tenant.cbt.student-exam', compact('school', 'student', 'assessment', 'attempt', 'questions', 'answers'));
    }

    public function saveAnswer(Request $request, string $school, int $assessmentId, int $questionId): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $student = $this->student($request, $school);
        $data = $request->validate(['answer' => ['nullable', 'string', 'max:10000']]);
        $attempt = $this->activeAttempt($assessmentId, $questionId, $student->id, $student->class_id);

        DB::connection('tenant_sqlite')->table('cbt_student_answers')->updateOrInsert(
            ['cbt_student_attempt_id' => $attempt->id, 'cbt_question_id' => $questionId],
            [
                'answer_text' => $data['answer'] ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return $request->expectsJson()
            ? response()->json(['saved' => true])
            : back()->with('success', 'Answer saved.');
    }

    public function submit(Request $request, string $school, int $assessmentId): RedirectResponse
    {
        $student = $this->student($request, $school);
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'max:10000']]);
        $attempt = DB::connection('tenant_sqlite')->table('cbt_student_attempts')
            ->where('cbt_assessment_id', $assessmentId)
            ->where('student_id', $student->id)
            ->first();

        abort_unless($attempt, 404, 'Start this examination before submitting it.');
        CbtAssessment::on('tenant_sqlite')->whereKey($assessmentId)
            ->where('class_id', $student->class_id)->where('status', 'published')->firstOrFail();
        if ($attempt->status === 'submitted') {
            return redirect('/school/' . $school . '/cbt/student')->with('info', 'This examination has already been submitted.');
        }

        if (now()->lt($attempt->expires_at)) {
            foreach (($data['answers'] ?? []) as $questionId => $answer) {
                $this->storeAnswerForAttempt($attempt, (int) $questionId, $answer);
            }
        }

        $this->finalize((int) $attempt->id);

        return redirect('/school/' . $school . '/cbt/student')->with('success', 'Your examination has been submitted.');
    }

    private function finalize(int $attemptId): void
    {
        DB::connection('tenant_sqlite')->transaction(function () use ($attemptId): void {
            $attempt = DB::connection('tenant_sqlite')->table('cbt_student_attempts')->where('id', $attemptId)->lockForUpdate()->first();
            if (! $attempt || $attempt->status === 'submitted') {
                return;
            }

            $items = DB::connection('tenant_sqlite')->table('cbt_assessment_questions')
                ->join('cbt_questions', 'cbt_questions.id', '=', 'cbt_assessment_questions.cbt_question_id')
                ->leftJoin('cbt_student_answers', function ($join) use ($attempt): void {
                    $join->on('cbt_student_answers.cbt_question_id', '=', 'cbt_questions.id')
                        ->where('cbt_student_answers.cbt_student_attempt_id', '=', $attempt->id);
                })
                ->where('cbt_assessment_questions.cbt_assessment_id', $attempt->cbt_assessment_id)
                ->get([
                    'cbt_questions.id', 'cbt_questions.question_type', 'cbt_questions.correct_answer',
                    'cbt_assessment_questions.marks', 'cbt_student_answers.id as answer_id',
                    'cbt_student_answers.answer_text',
                ]);

            $score = 0.0;
            $total = 0.0;
            $manual = false;

            foreach ($items as $item) {
                $marks = (float) $item->marks;
                $total += $marks;
                $answer = trim((string) ($item->answer_text ?? ''));
                $correct = trim((string) ($item->correct_answer ?? ''));
                $objective = in_array($item->question_type, ['multiple_choice', 'true_false'], true);
                $isCorrect = $objective ? (strcasecmp($answer, $correct) === 0) : null;
                $awarded = $isCorrect === true ? $marks : 0.0;

                if (! $objective) {
                    $manual = true;
                }
                if ($item->answer_id) {
                    DB::connection('tenant_sqlite')->table('cbt_student_answers')
                        ->where('id', $item->answer_id)
                        ->update([
                            'is_correct' => $isCorrect,
                            'marks_awarded' => $awarded,
                            'requires_manual_marking' => ! $objective,
                            'updated_at' => now(),
                        ]);
                } else {
                    DB::connection('tenant_sqlite')->table('cbt_student_answers')->insert([
                        'cbt_student_attempt_id' => $attempt->id,
                        'cbt_question_id' => $item->id,
                        'answer_text' => null,
                        'is_correct' => $isCorrect,
                        'marks_awarded' => 0,
                        'requires_manual_marking' => ! $objective,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $score += $awarded;
            }

            DB::connection('tenant_sqlite')->table('cbt_student_attempts')->where('id', $attemptId)->update([
                'status' => 'submitted',
                'submitted_at' => now(),
                'score' => $score,
                'total_marks' => $total,
                'requires_manual_marking' => $manual,
                'graded_at' => $manual ? null : now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function storeAnswerForAttempt(object $attempt, int $questionId, ?string $answer): void
    {
        $belongs = DB::connection('tenant_sqlite')->table('cbt_assessment_questions')
            ->where('cbt_assessment_id', $attempt->cbt_assessment_id)
            ->where('cbt_question_id', $questionId)
            ->exists();
        abort_unless($belongs, 422, 'That question does not belong to this examination.');

        DB::connection('tenant_sqlite')->table('cbt_student_answers')->updateOrInsert(
            ['cbt_student_attempt_id' => $attempt->id, 'cbt_question_id' => $questionId],
            ['answer_text' => $answer, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    private function activeAttempt(int $assessmentId, int $questionId, int $studentId, int $classId): object
    {
        abort_unless(CbtAssessment::on('tenant_sqlite')->whereKey($assessmentId)
            ->where('class_id', $classId)->where('status', 'published')->exists(), 404);

        $attempt = DB::connection('tenant_sqlite')->table('cbt_student_attempts')
            ->where('cbt_assessment_id', $assessmentId)
            ->where('student_id', $studentId)
            ->first();

        abort_unless($attempt && $attempt->status === 'in_progress', 409, 'This examination is not accepting answers.');
        abort_unless(now()->lt($attempt->expires_at), 409, 'The examination time has ended.');
        abort_unless(DB::connection('tenant_sqlite')->table('cbt_assessment_questions')
            ->where('cbt_assessment_id', $assessmentId)->where('cbt_question_id', $questionId)->exists(), 404);

        return $attempt;
    }

    private function availableAssessment(int $assessmentId, int $classId): CbtAssessment
    {
        $assessment = CbtAssessment::on('tenant_sqlite')->whereKey($assessmentId)
            ->where('class_id', $classId)->where('status', 'published')->firstOrFail();

        abort_if($assessment->starts_at && now()->lt($assessment->starts_at), 403, 'This examination has not started yet.');
        abort_if($assessment->ends_at && now()->greaterThanOrEqualTo($assessment->ends_at), 403, 'This examination is closed.');

        return $assessment;
    }

    private function student(Request $request, string $school): Student
    {
        abort_unless(
            $request->session()->get('_cbt_student_school') === $school
                && $request->session()->has('_cbt_student_id'),
            403,
            'Please sign in with your admission number and exam PIN.',
        );

        $student = Student::on('tenant_sqlite')->whereKey($request->session()->get('_cbt_student_id'))
            ->where('status', 'active')->first();

        abort_unless($student, 403, 'Student exam access is unavailable.');

        return $student;
    }
}

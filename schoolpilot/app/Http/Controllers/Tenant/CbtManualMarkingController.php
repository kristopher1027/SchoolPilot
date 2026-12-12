<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;

class CbtManualMarkingController extends Controller
{
    public function index(): View
    {
        $query = DB::connection('tenant_sqlite')->table('cbt_student_attempts')
            ->join('cbt_assessments', 'cbt_assessments.id', '=', 'cbt_student_attempts.cbt_assessment_id')
            ->join('students', 'students.id', '=', 'cbt_student_attempts.student_id')
            ->where('cbt_student_attempts.status', 'submitted')
            ->where('cbt_student_attempts.requires_manual_marking', true);

        $this->scopeTeacherAssignments($query);

        $attempts = $query->orderBy('cbt_student_attempts.submitted_at')
            ->get([
                'cbt_student_attempts.id', 'cbt_student_attempts.submitted_at',
                'cbt_student_attempts.score', 'cbt_student_attempts.total_marks',
                'cbt_assessments.title as assessment_title', 'students.first_name',
                'students.last_name', 'students.admission_no',
            ]);

        return view('tenant.cbt.manual-marking-index', compact('attempts'));
    }

    public function show(int $attemptId): View
    {
        $attempt = DB::connection('tenant_sqlite')->table('cbt_student_attempts')
            ->join('cbt_assessments', 'cbt_assessments.id', '=', 'cbt_student_attempts.cbt_assessment_id')
            ->join('students', 'students.id', '=', 'cbt_student_attempts.student_id')
            ->where('cbt_student_attempts.id', $attemptId)
            ->where('cbt_student_attempts.status', 'submitted')
            ->where('cbt_student_attempts.requires_manual_marking', true)
            ->first([
                'cbt_student_attempts.id', 'cbt_student_attempts.score',
                'cbt_student_attempts.total_marks', 'cbt_assessments.title as assessment_title',
                'students.first_name', 'students.last_name', 'students.admission_no',
            ]);
        abort_unless($attempt, 404);
        $this->authorizeTeacherAssignment($attemptId);

        $answers = DB::connection('tenant_sqlite')->table('cbt_student_answers')
            ->join('cbt_questions', 'cbt_questions.id', '=', 'cbt_student_answers.cbt_question_id')
            ->join('cbt_assessment_questions', function ($join) use ($attemptId): void {
                $join->on('cbt_assessment_questions.cbt_question_id', '=', 'cbt_questions.id')
                    ->where('cbt_assessment_questions.cbt_assessment_id', '=', DB::connection('tenant_sqlite')->table('cbt_student_attempts')->where('id', $attemptId)->value('cbt_assessment_id'));
            })
            ->where('cbt_student_answers.cbt_student_attempt_id', $attemptId)
            ->where('cbt_student_answers.requires_manual_marking', true)
            ->orderBy('cbt_assessment_questions.position')
            ->get([
                'cbt_student_answers.id as answer_id', 'cbt_student_answers.answer_text',
                'cbt_student_answers.marks_awarded', 'cbt_questions.prompt',
                'cbt_questions.correct_answer as reference_answer', 'cbt_assessment_questions.marks as max_marks',
            ]);

        return view('tenant.cbt.manual-marking-show', compact('attempt', 'answers'));
    }

    public function grade(Request $request, int $attemptId): RedirectResponse
    {
        $data = $request->validate([
            'marks' => ['required', 'array'],
            'marks.*' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);

        DB::connection('tenant_sqlite')->transaction(function () use ($attemptId, $data): void {
            $attempt = DB::connection('tenant_sqlite')->table('cbt_student_attempts')
                ->where('id', $attemptId)->lockForUpdate()->first();
            abort_unless($attempt && $attempt->status === 'submitted' && $attempt->requires_manual_marking, 409, 'This attempt is not awaiting manual marking.');
            $this->authorizeTeacherAssignment($attemptId);

            $pending = DB::connection('tenant_sqlite')->table('cbt_student_answers')
                ->join('cbt_assessment_questions', function ($join) use ($attempt): void {
                    $join->on('cbt_assessment_questions.cbt_question_id', '=', 'cbt_student_answers.cbt_question_id')
                        ->where('cbt_assessment_questions.cbt_assessment_id', '=', $attempt->cbt_assessment_id);
                })
                ->where('cbt_student_answers.cbt_student_attempt_id', $attemptId)
                ->where('cbt_student_answers.requires_manual_marking', true)
                ->get(['cbt_student_answers.id', 'cbt_assessment_questions.marks as max_marks']);

            abort_unless($pending->count() === count($data['marks']), 422, 'Provide a mark for every pending written answer.');
            $score = (float) $attempt->score;

            foreach ($pending as $answer) {
                abort_unless(array_key_exists($answer->id, $data['marks']), 422, 'A written answer is missing a mark.');
                $awarded = (float) $data['marks'][$answer->id];
                abort_if($awarded > (float) $answer->max_marks, 422, 'Awarded marks cannot exceed the question maximum.');
                $score += $awarded;

                DB::connection('tenant_sqlite')->table('cbt_student_answers')->where('id', $answer->id)->update([
                    'marks_awarded' => $awarded,
                    'is_correct' => null,
                    'requires_manual_marking' => false,
                    'updated_at' => now(),
                ]);
            }

            DB::connection('tenant_sqlite')->table('cbt_student_attempts')->where('id', $attemptId)->update([
                'score' => $score,
                'requires_manual_marking' => false,
                'graded_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect('/school/' . request()->route('school') . '/cbt/manual-marking')
            ->with('success', 'Written answers marked. The final score has been recorded.');
    }
    /** Restrict teacher users to manual-marking attempts for their assigned class, subject, session and term. */
    private function scopeTeacherAssignments($query): void
    {
        $user = Auth::guard('school')->user();
        if (! $user || ! in_array($user->role, ['class_teacher', 'subject_teacher'], true)) {
            return;
        }

        $staff = DB::connection('tenant_sqlite')->table('staff')->where('user_id', $user->id)->first();
        if (! $staff) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->whereExists(function ($assignment) use ($staff): void {
            $assignment->selectRaw('1')
                ->from('teacher_subjects')
                ->join('cbt_assessments', 'cbt_assessments.id', '=', 'cbt_student_attempts.cbt_assessment_id')
                ->where('teacher_subjects.staff_id', $staff->id)
                ->whereColumn('teacher_subjects.class_id', 'cbt_assessments.class_id')
                ->whereColumn('teacher_subjects.subject_id', 'cbt_assessments.subject_id')
                ->whereColumn('teacher_subjects.academic_session_id', 'cbt_assessments.academic_session_id')
                ->whereColumn('teacher_subjects.term_id', 'cbt_assessments.term_id');
        });
    }

    private function authorizeTeacherAssignment(int $attemptId): void
    {
        $user = Auth::guard('school')->user();
        if (! $user || ! in_array($user->role, ['class_teacher', 'subject_teacher'], true)) {
            return;
        }

        $staffId = DB::connection('tenant_sqlite')->table('staff')->where('user_id', $user->id)->value('id');
        abort_unless($staffId, 403);

        $assigned = DB::connection('tenant_sqlite')->table('teacher_subjects')
            ->join('cbt_assessments', function ($join): void {
                $join->on('teacher_subjects.class_id', '=', 'cbt_assessments.class_id')
                    ->on('teacher_subjects.subject_id', '=', 'cbt_assessments.subject_id')
                    ->on('teacher_subjects.academic_session_id', '=', 'cbt_assessments.academic_session_id')
                    ->on('teacher_subjects.term_id', '=', 'cbt_assessments.term_id');
            })
            ->join('cbt_student_attempts', 'cbt_student_attempts.cbt_assessment_id', '=', 'cbt_assessments.id')
            ->where('teacher_subjects.staff_id', $staffId)
            ->where('cbt_student_attempts.id', $attemptId)
            ->exists();

        abort_unless($assigned, 403, 'You are not assigned to this class and subject assessment.');
    }
}

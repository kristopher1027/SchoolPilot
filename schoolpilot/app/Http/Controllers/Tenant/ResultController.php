<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\ResultApproval;
use App\Models\Tenant\SchoolClass;
use App\Models\Tenant\Subject;
use App\Models\Tenant\Student;
use App\Models\Tenant\ScoreEntry;
use App\Models\Tenant\AcademicSession;
use App\Models\Tenant\Term;
use App\Models\Tenant\GradingBand;
use App\Models\Tenant\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ResultController extends Controller
{
    public function index()
    {
        $classes = SchoolClass::on('tenant_sqlite')->get();
        $terms = Term::on('tenant_sqlite')->get();
        $sessions = AcademicSession::on('tenant_sqlite')->get();
        $schoolProfile = DB::connection('tenant_sqlite')->table('settings')->pluck('value', 'key');

        return view('tenant.results.index', compact('classes', 'terms', 'sessions', 'schoolProfile'));
    }

    public function classResults(Request $request)
    {
        if (! $request->filled('class_id')) {
            return redirect('/school/' . $request->route('school') . '/results');
        }

        $validated = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
        ]);

        $classId = $validated['class_id'];
        $termId = $validated['term_id'];
        $sessionId = $validated['session_id'];
        $term = Term::on('tenant_sqlite')->whereKey($termId)->where('academic_session_id', $sessionId)->firstOrFail();

        $class = SchoolClass::on('tenant_sqlite')->findOrFail($classId);
        
        // ONLY get students whose results have been submitted for compilation
        $students = Student::on('tenant_sqlite')->where('class_id', $classId)
            ->whereHas('resultApprovals', function($q) use ($termId, $sessionId) {
                $q->where('term_id', $termId)->where('academic_session_id', $sessionId)->whereIn('status', ['class_teacher_pending', 'hod_pending', 'dean_pending', 'principal_pending', 'published']);
            })->get();

        $subjects = Subject::on('tenant_sqlite')->where('section_id', $class->section_id)->get();
        $gradingBands = GradingBand::on('tenant_sqlite')->whereHas('gradingScale', function($q) use ($class) {
            $q->where('section_id', $class->section_id)->where('is_default', true);
        })->get();

        $results = [];
        foreach ($students as $student) {
            $totalScore = 0;
            $subjectScores = [];

            foreach ($subjects as $subject) {
                $scores = ScoreEntry::on('tenant_sqlite')->where('student_id', $student->id)
                    ->where('subject_id', $subject->id)
                    ->where('term_id', $termId)
                    ->where('class_id', $classId)
                    ->where('academic_session_id', $sessionId)
                    ->get();

                $subjectTotal = $scores->sum('score');
                $totalScore += $subjectTotal;

                $grade = 'F9'; $remark = 'Fail';
                foreach ($gradingBands as $band) {
                    if ($subjectTotal >= $band->min_score && $subjectTotal <= $band->max_score) {
                        $grade = $band->grade; $remark = $band->remark; break;
                    }
                }
                $subjectScores[] = ['subject' => $subject->name, 'total' => $subjectTotal, 'grade' => $grade, 'remark' => $remark];
            }

            $results[] = [
                'student' => $student,
                'subjects' => $subjectScores,
                'total' => $totalScore,
                'average' => count($subjects) > 0 ? round($totalScore / count($subjects), 2) : 0,
            ];
        }

        usort($results, function($a, $b) { return $b['total'] <=> $a['total']; });

        $position = 1;
        foreach ($results as $index => &$result) {
            if ($index > 0 && $result['total'] < $results[$index - 1]['total']) { $position = $index + 1; }
            $result['position'] = $position;
        }

        $schoolProfile = DB::connection('tenant_sqlite')->table('settings')->pluck('value', 'key');

        return view('tenant.results.class', compact('results', 'class', 'termId', 'sessionId', 'schoolProfile'));
    }

    public function approve(Request $request)
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
        ]);

        Term::on('tenant_sqlite')->whereKey($validated['term_id'])
            ->where('academic_session_id', $validated['session_id'])
            ->firstOrFail();

        $staff = Staff::on('tenant_sqlite')->where('user_id', Auth::guard('school')->id())->first();
        abort_unless($staff, 403, 'Your staff profile is required to approve results.');

        $role = Auth::guard('school')->user()->role;

        $message = DB::connection('tenant_sqlite')->transaction(function () use ($validated, $staff, $role) {
            $approval = ResultApproval::on('tenant_sqlite')
                ->where('student_id', $validated['student_id'])
                ->where('term_id', $validated['term_id'])
                ->where('academic_session_id', $validated['session_id'])
                ->lockForUpdate()
                ->first();

            if (! $approval) {
                return null;
            }

            if ($role === 'class_teacher') {
                $studentBelongsToApprovalClass = $approval->class_id
                    && Student::on('tenant_sqlite')
                        ->whereKey($validated['student_id'])
                        ->where('class_id', $approval->class_id)
                        ->exists();

                $isAssignedClassTeacher = $studentBelongsToApprovalClass
                    && DB::connection('tenant_sqlite')->table('class_teachers')
                        ->where('staff_id', $staff->id)
                        ->where('class_id', $approval->class_id)
                        ->where('academic_session_id', $validated['session_id'])
                        ->exists();

                abort_unless($isAssignedClassTeacher, 403, 'You are not assigned as the class teacher for this student and academic session.');
            }

            if ($role === 'class_teacher' && $approval->status === 'class_teacher_pending') {
                $approval->update([
                    'status' => 'hod_pending',
                    'class_teacher_approved_by' => $staff->id,
                ]);

                return 'Approved as Class Teacher. Sent to HOD.';
            }

            if ($role === 'hod' && $approval->status === 'hod_pending') {
                $approval->update([
                    'status' => 'dean_pending',
                    'hod_approved_by' => $staff->id,
                ]);

                return 'Approved as HOD. Sent to Dean.';
            }

            if ($role === 'dean' && $approval->status === 'dean_pending') {
                $approval->update([
                    'status' => 'principal_pending',
                    'dean_approved_by' => $staff->id,
                ]);

                return 'Approved as Dean. Sent to Principal.';
            }

            if (in_array($role, ['principal', 'vice_principal', 'school_admin'], true)
                && in_array($approval->status, ['principal_pending', 'dean_pending', 'hod_pending'], true)) {
                $approval->update([
                    'status' => 'published',
                    'published_by' => $staff->id,
                ]);

                return 'Results Published! Parents can now view them.';
            }

            return false;
        });

        if ($message === null) {
            return back()->withErrors(['error' => 'Approval record not found.']);
        }

        if ($message === false) {
            return back()->withErrors([
                'error' => 'Cannot approve at current stage. Your role: ' . $role . '.',
            ]);
        }

        return back()->with('success', $message);
    }

    public function reportCard(Request $request, $studentId)
    {
        // Authorize parent access before validating or loading report data.
        // This ensures an unrelated student is rejected with 403 even when
        // that student's class or report approval does not exist.
        $user = Auth::guard('school')->user();
        if ($user && $user->role === 'parent') {
            $tenantDb = DB::connection('tenant_sqlite');

            // Resolve ownership in one tenant-scoped query so the parent
            // account and student relationship are checked against the same
            // database snapshot.
            $isLinkedToStudent = $tenantDb->table('student_parents')
                ->join('parents', 'parents.id', '=', 'student_parents.parent_id')
                ->where('parents.user_id', $user->getAuthIdentifier())
                ->where('student_parents.student_id', $studentId)
                ->exists();

            abort_unless($isLinkedToStudent, 403);
        }

        $validated = $request->validate([
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
        ]);
        $termId = $validated['term_id'];
        $sessionId = $validated['session_id'];
        Term::on('tenant_sqlite')->whereKey($termId)->where('academic_session_id', $sessionId)->firstOrFail();
        $student = Student::on('tenant_sqlite')->findOrFail($studentId);

        $class = SchoolClass::on('tenant_sqlite')->findOrFail($student->class_id);

        $approval = ResultApproval::on('tenant_sqlite')->where('student_id', $studentId)
            ->where('term_id', $termId)
            ->where('academic_session_id', $sessionId)
            ->firstOrFail();

        if (Auth::guard('school')->user()?->role === 'parent') {
            abort_unless($approval->status === 'published', 404);
        }

        $subjects = Subject::on('tenant_sqlite')->where('section_id', $class->section_id)->get();
        $gradingBands = GradingBand::on('tenant_sqlite')->whereHas('gradingScale', function($q) use ($class) {
            $q->where('section_id', $class->section_id)->where('is_default', true);
        })->get();

        $subjectScores = [];
        $totalScore = 0;
        foreach ($subjects as $subject) {
            $scores = ScoreEntry::on('tenant_sqlite')->where('student_id', $student->id)
                ->where('class_id', $class->id)
                ->where('subject_id', $subject->id)
                ->where('term_id', $termId)
                ->where('academic_session_id', $sessionId)
                ->get();
            $subjectTotal = $scores->sum('score');
            $totalScore += $subjectTotal;

            $grade = 'F9'; $remark = 'Fail';
            foreach ($gradingBands as $band) {
                if ($subjectTotal >= $band->min_score && $subjectTotal <= $band->max_score) {
                    $grade = $band->grade; $remark = $band->remark; break;
                }
            }
            $subjectScores[] = ['subject' => $subject->name, 'total' => $subjectTotal, 'grade' => $grade, 'remark' => $remark];
        }

        $term = Term::on('tenant_sqlite')->find($termId);
        $session = AcademicSession::on('tenant_sqlite')->find($sessionId);

        $schoolProfile = DB::connection('tenant_sqlite')->table('settings')->pluck('value', 'key');

        return view('tenant.results.report_card', compact('student', 'class', 'subjectScores', 'totalScore', 'term', 'session', 'approval', 'schoolProfile'));
    }
}
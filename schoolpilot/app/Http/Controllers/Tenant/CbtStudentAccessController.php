<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\CbtAssessment;
use App\Models\Tenant\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class CbtStudentAccessController extends Controller
{
    private const STUDENT_SESSION_ID = '_cbt_student_id';
    private const STUDENT_SESSION_SCHOOL = '_cbt_student_school';

    public function showLogin(string $school): View
    {
        return view('tenant.cbt.student-login', compact('school'));
    }

    public function login(Request $request, string $school): RedirectResponse
    {
        $data = $request->validate([
            'admission_no' => ['required', 'string', 'max:255'],
            'pin' => ['required', 'digits:6'],
        ]);

        $student = Student::on('tenant_sqlite')
            ->where('admission_no', trim($data['admission_no']))
            ->where('status', 'active')
            ->first();

        $credential = $student
            ? DB::connection('tenant_sqlite')->table('cbt_student_credentials')
                ->where('student_id', $student->id)
                ->first()
            : null;

        if (! $student || ! $credential || ! Hash::check($data['pin'], $credential->pin_hash)) {
            return back()->withErrors([
                'admission_no' => 'The admission number or exam PIN is incorrect, or student access is unavailable.',
            ])->onlyInput('admission_no');
        }

        $request->session()->regenerate();
        $request->session()->put(self::STUDENT_SESSION_ID, $student->id);
        $request->session()->put(self::STUDENT_SESSION_SCHOOL, $school);

        DB::connection('tenant_sqlite')->table('cbt_student_credentials')
            ->where('student_id', $student->id)
            ->update(['last_used_at' => now(), 'updated_at' => now()]);

        return redirect('/school/' . $school . '/cbt/student');
    }

    public function dashboard(Request $request, string $school): View
    {
        $student = $this->authenticatedStudent($request, $school);

        $assessments = CbtAssessment::on('tenant_sqlite')
            ->with(['subject:id,name', 'academicSession:id,name', 'term:id,name'])
            ->where('class_id', $student->class_id)
            ->where('status', 'published')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('starts_at')
            ->orderBy('title')
            ->get(['id', 'title', 'instructions', 'subject_id', 'academic_session_id', 'term_id', 'duration_minutes', 'starts_at', 'ends_at']);

        $attempts = DB::connection('tenant_sqlite')->table('cbt_student_attempts')
            ->join('cbt_assessments', 'cbt_assessments.id', '=', 'cbt_student_attempts.cbt_assessment_id')
            ->where('cbt_student_attempts.student_id', $student->id)
            ->orderByDesc('cbt_student_attempts.submitted_at')
            ->get([
                'cbt_student_attempts.id', 'cbt_student_attempts.status', 'cbt_student_attempts.score',
                'cbt_student_attempts.total_marks', 'cbt_student_attempts.submitted_at',
                'cbt_student_attempts.requires_manual_marking', 'cbt_student_attempts.graded_at',
                'cbt_assessments.title', 'cbt_assessments.show_results',
            ]);

        return view('tenant.cbt.student-dashboard', compact('student', 'assessments', 'attempts', 'school'));
    }

    public function logout(Request $request, string $school): RedirectResponse
    {
        $request->session()->forget([self::STUDENT_SESSION_ID, self::STUDENT_SESSION_SCHOOL]);
        $request->session()->regenerateToken();

        return redirect('/school/' . $school . '/cbt/student-login');
    }

    public function issuePin(Request $request, string $school, int $studentId): RedirectResponse
    {
        $student = Student::on('tenant_sqlite')->whereKey($studentId)->firstOrFail();
        abort_unless($student->status === 'active', 422, 'Only active students can receive exam access credentials.');

        $pin = (string) random_int(100000, 999999);

        DB::connection('tenant_sqlite')->transaction(function () use ($student, $pin): void {
            DB::connection('tenant_sqlite')->table('cbt_student_credentials')->updateOrInsert(
                ['student_id' => $student->id],
                [
                    'pin_hash' => Hash::make($pin),
                    'pin_last_changed_at' => now(),
                    'last_used_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        });

        return redirect('/school/' . $school . '/students/' . $student->id)
            ->with('issued_exam_pin', $pin)
            ->with('success', 'A new exam PIN was generated. Copy it now; it will not be shown again.');
    }

    private function authenticatedStudent(Request $request, string $school): Student
    {
        abort_unless(
            $request->session()->get(self::STUDENT_SESSION_SCHOOL) === $school
                && $request->session()->has(self::STUDENT_SESSION_ID),
            403,
            'Please sign in with your admission number and exam PIN.',
        );

        $student = Student::on('tenant_sqlite')
            ->whereKey($request->session()->get(self::STUDENT_SESSION_ID))
            ->where('status', 'active')
            ->first();

        if (! $student) {
            $request->session()->forget([self::STUDENT_SESSION_ID, self::STUDENT_SESSION_SCHOOL]);
            abort(403, 'Student exam access is unavailable.');
        }

        return $student;
    }
}

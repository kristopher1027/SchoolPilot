<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Staff;
use App\Models\Tenant\User;
use App\Models\Tenant\SchoolClass;
use App\Models\Tenant\Subject;
use App\Models\Tenant\TeacherSubject;
use App\Models\Tenant\AcademicSession;
use App\Models\Tenant\Term;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

class AssignmentController extends Controller
{
    public function index()
    {
        $teachers = Staff::whereHas('user', function($q) {
            $q->whereIn('role', ['class_teacher', 'subject_teacher', 'hod', 'dean']);
        })->with('user')->get();

        $classes = SchoolClass::all();
        $subjects = Subject::all();
        $sessions = AcademicSession::all();
        $terms = Term::all();

        // Load existing assignments
        $assignments = TeacherSubject::with(['subject', 'schoolClass', 'staff.user', 'academicSession', 'term'])
            ->orderByDesc('academic_session_id')
            ->orderBy('class_id')
            ->get();

        return view('tenant.assignments.index', compact('teachers', 'classes', 'subjects', 'sessions', 'terms', 'assignments'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'integer', 'exists:tenant_sqlite.staff,id'],
            'class_id' => ['required', 'integer', 'exists:tenant_sqlite.classes,id'],
            'subject_id' => ['required', 'integer', 'exists:tenant_sqlite.subjects,id'],
            'session_id' => ['required', 'integer', 'exists:tenant_sqlite.academic_sessions,id'],
            'term_id' => ['required', 'integer', 'exists:tenant_sqlite.terms,id'],
        ]);

        DB::connection('tenant_sqlite')->transaction(function () use ($data) {
            // Serialize assignment changes for a class and re-read all
            // referenced records from the active school's database.
            $class = SchoolClass::on('tenant_sqlite')->whereKey($data['class_id'])->lockForUpdate()->firstOrFail();
            $teacher = Staff::on('tenant_sqlite')->with('user')->whereKey($data['staff_id'])->lockForUpdate()->firstOrFail();
            $subject = Subject::on('tenant_sqlite')->whereKey($data['subject_id'])->lockForUpdate()->firstOrFail();
            $session = AcademicSession::on('tenant_sqlite')->whereKey($data['session_id'])->lockForUpdate()->firstOrFail();
            $term = Term::on('tenant_sqlite')->whereKey($data['term_id'])->lockForUpdate()->firstOrFail();

            if (! $teacher->user || ! $teacher->user->is_active || ! in_array($teacher->user->role, ['class_teacher', 'subject_teacher', 'hod', 'dean'], true)) {
                throw ValidationException::withMessages([
                    'staff_id' => 'Select an active staff member with a teaching role.',
                ]);
            }

            if ($subject->section_id && (int) $subject->section_id !== (int) $class->section_id) {
                throw ValidationException::withMessages([
                    'subject_id' => 'The selected subject does not belong to this class section.',
                ]);
            }

            if ((int) $term->academic_session_id !== (int) $session->id) {
                throw ValidationException::withMessages([
                    'term_id' => 'The selected term does not belong to the selected academic session.',
                ]);
            }

            TeacherSubject::on('tenant_sqlite')->firstOrCreate([
                'staff_id' => $teacher->id,
                'class_id' => $class->id,
                'subject_id' => $subject->id,
                'academic_session_id' => $session->id,
                'term_id' => $term->id,
            ]);
        });

        return back()->with('success', 'Teacher assigned successfully!');
    }
}
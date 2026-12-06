<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\AttendanceRecord;
use App\Models\Tenant\SchoolClass;
use App\Models\Tenant\Staff;
use App\Models\Tenant\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'class_id' => ['nullable', 'integer', 'exists:tenant_sqlite.classes,id'],
            'date' => ['nullable', 'date'],
        ]);

        $user = Auth::guard('school')->user();
        $classesQuery = SchoolClass::on('tenant_sqlite')->with('section')->orderBy('name');

        if ($user->role === 'class_teacher') {
            $staff = Staff::on('tenant_sqlite')->where('user_id', $user->id)->first();
            $assignedClassIds = $staff
                ? DB::connection('tenant_sqlite')->table('class_teachers')
                    ->where('staff_id', $staff->id)
                    ->pluck('class_id')
                : collect();

            $classesQuery->whereIn('id', $assignedClassIds);
        }

        $classes = $classesQuery->get();
        $selectedClassId = $request->input('class_id');

        if (! $selectedClassId && $classes->isNotEmpty()) {
            $selectedClassId = $classes->first()->id;
        }

        $selectedClass = $classes->firstWhere('id', (int) $selectedClassId);
        $date = $request->input('date', now()->toDateString());
        $students = collect();
        $records = collect();

        if ($selectedClass) {
            $students = Student::on('tenant_sqlite')->where('class_id', $selectedClass->id)
                ->where('status', 'active')
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get();

            $records = AttendanceRecord::on('tenant_sqlite')->where('class_id', $selectedClass->id)
                ->whereDate('date', $date)
                ->whereIn('student_id', $students->pluck('id'))
                ->get()
                ->keyBy('student_id');
        }

        $summary = [
            'present' => $records->where('status', 'present')->count(),
            'absent' => $records->where('status', 'absent')->count(),
            'late' => $records->where('status', 'late')->count(),
            'excused' => $records->where('status', 'excused')->count(),
            'unmarked' => max(0, $students->count() - $records->count()),
        ];

        return view('tenant.attendance.index', compact(
            'classes', 'selectedClass', 'selectedClassId', 'date',
            'students', 'records', 'summary'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer', 'exists:tenant_sqlite.classes,id'],
            'date' => ['required', 'date'],
            'statuses' => ['required', 'array', 'min:1'],
            'statuses.*' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
            'notes' => ['sometimes', 'array'],
            'notes.*' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = Auth::guard('school')->user();
        $class = SchoolClass::on('tenant_sqlite')->findOrFail($data['class_id']);

        if ($user->role === 'class_teacher') {
            $staff = Staff::on('tenant_sqlite')->where('user_id', $user->id)->first();
            $isAssigned = $staff && DB::connection('tenant_sqlite')->table('class_teachers')
                ->where('staff_id', $staff->id)
                ->where('class_id', $class->id)
                ->exists();

            abort_unless($isAssigned, 403);
        }

        $staffId = Staff::on('tenant_sqlite')->where('user_id', $user->id)->value('id');

        $rosterMismatch = DB::connection('tenant_sqlite')->transaction(function () use ($data, $staffId, $class) {
            // Serialize attendance submissions for this class, then re-read
            // the active roster while holding the class lock.
            $lockedClass = SchoolClass::on('tenant_sqlite')->whereKey($class->id)->lockForUpdate()->firstOrFail();

            $activeStudentIds = Student::on('tenant_sqlite')
                ->where('class_id', $lockedClass->id)
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all();

            $submittedIds = array_map('strval', array_keys($data['statuses']));
            sort($activeStudentIds);
            sort($submittedIds);

            if ($activeStudentIds !== $submittedIds) {
                return true;
            }

            foreach ($data['statuses'] as $studentId => $status) {
                $record = AttendanceRecord::on('tenant_sqlite')
                    ->where('student_id', $studentId)
                    ->whereDate('date', $data['date'])
                    ->lockForUpdate()
                    ->first();

                if (! $record) {
                    $record = (new AttendanceRecord())->setConnection('tenant_sqlite');
                    $record->fill([
                        'student_id' => $studentId,
                        'date' => $data['date'],
                    ]);
                }
                $previousStatus = $record->exists ? $record->status : null;

                $record->fill([
                    'class_id' => $class->id,
                    'status' => $status,
                    'recorded_by' => $staffId,
                    'notes' => $data['notes'][$studentId] ?? null,
                ]);
                $record->save();

                if ($this->attendanceNotificationType($previousStatus, $status) !== null) {
                    $this->notifyGuardiansOfAttendanceChange($record, $previousStatus, $status);
                }
            }

            return false;
        });

        if ($rosterMismatch) {
            return back()
                ->withErrors(['statuses' => 'The active class roster changed. Reload attendance and submit it again for every active student.'])
                ->withInput();
        }

        return redirect()->route('attendance.index', [
            'school' => $request->route('school'),
            'class_id' => $class->id,
            'date' => $data['date'],
        ])->with('success', 'Attendance saved successfully.');
    }
    private function attendanceNotificationType(?string $previousStatus, string $status): ?string
    {
        if ($previousStatus === $status) {
            return null;
        }

        if ($previousStatus !== null && in_array($previousStatus, ['absent', 'late'], true)) {
            return 'attendance_updated';
        }

        return in_array($status, ['absent', 'late'], true) ? 'attendance_alert' : null;
    }

    private function notifyGuardiansOfAttendanceChange(AttendanceRecord $record, ?string $previousStatus, string $status): void
    {
        $student = Student::on('tenant_sqlite')->find($record->student_id);
        if (! $student) {
            return;
        }

        $tenant = DB::connection('tenant_sqlite');

        $parents = $tenant->table('student_parents')
            ->join('parents', 'parents.id', '=', 'student_parents.parent_id')
            ->join('users', 'users.id', '=', 'parents.user_id')
            ->where('student_parents.student_id', $student->id)
            ->where('users.role', 'parent')
            ->where('users.is_active', true)
            ->distinct()
            ->get(['users.id']);

        if ($parents->isEmpty()) {
            return;
        }

        $isCorrection = $previousStatus !== null && $previousStatus !== $status;
        $title = $isCorrection ? 'Attendance updated' : ($status === 'absent' ? 'Absence recorded' : 'Late arrival recorded');
        $message = $isCorrection
            ? $student->first_name . ' ' . $student->last_name . "'s attendance for " . $record->date->format('d M Y') . ' was updated from ' . $previousStatus . ' to ' . $status . '.'
            : $student->first_name . ' ' . $student->last_name . ' was marked ' . $status . ' on ' . $record->date->format('d M Y') . '.';

        foreach ($parents as $parent) {
            $tenant->table('parent_notifications')->updateOrInsert(
                [
                    'attendance_record_id' => $record->id,
                    'user_id' => $parent->id,
                ],
                [
                    'student_id' => $student->id,
                    'type' => $isCorrection ? 'attendance_updated' : 'attendance_' . $status,
                    'title' => $title,
                    'message' => $message,
                    'read_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

}

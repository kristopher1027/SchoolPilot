<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Guardian;
use App\Models\Tenant\ParentPortalInvitation;
use App\Models\Tenant\Student;
use App\Models\Tenant\User;
use App\Services\ParentPortalInvitationService;
use Illuminate\Support\Facades\Log;
use Throwable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GuardianController extends Controller
{
    public function index(Request $request)
    {
        $query = Guardian::on('tenant_sqlite')->with('user')->withCount('students');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->whereHas('user', function ($userQuery) use ($search) {
                $userQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $guardians = $query->latest()->paginate(20)->withQueryString();

        return view('tenant.parents.index', compact('guardians'));
    }

    public function create()
    {
        return view('tenant.parents.create');
    }

    public function store(Request $request)
    {
        $data = $this->validatedGuardianData($request);

        $guardian = DB::connection('tenant_sqlite')->transaction(function () use ($data) {
            $user = User::on('tenant_sqlite')->create([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => ! empty($data['portal_password'])
                    ? Hash::make($data['portal_password'])
                    : Str::random(64),
                'role' => 'parent',
                'is_active' => ! empty($data['portal_password']),
            ]);

            return Guardian::on('tenant_sqlite')->create([
                'user_id' => $user->id,
                'occupation' => $data['occupation'] ?? null,
                'address' => $data['address'] ?? null,
                'relationship' => $data['relationship'] ?? null,
            ]);
        });

        $message = 'Parent/guardian record created. Link the guardian to the relevant student profile.';
        $school = (string) $request->route('school');
        if (! $guardian->user->is_active) {
            try {
                app(ParentPortalInvitationService::class)->send($guardian->user, $school);
                $message .= ' A secure parent portal activation email has been sent.';
            } catch (Throwable $exception) {
                Log::warning('Parent portal activation email could not be sent after guardian creation.', [
                    'school' => $school,
                    'guardian_id' => $guardian->id,
                    'exception' => $exception->getMessage(),
                ]);
                $message .= ' The activation email could not be sent; you can resend it from the parent record.';
            }
        }

        return redirect('/school/' . $school . '/parents/' . $guardian->id)
            ->with('success', $message);
    }

    public function resendPortalInvitation(Request $request, string $school, Guardian $guardian, ParentPortalInvitationService $invitations)
    {
        $guardian->load('user');
        abort_unless($guardian->user && $guardian->user->role === 'parent', 404);

        if ($guardian->user->is_active) {
            return back()->with('success', 'This parent portal account is already active.');
        }

        $hasPendingInvitation = ParentPortalInvitation::query()
            ->where('user_id', $guardian->user->id)
            ->whereNull('used_at')
            ->exists();

        if (! $hasPendingInvitation) {
            return back()->withErrors([
                'invitation' => 'This account has no pending activation invitation. To reactivate an intentionally disabled account, update its password from the guardian edit page.',
            ]);
        }

        try {
            $invitations->send($guardian->user, $school);
        } catch (Throwable $exception) {
            Log::warning('Parent portal activation invitation resend failed.', [
                'school' => $school,
                'guardian_id' => $guardian->id,
                'exception' => $exception->getMessage(),
            ]);

            return back()->withErrors(['invitation' => 'The activation email could not be sent. Check the school mail configuration and try again.']);
        }

        return back()->with('success', 'A new parent portal activation email has been sent. Any previous invitation link is now invalid.');
    }

    public function show(string $school, Guardian $guardian)
    {
        $guardian->load([
            'user',
            'students' => fn ($query) => $query
                ->with(['section', 'schoolClass'])
                ->orderBy('last_name')
                ->orderBy('first_name'),
        ]);

        $canResendPortalInvitation = $guardian->user
            && ! $guardian->user->is_active
            && ParentPortalInvitation::query()
                ->where('user_id', $guardian->user->id)
                ->whereNull('used_at')
                ->exists();

        return view('tenant.parents.show', compact('guardian', 'canResendPortalInvitation'));
    }

    public function edit(string $school, Guardian $guardian)
    {
        $guardian->load('user');

        return view('tenant.parents.edit', compact('guardian'));
    }

    public function update(Request $request, string $school, Guardian $guardian)
    {
        $data = $this->validatedGuardianData($request, $guardian);

        DB::connection('tenant_sqlite')->transaction(function () use ($data, $guardian) {
            $guardian->user->update([
                'name' => $data['name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
            ]);

            $guardian->update([
                'occupation' => $data['occupation'] ?? null,
                'address' => $data['address'] ?? null,
                'relationship' => $data['relationship'] ?? null,
            ]);

            if (! empty($data['portal_password'])) {
                $guardian->user->update([
                    'password' => Hash::make($data['portal_password']),
                    'is_active' => true,
                ]);
            }
        });

        return redirect('/school/' . $request->route('school') . '/parents')
            ->with('success', 'Parent/guardian record updated.');
    }

    public function attachToStudent(Request $request, string $school, Student $student)
    {
        $data = $request->validate([
            'guardian_id' => ['required', 'integer', 'exists:tenant_sqlite.parents,id'],
            'relationship' => ['required', 'string', 'max:100'],
            'is_primary' => ['sometimes', 'boolean'],
            'is_emergency_contact' => ['sometimes', 'boolean'],
            'can_pickup' => ['sometimes', 'boolean'],
        ]);

        $guardianId = (int) $data['guardian_id'];
        $pivotData = [
            'relationship' => trim($data['relationship']),
            'is_primary' => (bool) ($data['is_primary'] ?? false),
            'is_emergency_contact' => (bool) ($data['is_emergency_contact'] ?? false),
            'can_pickup' => (bool) ($data['can_pickup'] ?? false),
        ];

        // Use one explicit tenant connection for every pivot write. Avoid
        // relationship sync helpers here so clearing and assigning contact
        // flags cannot be split across different resolved connections.
        $connection = DB::connection('tenant_sqlite');

        $connection->transaction(function () use ($student, $guardianId, $pivotData, $connection) {
            // Serialize all guardian-link changes for this student so concurrent
            // requests cannot bypass the two-guardian limit or contact flags.
            $connection->table('students')
                ->where('id', $student->id)
                ->lockForUpdate()
                ->first();

            $studentGuardians = $connection->table('student_parents')
                ->where('student_id', $student->id);

            $alreadyLinked = (clone $studentGuardians)
                ->where('parent_id', $guardianId)
                ->exists();

            // The limit belongs to the student relationship, never to the guardian.
            // A guardian may be linked to any number of other students.
            if (! $alreadyLinked && (clone $studentGuardians)->count() >= 2) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'guardian_id' => 'A student can have no more than two guardians.',
                ]);
            }

            if ($pivotData['is_primary']) {
                (clone $studentGuardians)->update(['is_primary' => false]);
            }

            if ($pivotData['is_emergency_contact']) {
                (clone $studentGuardians)->update(['is_emergency_contact' => false]);
            }

            $guardianLink = $connection->table('student_parents')
                ->where('student_id', $student->id)
                ->where('parent_id', $guardianId);

            $values = $pivotData + ['updated_at' => now()];

            if ($guardianLink->exists()) {
                $guardianLink->update($values);
            } else {
                $connection->table('student_parents')->insert($values + [
                    'student_id' => $student->id,
                    'parent_id' => $guardianId,
                    'created_at' => now(),
                ]);
            }
        });

        return redirect('/school/' . $school . '/students/' . $student->id)
            ->with('success', 'Guardian linked to student.');
    }

    public function detachFromStudent(string $school, Student $student, Guardian $guardian)
    {
        DB::connection('tenant_sqlite')->transaction(function () use ($student, $guardian) {
            DB::connection('tenant_sqlite')->table('students')
                ->where('id', $student->id)
                ->lockForUpdate()
                ->first();

            DB::connection('tenant_sqlite')->table('student_parents')
                ->where('student_id', $student->id)
                ->where('parent_id', $guardian->id)
                ->delete();
        });

        return back()->with('success', 'Guardian unlinked from student.');
    }

    private function validatedGuardianData(Request $request, ?Guardian $guardian = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('tenant_sqlite.users', 'email')->ignore($guardian?->user_id),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:5000'],
            'relationship' => ['nullable', 'string', 'max:100'],
            'portal_password' => ['sometimes', 'nullable', 'string', 'min:12', 'max:255'],
        ]);
    }
}

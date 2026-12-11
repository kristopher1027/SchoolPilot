<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Staff;
use App\Models\Tenant\StaffActivationInvitation;
use App\Models\Tenant\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class StaffActivationController extends Controller
{
    private const STAFF_ROLES = [
        'principal', 'vice_principal', 'dean', 'hod',
        'class_teacher', 'subject_teacher', 'bursar',
    ];

    public function show(string $school, string $token): View
    {
        $invitation = StaffActivationInvitation::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless(
            $invitation
                && $invitation->user
                && in_array($invitation->user->role, self::STAFF_ROLES, true)
                && ! $invitation->user->is_active
                && Staff::on('tenant_sqlite')->where('user_id', $invitation->user_id)->exists(),
            410,
            'This staff activation invitation is invalid, expired, or already used.',
        );

        return view('tenant.staff.activate', [
            'staffName' => $invitation->user->name,
            'school' => $school,
        ]);
    }

    public function activate(Request $request, string $school, string $token): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        $activated = DB::connection('tenant_sqlite')->transaction(function () use ($token, $data): bool {
            $invitation = StaffActivationInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $invitation) {
                return false;
            }

            $user = User::query()->lockForUpdate()->find($invitation->user_id);
            if (
                ! $user
                || ! in_array($user->role, self::STAFF_ROLES, true)
                || $user->is_active
                || ! Staff::on('tenant_sqlite')->where('user_id', $user->id)->exists()
            ) {
                return false;
            }

            $user->update([
                'password' => Hash::make($data['password']),
                'is_active' => true,
            ]);

            StaffActivationInvitation::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            return true;
        });

        abort_unless($activated, 410, 'This staff activation invitation is invalid, expired, or already used.');

        return redirect('/login')->with('status', 'Your staff account is now active. Sign in with your email and new password.');
    }
}

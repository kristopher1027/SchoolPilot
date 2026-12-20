<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\SchoolAdminActivationInvitation;
use App\Models\Tenant\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class SchoolAdminActivationController extends Controller
{
    public function show(string $school, string $token): View
    {
        $invitation = SchoolAdminActivationInvitation::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless(
            $invitation && $invitation->user
                && $invitation->user->role === 'school_admin'
                && ! $invitation->user->is_active,
            410,
            'This administrator activation link is invalid, expired, or already used.',
        );

        return view('tenant.auth.activate-school-admin', [
            'adminName' => $invitation->user->name,
            'school' => $school,
        ]);
    }

    public function activate(Request $request, string $school, string $token): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        $activated = DB::connection('tenant_sqlite')->transaction(function () use ($token, $data): bool {
            $invitation = SchoolAdminActivationInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $invitation) {
                return false;
            }

            $claimed = SchoolAdminActivationInvitation::query()
                ->whereKey($invitation->id)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['used_at' => now(), 'updated_at' => now()]);

            if ($claimed !== 1) {
                return false;
            }

            $user = User::query()->whereKey($invitation->user_id)
                ->where('role', 'school_admin')
                ->where('is_active', false)
                ->first();

            if (! $user) {
                return false;
            }

            $user->update([
                'password' => Hash::make($data['password']),
                'is_active' => true,
                'must_change_password' => false,
                'remember_token' => \Illuminate\Support\Str::random(60),
            ]);

            SchoolAdminActivationInvitation::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->update(['used_at' => now(), 'updated_at' => now()]);

            return true;
        });

        abort_unless($activated, 410, 'This administrator activation link is invalid, expired, or already used.');

        return redirect('/login')->with('status', 'Your school administrator account is active. You can now sign in with your email and new password.');
    }
}

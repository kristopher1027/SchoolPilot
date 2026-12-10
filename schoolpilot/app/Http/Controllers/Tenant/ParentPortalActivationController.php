<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\ParentPortalInvitation;
use App\Models\Tenant\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ParentPortalActivationController extends Controller
{
    public function show(string $school, string $token): View
    {
        $invitation = ParentPortalInvitation::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless(
            $invitation && $invitation->user && $invitation->user->role === 'parent' && ! $invitation->user->is_active,
            410,
            'This parent portal invitation is invalid, expired, or already used.',
        );

        return view('tenant.parent-portal.activate', [
            'parentName' => $invitation->user->name,
            'school' => $school,
        ]);
    }

    public function activate(Request $request, string $school, string $token): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        $activated = DB::connection('tenant_sqlite')->transaction(function () use ($token, $data): bool {
            $invitation = ParentPortalInvitation::query()
                ->where('token_hash', hash('sha256', $token))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $invitation) {
                return false;
            }

            $user = User::query()->lockForUpdate()->find($invitation->user_id);
            if (! $user || $user->role !== 'parent' || $user->is_active) {
                return false;
            }

            $user->update([
                'password' => Hash::make($data['password']),
                'is_active' => true,
            ]);

            ParentPortalInvitation::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            return true;
        });

        abort_unless($activated, 410, 'This parent portal invitation is invalid, expired, or already used.');

        return redirect('/login')->with('status', 'Your parent portal is now active. Sign in with your email and new password.');
    }
}

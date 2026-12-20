<?php

namespace App\Services;

use App\Mail\SchoolAdminActivationMail;
use App\Models\Tenant\SchoolAdminActivationInvitation;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SchoolAdminActivationInvitationService
{
    public function send(User $user, string $school): void
    {
        if ($user->role !== 'school_admin' || $user->is_active) {
            throw new InvalidArgumentException('Only inactive school administrator accounts can receive an activation invitation.');
        }

        $token = Str::random(64);
        $expiresAt = now()->addHours(48);

        DB::connection('tenant_sqlite')->transaction(function () use ($user, $token, $expiresAt): void {
            SchoolAdminActivationInvitation::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            SchoolAdminActivationInvitation::create([
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => $expiresAt,
            ]);
        });

        $schoolName = DB::connection('tenant_sqlite')->table('settings')
            ->where('key', 'school_name')->value('value') ?: Str::headline($school);

        $activationUrl = URL::temporarySignedRoute(
            'school.admin.activate',
            $expiresAt,
            ['school' => $school, 'token' => $token],
        );

        Mail::to($user->email)->send(new SchoolAdminActivationMail(
            adminName: $user->name,
            schoolName: (string) $schoolName,
            activationUrl: $activationUrl,
        ));
    }
}

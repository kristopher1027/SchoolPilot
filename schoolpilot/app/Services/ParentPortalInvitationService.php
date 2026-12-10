<?php

namespace App\Services;

use App\Mail\ParentPortalInvitationMail;
use App\Models\Tenant\ParentPortalInvitation;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ParentPortalInvitationService
{
    public function send(User $user, string $school): void
    {
        if ($user->role !== 'parent' || $user->is_active) {
            throw new InvalidArgumentException('Only inactive parent accounts can receive an activation invitation.');
        }

        $token = Str::random(64);
        $expiresAt = now()->addHours(48);

        DB::connection('tenant_sqlite')->transaction(function () use ($user, $token, $expiresAt): void {
            ParentPortalInvitation::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            ParentPortalInvitation::create([
                'user_id' => $user->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => $expiresAt,
            ]);
        });

        $schoolName = DB::connection('tenant_sqlite')
            ->table('settings')
            ->where('key', 'school_name')
            ->value('value') ?: Str::headline($school);

        $activationUrl = URL::temporarySignedRoute(
            'school.parent-portal.activate',
            $expiresAt,
            ['school' => $school, 'token' => $token],
        );

        Mail::to($user->email)->send(new ParentPortalInvitationMail(
            parentName: $user->name,
            schoolName: (string) $schoolName,
            activationUrl: $activationUrl,
            expiresAt: $expiresAt->format('d M Y, h:i A'),
        ));
    }
}

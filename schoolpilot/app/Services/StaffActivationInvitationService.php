<?php

namespace App\Services;

use App\Mail\StaffActivationInvitationMail;
use App\Models\Tenant\Staff;
use App\Models\Tenant\StaffActivationInvitation;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;

class StaffActivationInvitationService
{
    private const STAFF_ROLES = [
        'principal', 'vice_principal', 'dean', 'hod',
        'class_teacher', 'subject_teacher', 'bursar',
    ];

    public function send(User $user, string $school): void
    {
        if (! in_array($user->role, self::STAFF_ROLES, true) || $user->is_active) {
            throw new InvalidArgumentException('Only inactive staff accounts can receive activation invitations.');
        }

        if (! Staff::on('tenant_sqlite')->where('user_id', $user->id)->exists()) {
            throw new InvalidArgumentException('The account is not linked to a staff record.');
        }

        $token = Str::random(64);
        $expiresAt = now()->addHours(48);

        DB::connection('tenant_sqlite')->transaction(function () use ($user, $token, $expiresAt): void {
            StaffActivationInvitation::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            StaffActivationInvitation::create([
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
            'school.staff.activate',
            $expiresAt,
            ['school' => $school, 'token' => $token],
        );

        Mail::to($user->email)->send(new StaffActivationInvitationMail(
            staffName: $user->name,
            schoolName: (string) $schoolName,
            activationUrl: $activationUrl,
            expiresAt: $expiresAt->format('d M Y, h:i A'),
        ));
    }
}

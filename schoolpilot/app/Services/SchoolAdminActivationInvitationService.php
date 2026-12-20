<?php

namespace App\\Services;

use App\\Mail\\SchoolAdminActivationMail;
use App\\Models\\Tenant\\SchoolAdminActivationInvitation;
use App\\Models\\Tenant\\User;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Mail;
use Illuminate\\Support\\Facades\\URL;
use Illuminate\\Support\\Str;
use InvalidArgumentException;
use RuntimeException;

class SchoolAdminActivationInvitationService
{
    public function send(User $user, string $school): void
    {
        if ($user->role !== 'school_admin' || $user->is_active) {
            throw new InvalidArgumentException('Only inactive school administrator accounts can receive an activation invitation.');
        }

        $this->assertProductionMailerReady();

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

    /**
     * Prevent production provisioning from treating log-only mail transports as delivery.
     */
    public function assertProductionMailerReady(): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $defaultMailer = (string) config('mail.default');
        $mailers = (array) config('mail.mailers', []);

        if ($this->mailerUsesNonDeliveryTransport($defaultMailer, $mailers, [])) {
            throw new RuntimeException(
                'Production administrator activation requires a real email delivery mailer. '
                . 'Configure SMTP, SES, Postmark, or Resend; log/array transports and failover chains containing them are not allowed.'
            );
        }
    }

    private function mailerUsesNonDeliveryTransport(string $name, array $mailers, array $visited): bool
    {
        if (isset($visited[$name])) {
            return true;
        }

        $visited[$name] = true;
        $mailer = $mailers[$name] ?? null;

        if (! is_array($mailer)) {
            return true;
        }

        $transport = $mailer['transport'] ?? null;

        if (! is_string($transport) || $transport === '' || in_array($transport, ['log', 'array'], true)) {
            return true;
        }

        foreach (($mailer['mailers'] ?? []) as $fallbackMailer) {
            if (! is_string($fallbackMailer) || $this->mailerUsesNonDeliveryTransport($fallbackMailer, $mailers, $visited)) {
                return true;
            }
        }

        return false;
    }
}

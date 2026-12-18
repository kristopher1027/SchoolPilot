<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Mail\SchoolPasswordResetMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SchoolPasswordResetController extends Controller
{
    private const RESET_MINUTES = 60;

    public function showRequestForm(): View
    {
        return view('tenant.auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $matches = $this->findActiveSchoolAdministrators($email);

        // A duplicate email across schools is ambiguous, so never choose a tenant.
        if (count($matches) === 1) {
            $match = $matches[0];
            $previousDatabase = Config::get('database.connections.tenant_sqlite.database');

            try {
                Config::set('database.connections.tenant_sqlite.database', $match['database_path']);
                DB::purge('tenant_sqlite');

                $token = Str::random(64);
                $now = now();

                DB::connection('tenant_sqlite')->table('school_password_reset_tokens')
                    ->where('user_id', $match['user_id'])
                    ->whereNull('used_at')
                    ->update(['used_at' => $now, 'updated_at' => $now]);

                DB::connection('tenant_sqlite')->table('school_password_reset_tokens')->insert([
                    'user_id' => $match['user_id'],
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => $now->copy()->addMinutes(self::RESET_MINUTES),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $url = URL::temporarySignedRoute(
                    'school.password.reset',
                    $now->copy()->addMinutes(self::RESET_MINUTES),
                    ['school' => $match['slug'], 'token' => $token],
                );

                Mail::to($email)->send(new SchoolPasswordResetMail($url, self::RESET_MINUTES));
            } finally {
                DB::purge('tenant_sqlite');
                Config::set('database.connections.tenant_sqlite.database', $previousDatabase);
            }
        }

        return back()->with('status', 'If an active school administrator account matches that email, a password reset link has been sent.');
    }

    public function showResetForm(string $school, string $token): View
    {
        abort_unless($this->validResetToken($token), 410, 'This password reset link is invalid, expired, or already used.');

        return view('tenant.auth.reset-password', compact('school', 'token'));
    }

    public function resetPassword(Request $request, string $school, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        $reset = DB::connection('tenant_sqlite')->transaction(function () use ($token, $validated): bool {
            $resetToken = DB::connection('tenant_sqlite')->table('school_password_reset_tokens')
                ->where('token_hash', hash('sha256', $token))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (! $resetToken) {
                return false;
            }

            // Claim the token with a conditional write; SQLite ignores FOR UPDATE.
            $claimed = DB::connection('tenant_sqlite')->table('school_password_reset_tokens')
                ->where('id', $resetToken->id)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['used_at' => now(), 'updated_at' => now()]);

            if ($claimed !== 1) {
                return false;
            }

            $user = DB::connection('tenant_sqlite')->table('users')
                ->where('id', $resetToken->user_id)
                ->where('role', 'school_admin')
                ->where('is_active', true)
                ->first();

            if (! $user) {
                return false;
            }

            DB::connection('tenant_sqlite')->table('users')
                ->where('id', $user->id)
                ->update([
                    'password' => Hash::make($validated['password']),
                    'must_change_password' => false,
                    'remember_token' => Str::random(60),
                    'updated_at' => now(),
                ]);

            DB::connection('tenant_sqlite')->table('school_password_reset_tokens')
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->update(['used_at' => now(), 'updated_at' => now()]);

            return true;
        });

        abort_unless($reset, 410, 'This password reset link is invalid, expired, or already used.');

        return redirect('/login')->with('status', 'Your password has been reset. You can now sign in with your new password.');
    }

    private function validResetToken(string $token): bool
    {
        return DB::connection('tenant_sqlite')->table('school_password_reset_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->exists();
    }

    /**
     * Find a single active administrator without exposing whether an address exists.
     *
     * @return array<int, array{slug:string,user_id:int,database_path:string}>
     */
    private function findActiveSchoolAdministrators(string $email): array
    {
        $tenantDirectory = rtrim(
            (string) Config::get('tenancy.database.sqlite.path', database_path('tenants')),
            DIRECTORY_SEPARATOR,
        );
        $records = DB::connection('central_sqlite')->table('tenants')->get(['data']);
        $databases = [];

        foreach ($records as $record) {
            $metadata = json_decode($record->data ?? '{}', true);
            if (! is_array($metadata)) {
                continue;
            }

            $slug = $metadata['slug'] ?? null;
            $databaseName = $metadata['db_name'] ?? null;
            if (
                ! is_string($slug)
                || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
                || ($metadata['status'] ?? 'active') !== 'active'
                || ! is_string($databaseName)
                || ! preg_match('/^[A-Za-z0-9_-]+\.sqlite$/', $databaseName)
            ) {
                continue;
            }

            $databases[$slug] = $tenantDirectory . DIRECTORY_SEPARATOR . $databaseName;
        }

        if (! isset($databases['greenfield'])) {
            $legacyPath = $tenantDirectory . DIRECTORY_SEPARATOR . 'greenfield.sqlite';
            if (is_file($legacyPath)) {
                $databases['greenfield'] = $legacyPath;
            }
        }

        $matches = [];
        $previousDatabase = Config::get('database.connections.tenant_sqlite.database');

        try {
            foreach ($databases as $slug => $databasePath) {
                if (! is_file($databasePath)) {
                    continue;
                }

                Config::set('database.connections.tenant_sqlite.database', $databasePath);
                DB::purge('tenant_sqlite');

                if (! Schema::connection('tenant_sqlite')->hasTable('users')
                    || ! Schema::connection('tenant_sqlite')->hasTable('school_password_reset_tokens')) {
                    continue;
                }

                $user = DB::connection('tenant_sqlite')->table('users')
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->where('role', 'school_admin')
                    ->where('is_active', true)
                    ->first(['id']);

                if ($user) {
                    $matches[] = [
                        'slug' => $slug,
                        'user_id' => (int) $user->id,
                        'database_path' => $databasePath,
                    ];
                }
            }
        } finally {
            DB::purge('tenant_sqlite');
            Config::set('database.connections.tenant_sqlite.database', $previousDatabase);
        }

        return $matches;
    }
}

<?php

namespace App\\Console\\Commands;

use App\\Models\\Platform\\PlatformAdmin;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Hash;
use Illuminate\\Support\\Facades\\Schema;
use Throwable;

class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'schoolpilot:platform-admin-create
        {email? : Email address for the first platform administrator}
        {--name= : Name of the platform administrator}';

    protected $description = 'Create the first secure SchoolPilot platform administrator account';

    public function handle(): int
    {
        $connection = DB::connection('central_sqlite');

        if (! Schema::connection('central_sqlite')->hasTable('platform_admins')) {
            $this->components->error('The platform_admins table does not exist. Run the central database migrations first.');
            return self::FAILURE;
        }

        if ($connection->table('platform_admins')->exists()) {
            $this->components->error('A platform administrator already exists. This one-time bootstrap command will not create or reset accounts.');
            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Platform administrator name')));
        $email = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Platform administrator email'))));

        if ($name === '' || mb_strlen($name) > 150) {
            $this->components->error('Name must contain between 1 and 150 characters.');
            return self::FAILURE;
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            $this->components->error('Enter a valid email address.');
            return self::FAILURE;
        }

        $password = $this->secret('Create a strong password (at least 14 characters)');
        if (! is_string($password) || strlen($password) < 14) {
            $this->components->error('Password must contain at least 14 characters.');
            return self::FAILURE;
        }

        $confirmation = $this->secret('Confirm the password');
        if (! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
            $this->components->error('The passwords do not match.');
            return self::FAILURE;
        }

        try {
            $connection->transaction(function () use ($connection, $name, $email, $password): void {
                // Re-check inside the transaction so concurrent bootstrap attempts cannot both proceed.
                if ($connection->table('platform_admins')->lockForUpdate()->exists()) {
                    throw new \\RuntimeException('A platform administrator already exists. No account was created.');
                }

                PlatformAdmin::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($password),
                    'role' => 'developer',
                ]);
            });
        } catch (Throwable $exception) {
            $this->components->error('Platform administrator creation failed: ' . $exception->getMessage());
            return self::FAILURE;
        }

        $this->components->info('Platform administrator created successfully.');
        $this->line('Login email: ' . $email);
        $this->line('Login page: ' . url('/platform/login'));
        $this->warn('The password was not displayed or logged. Store it securely.');

        return self::SUCCESS;
    }
}

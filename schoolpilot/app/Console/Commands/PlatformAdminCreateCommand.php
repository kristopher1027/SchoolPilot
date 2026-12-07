<?php

namespace App\Console\Commands;

use App\Models\Platform\PlatformAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class PlatformAdminCreateCommand extends Command
{
    protected $signature = 'platform-admin:create
        {name : Administrator full name}
        {email : Unique administrator email}
        {--role=developer : Platform role (developer or support)}';

    protected $description = 'Create a platform administrator using a securely prompted password';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));
        $email = strtolower(trim((string) $this->argument('email')));
        $role = (string) $this->option('role');

        if ($name === '' || mb_strlen($name) > 150 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->components->error('A valid name and email address are required.');
            return self::FAILURE;
        }

        if (! in_array($role, ['developer', 'support'], true)) {
            $this->components->error('Role must be developer or support.');
            return self::FAILURE;
        }

        if (PlatformAdmin::query()->where('email', $email)->exists()) {
            $this->components->error('A platform administrator already uses that email address.');
            return self::FAILURE;
        }

        $password = $this->secret('Set a platform administrator password (minimum 14 characters)');
        if (! is_string($password) || strlen($password) < 14) {
            $this->components->error('Password must contain at least 14 characters.');
            return self::FAILURE;
        }

        $confirmation = $this->secret('Confirm platform administrator password');
        if (! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
            $this->components->error('Passwords do not match.');
            return self::FAILURE;
        }

        PlatformAdmin::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
        ]);

        $this->components->info('Platform administrator created successfully.');
        $this->line('Login URL: /platform/login');
        $this->line('Email: ' . $email);

        return self::SUCCESS;
    }
}

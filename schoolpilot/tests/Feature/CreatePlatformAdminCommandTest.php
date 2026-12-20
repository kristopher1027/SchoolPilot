<?php

namespace Tests\Feature;

use App\Models\Platform\PlatformAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CreatePlatformAdminCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::connection('central_sqlite')->dropIfExists('platform_admins');
        require_once database_path('migrations/2026_10_26_084706_create_platform_admins_table.php');
        (require database_path('migrations/2026_10_26_084706_create_platform_admins_table.php'))->up();
    }

    protected function tearDown(): void
    {
        Schema::connection('central_sqlite')->dropIfExists('platform_admins');

        parent::tearDown();
    }

    public function test_it_creates_the_first_developer_account_with_a_hashed_password(): void
    {
        $this->artisan('schoolpilot:platform-admin-create', [
            'email' => 'Xtopher1027@gmail.com',
            '--name' => 'Platform Owner',
        ])
            ->expectsQuestion('Create a strong password (at least 14 characters)', 'A-long-private-password-2026!')
            ->expectsQuestion('Confirm the password', 'A-long-private-password-2026!')
            ->expectsOutput('Platform administrator created successfully.')
            ->assertExitCode(0);

        $admin = PlatformAdmin::query()->where('email', 'xtopher1027@gmail.com')->first();

        $this->assertNotNull($admin);
        $this->assertSame('developer', $admin->role);
        $this->assertTrue(Hash::check('A-long-private-password-2026!', $admin->password));
        $this->assertNotSame('A-long-private-password-2026!', $admin->password);
    }

    public function test_it_refuses_to_create_another_platform_admin(): void
    {
        PlatformAdmin::query()->create([
            'name' => 'Existing Developer',
            'email' => 'existing@example.test',
            'password' => Hash::make('Existing-long-password-2026!'),
            'role' => 'developer',
        ]);

        $this->artisan('schoolpilot:platform-admin-create', [
            'email' => 'second@example.test',
            '--name' => 'Second Developer',
        ])
            ->expectsOutput('A platform administrator already exists. This one-time bootstrap command will not create or reset accounts.')
            ->assertExitCode(1);

        $this->assertSame(1, DB::connection('central_sqlite')->table('platform_admins')->count());
    }

    public function test_it_rejects_a_password_shorter_than_fourteen_characters(): void
    {
        $this->artisan('schoolpilot:platform-admin-create', [
            'email' => 'short@example.test',
            '--name' => 'Short Password',
        ])
            ->expectsQuestion('Create a strong password (at least 14 characters)', 'too-short')
            ->expectsOutput('Password must contain at least 14 characters.')
            ->assertExitCode(1);

        $this->assertSame(0, DB::connection('central_sqlite')->table('platform_admins')->count());
    }
}

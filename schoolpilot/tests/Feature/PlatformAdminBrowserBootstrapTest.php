<?php

namespace Tests\\Feature;

use App\\Models\\Platform\\PlatformAdmin;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Hash;
use Illuminate\\Support\\Facades\\Schema;
use Tests\\TestCase;

class PlatformAdminBrowserBootstrapTest extends TestCase
{
    private const SETUP_KEY = 'a-long-random-one-time-setup-key-for-tests-2026';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::connection('central_sqlite')->dropIfExists('platform_admins');
        $migration = require database_path('migrations/2026_10_26_084706_create_platform_admins_table.php');
        $migration->up();

        config(['services.platform_admin_bootstrap.token' => self::SETUP_KEY]);
    }

    protected function tearDown(): void
    {
        Schema::connection('central_sqlite')->dropIfExists('platform_admins');

        parent::tearDown();
    }

    public function test_first_platform_admin_can_be_created_through_the_protected_browser_setup(): void
    {
        $this->get('/platform/bootstrap')->assertOk();

        $this->post('/platform/bootstrap', [
            'bootstrap_token' => self::SETUP_KEY,
            'name' => 'Platform Owner',
            'email' => 'Xtopher1027@gmail.com',
            'password' => 'A-long-private-password-2026!',
            'password_confirmation' => 'A-long-private-password-2026!',
        ])->assertRedirect('/platform/login');

        $admin = PlatformAdmin::query()->where('email', 'xtopher1027@gmail.com')->first();

        $this->assertNotNull($admin);
        $this->assertSame('developer', $admin->role);
        $this->assertTrue(Hash::check('A-long-private-password-2026!', $admin->password));
        $this->assertSame(1, DB::connection('central_sqlite')->table('platform_admins')->count());
        $this->get('/platform/bootstrap')->assertNotFound();
    }

    public function test_invalid_setup_key_cannot_create_an_admin(): void
    {
        $this->post('/platform/bootstrap', [
            'bootstrap_token' => 'incorrect-key',
            'name' => 'Platform Owner',
            'email' => 'owner@example.test',
            'password' => 'A-long-private-password-2026!',
            'password_confirmation' => 'A-long-private-password-2026!',
        ])->assertSessionHasErrors('bootstrap_token');

        $this->assertSame(0, DB::connection('central_sqlite')->table('platform_admins')->count());
    }

    public function test_browser_setup_is_unavailable_when_an_admin_already_exists(): void
    {
        PlatformAdmin::query()->create([
            'name' => 'Existing Developer',
            'email' => 'existing@example.test',
            'password' => Hash::make('Existing-long-password-2026!'),
            'role' => 'developer',
        ]);

        $this->get('/platform/bootstrap')->assertNotFound();
    }
}

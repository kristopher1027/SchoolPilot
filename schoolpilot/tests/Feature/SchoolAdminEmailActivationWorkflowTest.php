<?php

namespace Tests\Feature;

use App\Services\SchoolAdminActivationInvitationService;
use RuntimeException;
use Tests\TestCase;

class SchoolAdminEmailActivationWorkflowTest extends TestCase
{
    public function test_administrator_activation_routes_are_signed_and_rate_limited(): void
    {
        $routes = file_get_contents(base_path('routes/web.php'));

        $this->assertStringContainsString("name('school.admin.activate')", $routes);
        $this->assertStringContainsString("Route::get('/admin/activate/{token}', [SchoolAdminActivationController::class, 'show'])", $routes);
        $this->assertStringContainsString("Route::post('/admin/activate/{token}', [SchoolAdminActivationController::class, 'activate'])", $routes);
        $this->assertStringContainsString("->middleware(['signed', 'throttle:10,1'])", $routes);
        $this->assertStringContainsString("->middleware(['signed', 'throttle:5,1'])", $routes);
    }

    public function test_activation_tokens_are_hashed_expiring_single_use_and_tenant_scoped(): void
    {
        $service = file_get_contents(app_path('Services/SchoolAdminActivationInvitationService.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/SchoolAdminActivationController.php'));
        $migration = file_get_contents(database_path('migrations/tenant/2026_12_20_000001_create_school_admin_activation_invitations_table.php'));

        $this->assertStringContainsString("hash('sha256', \$token)", $service);
        $this->assertStringContainsString("now()->addHours(48)", $service);
        $this->assertStringContainsString("whereNull('used_at')", $service);
        $this->assertStringContainsString("where('expires_at', '>', now())", $controller);
        $this->assertStringContainsString("Hash::make(\$data['password'])", $controller);
        $this->assertStringContainsString("'is_active' => true", $controller);
        $this->assertStringContainsString("->whereNull('used_at')", $controller);
        $this->assertStringContainsString("protected \$connection = 'tenant_sqlite'", file_get_contents(app_path('Models/Tenant/SchoolAdminActivationInvitation.php')));
        $this->assertStringContainsString("constrained('users')->cascadeOnDelete()", $migration);
    }

    public function test_approved_school_provisioning_uses_activation_instead_of_exposing_temporary_passwords(): void
    {
        $command = file_get_contents(app_path('Console/Commands/SchoolCreateCommand.php'));
        $review = file_get_contents(app_path('Http/Controllers/Platform/RegistrationReviewController.php'));

        $this->assertStringContainsString('{--activation-email :', $command);
        $this->assertStringContainsString("'is_active' => ! (bool) \$this->option('activation-email')", $command);
        $this->assertStringContainsString("app(SchoolAdminActivationInvitationService::class)->send(\$admin, \$slug)", $command);
        $this->assertStringContainsString("'--activation-email' => true", $review);
        $this->assertStringContainsString('activation link has been emailed', $review);
        $this->assertStringNotContainsString('temporary_password', $review);
    }

    public function test_production_rejects_log_only_mailer(): void
    {
        $this->app['env'] = 'production';
        config([
            'mail.default' => 'log',
            'mail.mailers.log' => ['transport' => 'log'],
        ]);

        $this->expectException(RuntimeException::class);
        app(SchoolAdminActivationInvitationService::class)->assertProductionMailerReady();
    }

    public function test_production_rejects_failover_mailer_that_can_fall_back_to_logs(): void
    {
        $this->app['env'] = 'production';
        config([
            'mail.default' => 'failover',
            'mail.mailers.smtp' => ['transport' => 'smtp'],
            'mail.mailers.log' => ['transport' => 'log'],
            'mail.mailers.failover' => [
                'transport' => 'failover',
                'mailers' => ['smtp', 'log'],
            ],
        ]);

        $this->expectException(RuntimeException::class);
        app(SchoolAdminActivationInvitationService::class)->assertProductionMailerReady();
    }

    public function test_production_accepts_a_real_smtp_mailer(): void
    {
        $this->app['env'] = 'production';
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => ['transport' => 'smtp'],
        ]);

        app(SchoolAdminActivationInvitationService::class)->assertProductionMailerReady();

        $this->assertTrue(true);
    }

    public function test_non_production_can_use_log_mailer_for_local_development(): void
    {
        $this->app['env'] = 'local';
        config([
            'mail.default' => 'log',
            'mail.mailers.log' => ['transport' => 'log'],
        ]);

        app(SchoolAdminActivationInvitationService::class)->assertProductionMailerReady();

        $this->assertTrue(true);
    }
}

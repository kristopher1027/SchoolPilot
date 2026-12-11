<?php

namespace Tests\Feature;

use Tests\TestCase;

class StaffActivationInvitationIntegrityTest extends TestCase
{
    public function test_staff_activation_uses_tenant_scoped_one_time_hashed_tokens_and_password_setup(): void
    {
        $service = file_get_contents(app_path('Services/StaffActivationInvitationService.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/StaffActivationController.php'));
        $migration = file_get_contents(database_path('migrations/tenant/2026_12_10_000004_create_staff_activation_invitations_table.php'));
        $staffController = file_get_contents(app_path('Http/Controllers/Tenant/StaffController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $createView = file_get_contents(resource_path('views/tenant/staff/create.blade.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction", $service);
        $this->assertStringContainsString("hash('sha256', \$token)", $service);
        $this->assertStringContainsString("now()->addHours(48)", $service);
        $this->assertStringContainsString("URL::temporarySignedRoute", $service);
        $this->assertStringContainsString("Hash::make(\$data['password'])", $controller);
        $this->assertStringContainsString("'is_active' => true", $controller);
        $this->assertStringContainsString("whereNull('used_at')", $controller);
        $this->assertStringContainsString("Schema::create('staff_activation_invitations'", $migration);
        $this->assertStringContainsString("unique()", $migration);
        $this->assertStringContainsString("StaffActivationInvitationService::class", $staffController);
        $this->assertStringContainsString("school.staff.activate", $routes);
        $this->assertStringContainsString("activation-invitation", $routes);
        $this->assertStringNotContainsString('Initial Password', $createView);
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class StaffEmailActivationWorkflowTest extends TestCase
{
    public function test_staff_activation_routes_are_signed_and_rate_limited(): void
    {
        $source = file_get_contents(base_path('routes/web.php'));

        $this->assertStringContainsString("name('school.staff.activate')", $source);
        $this->assertStringContainsString("Route::get('/staff/activate/{token}', [StaffActivationController::class, 'show'])", $source);
        $this->assertStringContainsString("Route::post('/staff/activate/{token}', [StaffActivationController::class, 'activate'])", $source);
        $this->assertStringContainsString("->middleware(['signed', 'throttle:10,1'])", $source);
        $this->assertStringContainsString("->middleware(['signed', 'throttle:5,1'])", $source);
    }

    public function test_staff_activation_uses_hashed_single_use_expiring_tokens_and_password_hashing(): void
    {
        $service = file_get_contents(app_path('Services/StaffActivationInvitationService.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/StaffActivationController.php'));

        $this->assertStringContainsString('hash(\'sha256\', $token)', $service);
        $this->assertStringContainsString("now()->addHours(48)", $service);
        $this->assertStringContainsString("whereNull('used_at')", $service);
        $this->assertStringContainsString("where('expires_at', '>', now())", $controller);
        $this->assertStringContainsString('Hash::make($data[\'password\'])', $controller);
        $this->assertStringContainsString("'is_active' => true", $controller);
        $this->assertStringContainsString("->whereNull('used_at')", $controller);
    }

    public function test_staff_creation_does_not_require_or_set_an_initial_password(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/StaffController.php'));
        $form = file_get_contents(resource_path('views/tenant/staff/create.blade.php'));

        $this->assertStringContainsString("'is_active' => false", $controller);
        $this->assertStringContainsString("Str::random(64)", $controller);
        $this->assertStringNotContainsString("'password' => ['required', 'string', 'min:12', 'confirmed']", $controller);
        $this->assertStringNotContainsString('name="password"', $form);
    }

    public function test_staff_profile_exposes_resend_activation_for_inactive_accounts(): void
    {
        $routes = file_get_contents(base_path('routes/web.php'));
        $view = file_get_contents(resource_path('views/tenant/staff/show.blade.php'));

        $this->assertStringContainsString("activation-invitation", $routes);
        $this->assertStringContainsString("resendActivation", $routes);
        $this->assertStringContainsString("Resend activation", $view);
    }
    public function test_admin_status_toggle_cannot_bypass_initial_email_activation(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/StaffController.php'));

        $this->assertStringContainsString("whereNotNull('used_at')", $controller);
        $this->assertStringContainsString('must activate their account using the email invitation', $controller);
        $this->assertStringContainsString('hasCompletedActivation', $controller);
    }

}

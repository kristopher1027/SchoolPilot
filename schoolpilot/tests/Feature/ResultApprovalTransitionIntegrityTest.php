<?php

namespace Tests\Feature;

use Tests\TestCase;

class ResultApprovalTransitionIntegrityTest extends TestCase
{
    public function test_result_approval_transition_is_locked_and_transactional(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ResultController.php'));
        $approveStart = strpos($source, 'public function approve');
        $reportCardStart = strpos($source, 'public function reportCard', $approveStart);
        $method = substr($source, $approveStart, $reportCardStart - $approveStart);

        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction", $method);
        $this->assertStringContainsString('lockForUpdate', $method);
        $this->assertStringContainsString('class_teacher_pending', $method);
        $this->assertStringContainsString('hod_pending', $method);
        $this->assertStringContainsString('dean_pending', $method);
        $this->assertStringContainsString('principal_pending', $method);
        $this->assertStringContainsString('published', $method);
    }

    public function test_result_approval_requires_a_staff_profile_and_school_role(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ResultController.php'));
        $approveStart = strpos($source, 'public function approve');
        $reportCardStart = strpos($source, 'public function reportCard', $approveStart);
        $method = substr($source, $approveStart, $reportCardStart - $approveStart);

        $this->assertStringContainsString("Auth::guard('school')->id()", $method);
        $this->assertStringContainsString('Your staff profile is required', $method);
    }
}

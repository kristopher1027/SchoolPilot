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
    public function test_class_result_submission_requires_active_assessment_components_for_every_subject(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ScoreController.php'));
        $submitStart = strpos($source, 'public function submitForApproval');
        $helperStart = strpos($source, 'private function authorizeTeacherAssignment', $submitStart);
        $method = substr($source, $submitStart, $helperStart - $submitStart);

        $this->assertStringContainsString('Subject::on(\'tenant_sqlite\')->where(\'section_id\', $class->section_id)', $method);
        $this->assertStringContainsString("->where('is_active', true)", $method);
        $this->assertStringContainsString("->where('type', '!=', 'observation')", $method);
        $this->assertStringContainsString('Every student must have scores for all active assessment components in every subject', $method);
        $this->assertStringContainsString('whereIn(\'assessment_component_id\', $requiredComponentIds)', $method);
    }

    public function test_score_entry_only_loads_active_assessment_components(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ScoreController.php'));
        $entryStart = strpos($source, 'public function entry');
        $storeStart = strpos($source, 'public function store', $entryStart);
        $method = substr($source, $entryStart, $storeStart - $entryStart);

        $this->assertStringContainsString("->where('is_active', true)", $method);
    }

}

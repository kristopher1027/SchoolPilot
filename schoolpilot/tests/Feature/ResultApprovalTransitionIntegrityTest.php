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

    public function test_results_page_exposes_each_existing_approval_stage_to_the_correct_role(): void
    {
        $view = file_get_contents(resource_path('views/tenant/results/class.blade.php'));

        $this->assertStringContainsString('$currentRole === \'class_teacher\'', $view);
        $this->assertStringContainsString('$currentRole === \'hod\'', $view);
        $this->assertStringContainsString('$currentRole === \'dean\'', $view);
        $this->assertStringContainsString("['principal', 'vice_principal', 'school_admin']", $view);
        $this->assertStringContainsString('Approve as Class Teacher', $view);
        $this->assertStringContainsString('Approve as HOD', $view);
        $this->assertStringContainsString('Approve as Dean', $view);
        $this->assertStringContainsString('Publish Results', $view);

        $routes = file_get_contents(base_path('routes/web.php'));
        $this->assertStringContainsString(
            "RoleMiddleware::class . ':school_admin,principal,vice_principal,dean,hod,class_teacher'",
            $routes
        );
    }

    public function test_class_teacher_approval_is_scoped_to_the_assigned_class_and_session(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ResultController.php'));
        $approveStart = strpos($source, 'public function approve');
        $reportCardStart = strpos($source, 'public function reportCard', $approveStart);
        $method = substr($source, $approveStart, $reportCardStart - $approveStart);

        $this->assertStringContainsString("table('class_teachers')", $method);
        $this->assertStringContainsString('->where(\'staff_id\', $staff->id)', $method);
        $this->assertStringContainsString('->where(\'class_id\', $approval->class_id)', $method);
        $this->assertStringContainsString('->where(\'academic_session_id\', $validated[\'session_id\'])', $method);
        $this->assertStringContainsString('You are not assigned as the class teacher', $method);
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

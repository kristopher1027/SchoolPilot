<?php

namespace Tests\Feature;

use Tests\TestCase;

class CbtManualMarkingIntegrityTest extends TestCase
{
    public function test_manual_marking_is_tenant_scoped_and_caps_awarded_marks(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/CbtManualMarkingController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')", $controller);
        $this->assertStringContainsString("'cbt_student_attempts.requires_manual_marking', true", $controller);
        $this->assertStringContainsString("abort_if(\$awarded > (float) \$answer->max_marks", $controller);
        $this->assertStringContainsString("'graded_at' => now()", $controller);
        $this->assertStringContainsString("cbt/manual-marking/{attemptId}/grade", $routes);
    }
    public function test_teacher_manual_marking_is_limited_to_assigned_class_subject_session_and_term(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/CbtManualMarkingController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));

        $this->assertStringContainsString("['class_teacher', 'subject_teacher']", $controller);
        $this->assertStringContainsString("whereColumn('teacher_subjects.class_id', 'cbt_assessments.class_id')", $controller);
        $this->assertStringContainsString("whereColumn('teacher_subjects.subject_id', 'cbt_assessments.subject_id')", $controller);
        $this->assertStringContainsString("whereColumn('teacher_subjects.academic_session_id', 'cbt_assessments.academic_session_id')", $controller);
        $this->assertStringContainsString("whereColumn('teacher_subjects.term_id', 'cbt_assessments.term_id')", $controller);
        $this->assertStringContainsString(":school_admin,principal,dean,hod,class_teacher,subject_teacher", $routes);
    }

}

<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class CbtStudentAccessIntegrityTest extends TestCase
{
    public function test_student_exam_access_uses_tenant_scoped_hashed_pins_and_only_lists_published_class_assessments(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/CbtStudentAccessController.php'));
        $migration = file_get_contents(database_path('migrations/tenant/2026_12_10_000002_create_cbt_student_credentials_table.php'));
        $routes = file_get_contents(base_path('routes/web.php'));

        $this->assertStringContainsString('Hash::make($pin)', $controller);
        $this->assertStringContainsString('Hash::check($data[\\'pin\\'], $credential->pin_hash)', $controller);
        $this->assertStringContainsString(\"->where('status', 'active')\", $controller);
        $this->assertStringContainsString(\"->where('class_id', \\$student->class_id)\", $controller);
        $this->assertStringContainsString(\"->where('status', 'published')\", $controller);
        $this->assertStringContainsString(\"->get(['id', 'title', 'instructions'\", $controller);
        $this->assertStringContainsString(\"Schema::create('cbt_student_credentials'\", $migration);
        $this->assertStringContainsString(\"->unique()->constrained('students')->cascadeOnDelete()\", $migration);
        $this->assertStringContainsString('cbt/student-login', $routes);
        $this->assertStringContainsString('cbt/student-logout', $routes);
    }

    public function test_results_empty_state_only_depends_on_submitted_attempts(): void
    {
        $view = file_get_contents(resource_path('views/tenant/cbt/student-dashboard.blade.php'));

        $this->assertStringContainsString(\"@forelse($attempts->where('status', 'submitted') as $attempt)\", $view);
        $this->assertStringContainsString('You have not submitted an examination yet.', $view);
    }
}

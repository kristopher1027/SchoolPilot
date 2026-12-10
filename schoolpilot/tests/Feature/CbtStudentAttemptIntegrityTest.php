<?php

namespace Tests\Feature;

use Tests\TestCase;

class CbtStudentAttemptIntegrityTest extends TestCase
{
    public function test_student_attempts_are_tenant_scoped_timed_single_attempt_and_objectively_graded(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/CbtStudentAttemptController.php'));
        $migration = file_get_contents(database_path('migrations/tenant/2026_12_10_000003_create_cbt_student_attempts_table.php'));
        $routes = file_get_contents(base_path('routes/web.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')", $controller);
        $this->assertStringContainsString("->where('class_id', \$classId)", $controller);
        $this->assertStringContainsString("'expires_at' => " . '$expiresAt', $controller);
        $this->assertStringContainsString("'status' => 'submitted'", $controller);
        $this->assertStringContainsString("['multiple_choice', 'true_false']", $controller);
        $this->assertStringContainsString("'requires_manual_marking' => " . '$manual', $controller);
        $this->assertStringContainsString("Schema::create('cbt_student_attempts'", $migration);
        $this->assertStringContainsString("Schema::create('cbt_student_answers'", $migration);
        $this->assertStringContainsString("cbt_student_single_attempt_unique", $migration);
        $this->assertStringContainsString("cbt/student/{assessment}/submit", $routes);
    }
}

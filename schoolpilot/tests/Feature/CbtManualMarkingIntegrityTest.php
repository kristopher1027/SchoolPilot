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
}

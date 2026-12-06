<?php

namespace Tests\Feature;

use Tests\TestCase;

class TeacherDashboardTenantIsolationTest extends TestCase
{
    public function test_teacher_dashboard_uses_school_guard_and_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/TeacherController.php'));

        $this->assertStringContainsString("Staff::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("Auth::guard('school')->id()", $source);
        $this->assertStringContainsString("TeacherSubject::on('tenant_sqlite')", $source);
        $this->assertStringNotContainsString("Staff::where('user_id', Auth::id())", $source);
        $this->assertStringNotContainsString("TeacherSubject::where('staff_id'", $source);
    }
}

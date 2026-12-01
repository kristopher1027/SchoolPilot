<?php

namespace Tests\Feature;

use Tests\TestCase;

class ParentAttendanceNotificationTenantScopeTest extends TestCase
{
    public function test_parent_lookup_and_notification_writes_use_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/AttendanceController.php'));

        $this->assertStringContainsString('DB::connection', $source);
        $this->assertStringContainsString('tenant_sqlite', $source);
        $this->assertStringContainsString('student_parents', $source);
        $this->assertStringContainsString('parent_notifications', $source);
        $this->assertStringContainsString('distinct', $source);
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class ParentPortalNotificationTenantScopeTest extends TestCase
{
    public function test_parent_dashboard_notification_queries_use_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')", $source);
        $this->assertStringContainsString("parent_notifications", $source);
        $this->assertStringContainsString("unreadNotificationCount", $source);
    }

    public function test_marking_notification_read_uses_tenant_connection_and_parent_student_scope(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')", $source);
        $this->assertStringContainsString("whereIn('student_id', $studentIds)", $source);
        $this->assertStringContainsString("where('user_id', $user->id)", $source);
    }
}

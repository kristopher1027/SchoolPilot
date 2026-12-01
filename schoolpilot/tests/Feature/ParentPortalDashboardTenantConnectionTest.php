<?php

namespace Tests\Feature;

use Tests\TestCase;

class ParentPortalDashboardTenantConnectionTest extends TestCase
{
    public function test_parent_dashboard_uses_tenant_connection_for_school_data(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString('tenant_sqlite', $source);
        $this->assertStringContainsString('$tenant->table', $source);
        $this->assertStringContainsString('announcement_reads', $source);
        $this->assertStringContainsString('attendance_records', $source);
        $this->assertStringContainsString('timetable_entries', $source);
        $this->assertStringContainsString('invoices as invoices', $source);
        $this->assertStringContainsString('payments as payments', $source);
        $this->assertStringContainsString('result_approvals as approvals', $source);
    }

    public function test_marking_announcement_read_uses_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString('announcement_reads', $source);
        $this->assertStringContainsString('DB::connection', $source);
    }
}

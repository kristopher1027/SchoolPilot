<?php

namespace Tests\Feature;

use Tests\TestCase;

class ParentPortalDashboardTenantConnectionTest extends TestCase
{
    public function test_parent_dashboard_uses_tenant_connection_for_school_data(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')", $source);
        $this->assertStringContainsString("$tenant->table('announcement_reads')", $source);
        $this->assertStringContainsString("$tenant->table('attendance_records')", $source);
        $this->assertStringContainsString("$tenant->table('timetable_entries')", $source);
        $this->assertStringContainsString("$tenant->table('invoices as invoices')", $source);
        $this->assertStringContainsString("$tenant->table('payments as payments')", $source);
        $this->assertStringContainsString("$tenant->table('result_approvals as approvals')", $source);
    }

    public function test_marking_announcement_read_uses_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')->table('announcement_reads')", $source);
    }
}

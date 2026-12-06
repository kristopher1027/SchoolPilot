<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class PayrollTenantIsolationTest extends TestCase
{
    public function test_payroll_controller_uses_tenant_connection_for_database_operations(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/PayrollController.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')->table('payroll_periods')", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $source);
        $this->assertStringContainsString("Staff::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("'exists:tenant_sqlite.staff,id'", $source);
        $this->assertStringContainsString("'exists:tenant_sqlite.salary_components,id'", $source);
        $this->assertStringNotContainsString("DB::table(", $source);
        $this->assertStringNotContainsString("DB::transaction(", $source);
        $this->assertStringNotContainsString("Staff::where(", $source);
    }
}

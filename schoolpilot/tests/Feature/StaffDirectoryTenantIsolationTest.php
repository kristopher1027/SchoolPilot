<?php

namespace Tests\Feature;

use Tests\TestCase;

class StaffDirectoryTenantIsolationTest extends TestCase
{
    public function test_staff_directory_queries_writes_and_transactions_use_tenant_database(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/StaffController.php'));

        $this->assertStringContainsString("Staff::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("Department::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $source);
        $this->assertStringContainsString("Staff::on('tenant_sqlite')->create(", $source);
        $this->assertStringContainsString("unique:tenant_sqlite.users,email", $source);
        $this->assertStringContainsString("unique:tenant_sqlite.staff,staff_no", $source);
        $this->assertStringContainsString("exists:tenant_sqlite.departments,id", $source);
        $this->assertStringContainsString("Rule::unique('tenant_sqlite.users', 'email')", $source);
        $this->assertStringContainsString("Rule::unique('tenant_sqlite.staff', 'staff_no')", $source);
        $this->assertDoesNotMatchRegularExpression('/DB::transaction\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/Staff::query\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/Department::query\s*\(/', $source);
    }

    public function test_department_model_is_bound_to_tenant_database(): void
    {
        $source = file_get_contents(app_path('Models/Tenant/Department.php'));

        $this->assertStringContainsString('protected \\$connection = \'tenant_sqlite\';', $source);
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class GuardianManagementTenantIsolationTest extends TestCase
{
    public function test_guardian_management_reads_writes_and_transactions_use_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/GuardianController.php'));

        $this->assertStringContainsString("Guardian::on('tenant_sqlite')->with('user')->withCount('students')", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $source);
        $this->assertStringContainsString("User::on('tenant_sqlite')->create(", $source);
        $this->assertStringContainsString("Guardian::on('tenant_sqlite')->create(", $source);
        $this->assertStringContainsString("exists:tenant_sqlite.parents,id", $source);
        $this->assertStringContainsString("Rule::unique('tenant_sqlite.users', 'email')", $source);
        $this->assertDoesNotMatchRegularExpression('/DB::transaction\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/Guardian::query\s*\(/', $source);
    }
}

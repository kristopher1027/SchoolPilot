<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExpenseTenantIsolationTest extends TestCase
{
    public function test_expense_reads_validation_writes_and_audits_use_the_tenant_database(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ExpenseController.php'));

        $this->assertStringContainsString("SchoolExpense::on('tenant_sqlite')->with('category')", $source);
        $this->assertStringContainsString("ExpenseCategory::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("Rule::exists('tenant_sqlite.expense_categories', 'id')", $source);
        $this->assertStringContainsString("Rule::unique('tenant_sqlite.school_expenses', 'reference')", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->table('audit_logs')", $source);
        $this->assertStringContainsString('SchoolExpense::on(\\'tenant_sqlite\\')->whereKey($expense->id)->lockForUpdate()', $source);
    }

    public function test_expense_controller_does_not_use_the_default_database_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ExpenseController.php'));

        $this->assertDoesNotMatchRegularExpression('/DB::transaction\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/DB::table\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/SchoolExpense::(?!on\()/ ', $source);
        $this->assertDoesNotMatchRegularExpression('/ExpenseCategory::(?!on\()/ ', $source);
    }
}

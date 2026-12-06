<?php

namespace Tests\Feature;

use Tests\TestCase;

class ScoreEntryTenantIsolationTest extends TestCase
{
    public function test_score_controller_queries_validations_and_writes_use_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ScoreController.php'));

        $this->assertStringContainsString("SchoolClass::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("Subject::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("AcademicSession::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("Term::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("Staff::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("Student::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("AssessmentComponent::on('tenant_sqlite')", $source);
        $this->assertStringContainsString("ScoreEntry::on('tenant_sqlite')->updateOrCreate(", $source);
        $this->assertStringContainsString("ResultApproval::on('tenant_sqlite')->create(", $source);
        $this->assertStringContainsString("exists:tenant_sqlite.classes,id", $source);
        $this->assertStringContainsString("exists:tenant_sqlite.subjects,id", $source);
        $this->assertStringContainsString("exists:tenant_sqlite.terms,id", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $source);
        $this->assertDoesNotMatchRegularExpression('/SchoolClass::findOrFail\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/Student::where\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/ScoreEntry::updateOrCreate\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/ResultApproval::create\s*\(/', $source);
    }
}

<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class CbtAuthoringIntegrityTest extends TestCase
{
    public function test_cbt_authoring_is_tenant_scoped_and_requires_draft_assessment_before_publishing(): void
    {
        $migration = file_get_contents(database_path('migrations/tenant/2026_12_07_220000_create_cbt_question_bank_and_assessments_tables.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Tenant/CbtController.php'));

        $this->assertStringContainsString("Schema::create('cbt_questions'", $migration);
        $this->assertStringContainsString("Schema::create('cbt_assessments'", $migration);
        $this->assertStringContainsString("Schema::create('cbt_assessment_questions'", $migration);
        $this->assertStringContainsString("protected $connection = 'tenant_sqlite'", file_get_contents(app_path('Models/Tenant/CbtQuestion.php')));
        $this->assertStringContainsString("protected $connection = 'tenant_sqlite'", file_get_contents(app_path('Models/Tenant/CbtAssessment.php')));
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $controller);
        $this->assertStringContainsString("Only draft assessments can be edited.", $controller);
        $this->assertStringContainsString("Add at least one question before publishing the assessment.", $controller);
        $this->assertStringContainsString("The selected subject does not belong to this section.", $controller);
    }
}

<?php

namespace Tests\Feature;

use Tests\TestCase;

class SchoolWebsiteTenantIsolationTest extends TestCase
{
    public function test_school_website_and_event_queries_use_the_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/SchoolWebsiteController.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')->table('school_website_pages')", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->table('school_event_registrations')", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->table('audit_logs')", $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->getPdo()", $source);
        $this->assertDoesNotMatchRegularExpression('/DB::table\s*\(/', $source);
        $this->assertDoesNotMatchRegularExpression('/DB::getPdo\s*\(/', $source);
    }

    public function test_school_website_validation_rules_are_tenant_qualified(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/SchoolWebsiteController.php'));

        $this->assertStringContainsString("unique:tenant_sqlite.school_website_pages,slug", $source);
        $this->assertStringContainsString("unique:tenant_sqlite.school_events,slug", $source);
        $this->assertStringContainsString("Rule::unique('tenant_sqlite.school_website_pages', 'slug')", $source);
        $this->assertStringContainsString("exists:tenant_sqlite.students,id", $source);
        $this->assertStringContainsString("exists:tenant_sqlite.staff,id", $source);
    }
}

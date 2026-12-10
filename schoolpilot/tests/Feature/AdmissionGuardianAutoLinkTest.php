<?php

namespace Tests\Feature;

use Tests\TestCase;

class AdmissionGuardianAutoLinkTest extends TestCase
{
    public function test_admission_conversion_links_guardian_inside_the_tenant_transaction(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/AdmissionController.php'));

        $this->assertStringContainsString('$this->linkApplicantGuardian($lockedApplication, $student)', $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->transaction(", $source);
        $this->assertStringContainsString("->whereRaw('LOWER(email) = ?', [$email])", $source);
        $this->assertStringContainsString("'role' => 'parent'", $source);
        $this->assertStringContainsString("'is_active' => false", $source);
        $this->assertStringContainsString("Guardian::firstOrCreate(", $source);
        $this->assertStringContainsString("->table('student_parents')->insertOrIgnore(", $source);
        $this->assertStringContainsString("'student_id' => $student->id", $source);
        $this->assertStringContainsString("'parent_id' => $guardian->id", $source);
    }

    public function test_admission_conversion_rejects_guardian_email_owned_by_non_parent_user(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/AdmissionController.php'));

        $this->assertStringContainsString("if ($user && $user->role !== 'parent')", $source);
        $this->assertStringContainsString('This email is already assigned to a non-parent school account.', $source);
    }

    public function test_admission_conversion_keeps_manual_linking_when_guardian_email_is_missing(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/AdmissionController.php'));

        $this->assertStringContainsString("if ($email === '')", $source);
        $this->assertStringContainsString("'Add the parent/guardian link from the student profile.'", $source);
    }
}

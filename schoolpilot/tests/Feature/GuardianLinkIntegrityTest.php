<?php

namespace Tests\Feature;

use Tests\TestCase;

class GuardianLinkIntegrityTest extends TestCase
{
    public function test_guardian_linking_locks_student_before_enforcing_link_limit_and_contact_flags(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/GuardianController.php'));

        $this->assertStringContainsString("->table('students')", $source);
        $this->assertStringContainsString('->where(\'id\', $student->id)', $source);
        $this->assertStringContainsString('->lockForUpdate()', $source);
        $this->assertStringContainsString('A student can have no more than two guardians.', $source);
        $this->assertStringContainsString("->update(['is_primary' => false])", $source);
        $this->assertStringContainsString("->update(['is_emergency_contact' => false])", $source);
    }

    public function test_guardian_unlink_is_transactional_and_student_scoped(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/GuardianController.php'));

        $this->assertStringContainsString('DB::connection(\'tenant_sqlite\')->transaction', $source);
        $this->assertStringContainsString('->where(\'student_id\', $student->id)', $source);
        $this->assertStringContainsString('->where(\'parent_id\', $guardian->id)', $source);
        $this->assertStringContainsString('->delete();', $source);
    }
}

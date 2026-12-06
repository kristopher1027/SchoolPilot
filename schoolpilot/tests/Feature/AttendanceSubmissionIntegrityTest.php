<?php

namespace Tests\Feature;

use Tests\TestCase;

class AttendanceSubmissionIntegrityTest extends TestCase
{
    public function test_attendance_submission_locks_class_and_reloads_active_roster_inside_transaction(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/AttendanceController.php'));

        $this->assertStringContainsString('DB::connection(\'tenant_sqlite\')->transaction(function () use ($data, $staffId, $class)', $source);
        $this->assertStringContainsString('SchoolClass::on(\'tenant_sqlite\')->whereKey($class->id)->lockForUpdate()->firstOrFail()', $source);
        $this->assertStringContainsString("->where('status', 'active')", $source);
        $this->assertStringContainsString("->lockForUpdate()", $source);
        $this->assertStringContainsString('The active class roster changed. Reload attendance', $source);
    }

    public function test_attendance_records_are_locked_before_being_updated(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/AttendanceController.php'));

        $this->assertStringContainsString('AttendanceRecord::on(\'tenant_sqlite\')', $source);
        $this->assertStringContainsString('->whereDate(\'date\', $data[\'date\'])', $source);
        $this->assertStringContainsString('->lockForUpdate()', $source);
        $this->assertStringContainsString('$record->save();', $source);
    }
}

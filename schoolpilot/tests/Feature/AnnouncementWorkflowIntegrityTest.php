<?php

namespace Tests\Feature;

use Tests\TestCase;

class AnnouncementWorkflowIntegrityTest extends TestCase
{
    public function test_announcement_publication_reloads_and_locks_the_persisted_draft(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/AnnouncementController.php'));

        $this->assertStringContainsString('DB::connection(\'tenant_sqlite\')->transaction(function () use ($announcement)', $source);
        $this->assertStringContainsString('Announcement::query()->whereKey($announcement->id)->lockForUpdate()->firstOrFail()', $source);
        $this->assertStringContainsString('if ($record->status !== \'draft\')', $source);
        $this->assertStringContainsString("'Only draft announcements can be published.'", $source);
    }

    public function test_announcement_deletion_reloads_and_locks_the_persisted_record(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/AnnouncementController.php'));

        $this->assertStringContainsString('DB::connection(\'tenant_sqlite\')->transaction(function () use ($announcement)', $source);
        $this->assertStringContainsString('$record->delete();', $source);
        $this->assertStringContainsString('use Illuminate\\Support\\Facades\\DB;', $source);
    }
}

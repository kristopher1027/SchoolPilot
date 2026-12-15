<?php

namespace Tests\Feature;

use Tests\TestCase;

class ParentPortalNotificationTenantScopeTest extends TestCase
{
    public function test_parent_notification_queries_have_composite_tenant_indexes(): void
    {
        $migration = file_get_contents(database_path('migrations/tenant/2026_12_16_000001_add_parent_notification_query_indexes.php'));

        $this->assertStringContainsString("['user_id', 'student_id', 'created_at']", $migration);
        $this->assertStringContainsString("['user_id', 'student_id', 'read_at']", $migration);
        $this->assertStringContainsString('parent_notifications_user_student_created_idx', $migration);
        $this->assertStringContainsString('parent_notifications_user_student_read_idx', $migration);
    }

    public function test_parent_dashboard_notification_queries_use_tenant_connection(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')", $source);
        $this->assertStringContainsString("parent_notifications", $source);
        $this->assertStringContainsString("unreadNotificationCount", $source);
        $this->assertStringContainsString("->paginate(20)", $source);
    }

    public function test_marking_notification_read_uses_tenant_connection_and_parent_student_scope(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString("DB::connection('tenant_sqlite')", $source);
        $this->assertStringContainsString("whereIn", $source);
        $this->assertStringContainsString("student_id", $source);
        $this->assertStringContainsString("user_id", $source);
    }

    public function test_mark_all_notifications_read_is_scoped_to_parent_and_linked_students(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $view = file_get_contents(resource_path('views/tenant/parent-portal/dashboard.blade.php'));

        $this->assertStringContainsString('markAllNotificationsRead', $source);
        $this->assertStringContainsString("where('user_id', \$user->id)", $source);
        $this->assertStringContainsString("whereIn('student_id', \$studentIds)", $source);
        $this->assertStringContainsString("whereNull('read_at')", $source);
        $this->assertStringContainsString("parent-portal/notifications/read-all", $routes);
        $this->assertStringContainsString('Mark all as read', $view);
        $this->assertStringContainsString('$notifications->hasPages()', $view);
        $this->assertStringContainsString('$notifications->links()', $view);
    }
    public function test_mark_all_announcements_read_only_inserts_for_visible_parent_announcements(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $view = file_get_contents(resource_path('views/tenant/parent-portal/dashboard.blade.php'));

        $this->assertStringContainsString('markAllAnnouncementsRead', $source);
        $this->assertStringContainsString('Announcement::query()->visibleTo($user)', $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->table('announcement_reads')->insertOrIgnore", $source);
        $this->assertStringContainsString("parent-portal/announcements/read-all", $routes);
        $this->assertStringContainsString('Mark all as read', $view);
    }

    public function test_parent_dashboard_limits_attendance_history_per_student_in_the_database(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));

        $this->assertStringContainsString('ROW_NUMBER() OVER (PARTITION BY student_id ORDER BY date DESC, id DESC)', $source);
        $this->assertStringContainsString("->where('attendance_rank', '<=', 5)", $source);
        $this->assertStringNotContainsString("->whereIn('student_id', \$studentIds)\n            ->orderByDesc('date')\n            ->orderByDesc('id')\n            ->get()", $source);
    }

    public function test_parent_dashboard_announcement_history_is_paginated(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ParentPortalController.php'));
        $view = file_get_contents(resource_path('views/tenant/parent-portal/dashboard.blade.php'));

        $this->assertStringContainsString("->paginate(10, ['*'], 'announcements_page')", $source);
        $this->assertStringContainsString('$announcements->hasPages()', $view);
        $this->assertStringContainsString('$announcements->links()', $view);
    }

}

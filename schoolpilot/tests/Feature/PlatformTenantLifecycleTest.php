<?php

namespace Tests\Feature;

use App\Models\Platform\PlatformAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlatformTenantLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::connection('central_sqlite')->create('tenants', function ($table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::connection('central_sqlite')->create('platform_admins', function ($table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('support');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection('central_sqlite')->create('provisioning_logs', function ($table): void {
            $table->id();
            $table->string('school_id')->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->string('action');
            $table->string('status')->default('success');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    private function createAdmin(string $role = 'developer'): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => 'Platform Operator',
            'email' => $role . '@schoolpilot.test',
            'password' => Hash::make('Secure-Platform-Password-2026'),
            'role' => $role,
        ]);
    }

    private function createTenant(string $status = 'active', string $id = 'tenant-example-001'): string
    {

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => $id,
            'data' => json_encode([
                'name' => 'Example Academy',
                'slug' => 'example-academy',
                'db_name' => 'example-academy.sqlite',
                'status' => $status,
                'suspended_at' => null,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_developer_can_suspend_and_reactivate_a_school_tenant(): void
    {
        $admin = $this->createAdmin();
        $tenantId = $this->createTenant();

        $this->actingAs($admin, 'platform')
            ->post('/platform/tenants/' . $tenantId . '/suspend')
            ->assertRedirect('/platform/tenants')
            ->assertSessionHas('status', 'School tenant suspended. Its users can no longer sign in or access the school portal.');

        $row = DB::connection('central_sqlite')->table('tenants')->where('id', $tenantId)->first();
        $metadata = json_decode($row->data, true);

        $this->assertSame('suspended', $metadata['status']);
        $this->assertNotNull($metadata['suspended_at']);

        $this->post('/platform/tenants/' . $tenantId . '/reactivate')
            ->assertRedirect('/platform/tenants')
            ->assertSessionHas('status', 'School tenant reactivated.');

        $row = DB::connection('central_sqlite')->table('tenants')->where('id', $tenantId)->first();
        $metadata = json_decode($row->data, true);

        $this->assertSame('active', $metadata['status']);
        $this->assertNull($metadata['suspended_at']);

        $logs = DB::connection('central_sqlite')->table('provisioning_logs')
            ->where('school_id', $tenantId)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $logs);
        $this->assertSame(['suspend', 'activate'], $logs->pluck('action')->all());
        $this->assertSame([(string) $admin->id, (string) $admin->id], $logs->pluck('performed_by')->map(fn ($id) => (string) $id)->all());
        $this->assertSame(['success', 'success'], $logs->pluck('status')->all());
    }

    public function test_support_admin_can_view_tenants_but_cannot_change_tenant_status(): void
    {
        $admin = $this->createAdmin('support');
        $tenantId = $this->createTenant();

        $this->actingAs($admin, 'platform')
            ->get('/platform/tenants')
            ->assertOk()
            ->assertSee('Example Academy')
            ->assertSee('Read-only access');

        $this->post('/platform/tenants/' . $tenantId . '/suspend')
            ->assertForbidden();

        $row = DB::connection('central_sqlite')->table('tenants')->where('id', $tenantId)->first();
        $this->assertSame('active', json_decode($row->data, true)['status']);
    }

    public function test_tenant_overview_counts_active_suspended_and_invalid_tenants(): void
    {
        $admin = $this->createAdmin();
        $this->createTenant('active', 'tenant-active-001');
        $this->createTenant('suspended', 'tenant-suspended-002');

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'tenant-invalid-003',
            'data' => 'not-valid-json',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/tenants')
            ->assertOk()
            ->assertSee('Total schools')
            ->assertSee('Active schools')
            ->assertSee('Suspended schools')
            ->assertSee('Other / needs review')
            ->assertSee('>3</strong>', false)
            ->assertSee('>1</strong>', false);
    }

    public function test_tenant_with_missing_status_is_never_treated_as_active_or_suspendable(): void
    {
        $admin = $this->createAdmin();

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'tenant-missing-status',
            'data' => json_encode([
                'name' => 'Needs Review Academy',
                'slug' => 'needs-review-academy',
                'db_name' => 'needs-review-academy.sqlite',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/tenants')
            ->assertOk()
            ->assertSee('Needs Review Academy')
            ->assertSee('Unknown');

        $this->post('/platform/tenants/tenant-missing-status/suspend')
            ->assertConflict();

        $metadata = json_decode(
            DB::connection('central_sqlite')->table('tenants')->where('id', 'tenant-missing-status')->value('data'),
            true
        );

        $this->assertArrayNotHasKey('suspended_at', $metadata);
        $this->assertArrayNotHasKey('status', $metadata);
    }

    public function test_tenant_lifecycle_rejects_stale_or_repeated_status_changes(): void
    {
        $admin = $this->createAdmin();
        $tenantId = $this->createTenant('suspended');

        $this->actingAs($admin, 'platform')
            ->post('/platform/tenants/' . $tenantId . '/suspend')
            ->assertConflict();

        $this->assertSame(
            'suspended',
            json_decode(DB::connection('central_sqlite')->table('tenants')->where('id', $tenantId)->value('data'), true)['status']
        );
    }

    public function test_platform_tenant_search_and_status_filters_work_together(): void
    {
        $admin = $this->createAdmin();
        $this->createTenant('active', 'tenant-active-101');
        $this->createTenant('suspended', 'tenant-suspended-102');

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'tenant-unknown-103',
            'data' => json_encode([
                'name' => 'Needs Review Academy',
                'slug' => 'needs-review-academy',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/tenants?q=Needs+Review&status=unknown')
            ->assertOk()
            ->assertSee('Needs Review Academy')
            ->assertSee('Showing 1 matching school(s).')
            ->assertDontSee('Example Academy')
            ->assertDontSee('tenant-active-101')
            ->assertDontSee('tenant-suspended-102');

        $this->get('/platform/tenants?status=active')
            ->assertOk()
            ->assertSee('Example Academy')
            ->assertSee('Showing 1 matching school(s).')
            ->assertDontSee('Needs Review Academy');
    }

    public function test_platform_admin_can_view_school_details_without_opening_tenant_database(): void
    {
        $admin = $this->createAdmin('support');
        $tenantId = $this->createTenant();

        Schema::connection('central_sqlite')->create('school_registration_requests', function ($table): void {
            $table->id();
            $table->string('school_name');
            $table->string('school_slug');
            $table->string('school_type');
            $table->string('contact_name');
            $table->string('contact_email');
            $table->string('contact_phone');
            $table->string('school_address')->nullable();
            $table->string('status');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::connection('central_sqlite')->create('subscriptions', function ($table): void {
            $table->id();
            $table->string('school_id');
            $table->string('plan');
            $table->decimal('amount', 12, 2);
            $table->date('starts_at');
            $table->date('ends_at');
            $table->string('status');
            $table->timestamps();
        });

        DB::connection('central_sqlite')->table('school_registration_requests')->insert([
            'school_name' => 'Example Academy',
            'school_slug' => 'example-academy',
            'school_type' => 'secondary',
            'contact_name' => 'Ada Example',
            'contact_email' => 'ada@example.test',
            'contact_phone' => '+2348000000000',
            'school_address' => 'Port Harcourt',
            'status' => 'approved',
            'tenant_id' => $tenantId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => $tenantId,
            'plan' => 'Starter',
            'amount' => 25000,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addYear()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('central_sqlite')->table('provisioning_logs')->insert([
            'school_id' => $tenantId,
            'performed_by' => $admin->id,
            'action' => 'provision',
            'status' => 'success',
            'notes' => 'School tenant provisioned successfully.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/tenants/' . $tenantId)
            ->assertOk()
            ->assertSee('Example Academy')
            ->assertSee('Ada Example')
            ->assertSee('ada@example.test')
            ->assertSee('Port Harcourt')
            ->assertSee('Subscription history')
            ->assertSee('Starter')
            ->assertSee('25,000.00')
            ->assertSee('School activity history')
            ->assertSee('School tenant provisioned successfully.')
            ->assertSee('Platform Operator')
            ->assertDontSee('example-academy.sqlite');
    }


    public function test_platform_tenant_activity_export_respects_filters_and_escapes_csv_formulas(): void
    {
        $admin = $this->createAdmin();
        DB::connection('central_sqlite')->table('provisioning_logs')->insert([
            [
                'school_id' => 'tenant-export-301',
                'performed_by' => $admin->id,
                'action' => 'suspend',
                'status' => 'success',
                'notes' => '=HYPERLINK("https://example.test")',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'school_id' => 'tenant-export-302',
                'performed_by' => $admin->id,
                'action' => 'activate',
                'status' => 'success',
                'notes' => 'Unrelated activity.',
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
        ]);

        $response = $this->actingAs($admin, 'platform')
            ->get('/platform/tenants/activity/export?activity_q=tenant-export-301&activity_action=suspend')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('tenant-export-301', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('tenant-export-302', $csv);
        $this->assertStringNotContainsString('Unrelated activity.', $csv);
    }

    public function test_platform_tenant_activity_can_be_searched_and_filtered_separately(): void
    {
        $admin = $this->createAdmin();
        $this->createTenant('active', 'tenant-activity-201');
        $this->createTenant('active', 'tenant-activity-202');

        DB::connection('central_sqlite')->table('provisioning_logs')->insert([
            [
                'school_id' => 'tenant-activity-201',
                'performed_by' => $admin->id,
                'action' => 'suspend',
                'status' => 'success',
                'notes' => 'First school suspended.',
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
            [
                'school_id' => 'tenant-activity-202',
                'performed_by' => $admin->id,
                'action' => 'activate',
                'status' => 'success',
                'notes' => 'Second school reactivated.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/tenants?activity_q=tenant-activity-201&activity_action=suspend')
            ->assertOk()
            ->assertSee('tenant-activity-201')
            ->assertSee('First school suspended.')
            ->assertSee('tenant-activity-202')
            ->assertDontSee('Second school reactivated.')
            ->assertSee('Filter activity');
    }

}

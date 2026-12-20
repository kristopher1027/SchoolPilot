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
}

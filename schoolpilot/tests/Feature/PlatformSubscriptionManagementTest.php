<?php

namespace Tests\Feature;

use App\Models\Platform\PlatformAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlatformSubscriptionManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::connection('central_sqlite')->create('tenants', function ($table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::connection('central_sqlite')->create('subscriptions', function ($table): void {
            $table->id();
            $table->string('school_id');
            $table->string('plan');
            $table->decimal('amount', 12, 2);
            $table->date('starts_at');
            $table->date('ends_at');
            $table->string('status')->default('active');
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
    }

    private function createAdmin(string $role = 'developer'): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => 'Platform Operator',
            'email' => $role . '@subscriptions.test',
            'password' => Hash::make('Secure-Platform-Password-2026'),
            'role' => $role,
        ]);
    }

    private function createTenant(): string
    {
        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'tenant-subscription-001',
            'data' => json_encode(['name' => 'Subscription Academy', 'slug' => 'subscription-academy']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return 'tenant-subscription-001';
    }

    public function test_developer_can_assign_and_cancel_a_school_subscription(): void
    {
        $admin = $this->createAdmin();
        $tenantId = $this->createTenant();

        $this->actingAs($admin, 'platform')
            ->post('/platform/subscriptions', [
                'school_id' => $tenantId,
                'plan' => 'Standard',
                'amount' => '25000.00',
                'starts_at' => now()->toDateString(),
                'ends_at' => now()->addYear()->toDateString(),
            ])
            ->assertRedirect('/platform/subscriptions')
            ->assertSessionHas('status', 'Subscription assigned successfully.');

        $subscriptionId = DB::connection('central_sqlite')->table('subscriptions')->value('id');
        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscriptionId,
            'school_id' => $tenantId,
            'plan' => 'Standard',
            'status' => 'active',
        ], 'central_sqlite');

        $this->post('/platform/subscriptions/' . $subscriptionId . '/cancel')
            ->assertRedirect('/platform/subscriptions')
            ->assertSessionHas('status', 'Subscription cancelled.');

        $this->assertDatabaseHas('subscriptions', ['id' => $subscriptionId, 'status' => 'cancelled'], 'central_sqlite');
    }

    public function test_paid_subscription_replaces_a_school_free_trial(): void
    {
        $admin = $this->createAdmin();
        $tenantId = $this->createTenant();

        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => $tenantId,
            'plan' => 'Free Trial',
            'amount' => 0,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addDays(29)->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'platform')
            ->post('/platform/subscriptions', [
                'school_id' => $tenantId,
                'plan' => 'Standard',
                'amount' => '25000.00',
                'starts_at' => now()->toDateString(),
                'ends_at' => now()->addYear()->toDateString(),
            ])
            ->assertRedirect('/platform/subscriptions')
            ->assertSessionHas('status', 'Subscription assigned successfully.');

        $this->assertDatabaseHas('subscriptions', [
            'school_id' => $tenantId,
            'plan' => 'Free Trial',
            'status' => 'cancelled',
        ], 'central_sqlite');
        $this->assertDatabaseHas('subscriptions', [
            'school_id' => $tenantId,
            'plan' => 'Standard',
            'status' => 'active',
        ], 'central_sqlite');
    }

    public function test_future_paid_subscription_can_be_scheduled_without_cancelling_trial(): void
    {
        $admin = $this->createAdmin();
        $tenantId = $this->createTenant();

        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => $tenantId,
            'plan' => 'Free Trial',
            'amount' => 0,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addDays(29)->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'platform')
            ->post('/platform/subscriptions', [
                'school_id' => $tenantId,
                'plan' => 'Standard',
                'amount' => '25000.00',
                'starts_at' => now()->addDays(30)->toDateString(),
                'ends_at' => now()->addYear()->toDateString(),
            ])
            ->assertRedirect('/platform/subscriptions');

        $this->assertDatabaseHas('subscriptions', [
            'school_id' => $tenantId,
            'plan' => 'Free Trial',
            'status' => 'active',
        ], 'central_sqlite');
        $this->assertDatabaseHas('subscriptions', [
            'school_id' => $tenantId,
            'plan' => 'Standard',
            'status' => 'active',
        ], 'central_sqlite');
    }

    public function test_a_school_cannot_receive_a_second_current_subscription(): void
    {
        $admin = $this->createAdmin();
        $tenantId = $this->createTenant();

        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => $tenantId,
            'plan' => 'Basic',
            'amount' => 10000,
            'starts_at' => now()->subMonth()->toDateString(),
            'ends_at' => now()->addMonth()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'platform')
            ->post('/platform/subscriptions', [
                'school_id' => $tenantId,
                'plan' => 'Premium',
                'amount' => '50000',
                'starts_at' => now()->toDateString(),
                'ends_at' => now()->addYear()->toDateString(),
            ])
            ->assertConflict();

        $this->assertSame(1, DB::connection('central_sqlite')->table('subscriptions')->where('school_id', $tenantId)->count());
    }

    public function test_support_admin_can_view_but_cannot_manage_subscriptions(): void
    {
        $admin = $this->createAdmin('support');
        $tenantId = $this->createTenant();

        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => $tenantId,
            'plan' => 'Standard',
            'amount' => 25000,
            'starts_at' => now()->subMonth()->toDateString(),
            'ends_at' => now()->addMonth()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/subscriptions')
            ->assertOk()
            ->assertSee('Subscription Academy')
            ->assertSee('read-only access');

        $this->post('/platform/subscriptions', [
            'school_id' => $tenantId,
            'plan' => 'Standard',
            'amount' => 25000,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addYear()->toDateString(),
        ])->assertForbidden();
    }

    public function test_subscription_end_date_cannot_precede_start_date(): void
    {
        $admin = $this->createAdmin();
        $tenantId = $this->createTenant();

        $this->actingAs($admin, 'platform')
            ->from('/platform/subscriptions')
            ->post('/platform/subscriptions', [
                'school_id' => $tenantId,
                'plan' => 'Standard',
                'amount' => 25000,
                'starts_at' => now()->addMonth()->toDateString(),
                'ends_at' => now()->toDateString(),
            ])
            ->assertSessionHasErrors('ends_at');

        $this->assertDatabaseCount('subscriptions', 0, 'central_sqlite');
    }
}

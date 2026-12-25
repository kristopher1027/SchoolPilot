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

        Schema::connection('central_sqlite')->create('subscription_plans', function ($table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('currency', 3)->default('NGN');
            $table->string('billing_cycle', 20)->default('annual');
            $table->unsignedInteger('student_limit')->nullable();
            $table->unsignedInteger('database_quota_mb')->nullable();
            $table->unsignedInteger('file_storage_quota_mb')->nullable();
            $table->boolean('is_custom_pricing')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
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
    public function test_developer_can_create_and_manage_subscription_plan_catalogue(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'platform')
            ->post('/platform/subscription-plans', [
                'code' => 'starter',
                'name' => 'Starter',
                'amount' => 120000,
                'billing_cycle' => 'annual',
                'student_limit' => 200,
                'database_quota_mb' => 250,
                'file_storage_quota_mb' => 1024,
                'sort_order' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect('/platform/subscription-plans');

        $this->assertDatabaseHas('subscription_plans', [
            'code' => 'starter',
            'amount' => 120000,
            'student_limit' => 200,
            'database_quota_mb' => 250,
            'file_storage_quota_mb' => 1024,
            'currency' => 'NGN',
            'billing_cycle' => 'annual',
        ], 'central_sqlite');

        $planId = DB::connection('central_sqlite')->table('subscription_plans')->where('code', 'starter')->value('id');

        $this->post('/platform/subscription-plans/' . $planId, [
            'code' => 'starter',
            'name' => 'Starter Updated',
            'amount' => 125000,
            'billing_cycle' => 'annual',
            'student_limit' => 220,
            'database_quota_mb' => 300,
            'file_storage_quota_mb' => 1200,
            'sort_order' => 1,
            'is_active' => 1,
        ])->assertRedirect('/platform/subscription-plans');

        $this->assertDatabaseHas('subscription_plans', [
            'id' => $planId,
            'name' => 'Starter Updated',
            'amount' => 125000,
            'student_limit' => 220,
        ], 'central_sqlite');

        $this->post('/platform/subscription-plans/' . $planId . '/toggle')
            ->assertRedirect('/platform/subscription-plans');

        $this->assertDatabaseHas('subscription_plans', [
            'id' => $planId,
            'is_active' => 0,
        ], 'central_sqlite');
    }

    public function test_enterprise_plan_supports_custom_pricing_and_unlimited_quotas(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'platform')
            ->post('/platform/subscription-plans', [
                'code' => 'enterprise',
                'name' => 'Enterprise',
                'billing_cycle' => 'annual',
                'is_custom_pricing' => 1,
                'sort_order' => 4,
                'is_active' => 1,
            ])
            ->assertRedirect('/platform/subscription-plans');

        $this->assertDatabaseHas('subscription_plans', [
            'code' => 'enterprise',
            'amount' => null,
            'is_custom_pricing' => 1,
            'student_limit' => null,
            'database_quota_mb' => null,
            'file_storage_quota_mb' => null,
        ], 'central_sqlite');
    }

    public function test_support_admin_can_view_plans_but_cannot_create_or_edit_them(): void
    {
        $admin = $this->createAdmin('support');

        $this->actingAs($admin, 'platform')
            ->get('/platform/subscription-plans')
            ->assertOk()
            ->assertSee('Subscription plans')
            ->assertSee('read-only access');

        $this->post('/platform/subscription-plans', [
            'code' => 'starter',
            'name' => 'Starter',
            'amount' => 120000,
            'billing_cycle' => 'annual',
            'sort_order' => 1,
        ])->assertForbidden();
    }


    public function test_subscription_history_search_and_status_filters_work_together(): void
    {
        $admin = $this->createAdmin();
        $tenantId = $this->createTenant();

        DB::connection('central_sqlite')->table('subscriptions')->insert([
            [
                'school_id' => $tenantId,
                'plan' => 'Premium',
                'amount' => 50000,
                'starts_at' => now()->toDateString(),
                'ends_at' => now()->addYear()->toDateString(),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'school_id' => $tenantId,
                'plan' => 'Basic',
                'amount' => 10000,
                'starts_at' => now()->subYear()->toDateString(),
                'ends_at' => now()->subMonth()->toDateString(),
                'status' => 'expired',
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
        ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/subscriptions?q=Premium&status=active')
            ->assertOk()
            ->assertSee('Premium')
            ->assertSee('Subscription Academy')
            ->assertDontSee('Basic')
            ->assertSee('name="q" value="Premium"', false)
            ->assertSee('value="active" selected', false);
    }

    public function test_subscription_history_rejects_unknown_status_filters(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'platform')
            ->get('/platform/subscriptions?status=pending')
            ->assertNotFound();
    }

}

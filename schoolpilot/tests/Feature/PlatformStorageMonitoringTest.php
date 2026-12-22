<?php

namespace Tests\Feature;

use App\Models\Platform\PlatformAdmin;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlatformStorageMonitoringTest extends TestCase
{
    private string $tenantDirectory;
    private string $databaseName;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantDirectory = storage_path('framework/testing/platform-storage-' . bin2hex(random_bytes(5)));
        mkdir($this->tenantDirectory, 0750, true);
        $this->databaseName = 'monitor-academy.sqlite';
        Config::set('tenancy.database.sqlite.path', $this->tenantDirectory);

        Schema::connection('central_sqlite')->create('tenants', function ($table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });
        Schema::connection('central_sqlite')->create('subscriptions', function ($table): void {
            $table->id();
            $table->string('school_id');
            $table->string('plan');
            $table->decimal('amount', 12, 2)->default(0);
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

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'monitor-tenant-001',
            'data' => json_encode([
                'name' => 'Monitor Academy',
                'slug' => 'monitor-academy',
                'db_name' => $this->databaseName,
                'status' => 'active',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('central_sqlite')->table('subscription_plans')->insert([
            'code' => 'starter',
            'name' => 'Starter',
            'amount' => 120000,
            'currency' => 'NGN',
            'billing_cycle' => 'annual',
            'student_limit' => 200,
            'database_quota_mb' => 250,
            'file_storage_quota_mb' => 1024,
            'is_custom_pricing' => false,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => 'monitor-tenant-001',
            'plan' => 'Free Trial',
            'amount' => 0,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addDays(29)->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        file_put_contents($this->tenantDirectory . DIRECTORY_SEPARATOR . $this->databaseName, str_repeat('d', 256));
        file_put_contents($this->tenantDirectory . DIRECTORY_SEPARATOR . $this->databaseName . '-wal', str_repeat('w', 64));
        file_put_contents($this->tenantDirectory . DIRECTORY_SEPARATOR . $this->databaseName . '-shm', str_repeat('s', 32));

        Storage::fake('public');
        Storage::disk('public')->put('schools/monitor-academy/logo.png', str_repeat('f', 512));
    }

    protected function tearDown(): void
    {
        foreach ([$this->databaseName, $this->databaseName . '-wal', $this->databaseName . '-shm'] as $file) {
            @unlink($this->tenantDirectory . DIRECTORY_SEPARATOR . $file);
        }
        @rmdir($this->tenantDirectory);

        parent::tearDown();
    }

    private function createAdmin(string $role): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => 'Storage Monitor',
            'email' => $role . '@storage-monitor.test',
            'password' => Hash::make('Secure-Platform-Password-2026'),
            'role' => $role,
        ]);
    }

    public function test_developer_can_view_aggregated_storage_and_per_school_usage(): void
    {
        $this->actingAs($this->createAdmin('developer'), 'platform')
            ->get('/platform/storage')
            ->assertOk()
            ->assertSee('Storage monitoring')
            ->assertSee('Monitor Academy')
            ->assertSee('Free Trial')
            ->assertSee('0.00 MB / 250.00 MB')
            ->assertSee('0.00 MB / 1,024.00 MB')
            ->assertSee('Registered schools')
            ->assertSee('Plan allowances');
    }


    public function test_missing_invalid_and_unrecognized_tenant_statuses_are_reported_as_unknown(): void
    {
        DB::connection('central_sqlite')->table('tenants')->insert([
            [
                'id' => 'monitor-missing-status',
                'data' => json_encode([
                    'name' => 'Missing Status Academy',
                    'slug' => 'missing-status-academy',
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'monitor-invalid-metadata',
                'data' => 'not-valid-json',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'monitor-unrecognized-status',
                'data' => json_encode([
                    'name' => 'Legacy Status Academy',
                    'slug' => 'legacy-status-academy',
                    'status' => 'pending-review',
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($this->createAdmin('developer'), 'platform')
            ->get('/platform/storage')
            ->assertOk()
            ->assertSee('Missing Status Academy')
            ->assertSee('Unnamed school')
            ->assertSee('Legacy Status Academy')
            ->assertSee('Unknown')
            ->assertSee('3 unknown / needs review');
    }

    public function test_storage_monitoring_search_and_status_filters_work_together(): void
    {
        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'monitor-filter-unknown',
            'data' => json_encode([
                'name' => 'Storage Review Academy',
                'slug' => 'storage-review-academy',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->createAdmin('developer'), 'platform')
            ->get('/platform/storage?q=Storage&status=unknown')
            ->assertOk()
            ->assertSee('Storage Review Academy')
            ->assertDontSee('Monitor Academy')
            ->assertSee('name="q"', false)
            ->assertSee('unknown / needs review');
    }

    public function test_storage_monitoring_paginates_school_rows(): void
    {
        $additionalTenants = [];
        for ($index = 1; $index <= 21; $index++) {
            $additionalTenants[] = [
                'id' => 'monitor-page-' . $index,
                'data' => json_encode([
                    'name' => 'Page Academy ' . $index,
                    'slug' => 'page-academy-' . $index,
                    'status' => 'active',
                ], JSON_THROW_ON_ERROR),
                'created_at' => now()->addSeconds($index),
                'updated_at' => now()->addSeconds($index),
            ];
        }

        DB::connection('central_sqlite')->table('tenants')->insert($additionalTenants);

        $this->actingAs($this->createAdmin('developer'), 'platform')
            ->get('/platform/storage?page=2')
            ->assertOk()
            ->assertSee('Showing 21–22 of 22 matching schools')
            ->assertSee('Previous');
    }

    public function test_support_admin_can_view_storage_monitoring_read_only(): void
    {
        $this->actingAs($this->createAdmin('support'), 'platform')
            ->get('/platform/storage')
            ->assertOk()
            ->assertSee('Storage monitoring')
            ->assertSee('Monitor Academy');
    }
}

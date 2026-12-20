<?php

namespace Tests\Feature;

use App\Models\Tenant\Student;
use App\Services\Subscriptions\TenantStorageUsageService;
use InvalidArgumentException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TenantStorageUsageServiceTest extends TestCase
{
    private string $tenantDirectory;
    private string $databaseName;
    private string $previousCentralDatabase;
    private string $previousTenantDatabase;
    private string $previousTenantDirectory;
    private string $previousDefaultConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $token = bin2hex(random_bytes(6));
        $this->tenantDirectory = storage_path('framework/testing/tenants-' . $token);
        mkdir($this->tenantDirectory, 0750, true);
        $this->databaseName = 'usage-' . $token . '.sqlite';

        $this->previousCentralDatabase = (string) config('database.connections.central_sqlite.database');
        $this->previousTenantDatabase = (string) config('database.connections.tenant_sqlite.database');
        $this->previousTenantDirectory = (string) config('tenancy.database.sqlite.path');
        $this->previousDefaultConnection = DB::getDefaultConnection();

        Config::set('tenancy.database.sqlite.path', $this->tenantDirectory);
        Config::set('database.connections.central_sqlite.database', ':memory:');
        DB::purge('central_sqlite');

        Schema::connection('central_sqlite')->create('tenants', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });
        Schema::connection('central_sqlite')->create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->string('school_id');
            $table->string('plan');
            $table->decimal('amount', 12, 2)->default(0);
            $table->date('starts_at');
            $table->date('ends_at');
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::connection('central_sqlite')->create('subscription_plans', function (Blueprint $table): void {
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

        $databasePath = $this->tenantDirectory . DIRECTORY_SEPARATOR . $this->databaseName;
        touch($databasePath);
        Config::set('database.connections.tenant_sqlite.database', $databasePath);
        DB::purge('tenant_sqlite');

        Schema::connection('tenant_sqlite')->create('students', function (Blueprint $table): void {
            $table->id();
            $table->string('admission_no')->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'usage-tenant',
            'data' => json_encode([
                'slug' => 'usage-test',
                'status' => 'active',
                'db_name' => $this->databaseName,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createPlan('starter', 'Starter', 2, 100, 1);
        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => 'usage-tenant',
            'plan' => 'Free Trial',
            'amount' => 0,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addDays(29)->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Storage::fake('public');
        DB::setDefaultConnection('tenant_sqlite');
    }

    protected function tearDown(): void
    {
        DB::purge('tenant_sqlite');
        DB::purge('central_sqlite');
        Config::set('database.connections.central_sqlite.database', $this->previousCentralDatabase);
        Config::set('database.connections.tenant_sqlite.database', $this->previousTenantDatabase);
        Config::set('tenancy.database.sqlite.path', $this->previousTenantDirectory);
        DB::setDefaultConnection($this->previousDefaultConnection);

        @unlink($this->tenantDirectory . DIRECTORY_SEPARATOR . $this->databaseName);
        @unlink($this->tenantDirectory . DIRECTORY_SEPARATOR . $this->databaseName . '-wal');
        @unlink($this->tenantDirectory . DIRECTORY_SEPARATOR . $this->databaseName . '-shm');
        @rmdir($this->tenantDirectory);

        parent::tearDown();
    }

    public function test_usage_report_maps_free_trial_to_starter_and_measures_separate_storage(): void
    {
        Student::query()->create(['admission_no' => 'A-001', 'first_name' => 'Ada', 'last_name' => 'Okafor', 'status' => 'active']);
        Student::query()->create(['admission_no' => 'A-002', 'first_name' => 'Tunde', 'last_name' => 'Bello', 'status' => 'withdrawn']);
        Storage::disk('public')->put('schools/usage-test/logo.png', str_repeat('x', 128));
        Storage::disk('public')->put('schools/usage-test/students/123/passport.webp', str_repeat('y', 64));

        $usage = app(TenantStorageUsageService::class)->forSchool('usage-test');

        $this->assertSame('Free Trial', $usage['plan_name']);
        $this->assertSame(1, $usage['students']);
        $this->assertSame(2, $usage['student_limit']);
        $this->assertGreaterThan(0, $usage['database_bytes']);
        $this->assertSame(192, $usage['file_bytes']);
        $this->assertSame(1048576, $usage['file_quota_bytes']);
    }

    public function test_student_limit_blocks_enrollment_only_after_plan_capacity_is_reached(): void
    {
        Student::query()->create(['admission_no' => 'A-001', 'first_name' => 'Ada', 'last_name' => 'Okafor', 'status' => 'active']);
        $service = app(TenantStorageUsageService::class);

        $service->assertCanAddStudents('usage-test', 1);

        Student::query()->create(['admission_no' => 'A-002', 'first_name' => 'Tunde', 'last_name' => 'Bello', 'status' => 'active']);

        try {
            $service->assertCanAddStudents('usage-test', 1);
            $this->fail('Expected student plan limit to be enforced.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('student_limit', $exception->errors());
        }
    }

    public function test_file_storage_limit_blocks_uploads_that_would_exceed_the_plan(): void
    {
        Storage::disk('public')->put('schools/usage-test/old-logo.png', str_repeat('x', 900 * 1024));

        try {
            app(TenantStorageUsageService::class)->assertCanStoreFile('usage-test', 200 * 1024);
            $this->fail('Expected file storage limit to be enforced.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('logo', $exception->errors());
        }
    }

    public function test_store_file_enforces_quota_and_writes_only_inside_the_school_directory(): void
    {
        $service = app(TenantStorageUsageService::class);

        $this->assertTrue($service->storeFile(
            'usage-test',
            'schools/usage-test/documents/notice.txt',
            str_repeat('a', 900 * 1024),
        ));
        Storage::disk('public')->assertExists('schools/usage-test/documents/notice.txt');

        try {
            $service->storeFile(
                'usage-test',
                'schools/usage-test/documents/oversized.txt',
                str_repeat('b', 200 * 1024),
            );
            $this->fail('Expected the tenant file quota to block the upload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }

        Storage::disk('public')->assertMissing('schools/usage-test/documents/oversized.txt');
    }

    public function test_store_file_credits_replaced_file_and_rejects_cross_tenant_paths(): void
    {
        Storage::disk('public')->put('schools/usage-test/logo-old.webp', str_repeat('x', 900 * 1024));
        $service = app(TenantStorageUsageService::class);

        $this->assertTrue($service->storeFile(
            'usage-test',
            'schools/usage-test/logo-new.webp',
            str_repeat('y', 200 * 1024),
            900 * 1024,
            'logo',
        ));

        Storage::disk('public')->assertExists('schools/usage-test/logo-new.webp');

        try {
            $service->storeFile('usage-test', 'schools/usage-test/../../another-school/private.txt', 'not allowed');
            $this->fail('Expected path traversal to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('safe path', $exception->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $service->storeFile('usage-test', 'schools/another-school/private.txt', 'not allowed');
    }

    private function createPlan(string $code, string $name, int $studentLimit, int $databaseQuotaMb, int $fileQuotaMb): void
    {
        DB::connection('central_sqlite')->table('subscription_plans')->insert([
            'code' => $code,
            'name' => $name,
            'amount' => 120000,
            'currency' => 'NGN',
            'billing_cycle' => 'annual',
            'student_limit' => $studentLimit,
            'database_quota_mb' => $databaseQuotaMb,
            'file_storage_quota_mb' => $fileQuotaMb,
            'is_custom_pricing' => false,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

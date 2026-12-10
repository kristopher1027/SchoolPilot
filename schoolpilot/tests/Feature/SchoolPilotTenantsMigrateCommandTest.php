<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchoolPilotTenantsMigrateCommandTest extends TestCase
{
    private string $tenantDirectory;
    private string $tenantDatabase;
    private string $previousCentralDatabase;
    private string $previousTenantDatabase;
    private string $previousTenantDirectory;
    private string $previousDefaultConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantDirectory = database_path('tenants');
        if (! is_dir($this->tenantDirectory)) {
            mkdir($this->tenantDirectory, 0700, true);
        }

        $this->tenantDatabase = 'migration-command-' . bin2hex(random_bytes(6)) . '.sqlite';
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

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'migration-command-tenant',
            'data' => json_encode([
                'slug' => 'migration-command-test',
                'status' => 'active',
                'db_name' => $this->tenantDatabase,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        touch($this->tenantDirectory . DIRECTORY_SEPARATOR . $this->tenantDatabase);
    }

    protected function tearDown(): void
    {
        DB::purge('tenant_sqlite');
        DB::purge('central_sqlite');
        Config::set('database.connections.central_sqlite.database', $this->previousCentralDatabase);
        Config::set('database.connections.tenant_sqlite.database', $this->previousTenantDatabase);
        Config::set('tenancy.database.sqlite.path', $this->previousTenantDirectory);
        DB::setDefaultConnection($this->previousDefaultConnection);

        $path = $this->tenantDirectory . DIRECTORY_SEPARATOR . $this->tenantDatabase;
        if (is_file($path)) {
            unlink($path);
        }

        parent::tearDown();
    }

    public function test_command_migrates_each_registered_tenant_database(): void
    {
        $this->artisan('schoolpilot:tenants-migrate')
            ->expectsOutputToContain('Tenant migrations are current')
            ->assertExitCode(0);

        Config::set(
            'database.connections.tenant_sqlite.database',
            $this->tenantDirectory . DIRECTORY_SEPARATOR . $this->tenantDatabase,
        );
        DB::purge('tenant_sqlite');

        $this->assertTrue(Schema::connection('tenant_sqlite')->hasTable('parent_portal_invitations'));
        $this->assertTrue(Schema::connection('tenant_sqlite')->hasTable('admission_applications'));
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use JsonException;
use Throwable;

class SchoolPilotTenantsMigrateCommand extends Command
{
    protected $signature = 'schoolpilot:tenants-migrate';

    protected $description = 'Apply pending tenant database migrations to every registered school database';

    public function handle(): int
    {
        $tenantDirectory = rtrim(
            (string) Config::get('tenancy.database.sqlite.path', database_path('tenants')),
            DIRECTORY_SEPARATOR,
        );
        $records = DB::connection('central_sqlite')->table('tenants')->orderBy('id')->get();
        $databases = [];

        foreach ($records as $record) {
            try {
                $metadata = json_decode($record->data ?? '{}', true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                $this->components->error("Tenant {$record->id} has invalid registry metadata: {$exception->getMessage()}");
                return self::FAILURE;
            }

            $slug = $metadata['slug'] ?? null;
            $databaseName = $metadata['db_name'] ?? (is_string($slug) ? $slug . '.sqlite' : null);

            if (! is_string($slug) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
                || ! is_string($databaseName) || ! preg_match('/^[A-Za-z0-9_-]+\.sqlite$/', $databaseName)) {
                $this->components->error("Tenant {$record->id} has an invalid slug or database filename.");
                return self::FAILURE;
            }

            $databases[$databaseName] = $tenantDirectory . DIRECTORY_SEPARATOR . $databaseName;
        }

        // Keep the original, unregistered Greenfield demo database current.
        if (! isset($databases['greenfield.sqlite']) && is_file($tenantDirectory . DIRECTORY_SEPARATOR . 'greenfield.sqlite')) {
            $databases['greenfield.sqlite'] = $tenantDirectory . DIRECTORY_SEPARATOR . 'greenfield.sqlite';
        }

        if ($databases === []) {
            $this->components->info('No tenant databases are registered; no tenant migrations are pending.');
            return self::SUCCESS;
        }

        $previousDatabase = Config::get('database.connections.tenant_sqlite.database');
        $failed = false;

        foreach ($databases as $databaseName => $databasePath) {
            if (! is_file($databasePath)) {
                $this->components->error("Tenant database {$databaseName} is registered but its file is missing.");
                $failed = true;
                continue;
            }

            try {
                Config::set('database.connections.tenant_sqlite.database', $databasePath);
                DB::purge('tenant_sqlite');

                $exitCode = Artisan::call('migrate', [
                    '--database' => 'tenant_sqlite',
                    '--path' => database_path('migrations/tenant'),
                    '--realpath' => true,
                    '--force' => true,
                ]);

                $this->output->write(Artisan::output());

                if ($exitCode !== self::SUCCESS) {
                    $this->components->error("Tenant migrations failed for {$databaseName}.");
                    $failed = true;
                    continue;
                }

                $this->components->info("Tenant migrations are current for {$databaseName}.");
            } catch (Throwable $exception) {
                report($exception);
                $this->components->error("Tenant migrations failed for {$databaseName}: {$exception->getMessage()}");
                $failed = true;
            } finally {
                DB::purge('tenant_sqlite');
                Config::set('database.connections.tenant_sqlite.database', $previousDatabase);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

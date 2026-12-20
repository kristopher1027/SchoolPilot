<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class RestoreSchoolPilotBackupCommandTest extends TestCase
{
    public function test_verified_backup_is_restored_into_an_isolated_directory(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'schoolpilot-restore-test-'.bin2hex(random_bytes(6));
        $centralDirectory = $root.'/central';
        $tenantDirectory = $root.'/tenants';
        $publicDirectory = $root.'/public';
        $exportsDirectory = $root.'/exports';
        foreach ([$centralDirectory, $tenantDirectory, $publicDirectory, $exportsDirectory] as $directory) {
            File::ensureDirectoryExists($directory);
        }

        $central = $centralDirectory.'/central.sqlite';
        $tenant = $tenantDirectory.'/greenfield.sqlite';
        foreach ([$central, $tenant] as $database) {
            $pdo = new PDO('sqlite:'.$database);
            $pdo->exec('CREATE TABLE restore_probe (value TEXT)');
            $pdo->exec("INSERT INTO restore_probe (value) VALUES ('recovered')");
            $pdo = null;
        }

        File::ensureDirectoryExists($publicDirectory.'/schools/greenfield');
        file_put_contents($publicDirectory.'/schools/greenfield/logo.png', 'recovered-logo');

        $previousCentral = config('database.connections.central_sqlite.database');
        $previousTenantPath = config('tenancy.database.sqlite.path');
        $previousPublicRoot = config('filesystems.disks.public.root');

        try {
            config([
                'database.connections.central_sqlite.database' => $central,
                'tenancy.database.sqlite.path' => $tenantDirectory,
                'filesystems.disks.public.root' => $publicDirectory,
            ]);

            $archive = $exportsDirectory.'/schoolpilot-backup.zip';
            $restore = $root.'/recovered-copy';

            $this->artisan('schoolpilot:backup', ['--destination' => $archive])->assertExitCode(0);
            $this->artisan('schoolpilot:backup:restore', [
                'archive' => $archive,
                '--destination' => $restore,
            ])->assertExitCode(0);

            $this->assertFileExists($restore.'/central.sqlite');
            $this->assertFileExists($restore.'/tenants/greenfield.sqlite');
            $this->assertSame('recovered-logo', file_get_contents($restore.'/public/schools/greenfield/logo.png'));

            $restoredCentral = new PDO('sqlite:'.$restore.'/central.sqlite');
            $this->assertSame('recovered', $restoredCentral->query('SELECT value FROM restore_probe')->fetchColumn());
            $restoredTenant = new PDO('sqlite:'.$restore.'/tenants/greenfield.sqlite');
            $this->assertSame('recovered', $restoredTenant->query('SELECT value FROM restore_probe')->fetchColumn());
        } finally {
            config([
                'database.connections.central_sqlite.database' => $previousCentral,
                'tenancy.database.sqlite.path' => $previousTenantPath,
                'filesystems.disks.public.root' => $previousPublicRoot,
            ]);
            File::deleteDirectory($root);
        }
    }

    public function test_restore_refuses_a_destination_inside_live_storage(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'schoolpilot-restore-boundary-'.bin2hex(random_bytes(6));
        $centralDirectory = $root.'/central';
        $tenantDirectory = $root.'/tenants';
        $publicDirectory = $root.'/public';
        $exportsDirectory = $root.'/exports';
        foreach ([$centralDirectory, $tenantDirectory, $publicDirectory, $exportsDirectory] as $directory) {
            File::ensureDirectoryExists($directory);
        }

        $central = $centralDirectory.'/central.sqlite';
        $pdo = new PDO('sqlite:'.$central);
        $pdo->exec('CREATE TABLE restore_probe (value TEXT)');
        $pdo = null;

        $previousCentral = config('database.connections.central_sqlite.database');
        $previousTenantPath = config('tenancy.database.sqlite.path');
        $previousPublicRoot = config('filesystems.disks.public.root');

        try {
            config([
                'database.connections.central_sqlite.database' => $central,
                'tenancy.database.sqlite.path' => $tenantDirectory,
                'filesystems.disks.public.root' => $publicDirectory,
            ]);

            $archive = $exportsDirectory.'/backup.zip';
            $this->artisan('schoolpilot:backup', ['--destination' => $archive])->assertExitCode(0);

            $destination = $publicDirectory.'/restore-copy';
            $this->artisan('schoolpilot:backup:restore', [
                'archive' => $archive,
                '--destination' => $destination,
            ])->assertExitCode(1);
            $this->assertDirectoryDoesNotExist($destination);
        } finally {
            config([
                'database.connections.central_sqlite.database' => $previousCentral,
                'tenancy.database.sqlite.path' => $previousTenantPath,
                'filesystems.disks.public.root' => $previousPublicRoot,
            ]);
            File::deleteDirectory($root);
        }
    }

    public function test_restore_never_overwrites_an_existing_destination(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'schoolpilot-restore-existing-'.bin2hex(random_bytes(6));
        $centralDirectory = $root.'/central';
        $tenantDirectory = $root.'/tenants';
        $publicDirectory = $root.'/public';
        $exportsDirectory = $root.'/exports';
        foreach ([$centralDirectory, $tenantDirectory, $publicDirectory, $exportsDirectory] as $directory) {
            File::ensureDirectoryExists($directory);
        }

        $central = $centralDirectory.'/central.sqlite';
        $pdo = new PDO('sqlite:'.$central);
        $pdo->exec('CREATE TABLE restore_probe (value TEXT)');
        $pdo = null;

        $previousCentral = config('database.connections.central_sqlite.database');
        $previousTenantPath = config('tenancy.database.sqlite.path');
        $previousPublicRoot = config('filesystems.disks.public.root');

        try {
            config([
                'database.connections.central_sqlite.database' => $central,
                'tenancy.database.sqlite.path' => $tenantDirectory,
                'filesystems.disks.public.root' => $publicDirectory,
            ]);

            $archive = $exportsDirectory.'/backup.zip';
            $this->artisan('schoolpilot:backup', ['--destination' => $archive])->assertExitCode(0);

            $destination = $root.'/existing-restore';
            File::ensureDirectoryExists($destination);
            file_put_contents($destination.'/keep.txt', 'do-not-overwrite');

            $this->artisan('schoolpilot:backup:restore', [
                'archive' => $archive,
                '--destination' => $destination,
            ])->assertExitCode(1);
            $this->assertSame('do-not-overwrite', file_get_contents($destination.'/keep.txt'));
        } finally {
            config([
                'database.connections.central_sqlite.database' => $previousCentral,
                'tenancy.database.sqlite.path' => $previousTenantPath,
                'filesystems.disks.public.root' => $previousPublicRoot,
            ]);
            File::deleteDirectory($root);
        }
    }
}

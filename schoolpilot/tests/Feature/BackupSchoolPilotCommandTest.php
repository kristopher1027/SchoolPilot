<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;
use ZipArchive;

class BackupSchoolPilotCommandTest extends TestCase
{
    public function test_backup_contains_consistent_central_and_tenant_database_snapshots_uploads_and_manifest(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'schoolpilot-backup-test-'.bin2hex(random_bytes(6));
        $centralDirectory = $root.'/central';
        $tenantDirectory = $root.'/tenants';
        $publicDirectory = $root.'/public';
        $destinationDirectory = $root.'/exports';
        File::ensureDirectoryExists($centralDirectory);
        File::ensureDirectoryExists($tenantDirectory);
        File::ensureDirectoryExists($publicDirectory);
        File::ensureDirectoryExists($destinationDirectory);

        $central = $centralDirectory.'/central.sqlite';
        $tenant = $tenantDirectory.'/greenfield.sqlite';
        foreach ([$central, $tenant] as $database) {
            $pdo = new PDO('sqlite:'.$database);
            $pdo->exec('CREATE TABLE backup_probe (value TEXT)');
            $pdo->exec("INSERT INTO backup_probe (value) VALUES ('preserved')");
            $pdo = null;
        }

        File::ensureDirectoryExists($publicDirectory.'/schools/greenfield');
        file_put_contents($publicDirectory.'/schools/greenfield/logo.png', 'logo-bytes');

        $previousCentral = config('database.connections.central_sqlite.database');
        $previousTenantPath = config('tenancy.database.sqlite.path');
        $previousPublicRoot = config('filesystems.disks.public.root');

        try {
            config([
                'database.connections.central_sqlite.database' => $central,
                'tenancy.database.sqlite.path' => $tenantDirectory,
                'filesystems.disks.public.root' => $publicDirectory,
            ]);

            $destination = $destinationDirectory.'/schoolpilot-backup.zip';
            $this->artisan('schoolpilot:backup', ['--destination' => $destination])->assertExitCode(0);

            $this->assertFileExists($destination);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($destination) === true);
            $this->assertNotFalse($zip->locateName('databases/central.sqlite'));
            $this->assertNotFalse($zip->locateName('databases/greenfield.sqlite'));
            $this->assertSame('logo-bytes', $zip->getFromName('public/schools/greenfield/logo.png'));

            $manifest = json_decode($zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey('databases/central.sqlite', $manifest['files_sha256']);
            $this->assertArrayHasKey('databases/greenfield.sqlite', $manifest['files_sha256']);
            $this->assertArrayHasKey('public/schools/greenfield/logo.png', $manifest['files_sha256']);
            $this->assertSame(hash('sha256', 'logo-bytes'), $manifest['files_sha256']['public/schools/greenfield/logo.png']);
            $zip->close();

            $snapshotPath = $root.'/snapshot.sqlite';
            $snapshotFile = new ZipArchive();
            $snapshotFile->open($destination);
            file_put_contents($snapshotPath, $snapshotFile->getFromName('databases/central.sqlite'));
            $snapshotFile->close();
            $snapshot = new PDO('sqlite:'.$snapshotPath);
            $this->assertSame('preserved', $snapshot->query('SELECT value FROM backup_probe')->fetchColumn());
        } finally {
            config([
                'database.connections.central_sqlite.database' => $previousCentral,
                'tenancy.database.sqlite.path' => $previousTenantPath,
                'filesystems.disks.public.root' => $previousPublicRoot,
            ]);
            File::deleteDirectory($root);
        }
    }

    public function test_backup_requires_an_absolute_new_destination_path(): void
    {
        $this->artisan('schoolpilot:backup', ['--destination' => 'relative-backup.zip'])
            ->assertExitCode(1);
    }

    public function test_backup_verification_checks_manifest_checksums_and_sqlite_integrity(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'schoolpilot-backup-verify-'.bin2hex(random_bytes(6));
        $centralDirectory = $root.'/central';
        $tenantDirectory = $root.'/tenants';
        $publicDirectory = $root.'/public';
        $destinationDirectory = $root.'/exports';
        foreach ([$centralDirectory, $tenantDirectory, $publicDirectory, $destinationDirectory] as $directory) {
            File::ensureDirectoryExists($directory);
        }

        $central = $centralDirectory.'/central.sqlite';
        $pdo = new PDO('sqlite:'.$central);
        $pdo->exec('CREATE TABLE backup_probe (value TEXT)');
        $pdo->exec("INSERT INTO backup_probe (value) VALUES ('verified')");
        $pdo = null;

        File::ensureDirectoryExists($publicDirectory.'/schools/greenfield');
        file_put_contents($publicDirectory.'/schools/greenfield/logo.png', 'verified-logo');

        $previousCentral = config('database.connections.central_sqlite.database');
        $previousTenantPath = config('tenancy.database.sqlite.path');
        $previousPublicRoot = config('filesystems.disks.public.root');

        try {
            config([
                'database.connections.central_sqlite.database' => $central,
                'tenancy.database.sqlite.path' => $tenantDirectory,
                'filesystems.disks.public.root' => $publicDirectory,
            ]);

            $destination = $destinationDirectory.'/verified-backup.zip';
            $this->artisan('schoolpilot:backup', ['--destination' => $destination])->assertExitCode(0);
            $this->artisan('schoolpilot:backup:verify', ['archive' => $destination])->assertExitCode(0);
        } finally {
            config([
                'database.connections.central_sqlite.database' => $previousCentral,
                'tenancy.database.sqlite.path' => $previousTenantPath,
                'filesystems.disks.public.root' => $previousPublicRoot,
            ]);
            File::deleteDirectory($root);
        }
    }

    public function test_backup_verification_rejects_a_modified_upload_checksum(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'schoolpilot-backup-tamper-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($root);
        $archivePath = $root.'/tampered.zip';

        $databasePath = $root.'/central.sqlite';
        $pdo = new PDO('sqlite:'.$databasePath);
        $pdo->exec('CREATE TABLE backup_probe (value TEXT)');
        $pdo = null;

        $databaseBytes = file_get_contents($databasePath);
        $uploadBytes = 'original-upload';
        $manifest = [
            'application' => 'SchoolPilot',
            'created_at' => now()->toIso8601String(),
            'format_version' => 1,
            'files_sha256' => [
                'databases/central.sqlite' => hash('sha256', $databaseBytes),
                'public/schools/demo/file.bin' => hash('sha256', $uploadBytes),
            ],
        ];

        $zip = new ZipArchive();
        $zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('databases/central.sqlite', $databaseBytes);
        $zip->addFromString('public/schools/demo/file.bin', 'tampered-upload');
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $zip->close();

        try {
            $this->artisan('schoolpilot:backup:verify', ['archive' => $archivePath])->assertExitCode(1);
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_backup_verification_rejects_unsafe_manifest_paths(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'schoolpilot-backup-path-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($root);
        $archivePath = $root.'/unsafe.zip';

        $manifest = [
            'application' => 'SchoolPilot',
            'created_at' => now()->toIso8601String(),
            'format_version' => 1,
            'files_sha256' => [
                'databases/central.sqlite' => str_repeat('a', 64),
                'public/../../outside.txt' => str_repeat('b', 64),
            ],
        ];

        $zip = new ZipArchive();
        $zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('databases/central.sqlite', 'not-a-database');
        $zip->addFromString('public/../../outside.txt', 'unsafe');
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $zip->close();

        try {
            $this->artisan('schoolpilot:backup:verify', ['archive' => $archivePath])->assertExitCode(1);
        } finally {
            File::deleteDirectory($root);
        }
    }

}

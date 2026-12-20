<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PDO;
use RuntimeException;
use ZipArchive;

class VerifySchoolPilotBackupCommand extends Command
{
    protected $signature = 'schoolpilot:backup:verify {archive : Absolute path to a SchoolPilot backup ZIP archive}';

    protected $description = 'Verify a SchoolPilot backup manifest, every file checksum, and SQLite database integrity';

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('The PHP ZIP extension is required to verify backups.');
            return self::FAILURE;
        }

        $path = (string) $this->argument('archive');
        if ($path === '' || ! str_starts_with($path, DIRECTORY_SEPARATOR) || ! is_file($path) || ! is_readable($path)) {
            $this->error('Provide an existing, readable backup ZIP using an absolute path.');
            return self::FAILURE;
        }

        $zip = new ZipArchive();
        $opened = $zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS);
        if ($opened !== true) {
            $this->error('The backup is not a valid, consistent ZIP archive.');
            return self::FAILURE;
        }

        $temporaryDatabases = [];

        try {
            $manifestContents = $zip->getFromName('manifest.json');
            if (! is_string($manifestContents)) {
                throw new RuntimeException('The backup manifest is missing.');
            }

            $manifest = json_decode($manifestContents, true, 512, JSON_THROW_ON_ERROR);
            if (
                ! is_array($manifest)
                || ($manifest['application'] ?? null) !== 'SchoolPilot'
                || ($manifest['format_version'] ?? null) !== 1
                || ! is_array($manifest['files_sha256'] ?? null)
            ) {
                throw new RuntimeException('The backup manifest has an unsupported or invalid format.');
            }

            $expectedFiles = $manifest['files_sha256'];
            if (! array_key_exists('databases/central.sqlite', $expectedFiles)) {
                throw new RuntimeException('The backup manifest does not include the central database snapshot.');
            }

            $archiveNames = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (! is_string($name) || $name === '' || str_ends_with($name, '/')) {
                    throw new RuntimeException('The backup contains an invalid or unexpected directory entry.');
                }
                if (isset($archiveNames[$name])) {
                    throw new RuntimeException('The backup contains a duplicate archive entry: '.$name);
                }
                $archiveNames[$name] = true;
            }

            if (count($archiveNames) !== count($expectedFiles) + 1 || ! isset($archiveNames['manifest.json'])) {
                throw new RuntimeException('The archive entries do not match the manifest file list.');
            }

            $verifiedDatabases = 0;
            $verifiedUploads = 0;

            foreach ($expectedFiles as $relativePath => $expectedHash) {
                if (
                    ! is_string($relativePath)
                    || ! $this->isSafeBackupPath($relativePath)
                    || ! is_string($expectedHash)
                    || ! preg_match('/^[a-f0-9]{64}$/i', $expectedHash)
                    || ! isset($archiveNames[$relativePath])
                ) {
                    throw new RuntimeException('The backup manifest contains an invalid, unsafe, or missing file entry.');
                }

                $isDatabase = str_starts_with($relativePath, 'databases/');
                if ($isDatabase && ! preg_match('/^databases\/[a-zA-Z0-9_-]+\.sqlite$/', $relativePath)) {
                    throw new RuntimeException('The backup contains an invalid database snapshot path.');
                }

                $stream = $zip->getStream($relativePath);
                if (! is_resource($stream)) {
                    throw new RuntimeException('Unable to read backup entry '.$relativePath);
                }

                $temporaryPath = null;
                $output = null;
                if ($isDatabase) {
                    $temporaryPath = tempnam(sys_get_temp_dir(), 'schoolpilot-verify-');
                    if ($temporaryPath === false) {
                        fclose($stream);
                        throw new RuntimeException('Unable to create a temporary database verification file.');
                    }
                    $temporaryDatabases[] = $temporaryPath;
                    $output = fopen($temporaryPath, 'wb');
                    if (! is_resource($output)) {
                        fclose($stream);
                        throw new RuntimeException('Unable to write a temporary database verification file.');
                    }
                }

                $hash = hash_init('sha256');
                try {
                    while (! feof($stream)) {
                        $chunk = fread($stream, 1024 * 1024);
                        if ($chunk === false) {
                            throw new RuntimeException('Unable to read backup entry '.$relativePath);
                        }
                        if ($chunk === '') {
                            continue;
                        }

                        hash_update($hash, $chunk);
                        if (is_resource($output) && fwrite($output, $chunk) !== strlen($chunk)) {
                            throw new RuntimeException('Unable to stage database snapshot '.$relativePath);
                        }
                    }
                } finally {
                    fclose($stream);
                    if (is_resource($output)) {
                        fclose($output);
                    }
                }

                if (! hash_equals(strtolower($expectedHash), hash_final($hash))) {
                    throw new RuntimeException('Checksum verification failed for '.$relativePath);
                }

                if ($isDatabase) {
                    $this->assertSqliteIntegrity((string) $temporaryPath, $relativePath);
                    $verifiedDatabases++;
                } else {
                    if (! str_starts_with($relativePath, 'public/')) {
                        throw new RuntimeException('The backup contains an unsupported file category: '.$relativePath);
                    }
                    $verifiedUploads++;
                }
            }

            $this->info('Backup verification passed.');
            $this->info('SQLite databases verified: '.$verifiedDatabases.'; public files verified: '.$verifiedUploads);
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error('Backup verification failed: '.$exception->getMessage());
            return self::FAILURE;
        } finally {
            $zip->close();
            foreach ($temporaryDatabases as $temporaryPath) {
                if (is_file($temporaryPath)) {
                    @unlink($temporaryPath);
                }
            }
        }
    }

    private function isSafeBackupPath(string $path): bool
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\') || str_contains($path, "\0")) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return str_starts_with($path, 'databases/') || str_starts_with($path, 'public/');
    }

    private function assertSqliteIntegrity(string $path, string $archivePath): void
    {
        try {
            $pdo = new PDO('sqlite:'.$path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $result = $pdo->query('PRAGMA integrity_check')->fetchColumn();
            $pdo = null;
        } catch (\Throwable $exception) {
            throw new RuntimeException('SQLite integrity check could not open '.$archivePath.': '.$exception->getMessage());
        }

        if ($result !== 'ok') {
            throw new RuntimeException('SQLite integrity check failed for '.$archivePath.': '.(string) $result);
        }
    }
}

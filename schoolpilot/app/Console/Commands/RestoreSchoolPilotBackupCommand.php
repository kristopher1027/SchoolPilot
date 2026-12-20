<?php

namespace App\\Console\\Commands;

use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\Artisan;
use RuntimeException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

class RestoreSchoolPilotBackupCommand extends Command
{
    protected $signature = 'schoolpilot:backup:restore {archive : Absolute path to a verified SchoolPilot backup ZIP} {--destination= : New isolated directory for restored data}';

    protected $description = 'Restore a verified SchoolPilot backup into a new isolated directory without modifying live application data';

    public function handle(): int
    {
        if (! class_exists(ZipArchive::class)) {
            $this->error('The PHP ZIP extension is required to restore backups.');
            return self::FAILURE;
        }

        $archivePath = (string) $this->argument('archive');
        $destination = (string) $this->option('destination');

        if ($archivePath === '' || ! str_starts_with($archivePath, DIRECTORY_SEPARATOR)
            || ! is_file($archivePath) || ! is_readable($archivePath)) {
            $this->error('Provide an existing, readable backup ZIP using an absolute path.');
            return self::FAILURE;
        }

        if ($destination === '' || ! str_starts_with($destination, DIRECTORY_SEPARATOR)) {
            $this->error('Provide an absolute --destination path for a new isolated restore directory.');
            return self::FAILURE;
        }

        $destination = rtrim($destination, DIRECTORY_SEPARATOR);
        if ($destination === '' || file_exists($destination) || is_link($destination)) {
            $this->error('The restore destination must not already exist. Choose a new, empty path.');
            return self::FAILURE;
        }

        $parent = dirname($destination);
        $realParent = realpath($parent);
        if ($realParent === false || ! is_dir($realParent) || ! is_writable($realParent)) {
            $this->error('The restore destination parent must already exist and be writable.');
            return self::FAILURE;
        }

        $destinationPath = $realParent.DIRECTORY_SEPARATOR.basename($destination);
        if ($this->overlapsLiveStorage($destinationPath)) {
            $this->error('The restore destination overlaps configured live database or upload storage. Choose a separate location.');
            return self::FAILURE;
        }

        // Verification checks ZIP consistency, manifest paths, all hashes, and every SQLite database.
        if (Artisan::call('schoolpilot:backup:verify', ['archive' => $archivePath]) !== self::SUCCESS) {
            $this->error('Restore stopped because backup verification failed.');
            return self::FAILURE;
        }

        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            $this->error('Unable to reopen the verified backup archive.');
            return self::FAILURE;
        }

        $staging = $realParent.DIRECTORY_SEPARATOR.'.schoolpilot-restore-'.bin2hex(random_bytes(8));
        try {
            if (! mkdir($staging, 0700)) {
                throw new RuntimeException('Unable to create an isolated staging directory.');
            }

            $databaseCount = 0;
            $uploadCount = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->getNameIndex($index);
                if (! is_string($entry) || $entry === 'manifest.json') {
                    continue;
                }

                if ($entry === 'databases/central.sqlite') {
                    $relativeDestination = 'central.sqlite';
                    $databaseCount++;
                } elseif (preg_match('/^databases\\/[a-zA-Z0-9_-]+\\.sqlite$/', $entry)) {
                    $relativeDestination = 'tenants/'.substr($entry, strlen('databases/'));
                    $databaseCount++;
                } elseif (str_starts_with($entry, 'public/')) {
                    $relativeDestination = substr($entry, strlen('public/'));
                    if ($relativeDestination === '') {
                        throw new RuntimeException('The archive contains an invalid public upload path.');
                    }
                    $relativeDestination = 'public/'.$relativeDestination;
                    $uploadCount++;
                } else {
                    throw new RuntimeException('The archive contains an unsupported restore entry: '.$entry);
                }

                $target = $staging.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativeDestination);
                $targetDirectory = dirname($target);
                if (! is_dir($targetDirectory) && ! mkdir($targetDirectory, 0700, true) && ! is_dir($targetDirectory)) {
                    throw new RuntimeException('Unable to create restore directory for '.$entry);
                }

                $input = $zip->getStream($entry);
                if (! is_resource($input)) {
                    throw new RuntimeException('Unable to read archive entry '.$entry);
                }
                $output = fopen($target, 'xb');
                if (! is_resource($output)) {
                    fclose($input);
                    throw new RuntimeException('Unable to create restored file '.$relativeDestination);
                }

                try {
                    if (stream_copy_to_stream($input, $output) === false) {
                        throw new RuntimeException('Unable to restore archive entry '.$entry);
                    }
                } finally {
                    fclose($input);
                    fclose($output);
                }
                @chmod($target, 0600);
            }

            if (! is_file($staging.DIRECTORY_SEPARATOR.'central.sqlite') || $databaseCount < 1) {
                throw new RuntimeException('The restored archive is missing its central database.');
            }

            if (! is_dir($staging.DIRECTORY_SEPARATOR.'tenants')
                && ! mkdir($staging.DIRECTORY_SEPARATOR.'tenants', 0700)
            ) {
                throw new RuntimeException('Unable to create the tenant database directory.');
            }
            if (! is_dir($staging.DIRECTORY_SEPARATOR.'public')
                && ! mkdir($staging.DIRECTORY_SEPARATOR.'public', 0700)
            ) {
                throw new RuntimeException('Unable to create the public uploads directory.');
            }

            // Same-filesystem rename publishes the complete restore only after every file is staged.
            if (! rename($staging, $destinationPath)) {
                throw new RuntimeException('Unable to publish the completed restore directory.');
            }

            $this->info('Isolated restore completed: '.$destinationPath);
            $this->info('SQLite databases restored: '.$databaseCount.'; public files restored: '.$uploadCount);
            $this->warn('This is a recovery copy only. It has not been connected to the application or made live.');
            return self::SUCCESS;
        } catch (\\Throwable $exception) {
            $this->error('Restore failed: '.$exception->getMessage());
            return self::FAILURE;
        } finally {
            $zip->close();
            if (is_dir($staging)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($staging, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($iterator as $item) {
                    $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
                }
                @rmdir($staging);
            }
        }
    }

    private function overlapsLiveStorage(string $destination): bool
    {
        $central = (string) config('database.connections.central_sqlite.database');
        $tenantDirectory = (string) config('tenancy.database.sqlite.path', database_path('tenants'));
        $publicDirectory = (string) config('filesystems.disks.public.root', storage_path('app/public'));

        foreach ([dirname($central), $tenantDirectory, $publicDirectory] as $source) {
            $realSource = realpath($source);
            if ($realSource === false) {
                continue;
            }

            $source = rtrim($realSource, DIRECTORY_SEPARATOR);
            $target = rtrim($destination, DIRECTORY_SEPARATOR);
            if ($target === $source
                || str_starts_with($target, $source.DIRECTORY_SEPARATOR)
                || str_starts_with($source, $target.DIRECTORY_SEPARATOR)
            ) {
                return true;
            }
        }

        return false;
    }
}

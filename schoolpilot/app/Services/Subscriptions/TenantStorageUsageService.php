<?php

namespace App\Services\Subscriptions;

use InvalidArgumentException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Models\Tenant\Student;

class TenantStorageUsageService
{
    public function forSchool(string $slug): array
    {
        $tenant = DB::connection('central_sqlite')->table('tenants')
            ->where('data->slug', $slug)
            ->first(['id', 'data']);

        if (! $tenant) {
            return $this->emptyReport();
        }

        $metadata = json_decode($tenant->data ?? '{}', true);
        $databaseName = is_array($metadata) ? ($metadata['db_name'] ?? null) : null;
        $databaseBytes = $this->databaseBytes($databaseName);
        $fileBytes = $this->fileBytes($slug);

        $subscription = null;
        $plan = null;
        if (Schema::connection('central_sqlite')->hasTable('subscriptions')) {
            $today = now()->toDateString();
            $subscriptions = DB::connection('central_sqlite')->table('subscriptions')
                ->where('school_id', $tenant->id);

            $subscription = (clone $subscriptions)
                ->where('status', 'active')
                ->where('starts_at', '<=', $today)
                ->where('ends_at', '>=', $today)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            // Settings remains available after expiry; retain the last plan's
            // limits there so schools cannot bypass file quotas after expiry.
            $subscription ??= $subscriptions
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();
        }

        if ($subscription && Schema::connection('central_sqlite')->hasTable('subscription_plans')) {
            $planCode = strtolower(trim((string) $subscription->plan));
            $planCode = $planCode === 'free trial' ? 'starter' : preg_replace('/[^a-z0-9]+/', '-', $planCode);
            $plan = DB::connection('central_sqlite')->table('subscription_plans')
                ->where('code', $planCode)
                ->first();
        }

        $studentLimit = $plan?->student_limit !== null ? (int) $plan->student_limit : null;
        $databaseQuotaBytes = $plan?->database_quota_mb !== null ? (int) $plan->database_quota_mb * 1024 * 1024 : null;
        $fileQuotaBytes = $plan?->file_storage_quota_mb !== null ? (int) $plan->file_storage_quota_mb * 1024 * 1024 : null;

        $students = Schema::connection('tenant_sqlite')->hasTable('students')
            ? Student::query()->where('status', 'active')->count()
            : 0;

        return [
            'plan_name' => $subscription?->plan ?? 'Legacy / no active subscription',
            'students' => $students,
            'student_limit' => $studentLimit,
            'database_bytes' => $databaseBytes,
            'database_quota_bytes' => $databaseQuotaBytes,
            'file_bytes' => $fileBytes,
            'file_quota_bytes' => $fileQuotaBytes,
            'database_percent' => $this->percentage($databaseBytes, $databaseQuotaBytes),
            'file_percent' => $this->percentage($fileBytes, $fileQuotaBytes),
            'student_percent' => $this->percentage($students, $studentLimit),
            'database_warning' => $this->warning($databaseBytes, $databaseQuotaBytes),
            'file_warning' => $this->warning($fileBytes, $fileQuotaBytes),
            'student_warning' => $this->warning($students, $studentLimit),
        ];
    }

    public function assertCanAddStudents(string $slug, int $quantity = 1): void
    {
        $usage = $this->forSchool($slug);

        if ($usage['student_limit'] !== null && $usage['students'] + $quantity > $usage['student_limit']) {
            throw ValidationException::withMessages([
                'student_limit' => 'This school has reached its plan limit of ' . number_format($usage['student_limit']) . ' active students. Upgrade the subscription to enrol more students.',
            ]);
        }

        if (
            $usage['database_quota_bytes'] !== null &&
            $usage['database_bytes'] >= $usage['database_quota_bytes']
        ) {
            throw ValidationException::withMessages([
                'student_limit' => 'This school has reached its database storage allowance. Contact the platform administrator to upgrade the plan.',
            ]);
        }
    }

    /**
     * Store a school-owned file while serializing quota checks for that school.
     *
     * All tenant upload paths must use this method so concurrent requests
     * cannot each pass a stale usage check and collectively exceed the quota.
     */
    public function storeFile(
        string $slug,
        string $path,
        string $contents,
        int $replacingBytes = 0,
        string $errorKey = 'file',
    ): bool {
        $segments = explode('/', $path);
        if (
            ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
            || ! str_starts_with($path, 'schools/' . $slug . '/')
            || str_contains($path, chr(92))
            || in_array('', $segments, true)
            || in_array('.', $segments, true)
            || in_array('..', $segments, true)
        ) {
            throw new InvalidArgumentException('Tenant uploads must use a safe path inside their own school directory.');
        }

        return Cache::lock('tenant-storage-upload:' . hash('sha256', $slug), 30)
            ->block(10, function () use ($slug, $path, $contents, $replacingBytes, $errorKey): bool {
                $this->assertCanStoreFile($slug, strlen($contents), $replacingBytes, $errorKey);

                return Storage::disk('public')->put($path, $contents);
            });
    }

    public function assertCanStoreFile(string $slug, int $fileBytes, int $replacingBytes = 0, string $errorKey = 'logo'): void
    {
        $usage = $this->forSchool($slug);

        if (
            $usage['file_quota_bytes'] !== null &&
            max(0, $usage['file_bytes'] - $replacingBytes) + $fileBytes > $usage['file_quota_bytes']
        ) {
            throw ValidationException::withMessages([
                $errorKey => 'This school has insufficient file storage remaining for this upload. Contact the platform administrator to upgrade the plan.',
            ]);
        }
    }

    private function databaseBytes(mixed $databaseName): int
    {
        if (! is_string($databaseName) || ! preg_match('/^[a-zA-Z0-9_-]+\.sqlite$/', $databaseName)) {
            return 0;
        }

        $directory = (string) Config::get('tenancy.database.sqlite.path', database_path('tenants'));
        $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $databaseName;
        $bytes = is_file($path) ? (int) filesize($path) : 0;

        // SQLite WAL pages are part of the database's live storage footprint.
        foreach ([$path . '-wal', $path . '-shm'] as $sidecar) {
            if (is_file($sidecar)) {
                $bytes += (int) filesize($sidecar);
            }
        }

        return $bytes;
    }

    private function fileBytes(string $slug): int
    {
        $directory = 'schools/' . $slug;
        $disk = Storage::disk('public');
        if (! $disk->exists($directory)) {
            return 0;
        }

        $bytes = 0;
        foreach ($disk->allFiles($directory) as $file) {
            try {
                $bytes += (int) $disk->size($file);
            } catch (\Throwable) {
                // Ignore a file that disappears while usage is being measured.
            }
        }

        return $bytes;
    }

    private function percentage(int $used, ?int $quota): ?int
    {
        if ($quota === null || $quota <= 0) {
            return null;
        }

        return (int) min(100, round(($used / $quota) * 100));
    }

    private function warning(int $used, ?int $quota): ?string
    {
        if ($quota === null || $quota <= 0) {
            return null;
        }

        if ($used >= $quota) {
            return 'limit';
        }

        return $used >= ($quota * 0.8) ? 'near_limit' : null;
    }

    private function emptyReport(): array
    {
        return [
            'plan_name' => 'Unknown',
            'students' => 0,
            'student_limit' => null,
            'database_bytes' => 0,
            'database_quota_bytes' => null,
            'file_bytes' => 0,
            'file_quota_bytes' => null,
            'database_percent' => null,
            'file_percent' => null,
            'student_percent' => null,
            'database_warning' => null,
            'file_warning' => null,
            'student_warning' => null,
        ];
    }
}

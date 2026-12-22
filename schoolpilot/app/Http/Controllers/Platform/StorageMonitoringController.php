<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class StorageMonitoringController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,active,suspended,unknown'],
        ]);
        $search = trim($validated['q'] ?? '');
        $statusFilter = $validated['status'] ?? 'all';
        $today = now()->toDateString();
        $plans = DB::connection('central_sqlite')->table('subscription_plans')->get()->keyBy('code');
        $subscriptions = DB::connection('central_sqlite')->table('subscriptions')
            ->where('status', 'active')
            ->where('starts_at', '<=', $today)
            ->where('ends_at', '>=', $today)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->unique('school_id')
            ->keyBy('school_id');

        $tenantDirectory = rtrim((string) Config::get('tenancy.database.sqlite.path', database_path('tenants')), DIRECTORY_SEPARATOR);
        $publicDisk = Storage::disk('public');
        $tenants = DB::connection('central_sqlite')->table('tenants')->orderByDesc('created_at')->get();

        $rows = $tenants->map(function (object $tenant) use ($tenantDirectory, $publicDisk, $subscriptions, $plans): object {
            $metadata = json_decode($tenant->data ?? '{}', true);
            if (! is_array($metadata)) {
                $metadata = [];
            }

            $slug = $metadata['slug'] ?? null;
            $databaseName = $metadata['db_name'] ?? null;
            $databaseBytes = 0;

            if (is_string($databaseName) && preg_match('/^[a-zA-Z0-9_-]+\.sqlite$/', $databaseName)) {
                $databasePath = $tenantDirectory . DIRECTORY_SEPARATOR . $databaseName;
                foreach ([$databasePath, $databasePath . '-wal', $databasePath . '-shm'] as $path) {
                    if (is_file($path)) {
                        $databaseBytes += (int) filesize($path);
                    }
                }
            }

            $fileBytes = 0;
            if (is_string($slug) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
                $directory = 'schools/' . $slug;
                if ($publicDisk->exists($directory)) {
                    foreach ($publicDisk->allFiles($directory) as $file) {
                        try {
                            $fileBytes += (int) $publicDisk->size($file);
                        } catch (\Throwable) {
                            // Skip files removed during this read-only usage snapshot.
                        }
                    }
                }
            }

            $subscription = $subscriptions->get($tenant->id);
            $planName = $subscription?->plan ?? 'No active subscription';
            $planCode = strtolower(trim((string) $subscription?->plan));
            $planCode = $planCode === 'free trial' ? 'starter' : preg_replace('/[^a-z0-9]+/', '-', $planCode);
            $plan = $plans->get($planCode);
            if (! $plan && is_string($planCode)) {
                $plan = $plans->first(function (object $candidate) use ($planCode): bool {
                    $normalizedName = strtolower(trim((string) $candidate->name));
                    $normalizedName = preg_replace('/[^a-z0-9]+/', '-', $normalizedName);
                    return $normalizedName === $planCode;
                });
            }

            return (object) [
                'id' => $tenant->id,
                'name' => $metadata['name'] ?? 'Unnamed school',
                'slug' => is_string($slug) ? $slug : '—',
                'status' => in_array($metadata['status'] ?? null, ['active', 'suspended'], true) ? $metadata['status'] : 'unknown',
                'plan' => $planName,
                'database_bytes' => $databaseBytes,
                'database_quota_bytes' => $plan?->database_quota_mb !== null ? (int) $plan->database_quota_mb * 1048576 : null,
                'file_bytes' => $fileBytes,
                'file_quota_bytes' => $plan?->file_storage_quota_mb !== null ? (int) $plan->file_storage_quota_mb * 1048576 : null,
                'database_percent' => $this->percentage($databaseBytes, $plan?->database_quota_mb !== null ? (int) $plan->database_quota_mb * 1048576 : null),
                'file_percent' => $this->percentage($fileBytes, $plan?->file_storage_quota_mb !== null ? (int) $plan->file_storage_quota_mb * 1048576 : null),
            ];
        });

        $totals = [
            'schools' => $rows->count(),
            'active_schools' => $rows->where('status', 'active')->count(),
            'suspended_schools' => $rows->where('status', 'suspended')->count(),
            'unknown_schools' => $rows->where('status', 'unknown')->count(),
            'database_bytes' => (int) $rows->sum('database_bytes'),
            'database_quota_bytes' => (int) $rows->sum('database_quota_bytes'),
            'file_bytes' => (int) $rows->sum('file_bytes'),
            'file_quota_bytes' => (int) $rows->sum('file_quota_bytes'),
            'active_subscriptions' => $subscriptions->count(),
            'schools_with_custom_or_unconfigured_quotas' => $rows->filter(fn (object $row): bool => $row->database_quota_bytes === null || $row->file_quota_bytes === null)->count(),
        ];

        // Keep headline totals global while filtering only the visible school list.\n        $filteredRows = $rows->filter(function (object $row) use ($search, $statusFilter): bool {\n            $matchesSearch = $search === '' || str_contains(strtolower((string) $row->name), strtolower($search))\n                || str_contains(strtolower((string) $row->slug), strtolower($search))\n                || str_contains(strtolower((string) $row->id), strtolower($search));\n            $matchesStatus = $statusFilter === 'all' || $row->status === $statusFilter;\n\n            return $matchesSearch && $matchesStatus;\n        })->values();\n\n        $perPage = 20;\n        $page = LengthAwarePaginator::resolveCurrentPage();\n        $visibleRows = new LengthAwarePaginator(\n            $filteredRows->forPage($page, $perPage)->values(),\n            $filteredRows->count(),\n            $perPage,\n            $page,\n            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => $request->query()]\n        );\n\n        return view('platform.storage.index', compact('visibleRows', 'totals', 'search', 'statusFilter'));
    }

    private function percentage(int $used, ?int $quota): ?int
    {
        if ($quota === null || $quota <= 0) {
            return null;
        }

        return (int) min(100, round(($used / $quota) * 100));
    }
}

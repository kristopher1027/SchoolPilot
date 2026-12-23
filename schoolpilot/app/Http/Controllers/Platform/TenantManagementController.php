<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Platform\ProvisioningLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TenantManagementController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,active,suspended,unknown'],
            'activity_q' => ['nullable', 'string', 'max:100'],
            'activity_action' => ['nullable', 'in:all,suspend,activate'],
        ]);
        $search = trim($validated['q'] ?? '');
        $statusFilter = $validated['status'] ?? 'all';
        $activitySearch = trim($validated['activity_q'] ?? '');
        $activityAction = $validated['activity_action'] ?? 'all';
        $tenantRows = DB::connection('central_sqlite')->table('tenants')->get(['data']);
        $tenantStats = ['total' => $tenantRows->count(), 'active' => 0, 'suspended' => 0, 'other' => 0];

        foreach ($tenantRows as $tenantRow) {
            $metadata = json_decode($tenantRow->data ?? '{}', true);
            $status = is_array($metadata) ? ($metadata['status'] ?? 'unknown') : 'unknown';
            $bucket = in_array($status, ['active', 'suspended'], true) ? $status : 'other';
            $tenantStats[$bucket]++;
        }

        $tenantQuery = DB::connection('central_sqlite')->table('tenants');

        if ($search !== '') {
            $term = '%' . $search . '%';
            $tenantQuery->where(function ($query) use ($term): void {
                $query->where('id', 'like', $term)
                    ->orWhereRaw("CASE WHEN json_valid(data) THEN COALESCE(json_extract(data, '$.name'), '') ELSE '' END LIKE ?", [$term])
                    ->orWhereRaw("CASE WHEN json_valid(data) THEN COALESCE(json_extract(data, '$.slug'), '') ELSE '' END LIKE ?", [$term]);
            });
        }

        if ($statusFilter !== 'all') {
            $statusExpression = "CASE WHEN json_valid(data) THEN CASE WHEN json_extract(data, '$.status') IN ('active', 'suspended') THEN json_extract(data, '$.status') ELSE 'unknown' END ELSE 'unknown' END";
            $tenantQuery->whereRaw($statusExpression . ' = ?', [$statusFilter]);
        }

        $tenants = $tenantQuery
            ->orderByDesc('created_at')
            ->paginate(20)
            ->appends($request->query());

        $tenants->getCollection()->transform(function (object $tenant): object {
            $metadata = json_decode($tenant->data ?? '{}', true);

            return (object) [
                'id' => $tenant->id,
                'name' => is_array($metadata) ? ($metadata['name'] ?? 'Unnamed school') : 'Invalid tenant metadata',
                'slug' => is_array($metadata) ? ($metadata['slug'] ?? '—') : '—',
                'status' => is_array($metadata) ? ($metadata['status'] ?? 'unknown') : 'unknown',
                'suspended_at' => is_array($metadata) ? ($metadata['suspended_at'] ?? null) : null,
            ];
        });

        $auditQuery = DB::connection('central_sqlite')
            ->table('provisioning_logs')
            ->leftJoin('platform_admins', 'platform_admins.id', '=', 'provisioning_logs.performed_by')
            ->whereIn('provisioning_logs.action', ['suspend', 'activate']);

        if ($activityAction !== 'all') {
            $auditQuery->where('provisioning_logs.action', $activityAction);
        }

        if ($activitySearch !== '') {
            $term = '%' . $activitySearch . '%';
            $auditQuery->where(function ($query) use ($term): void {
                $query->where('provisioning_logs.school_id', 'like', $term)
                    ->orWhere('platform_admins.name', 'like', $term);
            });
        }

        $auditLogs = $auditQuery
            ->orderByDesc('provisioning_logs.created_at')
            ->orderByDesc('provisioning_logs.id')
            ->paginate(10, [
                'provisioning_logs.school_id',
                'provisioning_logs.action',
                'provisioning_logs.status',
                'provisioning_logs.notes',
                'provisioning_logs.created_at',
                'platform_admins.name as performed_by_name',
            ], 'activity_page')
            ->appends($request->query());

        return view('platform.tenants.index', compact(
            'tenants', 'auditLogs', 'tenantStats', 'search', 'statusFilter',
            'activitySearch', 'activityAction'
        ));
    }

    public function exportActivity(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'activity_q' => ['nullable', 'string', 'max:100'],
            'activity_action' => ['nullable', 'in:all,suspend,activate'],
        ]);

        $activitySearch = trim($validated['activity_q'] ?? '');
        $activityAction = $validated['activity_action'] ?? 'all';
        $query = DB::connection('central_sqlite')
            ->table('provisioning_logs')
            ->leftJoin('platform_admins', 'platform_admins.id', '=', 'provisioning_logs.performed_by')
            ->whereIn('provisioning_logs.action', ['suspend', 'activate']);

        if ($activityAction !== 'all') {
            $query->where('provisioning_logs.action', $activityAction);
        }

        if ($activitySearch !== '') {
            $term = '%' . $activitySearch . '%';
            $query->where(function ($builder) use ($term): void {
                $builder->where('provisioning_logs.school_id', 'like', $term)
                    ->orWhere('platform_admins.name', 'like', $term);
            });
        }

        $filename = 'schoolpilot-tenant-activity-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date', 'School ID', 'Action', 'Administrator', 'Result', 'Notes']);

            $query->orderByDesc('provisioning_logs.created_at')
                ->orderByDesc('provisioning_logs.id')
                ->select([
                    'provisioning_logs.created_at',
                    'provisioning_logs.school_id',
                    'provisioning_logs.action',
                    'platform_admins.name as performed_by_name',
                    'provisioning_logs.status',
                    'provisioning_logs.notes',
                ])
                ->chunk(500, function ($logs) use ($output): void {
                    foreach ($logs as $log) {
                        $values = [
                            $log->created_at,
                            $log->school_id,
                            $log->action,
                            $log->performed_by_name ?? 'Unknown administrator',
                            $log->status,
                            $log->notes ?? '',
                        ];
                        fputcsv($output, array_map(function ($value) {
                            if (! is_string($value) || $value === '') {
                                return $value;
                            }

                            return in_array($value[0], ['=', '+', '@', '-', "\t", "\r"], true) ? "'" . $value : $value;
                        }, $values));
                    }
                });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(string $tenant): View
    {
        $tenantRecord = DB::connection('central_sqlite')
            ->table('tenants')
            ->where('id', $tenant)
            ->first();

        abort_unless($tenantRecord, 404, 'School tenant not found.');

        $metadata = json_decode($tenantRecord->data ?? '{}', true);
        $metadataIsValid = is_array($metadata);

        $registration = null;
        if (Schema::connection('central_sqlite')->hasTable('school_registration_requests')) {
            $registration = DB::connection('central_sqlite')
                ->table('school_registration_requests')
                ->where('tenant_id', $tenant)
                ->latest('id')
                ->first();
        }

        $subscriptions = collect();
        if (Schema::connection('central_sqlite')->hasTable('subscriptions')) {
            $subscriptions = DB::connection('central_sqlite')
                ->table('subscriptions')
                ->where('school_id', $tenant)
                ->orderByDesc('starts_at')
                ->get();
        }

        $auditLogs = collect();
        if (Schema::connection('central_sqlite')->hasTable('provisioning_logs')) {
            $auditLogs = DB::connection('central_sqlite')
                ->table('provisioning_logs')
                ->leftJoin('platform_admins', 'platform_admins.id', '=', 'provisioning_logs.performed_by')
                ->where('provisioning_logs.school_id', $tenant)
                ->orderByDesc('provisioning_logs.created_at')
                ->orderByDesc('provisioning_logs.id')
                ->limit(50)
                ->get([
                    'provisioning_logs.action',
                    'provisioning_logs.status',
                    'provisioning_logs.notes',
                    'provisioning_logs.created_at',
                    'platform_admins.name as performed_by_name',
                ]);
        }

        $school = (object) [
            'id' => $tenantRecord->id,
            'name' => $metadataIsValid ? ($metadata['name'] ?? 'Unnamed school') : 'Invalid tenant metadata',
            'slug' => $metadataIsValid ? ($metadata['slug'] ?? null) : null,
            'status' => $metadataIsValid ? ($metadata['status'] ?? 'unknown') : 'unknown',
            'created_at' => $tenantRecord->created_at,
            'updated_at' => $tenantRecord->updated_at,
            'metadata_is_valid' => $metadataIsValid,
        ];

        return view('platform.tenants.show', compact('school', 'registration', 'subscriptions', 'auditLogs'));
    }

    public function suspend(string $tenant): RedirectResponse
    {
        $this->authorizeLifecycleChange();
        $this->changeStatus($tenant, 'active', 'suspended');

        return redirect()->route('platform.tenants.index')
            ->with('status', 'School tenant suspended. Its users can no longer sign in or access the school portal.');
    }

    public function reactivate(string $tenant): RedirectResponse
    {
        $this->authorizeLifecycleChange();
        $this->changeStatus($tenant, 'suspended', 'active');

        return redirect()->route('platform.tenants.index')->with('status', 'School tenant reactivated.');
    }

    private function changeStatus(string $tenantId, string $expectedStatus, string $newStatus): void
    {
        DB::connection('central_sqlite')->transaction(function () use ($tenantId, $expectedStatus, $newStatus): void {
            $tenant = DB::connection('central_sqlite')
                ->table('tenants')
                ->where('id', $tenantId)
                ->lockForUpdate()
                ->first();

            abort_unless($tenant, 404, 'School tenant not found.');

            $metadata = json_decode($tenant->data ?? '{}', true);
            abort_unless(is_array($metadata), 409, 'School tenant metadata is invalid.');
            abort_unless(($metadata['status'] ?? null) === $expectedStatus, 409, 'The school tenant status is missing or has changed. Review the tenant record before trying again.');

            $metadata['status'] = $newStatus;
            $metadata['suspended_at'] = $newStatus === 'suspended' ? now()->toISOString() : null;

            DB::connection('central_sqlite')
                ->table('tenants')
                ->where('id', $tenantId)
                ->update([
                    'data' => json_encode($metadata, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

            ProvisioningLog::query()->create([
                'school_id' => $tenantId,
                'performed_by' => Auth::guard('platform')->id(),
                'action' => $newStatus === 'suspended' ? 'suspend' : 'activate',
                'status' => 'success',
                'notes' => $newStatus === 'suspended'
                    ? 'School tenant access suspended by a platform developer.'
                    : 'School tenant access reactivated by a platform developer.',
            ]);
        });
    }

    private function authorizeLifecycleChange(): void
    {
        abort_unless(Auth::guard('platform')->user()?->role === 'developer', 403);
    }
}

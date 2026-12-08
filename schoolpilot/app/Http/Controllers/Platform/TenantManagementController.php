<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TenantManagementController extends Controller
{
    public function index(): View
    {
        $tenants = DB::connection('central_sqlite')
            ->table('tenants')
            ->orderByDesc('created_at')
            ->paginate(20);

        $tenants->getCollection()->transform(function (object $tenant): object {
            $metadata = json_decode($tenant->data ?? '{}', true);

            return (object) [
                'id' => $tenant->id,
                'name' => is_array($metadata) ? ($metadata['name'] ?? 'Unnamed school') : 'Invalid tenant metadata',
                'slug' => is_array($metadata) ? ($metadata['slug'] ?? '—') : '—',
                'status' => is_array($metadata) ? ($metadata['status'] ?? 'active') : 'unknown',
                'suspended_at' => is_array($metadata) ? ($metadata['suspended_at'] ?? null) : null,
            ];
        });

        return view('platform.tenants.index', compact('tenants'));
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
            abort_unless(($metadata['status'] ?? 'active') === $expectedStatus, 409, 'The school tenant status has changed. Refresh and try again.');

            $metadata['status'] = $newStatus;
            $metadata['suspended_at'] = $newStatus === 'suspended' ? now()->toISOString() : null;

            DB::connection('central_sqlite')
                ->table('tenants')
                ->where('id', $tenantId)
                ->update([
                    'data' => json_encode($metadata, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
        });
    }

    private function authorizeLifecycleChange(): void
    {
        abort_unless(Auth::guard('platform')->user()?->role === 'developer', 403);
    }
}

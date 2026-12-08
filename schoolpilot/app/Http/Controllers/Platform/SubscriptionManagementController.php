<?php

namespace App\\Http\\Controllers\\Platform;

use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Auth;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\View\\View;

class SubscriptionManagementController extends Controller
{
    public function index(): View
    {
        $tenantRows = DB::connection('central_sqlite')->table('tenants')->orderBy('id')->get();
        $tenants = $tenantRows->map(function (object $tenant): object {
            $metadata = json_decode($tenant->data ?? '{}', true);

            return (object) [
                'id' => $tenant->id,
                'name' => is_array($metadata) ? ($metadata['name'] ?? 'Unnamed school') : 'Invalid tenant metadata',
            ];
        });

        $schoolNames = $tenants->keyBy('id')->map(fn (object $tenant) => $tenant->name);
        $subscriptions = DB::connection('central_sqlite')
            ->table('subscriptions')
            ->orderByDesc('created_at')
            ->paginate(25);

        $subscriptions->getCollection()->transform(function (object $subscription) use ($schoolNames): object {
            $subscription->school_name = $schoolNames->get($subscription->school_id, 'Unknown school');
            return $subscription;
        });

        return view('platform.subscriptions.index', compact('tenants', 'subscriptions'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManagement();

        $validated = $request->validate([
            'school_id' => ['required', 'string', 'exists:central_sqlite.tenants,id'],
            'plan' => ['required', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
        ]);

        DB::connection('central_sqlite')->transaction(function () use ($validated): void {
            $today = now()->toDateString();

            DB::connection('central_sqlite')->table('subscriptions')
                ->where('school_id', $validated['school_id'])
                ->where('status', 'active')
                ->where('ends_at', '<', $today)
                ->update(['status' => 'expired', 'updated_at' => now()]);

            $startsTodayOrEarlier = $validated['starts_at'] <= $today;
            if ($startsTodayOrEarlier) {
                // A paid plan replaces any currently active free trial.
                // Build a fresh query so the expired-subscription filters are not reused.
                DB::connection('central_sqlite')->table('subscriptions')
                    ->where('school_id', $validated['school_id'])
                    ->where('status', 'active')
                    ->where('plan', 'Free Trial')
                    ->update(['status' => 'cancelled', 'updated_at' => now()]);
            }

            $hasOverlap = DB::connection('central_sqlite')->table('subscriptions')
                ->where('school_id', $validated['school_id'])
                ->where('status', 'active')
                ->where('starts_at', '<=', $validated['ends_at'])
                ->where('ends_at', '>=', $validated['starts_at'])
                ->exists();

            abort_if($hasOverlap, 409, 'This school already has a subscription covering part of the selected period.');

            DB::connection('central_sqlite')->table('subscriptions')->insert([
                'school_id' => $validated['school_id'],
                'plan' => trim($validated['plan']),
                'amount' => $validated['amount'],
                'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('platform.subscriptions.index')->with('status', 'Subscription assigned successfully.');
    }

    public function cancel(int $subscription): RedirectResponse
    {
        $this->authorizeManagement();

        $updated = DB::connection('central_sqlite')->table('subscriptions')
            ->where('id', $subscription)
            ->where('status', 'active')
            ->update(['status' => 'cancelled', 'updated_at' => now()]);

        abort_if($updated !== 1, 409, 'Only an active subscription can be cancelled.');

        return redirect()->route('platform.subscriptions.index')->with('status', 'Subscription cancelled.');
    }

    private function authorizeManagement(): void
    {
        abort_unless(Auth::guard('platform')->user()?->role === 'developer', 403);
    }
}

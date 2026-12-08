<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $schoolSlug = $request->route('school');

        // Keep logout and school profile settings available so administrators
        // can regain access and maintain their contact details.
        if (
            ! is_string($schoolSlug) ||
            $request->is('school/*/logout') ||
            $request->is('school/*/settings')
        ) {
            return $next($request);
        }

        $central = DB::connection('central_sqlite');

        // Existing demo/legacy tenants and installations without the
        // subscription table remain accessible during the rollout.
        if (! Schema::connection('central_sqlite')->hasTable('subscriptions')) {
            return $next($request);
        }

        $tenant = $central->table('tenants')
            ->where('data->slug', $schoolSlug)
            ->first(['id']);

        if (! $tenant) {
            return $next($request);
        }

        $today = now()->toDateString();
        $subscriptions = $central->table('subscriptions')
            ->where('school_id', $tenant->id);

        // Prefer a subscription that is effective today. A future-dated paid
        // renewal must not interrupt a trial or currently paid period.
        $subscription = (clone $subscriptions)
            ->where('status', 'active')
            ->where('starts_at', '<=', $today)
            ->where('ends_at', '>=', $today)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($subscription) {
            return $next($request);
        }

        // Tenants that predate subscription management are grandfathered in.
        $subscription = $subscriptions
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $subscription) {
            return $next($request);
        }

        $displayStatus = $subscription->status;
        if ($subscription->status === 'active') {
            if ($subscription->ends_at < $today && $subscription->plan === 'Free Trial') {
                $displayStatus = 'trial expired';
            } elseif ($subscription->starts_at > $today) {
                $displayStatus = 'not started';
            } elseif ($subscription->ends_at < $today) {
                $displayStatus = 'expired';
            }
        }

        return response()->view('tenant.subscription-required', [
            'subscriptionStatus' => $displayStatus,
            'subscriptionEndsAt' => $subscription->ends_at,
            'subscriptionPlan' => $subscription->plan,
        ], 402);
    }
}

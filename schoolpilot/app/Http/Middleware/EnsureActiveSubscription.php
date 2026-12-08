<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use Symfony\\Component\\HttpFoundation\\Response;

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

        $subscription = $central->table('subscriptions')
            ->where('school_id', $tenant->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        // Tenants that predate subscription management are grandfathered in.
        if (! $subscription) {
            return $next($request);
        }

        $today = now()->toDateString();
        $isCurrent = $subscription->status === 'active'
            && $subscription->starts_at <= $today
            && $subscription->ends_at >= $today;

        if ($isCurrent) {
            return $next($request);
        }

        return response()->view('tenant.subscription-required', [
            'subscriptionStatus' => $subscription->status,
            'subscriptionEndsAt' => $subscription->ends_at,
        ], 402);
    }
}

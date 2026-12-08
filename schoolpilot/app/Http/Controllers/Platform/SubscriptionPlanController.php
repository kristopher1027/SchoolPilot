<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionPlanController extends Controller
{
    public function index(): View
    {
        $plans = DB::connection('central_sqlite')->table('subscription_plans')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('platform.subscription-plans.index', compact('plans'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManagement();

        $validated = $this->validatedPlan($request);
        DB::connection('central_sqlite')->table('subscription_plans')->insert([
            ...$validated,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('platform.subscription-plans.index')
            ->with('status', 'Subscription plan created successfully.');
    }

    public function update(Request $request, int $plan): RedirectResponse
    {
        $this->authorizeManagement();

        $validated = $this->validatedPlan($request, $plan);
        $updated = DB::connection('central_sqlite')->table('subscription_plans')
            ->where('id', $plan)
            ->update([...$validated, 'updated_at' => now()]);

        abort_if($updated !== 1, 404);

        return redirect()->route('platform.subscription-plans.index')
            ->with('status', 'Subscription plan updated successfully.');
    }

    public function toggle(int $plan): RedirectResponse
    {
        $this->authorizeManagement();

        $record = DB::connection('central_sqlite')->table('subscription_plans')->where('id', $plan)->first();
        abort_unless($record, 404);

        DB::connection('central_sqlite')->table('subscription_plans')->where('id', $plan)->update([
            'is_active' => ! (bool) $record->is_active,
            'updated_at' => now(),
        ]);

        return redirect()->route('platform.subscription-plans.index')
            ->with('status', $record->is_active ? 'Subscription plan deactivated.' : 'Subscription plan activated.');
    }

    private function validatedPlan(Request $request, ?int $planId = null): array
    {
        $validated = $request->validate([
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('central_sqlite.subscription_plans', 'code')->ignore($planId),
            ],
            'name' => ['required', 'string', 'max:80'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'required_unless:is_custom_pricing,1'],
            'billing_cycle' => ['required', Rule::in(['annual'])],
            'student_limit' => ['nullable', 'integer', 'min:1'],
            'database_quota_mb' => ['nullable', 'integer', 'min:1'],
            'file_storage_quota_mb' => ['nullable', 'integer', 'min:1'],
            'is_custom_pricing' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        $customPricing = (bool) ($validated['is_custom_pricing'] ?? false);
        if ($customPricing) {
            $validated['amount'] = null;
        } elseif ($validated['amount'] === null) {
            abort(422, 'A fixed-price plan must have an amount.');
        }

        $validated['currency'] = 'NGN';
        $validated['is_custom_pricing'] = $customPricing;
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);

        return $validated;
    }

    private function authorizeManagement(): void
    {
        abort_unless(Auth::guard('platform')->user()?->role === 'developer', 403);
    }
}

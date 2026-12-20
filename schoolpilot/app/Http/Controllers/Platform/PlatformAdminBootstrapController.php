<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Platform\PlatformAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PlatformAdminBootstrapController extends Controller
{
    public function create(): View
    {
        abort_unless($this->bootstrapIsAvailable(), 404);

        return view('platform.auth.bootstrap');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->bootstrapIsAvailable(), 404);

        $validated = $request->validate([
            'bootstrap_token' => ['required', 'string', 'max:256'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:14', 'confirmed'],
        ]);

        $expectedToken = (string) config('services.platform_admin_bootstrap.token');

        if ($expectedToken === '' || ! hash_equals($expectedToken, $validated['bootstrap_token'])) {
            return back()
                ->withErrors(['bootstrap_token' => 'The setup key is invalid.'])
                ->withInput($request->except(['bootstrap_token', 'password', 'password_confirmation']));
        }

        $created = DB::connection('central_sqlite')->transaction(function () use ($validated): bool {
            $admins = DB::connection('central_sqlite')->table('platform_admins');

            // The central transaction and locked re-check make bootstrap one-time,
            // even if two valid setup requests arrive close together.
            if ($admins->lockForUpdate()->exists()) {
                return false;
            }

            PlatformAdmin::query()->create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'role' => 'developer',
            ]);

            return true;
        });

        abort_unless($created, 404);

        return redirect()
            ->route('platform.login')
            ->with('status', 'Your Platform Admin account has been created. Sign in to continue.');
    }

    private function bootstrapIsAvailable(): bool
    {
        $token = (string) config('services.platform_admin_bootstrap.token');

        return strlen($token) >= 32
            && Schema::connection('central_sqlite')->hasTable('platform_admins')
            && ! DB::connection('central_sqlite')->table('platform_admins')->exists();
    }
}

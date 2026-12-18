<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class FirstLoginPasswordController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        if (! $request->user('school')?->must_change_password) {
            return redirect('/school/' . $request->route('school') . '/dashboard');
        }

        return view('tenant.auth.change-first-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {\n                if (Hash::check($value, $request->user('school')->password)) {\n                    $fail('Your new password must be different from the temporary password.');\n                }\n            }],
        ]);

        $user = $request->user('school');
        $user->password = $validated['password'];
        $user->must_change_password = false;
        $user->save();

        $request->session()->regenerate();

        return redirect('/school/' . $request->route('school') . '/dashboard')
            ->with('success', 'Your password has been changed successfully.');
    }
}

<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Platform\SchoolRegistrationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SchoolRegistrationController extends Controller
{
    public function create(): View
    {
        return view('school-registration.create');
    }

    public function store(Request $request): RedirectResponse
    {
        // A lightweight honeypot rejects automated submissions without
        // revealing the anti-spam check to the visitor.
        if ($request->filled('website')) {
            return redirect()->route('school-registration.create')
                ->with('status', 'Your registration request has been received.');
        }

        $validated = $request->validate([
            'school_name' => ['required', 'string', 'min:2', 'max:150'],
            'school_slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'school_type' => ['required', 'in:nursery_primary,secondary,combined,other'],
            'contact_name' => ['required', 'string', 'min:2', 'max:150'],
            'contact_email' => ['required', 'email', 'max:180'],
            'contact_phone' => ['required', 'string', 'min:7', 'max:40'],
            'school_address' => ['nullable', 'string', 'max:500'],
        ]);

        $validated['contact_email'] = strtolower(trim($validated['contact_email']));

        $slugAlreadyUsed = DB::connection('central_sqlite')
            ->table('tenants')
            ->where('data->slug', $validated['school_slug'])
            ->exists();

        $requestAlreadyExists = SchoolRegistrationRequest::query()
            ->where('school_slug', $validated['school_slug'])
            ->exists();

        if ($slugAlreadyUsed || $requestAlreadyExists) {
            return back()
                ->withErrors(['school_slug' => 'That school URL is unavailable. Please choose another.'])
                ->withInput();
        }

        SchoolRegistrationRequest::query()->create([
            ...$validated,
            'status' => 'pending',
        ]);

        return redirect()->route('school-registration.create')
            ->with('status', 'Your school registration request has been received. Our team will contact you about the next step.');
    }
}

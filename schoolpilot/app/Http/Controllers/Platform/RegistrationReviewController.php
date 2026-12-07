<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Platform\SchoolRegistrationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegistrationReviewController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'approved', 'rejected', 'all'], true), 404);

        $registrations = SchoolRegistrationRequest::query()
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('platform.registrations.index', compact('registrations', 'status'));
    }

    public function approve(Request $request, SchoolRegistrationRequest $registration): RedirectResponse
    {
        $this->authorizeReview();
        $validated = $request->validate([
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::connection('central_sqlite')->transaction(function () use ($registration, $validated): void {
            $locked = SchoolRegistrationRequest::query()
                ->whereKey($registration->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($locked->status === 'pending', 409, 'Only pending registrations can be approved.');

            $locked->forceFill([
                'status' => 'approved',
                'review_notes' => $validated['review_notes'] ?? null,
                'reviewed_by' => Auth::guard('platform')->id(),
                'reviewed_at' => now(),
            ])->save();
        });

        return redirect()->route('platform.registrations.index')
            ->with('status', 'Registration approved. School provisioning is the next step.');
    }

    public function reject(Request $request, SchoolRegistrationRequest $registration): RedirectResponse
    {
        $this->authorizeReview();
        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        DB::connection('central_sqlite')->transaction(function () use ($registration, $validated): void {
            $locked = SchoolRegistrationRequest::query()
                ->whereKey($registration->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($locked->status === 'pending', 409, 'Only pending registrations can be rejected.');

            $locked->forceFill([
                'status' => 'rejected',
                'review_notes' => $validated['review_notes'],
                'reviewed_by' => Auth::guard('platform')->id(),
                'reviewed_at' => now(),
            ])->save();
        });

        return redirect()->route('platform.registrations.index')
            ->with('status', 'Registration rejected.');
    }

    private function authorizeReview(): void
    {
        abort_unless(Auth::guard('platform')->user()?->role === 'developer', 403);
    }
}

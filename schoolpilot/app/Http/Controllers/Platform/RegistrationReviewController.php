<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Platform\SchoolRegistrationRequest;
use App\Models\Platform\Tenant;
use Illuminate\Console\Command;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegistrationReviewController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'approved', 'rejected', 'all'], true), 404);

        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) > 100, 404);

        $registrations = SchoolRegistrationRequest::query()
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($matches) use ($search): void {
                    foreach (['school_name', 'school_slug', 'contact_name', 'contact_email', 'contact_phone'] as $column) {
                        $matches->orWhere($column, 'like', '%' . $search . '%');
                    }
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('platform.registrations.index', compact('registrations', 'status', 'search'));
    }

    public function export(Request $request): StreamedResponse
    {
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'approved', 'rejected', 'all'], true), 404);

        $search = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($search) > 100, 404);

        $query = SchoolRegistrationRequest::query()
            ->when($status !== 'all', fn ($builder) => $builder->where('status', $status))
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($matches) use ($search): void {
                    foreach (['school_name', 'school_slug', 'contact_name', 'contact_email', 'contact_phone'] as $column) {
                        $matches->orWhere($column, 'like', '%' . $search . '%');
                    }
                });
            });

        $filename = 'schoolpilot-registrations-' . $status . '-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'School name', 'School slug', 'School type', 'Contact name',
                'Contact email', 'Contact phone', 'School address', 'Status',
                'Submitted at', 'Reviewed at', 'Review notes', 'Tenant ID', 'Provisioned at',
            ]);

            $query->orderByDesc('created_at')->orderByDesc('id')
                ->select([
                    'school_name', 'school_slug', 'school_type', 'contact_name',
                    'contact_email', 'contact_phone', 'school_address', 'status',
                    'created_at', 'reviewed_at', 'review_notes', 'tenant_id', 'provisioned_at',
                ])
                ->chunk(500, function ($registrations) use ($output): void {
                    foreach ($registrations as $registration) {
                        $values = [
                            $registration->school_name,
                            $registration->school_slug,
                            $registration->school_type,
                            $registration->contact_name,
                            $registration->contact_email,
                            $registration->contact_phone,
                            $registration->school_address ?? '',
                            $registration->status,
                            $registration->created_at,
                            $registration->reviewed_at ?? '',
                            $registration->review_notes ?? '',
                            $registration->tenant_id ?? '',
                            $registration->provisioned_at ?? '',
                        ];

                        fputcsv($output, array_map(function ($value) {
                            if (! is_string($value) || $value === '') {
                                return $value;
                            }

                            return in_array($value[0], ['=', '+', '@', '-', "\\t", "\\r"], true)
                                ? "'" . $value
                                : $value;
                        }, $values));
                    }
                });

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(SchoolRegistrationRequest $registration): View
    {
        return view('platform.registrations.show', compact('registration'));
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

        return $this->provisionApprovedRegistration($registration->fresh());
    }

    public function provision(Request $request, SchoolRegistrationRequest $registration): RedirectResponse
    {
        $this->authorizeReview();

        abort_unless($registration->status === 'approved', 409, 'Only approved registrations can be provisioned.');
        abort_if($registration->provisioned_at !== null, 409, 'This registration has already been provisioned.');

        return $this->provisionApprovedRegistration($registration);
    }

    private function provisionApprovedRegistration(SchoolRegistrationRequest $registration): RedirectResponse
    {
        abort_unless($registration->status === 'approved', 409, 'Only approved registrations can be provisioned.');
        abort_if($registration->provisioned_at !== null, 409, 'This registration has already been provisioned.');

        $exitCode = Artisan::call('school:create', [
            'name' => $registration->school_name,
            'slug' => $registration->school_slug,
            'email' => $registration->contact_email,
            '--activation-email' => true,
            '--contact-name' => $registration->contact_name,
            '--school-type' => $registration->school_type,
            '--contact-phone' => $registration->contact_phone,
            '--school-address' => $registration->school_address ?? '',
        ]);

        if ($exitCode !== Command::SUCCESS) {
            return redirect()->route('platform.registrations.index', ['status' => 'approved'])
                ->with('status', 'Registration is approved, but provisioning failed. Review the provisioning logs and retry.');
        }

        $tenant = Tenant::query()->where('data->slug', $registration->school_slug)->firstOrFail();

        $registration->forceFill([
            'tenant_id' => $tenant->id,
            'provisioned_at' => now(),
        ])->save();

        return redirect()->route('platform.registrations.index', ['status' => 'approved'])
            ->with('status', 'School provisioned. A secure 48-hour administrator activation link has been emailed to the registered contact address.');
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

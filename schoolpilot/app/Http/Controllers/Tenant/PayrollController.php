<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PayrollController extends Controller
{
    private const MANAGERS = ['school_admin', 'principal', 'bursar'];

    public function index(Request $request)
    {
        $filters = $request->validate([
            'year' => ['sometimes', 'integer', 'between:2020,2100'],
        ]);
        $selectedYear = (int) ($filters['year'] ?? now()->year);

        $components = DB::connection('tenant_sqlite')->table('salary_components')->orderBy('type')->orderBy('name')->get();
        $assignments = DB::connection('tenant_sqlite')->table('staff_salary_assignments as a')
            ->join('staff as s', 's.id', '=', 'a.staff_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->select('a.*', 's.staff_no', 'u.name as staff_name')
            ->orderBy('u.name')->get();
        $staff = Staff::on('tenant_sqlite')->with('user')->whereHas('user', fn ($q) => $q->where('is_active', true))->orderBy('staff_no')->get();
        $availableYears = DB::connection('tenant_sqlite')->table('payroll_periods')->select('year')->distinct()->orderByDesc('year')->pluck('year');
        $periods = DB::connection('tenant_sqlite')->table('payroll_periods')
            ->where('year', $selectedYear)
            ->orderByDesc('month')
            ->limit(24)
            ->get();
        $financialSummaries = $this->financialSummariesForYear($selectedYear)->get();

        return view('tenant.payroll.index', compact(
            'components', 'assignments', 'staff', 'periods',
            'availableYears', 'selectedYear', 'financialSummaries'
        ));
    }


    private function reconcilePayroll(object $payroll, $items): array
    {
        $itemCount = $items->count();
        $gross = round((float) $items->sum('gross_pay'), 2);
        $deductions = round((float) $items->sum('deductions_total'), 2);
        $net = round((float) $items->sum('net_pay'), 2);
        $checks = [
            'staff_count' => [
                'label' => 'Staff count',
                'expected' => (int) $payroll->staff_count,
                'actual' => $itemCount,
                'passed' => (int) $payroll->staff_count === $itemCount,
            ],
            'gross_total' => [
                'label' => 'Gross payroll total',
                'expected' => round((float) $payroll->gross_total, 2),
                'actual' => $gross,
                'passed' => abs(round((float) $payroll->gross_total, 2) - $gross) < 0.005,
            ],
            'deductions_total' => [
                'label' => 'Deductions total',
                'expected' => round((float) $payroll->deductions_total, 2),
                'actual' => $deductions,
                'passed' => abs(round((float) $payroll->deductions_total, 2) - $deductions) < 0.005,
            ],
            'net_total' => [
                'label' => 'Net payroll total',
                'expected' => round((float) $payroll->net_total, 2),
                'actual' => $net,
                'passed' => abs(round((float) $payroll->net_total, 2) - $net) < 0.005,
            ],
        ];

        $paymentReferenceValid = $payroll->status !== 'paid'
            || (is_string($payroll->payment_reference) && trim($payroll->payment_reference) !== '');
        $checks['payment_reference'] = [
            'label' => 'Payment reference',
            'expected' => $payroll->status === 'paid' ? 'Required for paid payroll' : 'Not required yet',
            'actual' => $payroll->payment_reference ?: 'Not recorded',
            'passed' => $paymentReferenceValid,
        ];

        return [
            'checks' => $checks,
            'passed' => collect($checks)->every(fn ($check) => $check['passed']),
            'matched_items' => $itemCount,
        ];
    }

    private function financialSummariesForYear(int $year)
    {
        return DB::connection('tenant_sqlite')->table('payroll_periods')
            ->where('year', $year)
            ->select('currency')
            ->selectRaw('COUNT(*) as period_count')
            ->selectRaw("SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_count")
            ->selectRaw("SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_count")
            ->selectRaw('SUM(staff_count) as staff_period_count')
            ->selectRaw('SUM(gross_total) as gross_total')
            ->selectRaw('SUM(deductions_total) as deductions_total')
            ->selectRaw('SUM(net_total) as net_total')
            ->groupBy('currency')
            ->orderBy('currency');
    }

    public function storeComponent(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:tenant_sqlite.salary_components,name'],
            'type' => ['required', Rule::in(['allowance', 'deduction'])],
            'calculation' => ['required', Rule::in(['fixed', 'percentage'])],
            'default_value' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);
        if ($data['calculation'] === 'percentage' && $data['default_value'] > 100) {
            return back()->withErrors(['default_value' => 'Percentage components cannot exceed 100%.'])->withInput();
        }
        $id = DB::connection('tenant_sqlite')->table('salary_components')->insertGetId($data + [
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit('payroll.component_created', 'salary_component', $id, null, $data, $request);

        return back()->with('success', 'Salary component created.');
    }

    public function storeAssignment(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'integer', 'exists:tenant_sqlite.staff,id'],
            'base_salary' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'effective_from' => ['required', 'date'],
            'component_ids' => ['sometimes', 'array'],
            'component_ids.*' => ['required', 'integer', 'distinct', 'exists:tenant_sqlite.salary_components,id'],
            'component_overrides' => ['sometimes', 'array'],
            'component_overrides.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ]);
        $start = Carbon::parse($data['effective_from'])->toDateString();
        if (! $this->isFirstDayOfMonth($start)) {
            return back()->withErrors([
                'effective_from' => 'Salary changes must take effect on the first day of a month. Mid-month salary changes are not supported by monthly payroll.',
            ])->withInput();
        }
        if (strtolower($data['currency']) !== $data['currency']) {
            return back()->withErrors(['currency' => 'Currency must use three uppercase ISO currency letters.'])->withInput();
        }
        $componentIds = array_map('intval', $data['component_ids'] ?? []);
        if (! $this->overridesMatchSelectedComponents($componentIds, array_keys($data['component_overrides'] ?? []))) {
            return back()->withErrors([
                'component_overrides' => 'Only selected salary components can have custom overrides.',
            ])->withInput();
        }

        $actor = Auth::guard('school')->user();
        $id = DB::connection('tenant_sqlite')->transaction(function () use ($data, $start, $actor, $request) {
            // Serialize salary changes for each staff member. Re-check all
            // eligibility and history constraints after acquiring this lock.
            $staff = DB::connection('tenant_sqlite')->table('staff as s')
                ->join('users as u', 'u.id', '=', 's.user_id')
                ->where('s.id', $data['staff_id'])
                ->where('u.is_active', true)
                ->select('s.id')
                ->lockForUpdate()
                ->first();
            abort_unless($staff, 422, 'Salary can only be assigned to an active staff member.');

            $future = DB::connection('tenant_sqlite')->table('staff_salary_assignments')->where('staff_id', $data['staff_id'])
                ->where('is_active', true)->whereDate('effective_from', '>=', $start)->exists();
            abort_if($future, 422, 'An active salary assignment already starts on or after this date. End or deactivate it first.');

            // A generated payroll is a historical snapshot. Re-check after
            // locking the staff member so concurrent salary changes serialize.
            abort_if(
                $this->hasGeneratedPayrollOnOrAfter((int) $data['staff_id'], $start),
                422,
                'This date overlaps a payroll period that already has generated items. Choose a date after the latest generated payroll period.'
            );

            DB::connection('tenant_sqlite')->table('staff_salary_assignments')->where('staff_id', $data['staff_id'])
                ->where('is_active', true)->whereDate('effective_from', '<', $start)
                ->where(function ($q) use ($start) {
                    $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start);
                })
                ->update(['effective_to' => Carbon::parse($start)->subDay()->toDateString(), 'updated_at' => now()]);

            $id = DB::connection('tenant_sqlite')->table('staff_salary_assignments')->insertGetId([
                'staff_id' => $data['staff_id'],
                'base_salary' => $data['base_salary'],
                'currency' => $data['currency'],
                'effective_from' => $start,
                'effective_to' => null,
                'is_active' => true,
                'created_by' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($data['component_ids'] ?? [] as $componentId) {
                $definition = DB::connection('tenant_sqlite')->table('salary_components')->where('id', $componentId)->where('is_active', true)->first();
                abort_unless($definition, 422, 'A selected salary component is inactive.');
                $override = $data['component_overrides'][$componentId] ?? null;
                if ($override !== null) {
                    abort_unless(
                        $this->isValidComponentValue($definition->calculation, (float) $override),
                        422,
                        'Percentage salary component overrides cannot exceed 100%.'
                    );
                }
                DB::connection('tenant_sqlite')->table('salary_assignment_components')->insert([
                    'salary_assignment_id' => $id,
                    'salary_component_id' => $componentId,
                    'amount_override' => $override,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->audit('payroll.salary_assigned', 'staff_salary_assignment', $id, null, [
                'staff_id' => $data['staff_id'], 'base_salary' => $data['base_salary'],
                'currency' => $data['currency'], 'effective_from' => $start,
            ], $request);

            return $id;
        });

        return back()->with('success', 'Staff salary assignment saved.');
    }

    public function storePeriod(Request $request)
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ]);
        if (strtoupper($data['currency']) !== $data['currency']) {
            return back()->withErrors(['currency' => 'Currency must use three uppercase ISO currency letters.'])->withInput();
        }
        $exists = DB::connection('tenant_sqlite')->table('payroll_periods')->where('year', $data['year'])->where('month', $data['month'])->where('currency', $data['currency'])->exists();
        if ($exists) {
            return back()->withErrors(['month' => 'A payroll period already exists for this month and currency.'])->withInput();
        }
        $id = DB::connection('tenant_sqlite')->table('payroll_periods')->insertGetId([
            'year' => $data['year'], 'month' => $data['month'], 'currency' => $data['currency'],
            'status' => 'draft', 'staff_count' => 0, 'gross_total' => 0, 'deductions_total' => 0, 'net_total' => 0,
            'created_by' => Auth::guard('school')->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit('payroll.period_created', 'payroll_period', $id, null, $data, $request);

        return redirect($this->schoolPath($request, '/payroll/'.$id))->with('success', 'Payroll period created. Generate the draft to calculate staff pay.');
    }

    public function exportAnnualReport(Request $request)
    {
        $filters = $request->validate([
            'year' => ['required', 'integer', 'between:2020,2100'],
        ]);
        $year = (int) $filters['year'];
        $periods = DB::connection('tenant_sqlite')->table('payroll_periods')
            ->where('year', $year)
            ->orderBy('currency')
            ->orderBy('month')
            ->get();

        $filename = sprintf('schoolpilot-payroll-annual-%04d.csv', $year);

        return response()->streamDownload(function () use ($periods) {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'Year', 'Month', 'Currency', 'Status', 'Staff count',
                'Gross payroll', 'Deductions', 'Net payroll', 'Payment reference',
                'Created at', 'Approved at', 'Paid at',
            ]);

            foreach ($periods as $period) {
                fputcsv($output, array_map(fn ($value) => $this->safeCsvValue($value), [
                    $period->year,
                    $period->month,
                    $period->currency,
                    $period->status,
                    $period->staff_count,
                    $period->gross_total,
                    $period->deductions_total,
                    $period->net_total,
                    $period->payment_reference,
                    $period->created_at,
                    $period->approved_at,
                    $period->paid_at,
                ]));
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(Request $request, int $period)
    {
        $payroll = DB::connection('tenant_sqlite')->table('payroll_periods')->where('id', $period)->first();
        abort_unless($payroll, 404);
        $items = DB::connection('tenant_sqlite')->table('payroll_items')->where('payroll_period_id', $period)->orderBy('staff_name')->get();
        $reconciliation = $this->reconcilePayroll($payroll, $items);
        $auditHistory = DB::connection('tenant_sqlite')->table('audit_logs as logs')
            ->leftJoin('users as users', 'users.id', '=', 'logs.user_id')
            ->where('logs.entity_type', 'payroll_period')
            ->where('logs.entity_id', $period)
            ->select('logs.action', 'logs.old_value', 'logs.new_value', 'logs.created_at', 'users.name as actor_name')
            ->orderByDesc('logs.id')
            ->limit(50)
            ->get();

        return view('tenant.payroll.show', compact('payroll', 'items', 'reconciliation', 'auditHistory'));
    }

    public function export(Request $request, int $period)
    {
        $payroll = DB::connection('tenant_sqlite')->table('payroll_periods')->where('id', $period)->first();
        abort_unless($payroll, 404);

        $items = DB::connection('tenant_sqlite')->table('payroll_items')
            ->where('payroll_period_id', $period)
            ->orderBy('staff_name')
            ->orderBy('staff_no')
            ->get();

        $this->audit('payroll.register_exported', 'payroll_period', $period, null, [
            'item_count' => $items->count(),
            'status' => $payroll->status,
        ], $request);

        $filename = sprintf(
            'schoolpilot-payroll-%04d-%02d-%s.csv',
            $payroll->year,
            $payroll->month,
            strtolower($payroll->currency)
        );

        return response()->streamDownload(function () use ($items, $payroll) {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'Staff number', 'Staff name', 'Currency', 'Basic salary',
                'Allowances', 'Deductions', 'Gross pay', 'Net pay',
            ]);

            foreach ($items as $item) {
                fputcsv($output, array_map(fn ($value) => $this->safeCsvValue($value), [
                    $item->staff_no,
                    $item->staff_name,
                    $payroll->currency,
                    $item->base_salary,
                    $item->allowances_total,
                    $item->deductions_total,
                    $item->gross_pay,
                    $item->net_pay,
                ]));
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function generate(Request $request, int $period)
    {
        $actor = Auth::guard('school')->user();
        DB::connection('tenant_sqlite')->transaction(function () use ($period, $actor, $request) {
            $payroll = DB::connection('tenant_sqlite')->table('payroll_periods')->where('id', $period)->lockForUpdate()->first();
            abort_unless($payroll, 404);
            abort_unless($payroll->status === 'draft', 422, 'Only draft payroll periods can be generated.');
            abort_if(DB::connection('tenant_sqlite')->table('payroll_items')->where('payroll_period_id', $period)->exists(), 422, 'This payroll already has generated items.');

            $periodStart = Carbon::createFromDate((int) $payroll->year, (int) $payroll->month, 1)->startOfMonth();
            $periodEnd = $periodStart->copy()->endOfMonth();

            // Use the same staff-first lock order as salary assignment changes.
            // Locking the roster rows before reading assignments gives this
            // payroll a stable staff/salary snapshot during generation.
            $activeStaffIds = DB::connection('tenant_sqlite')->table('staff as s')
                ->join('users as u', 'u.id', '=', 's.user_id')
                ->where('u.is_active', true)
                ->orderBy('s.id')
                ->lockForUpdate()
                ->pluck('s.id');

            $assignments = DB::connection('tenant_sqlite')->table('staff_salary_assignments as a')
                ->join('staff as s', 's.id', '=', 'a.staff_id')
                ->join('users as u', 'u.id', '=', 's.user_id')
                ->whereIn('s.id', $activeStaffIds)
                ->where('a.is_active', true)
                ->where('a.currency', $payroll->currency)
                ->whereDate('a.effective_from', '<=', $periodEnd->toDateString())
                ->where(function ($q) use ($periodStart) {
                    $q->whereNull('a.effective_to')->orWhereDate('a.effective_to', '>=', $periodStart->toDateString());
                })
                ->where('u.is_active', true)
                ->select('a.*', 's.id as staff_id', 's.staff_no', 'u.name as staff_name')
                ->orderBy('s.id')
                ->orderBy('a.effective_from')
                ->get();

            // The schema should prevent overlapping active assignments, but
            // fail safely rather than generating duplicate pay for one person
            // if legacy or manually edited data violates that invariant.
            abort_if(
                $assignments->pluck('staff_id')->duplicates()->isNotEmpty(),
                422,
                'More than one active salary assignment matches a staff member for this payroll month. Resolve the salary history before generating payroll.'
            );

            abort_if($assignments->isEmpty(), 422, 'No active salary assignments match this payroll month and currency.');
            $grossTotal = 0.0;
            $deductionsTotal = 0.0;
            $netTotal = 0.0;

            foreach ($assignments as $assignment) {
                $base = round((float) $assignment->base_salary, 2);
                $allowances = 0.0;
                $deductions = 0.0;
                $breakdown = ['base_salary' => $base, 'allowances' => [], 'deductions' => []];

                $components = DB::connection('tenant_sqlite')->table('salary_assignment_components as ac')
                    ->join('salary_components as sc', 'sc.id', '=', 'ac.salary_component_id')
                    ->where('ac.salary_assignment_id', $assignment->id)
                    ->where('sc.is_active', true)
                    ->select('sc.name', 'sc.type', 'sc.calculation', 'sc.default_value', 'ac.amount_override')
                    ->get();

                foreach ($components as $component) {
                    $value = $component->amount_override !== null ? (float) $component->amount_override : (float) $component->default_value;
                    $amount = $this->componentAmount($base, $component->calculation, $value);
                    if ($component->type === 'allowance') {
                        $allowances += $amount;
                        $breakdown['allowances'][] = ['name' => $component->name, 'amount' => $amount];
                    } else {
                        $deductions += $amount;
                        $breakdown['deductions'][] = ['name' => $component->name, 'amount' => $amount];
                    }
                }

                $gross = round($base + $allowances, 2);
                $deductions = round($deductions, 2);
                abort_if($deductions > $gross, 422, 'Deductions exceed gross pay for '.$assignment->staff_name.'. Review the salary components.');
                $net = round($gross - $deductions, 2);

                DB::connection('tenant_sqlite')->table('payroll_items')->insert([
                    'payroll_period_id' => $period,
                    'staff_id' => $assignment->staff_id,
                    'salary_assignment_id' => $assignment->id,
                    'staff_name' => $assignment->staff_name,
                    'staff_no' => $assignment->staff_no,
                    'base_salary' => $base,
                    'allowances_total' => round($allowances, 2),
                    'deductions_total' => $deductions,
                    'gross_pay' => $gross,
                    'net_pay' => $net,
                    'breakdown' => json_encode($breakdown),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $grossTotal += $gross;
                $deductionsTotal += $deductions;
                $netTotal += $net;
            }

            DB::connection('tenant_sqlite')->table('payroll_periods')->where('id', $period)->update([
                'staff_count' => $assignments->count(),
                'gross_total' => round($grossTotal, 2),
                'deductions_total' => round($deductionsTotal, 2),
                'net_total' => round($netTotal, 2),
                'updated_at' => now(),
            ]);
            $this->audit('payroll.draft_generated', 'payroll_period', $period, null, [
                'staff_count' => $assignments->count(), 'gross_total' => round($grossTotal, 2),
                'deductions_total' => round($deductionsTotal, 2), 'net_total' => round($netTotal, 2),
            ], $request);
        });

        return redirect($this->schoolPath($request, '/payroll/'.$period))->with('success', 'Payroll draft generated.');
    }

    public function approve(Request $request, int $period)
    {
        $actor = Auth::guard('school')->user();
        DB::connection('tenant_sqlite')->transaction(function () use ($period, $actor, $request) {
            $payroll = DB::connection('tenant_sqlite')->table('payroll_periods')->where('id', $period)->lockForUpdate()->first();
            abort_unless($payroll, 404);
            abort_unless($payroll->status === 'draft' && $payroll->staff_count > 0, 422, 'Generate a non-empty draft before approval.');
            abort_unless(
                $this->canApprovePayroll($payroll, (int) $actor->id),
                403,
                'The person who created this payroll cannot approve it. Another authorized manager must review it.'
            );

            $totals = DB::connection('tenant_sqlite')->table('payroll_items')
                ->where('payroll_period_id', $period)
                ->selectRaw('COUNT(*) as item_count, COALESCE(SUM(gross_pay), 0) as gross_total, COALESCE(SUM(deductions_total), 0) as deductions_total, COALESCE(SUM(net_pay), 0) as net_total')
                ->first();

            abort_unless(
                $this->payrollTotalsMatch($payroll, $totals),
                422,
                'Payroll items or totals do not match the draft summary. Review the draft before approval.'
            );

            DB::connection('tenant_sqlite')->table('payroll_periods')->where('id', $period)->update([
                'status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit('payroll.approved', 'payroll_period', $period, ['status' => 'draft'], ['status' => 'approved'], $request);
        });

        return back()->with('success', 'Payroll approved.');
    }

    public function markPaid(Request $request, int $period)
    {
        $data = $request->validate(['payment_reference' => ['required', 'string', 'max:150']]);
        $actor = Auth::guard('school')->user();
        DB::connection('tenant_sqlite')->transaction(function () use ($period, $data, $actor, $request) {
            $payroll = DB::connection('tenant_sqlite')->table('payroll_periods')->where('id', $period)->lockForUpdate()->first();
            abort_unless($payroll, 404);
            abort_unless($payroll->status === 'approved', 422, 'Only approved payroll can be marked as paid.');
            abort_unless(
                $this->canMarkPayrollPaid($payroll, (int) $actor->id),
                403,
                'The person who approved this payroll cannot also mark it as paid. Another authorized manager must record the payment.'
            );
            DB::connection('tenant_sqlite')->table('payroll_periods')->where('id', $period)->update([
                'status' => 'paid', 'paid_by' => $actor->id, 'paid_at' => now(),
                'payment_reference' => $data['payment_reference'], 'updated_at' => now(),
            ]);
            $this->audit('payroll.marked_paid', 'payroll_period', $period, ['status' => 'approved'], [
                'status' => 'paid', 'payment_reference' => $data['payment_reference'],
            ], $request);
        });

        return back()->with('success', 'Payroll marked as paid. Record the actual bank transfer through your finance process; this action does not initiate a payment.');
    }

    public function payslips()
    {
        $staff = Staff::on('tenant_sqlite')->where('user_id', Auth::guard('school')->id())->firstOrFail();
        $items = DB::connection('tenant_sqlite')->table('payroll_items as pi')
            ->join('payroll_periods as pp', 'pp.id', '=', 'pi.payroll_period_id')
            ->where('pi.staff_id', $staff->id)
            ->whereIn('pp.status', ['approved', 'paid'])
            ->select('pi.*', 'pp.year', 'pp.month', 'pp.currency', 'pp.status as payroll_status', 'pp.paid_at')
            ->orderByDesc('pp.year')->orderByDesc('pp.month')->limit(36)->get();

        return view('tenant.payroll.payslips', compact('items'));
    }

    public function payslip(Request $request, int $item)
    {
        $staff = Staff::on('tenant_sqlite')->where('user_id', Auth::guard('school')->id())->firstOrFail();
        $payslip = DB::connection('tenant_sqlite')->table('payroll_items as pi')
            ->join('payroll_periods as pp', 'pp.id', '=', 'pi.payroll_period_id')
            ->where('pi.id', $item)->where('pi.staff_id', $staff->id)
            ->whereIn('pp.status', ['approved', 'paid'])
            ->select('pi.*', 'pp.year', 'pp.month', 'pp.currency', 'pp.status as payroll_status', 'pp.paid_at', 'pp.payment_reference')
            ->first();
        abort_unless($payslip, 404);

        $schoolSettings = DB::connection('tenant_sqlite')->table('settings')->pluck('value', 'key');
        $schoolLogoUrl = $schoolSettings->get('logo_path')
            ? Storage::disk('public')->url($schoolSettings->get('logo_path'))
            : null;

        return view('tenant.payroll.payslip', compact('payslip', 'schoolSettings', 'schoolLogoUrl'));
    }

    private function safeCsvValue(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[=+@\\-\\t\\r]/', $value) ? "'" . $value : $value;
    }

    private function isFirstDayOfMonth(string $date): bool
    {
        return Carbon::parse($date)->day === 1;
    }

    private function hasGeneratedPayrollOnOrAfter(int $staffId, string $effectiveFrom): bool
    {
        return DB::connection('tenant_sqlite')->table('payroll_items as pi')
            ->join('payroll_periods as pp', 'pp.id', '=', 'pi.payroll_period_id')
            ->where('pi.staff_id', $staffId)
            ->select('pp.year', 'pp.month')
            ->get()
            ->contains(function ($period) use ($effectiveFrom) {
                $periodEnd = Carbon::createFromDate(
                    (int) $period->year,
                    (int) $period->month,
                    1
                )->endOfMonth()->toDateString();

                return $periodEnd >= $effectiveFrom;
            });
    }

    private function overridesMatchSelectedComponents(array $componentIds, array $overrideIds): bool
    {
        $selected = array_map('intval', $componentIds);
        foreach ($overrideIds as $overrideId) {
            if (! in_array((int) $overrideId, $selected, true)) {
                return false;
            }
        }

        return true;
    }

    private function isValidComponentValue(string $calculation, float $value): bool
    {
        return $calculation !== 'percentage' || $value <= 100;
    }

    private function componentAmount(float $base, string $calculation, float $value): float
    {
        return round($calculation === 'percentage' ? $base * $value / 100 : $value, 2);
    }

    private function canApprovePayroll(object $payroll, int $actorId): bool
    {
        return $payroll->created_by === null || (int) $payroll->created_by !== $actorId;
    }

    private function canMarkPayrollPaid(object $payroll, int $actorId): bool
    {
        return $payroll->approved_by === null || (int) $payroll->approved_by !== $actorId;
    }

    private function payrollTotalsMatch(object $payroll, object $totals): bool
    {
        return (int) $totals->item_count === (int) $payroll->staff_count
            && round((float) $totals->gross_total, 2) === round((float) $payroll->gross_total, 2)
            && round((float) $totals->deductions_total, 2) === round((float) $payroll->deductions_total, 2)
            && round((float) $totals->net_total, 2) === round((float) $payroll->net_total, 2);
    }

    private function audit(string $action, string $entity, int $id, mixed $old, mixed $new, Request $request): void
    {
        DB::connection('tenant_sqlite')->table('audit_logs')->insert([
            'user_id' => Auth::guard('school')->id(),
            'action' => $action,
            'entity_type' => $entity,
            'entity_id' => $id,
            'old_value' => $old === null ? null : json_encode($old),
            'new_value' => $new === null ? null : json_encode($new),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function schoolPath(Request $request, string $path): string
    {
        return '/school/'.$request->route('school').$path;
    }
}

<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\AcademicSession;
use App\Models\Tenant\FeeItem;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\Payment;
use App\Models\Tenant\SchoolClass;
use App\Models\Tenant\Staff;
use App\Models\Tenant\Section;
use App\Models\Tenant\Student;
use App\Models\Tenant\Term;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FeeController extends Controller
{
    public function index()
    {
        $invoices = Invoice::with(['student', 'term', 'academicSession'])
            ->latest()->paginate(20);
        $feeItems = FeeItem::with(['academicSession', 'term', 'schoolClass', 'section'])
            ->latest()->get();
        $summary = [
            'invoiced' => round((float) Invoice::sum('total_amount'), 2),
            'collected' => round((float) Invoice::sum('amount_paid'), 2),
            'outstanding' => round((float) Invoice::sum('balance'), 2),
            'expenses_paid' => round((float) DB::connection('tenant_sqlite')->table('school_expenses')->where('status', 'paid')->sum('amount'), 2),
            'expenses_unpaid' => round((float) DB::connection('tenant_sqlite')->table('school_expenses')->where('status', 'unpaid')->sum('amount'), 2),
            'net_cash_position' => round(
                (float) Invoice::sum('amount_paid')
                - (float) DB::connection('tenant_sqlite')->table('school_expenses')->where('status', 'paid')->sum('amount'),
                2
            ),
            'pending_refunds' => round((float) DB::connection('tenant_sqlite')->table('payment_refunds')->where('status', 'pending')->sum('amount'), 2),
            'overdue_balance' => round((float) Invoice::whereNotNull('due_date')
                ->whereDate('due_date', '<', today())
                ->where('balance', '>', 0)
                ->where('status', '!=', 'paid')
                ->sum('balance'), 2),
        ];

        $monthlyCollections = DB::connection('tenant_sqlite')->table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->leftJoinSub(
                DB::connection('tenant_sqlite')->table('payment_refunds')
                    ->select('payment_id')
                    ->selectRaw('SUM(amount) as refunded_amount')
                    ->whereIn('status', ['approved', 'settled'])
                    ->groupBy('payment_id'),
                'refund_totals',
                fn ($join) => $join->on('refund_totals.payment_id', '=', 'p.id')
            )
            ->where('p.paid_at', '>=', now()->subMonths(5)->startOfMonth())
            ->selectRaw("strftime('%Y-%m', p.paid_at) as month_key")
            ->selectRaw('SUM(MAX(0, p.amount - COALESCE(refund_totals.refunded_amount, 0))) as collected')
            ->groupBy('month_key')
            ->orderBy('month_key')
            ->get()
            ->keyBy('month_key');

        $monthlyExpenses = DB::connection('tenant_sqlite')->table('school_expenses')
            ->where('status', 'paid')
            ->where('paid_at', '>=', now()->subMonths(5)->startOfMonth()->toDateString())
            ->selectRaw("strftime('%Y-%m', paid_at) as month_key")
            ->selectRaw('SUM(amount) as spent')
            ->groupBy('month_key')
            ->get()
            ->keyBy('month_key');

        $monthlyFinance = collect(range(5, 0))->map(function (int $monthsAgo) use ($monthlyCollections, $monthlyExpenses) {
            $date = now()->startOfMonth()->subMonths($monthsAgo);
            $key = $date->format('Y-m');

            return [
                'month' => $date->format('M Y'),
                'collected' => round((float) ($monthlyCollections->get($key)->collected ?? 0), 2),
                'spent' => round((float) ($monthlyExpenses->get($key)->spent ?? 0), 2),
            ];
        });

        return view('tenant.fees.index', compact('invoices', 'feeItems', 'summary', 'monthlyFinance'));
    }

    public function reconciliation(Request $request)
    {
        $filters = $this->validatedReconciliationFilters($request);
        $paymentsQuery = $this->reconciliationQuery($filters);
        $summary = [
            'count' => (clone $paymentsQuery)->count(),
            'collected' => round((float) (clone $paymentsQuery)->sum(DB::raw('MAX(0, p.amount - COALESCE(refund_totals.refunded_amount, 0))')), 2),
        ];
        $byMethod = (clone $paymentsQuery)
            ->select('p.method')
            ->selectRaw('COUNT(p.id) as payment_count, SUM(MAX(0, p.amount - COALESCE(refund_totals.refunded_amount, 0))) as amount_total')
            ->groupBy('p.method')
            ->orderBy('p.method')
            ->get();
        $payments = $paymentsQuery
            ->select([
                'p.id', 'p.amount', 'p.method', 'p.reference', 'p.receipt_no', 'p.paid_at',
                'i.id as invoice_id', 's.admission_no', 's.first_name', 's.last_name',
            ])
            ->selectRaw('COALESCE(refund_totals.refunded_amount, 0) as refunded_amount, MAX(0, p.amount - COALESCE(refund_totals.refunded_amount, 0)) as net_amount')
            ->orderByDesc('p.paid_at')
            ->orderByDesc('p.id')
            ->paginate(25)
            ->withQueryString();

        return view('tenant.fees.reconciliation', compact('filters', 'summary', 'byMethod', 'payments'));
    }

    public function exportReconciliation(Request $request): StreamedResponse
    {
        $filters = $this->validatedReconciliationFilters($request);
        $payments = $this->reconciliationQuery($filters)
            ->join('academic_sessions as a', 'a.id', '=', 'i.academic_session_id')
            ->join('terms as t', 't.id', '=', 'i.term_id')
            ->select([
                'p.paid_at', 'p.receipt_no', 'p.reference', 'p.method', 'p.amount',
                's.admission_no', 's.first_name', 's.last_name', 'i.id as invoice_id',
                'a.name as session_name', 't.name as term_name',
            ])
            ->selectRaw('COALESCE(refund_totals.refunded_amount, 0) as refunded_amount, MAX(0, p.amount - COALESCE(refund_totals.refunded_amount, 0)) as net_amount')
            ->orderBy('p.paid_at')
            ->orderBy('p.id')
            ->get();

        $this->audit('fee_reconciliation.exported', 'fee_reconciliation', 0, null, $filters);
        $filename = 'schoolpilot-fee-reconciliation-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($payments) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Paid at', 'Receipt number', 'Payment reference', 'Method', 'Gross amount (NGN)', 'Refunded amount (NGN)', 'Net collected (NGN)', 'Admission number', 'Student', 'Invoice ID', 'Academic session', 'Term']);
            foreach ($payments as $payment) {
                $values = [
                    $payment->paid_at,
                    $payment->receipt_no,
                    $payment->reference,
                    $payment->method,
                    $payment->amount,
                    $payment->refunded_amount,
                    $payment->net_amount,
                    $payment->admission_no,
                    trim($payment->first_name . ' ' . $payment->last_name),
                    $payment->invoice_id,
                    $payment->session_name,
                    $payment->term_name,
                ];
                fputcsv($output, array_map(fn ($value) => $this->safeCsvValue($value), $values));
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function moneyAmountRules(): array
    {
        return ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999'];
    }

    private function validatedReconciliationFilters(Request $request): array
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'method' => ['nullable', Rule::in(['cash', 'transfer', 'paystack', 'flutterwave'])],
        ]);

        return array_merge(['from' => null, 'to' => null, 'method' => null], $filters);
    }

    private function reconciliationQuery(array $filters)
    {
        $approvedRefundTotals = DB::connection('tenant_sqlite')->table('payment_refunds')
            ->select('payment_id')
            ->selectRaw('SUM(amount) as refunded_amount')
            ->whereIn('status', ['approved', 'settled'])
            ->groupBy('payment_id');

        return DB::connection('tenant_sqlite')->table('payments as p')
            ->leftJoinSub($approvedRefundTotals, 'refund_totals', function ($join) {
                $join->on('refund_totals.payment_id', '=', 'p.id');
            })
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->join('students as s', 's.id', '=', 'i.student_id')
            ->when($filters['from'], fn ($query) => $query->whereDate('p.paid_at', '>=', $filters['from']))
            ->when($filters['to'], fn ($query) => $query->whereDate('p.paid_at', '<=', $filters['to']))
            ->when($filters['method'], fn ($query) => $query->where('p.method', $filters['method']));
    }

    private function safeCsvValue(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[\\s]*[=+@\\-]/', $value) ? "'" . $value : $value;
    }

    public function invoiceAging()
    {
        $today = today()->toDateString();
        $daysOverdue = 'CAST(julianday(?) - julianday(i.due_date) AS INTEGER)';
        $bucket = "CASE
            WHEN {$daysOverdue} BETWEEN 1 AND 30 THEN '1-30 days'
            WHEN {$daysOverdue} BETWEEN 31 AND 60 THEN '31-60 days'
            WHEN {$daysOverdue} BETWEEN 61 AND 90 THEN '61-90 days'
            ELSE 'Over 90 days'
        END";

        $baseQuery = DB::connection('tenant_sqlite')->table('invoices as i')
            ->join('students as s', 's.id', '=', 'i.student_id')
            ->whereNotNull('i.due_date')
            ->whereDate('i.due_date', '<', $today)
            ->where('i.balance', '>', 0)
            ->where('i.status', '!=', 'paid');

        $aging = (clone $baseQuery)
            ->selectRaw("{$bucket} as age_bucket, COUNT(i.id) as invoice_count, SUM(i.balance) as outstanding_total", [$today, $today, $today])
            ->groupBy('age_bucket')
            ->get()
            ->keyBy('age_bucket');

        $labels = ['1-30 days', '31-60 days', '61-90 days', 'Over 90 days'];
        $summary = collect($labels)->mapWithKeys(function ($label) use ($aging) {
            $row = $aging->get($label);

            return [$label => [
                'count' => (int) ($row->invoice_count ?? 0),
                'balance' => round((float) ($row->outstanding_total ?? 0), 2),
            ]];
        });
        $summary['total'] = [
            'count' => (int) (clone $baseQuery)->count(),
            'balance' => round((float) (clone $baseQuery)->sum('i.balance'), 2),
        ];

        $invoices = (clone $baseQuery)
            ->select([
                'i.id', 'i.due_date', 'i.balance', 'i.total_amount', 'i.amount_paid',
                's.first_name', 's.last_name', 's.admission_no',
            ])
            ->selectRaw("{$bucket} as age_bucket", [$today, $today, $today])
            ->orderBy('i.due_date')
            ->paginate(25)
            ->withQueryString();

        return view('tenant.fees.aging', compact('summary', 'invoices'));
    }

    public function overdueInvoices()
    {
        $overdueQuery = Invoice::with([
            'student.guardians' => fn ($query) => $query->wherePivot('is_primary', true),
            'academicSession',
            'term',
        ])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', today())
            ->where('balance', '>', 0)
            ->where('status', '!=', 'paid')
            ->orderBy('due_date');

        $summary = [
            'count' => (clone $overdueQuery)->count(),
            'balance' => round((float) (clone $overdueQuery)->sum('balance'), 2),
        ];
        $invoices = $overdueQuery->paginate(25)->withQueryString();

        return view('tenant.fees.overdue', compact('invoices', 'summary'));
    }

    public function createFeeItem()
    {
        $sessions = AcademicSession::orderByDesc('start_date')->get();
        $terms = Term::with('academicSession')->orderBy('start_date')->get();
        $classes = SchoolClass::with('section')->orderBy('name')->get();
        $sections = Section::orderBy('name')->get();

        return view('tenant.fees.create-item', compact('sessions', 'terms', 'classes', 'sections'));
    }

    public function storeFeeItem(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'amount' => $this->moneyAmountRules(),
            'academic_session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ]);

        $term = Term::findOrFail($data['term_id']);
        if ((int) $term->academic_session_id !== (int) $data['academic_session_id']) {
            throw ValidationException::withMessages(['term_id' => 'The selected term does not belong to the selected academic session.']);
        }

        $class = isset($data['class_id']) ? SchoolClass::findOrFail($data['class_id']) : null;
        if ($class && ! empty($data['section_id']) && (int) $class->section_id !== (int) $data['section_id']) {
            throw ValidationException::withMessages(['class_id' => 'The selected class does not belong to the selected section.']);
        }
        $sectionId = $class?->section_id ?? ($data['section_id'] ?? null);

        $item = DB::connection('tenant_sqlite')->transaction(function () use ($data, $class, $sectionId) {
            $item = FeeItem::create([
            'name' => $data['name'],
            'amount' => $data['amount'],
            'academic_session_id' => $data['academic_session_id'],
            'term_id' => $data['term_id'],
            'class_id' => $class?->id,
                'section_id' => $sectionId,
            ]);
            $this->audit('fee_item.created', 'fee_item', $item->id, null, $item->only(['name', 'amount', 'academic_session_id', 'term_id', 'class_id', 'section_id']));
            return $item;
        });

        return redirect($this->schoolPath($request, '/fees'))->with('success', 'Fee item created successfully.');
    }

    public function createInvoice()
    {
        $students = Student::with(['schoolClass', 'section'])
            ->where('status', 'active')->orderBy('last_name')->orderBy('first_name')->get();
        $sessions = AcademicSession::orderByDesc('start_date')->get();
        $terms = Term::with('academicSession')->orderBy('start_date')->get();
        $feeItems = FeeItem::with(['schoolClass', 'section', 'term'])->orderBy('name')->get();

        return view('tenant.fees.create-invoice', compact('students', 'sessions', 'terms', 'feeItems'));
    }

    /**
     * Fee items already invoiced to a student for the same session and term
     * must not be issued again on another invoice.
     */
    private function previouslyInvoicedFeeItemIds(int $studentId, int $sessionId, int $termId, array $feeItemIds): array
    {
        return DB::connection('tenant_sqlite')->table('invoice_items as ii')
            ->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->where('i.student_id', $studentId)
            ->where('i.academic_session_id', $sessionId)
            ->where('i.term_id', $termId)
            ->whereIn('ii.fee_item_id', $feeItemIds)
            ->distinct()
            ->pluck('ii.fee_item_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function storeInvoice(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'academic_session_id' => ['required', 'integer', 'exists:academic_sessions,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'fee_item_ids' => ['required', 'array', 'min:1'],
            'fee_item_ids.*' => ['required', 'integer', 'distinct', 'exists:fee_items,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        $student = Student::where('status', 'active')->findOrFail($data['student_id']);
        $term = Term::findOrFail($data['term_id']);
        if ((int) $term->academic_session_id !== (int) $data['academic_session_id']) {
            throw ValidationException::withMessages(['term_id' => 'The selected term does not belong to the selected academic session.']);
        }

        $items = FeeItem::whereIn('id', $data['fee_item_ids'])
            ->where('academic_session_id', $data['academic_session_id'])
            ->where('term_id', $data['term_id'])
            ->get();

        if ($items->count() !== count($data['fee_item_ids'])) {
            throw ValidationException::withMessages(['fee_item_ids' => 'One or more fee items do not belong to the selected session and term.']);
        }

        $alreadyInvoiced = $this->previouslyInvoicedFeeItemIds(
            (int) $student->id,
            (int) $data['academic_session_id'],
            (int) $data['term_id'],
            $items->pluck('id')->all()
        );
        if ($alreadyInvoiced !== []) {
            throw ValidationException::withMessages([
                'fee_item_ids' => 'These fee items have already been invoiced to this student for the selected term: ' . implode(', ', $alreadyInvoiced),
            ]);
        }

        foreach ($items as $item) {
            if ($item->class_id && (int) $item->class_id !== (int) $student->class_id) {
                throw ValidationException::withMessages(['fee_item_ids' => 'A selected fee item does not apply to this student’s class.']);
            }
            if ($item->section_id && (int) $item->section_id !== (int) $student->section_id) {
                throw ValidationException::withMessages(['fee_item_ids' => 'A selected fee item does not apply to this student’s section.']);
            }
        }

        $invoice = DB::connection('tenant_sqlite')->transaction(function () use ($data, $student, $items) {
            // Recheck inside the transaction to catch a concurrent invoice attempt.
            $duplicateIds = $this->previouslyInvoicedFeeItemIds(
                (int) $student->id,
                (int) $data['academic_session_id'],
                (int) $data['term_id'],
                $items->pluck('id')->all()
            );
            if ($duplicateIds !== []) {
                throw ValidationException::withMessages([
                    'fee_item_ids' => 'One or more selected fee items were invoiced while this request was being processed. Refresh and review the student’s invoices.',
                ]);
            }
            $total = round((float) $items->sum('amount'), 2);
            $invoice = Invoice::create([
                'student_id' => $student->id,
                'academic_session_id' => $data['academic_session_id'],
                'term_id' => $data['term_id'],
                'total_amount' => $total,
                'amount_paid' => 0,
                'balance' => $total,
                'status' => 'unpaid',
                'due_date' => $data['due_date'] ?? null,
            ]);

            foreach ($items as $item) {
                DB::connection('tenant_sqlite')->table('invoice_items')->insert([
                    'invoice_id' => $invoice->id,
                    'fee_item_id' => $item->id,
                    'amount' => $item->amount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->audit('invoice.created', 'invoice', $invoice->id, null, [
                'student_id' => $student->id,
                'total_amount' => $invoice->total_amount,
                'term_id' => $invoice->term_id,
            ]);
            return $invoice;
        });

        return redirect($this->schoolPath($request, '/fees/invoices/' . $invoice->id))
            ->with('success', 'Invoice issued successfully.');
    }

    public function showInvoice(Invoice $invoice)
    {
        $invoice->load(['student.schoolClass', 'student.section', 'academicSession', 'term', 'items.feeItem', 'payments']);
        $refunds = DB::connection('tenant_sqlite')->table('payment_refunds')
            ->whereIn('payment_id', $invoice->payments->pluck('id'))
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('payment_id');

        foreach ($invoice->payments as $payment) {
            $payment->refundRequests = $refunds->get($payment->id, collect());
        }

        return view('tenant.fees.show-invoice', compact('invoice'));
    }

    public function storePayment(Request $request, Invoice $invoice)
    {
        $data = $request->validate([
            'amount' => $this->moneyAmountRules(),
            'method' => ['required', Rule::in(['cash', 'transfer'])],
            'reference' => ['nullable', 'string', 'max:120', Rule::requiredIf(fn () => $request->input('method') === 'transfer'), Rule::unique('payments', 'reference')],
        ]);

        $payment = DB::connection('tenant_sqlite')->transaction(function () use ($data, $invoice) {
            $amount = round((float) $data['amount'], 2);

            // The conditional SQL update keeps the invoice totals and status
            // consistent even when two payment requests arrive together.
            if (! $this->applyInvoicePayment((int) $invoice->id, $amount)) {
                throw ValidationException::withMessages([
                    'amount' => 'The invoice is already paid or the payment exceeds its current outstanding balance.',
                ]);
            }

            $lockedInvoice = Invoice::findOrFail($invoice->id);
            $staffId = Staff::where('user_id', Auth::guard('school')->id())->value('id');
            $payment = Payment::create([
                'invoice_id' => $lockedInvoice->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'paid_at' => now(),
                'recorded_by' => $staffId,
                'receipt_no' => $this->receiptNumber(),
            ]);

            $this->audit('payment.recorded', 'payment', $payment->id, null, [
                'invoice_id' => $lockedInvoice->id,
                'amount' => $payment->amount,
                'method' => $payment->method,
                'receipt_no' => $payment->receipt_no,
            ]);
            return $payment;
        });

        return redirect($this->schoolPath($request, '/fees/receipts/' . $payment->id))
            ->with('success', 'Payment recorded. Receipt generated.');
    }

    public function requestRefund(Request $request, Payment $payment)
    {
        $data = $request->validate([
            'amount' => $this->moneyAmountRules(),
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $refund = DB::connection('tenant_sqlite')->transaction(function () use ($data, $payment) {
            $recorded = Payment::whereKey($payment->id)->firstOrFail();
            $reserved = $this->reservedRefundTotals((int) $recorded->id);
            $available = $this->refundableAmount(
                (float) $recorded->amount,
                $reserved['accepted'],
                $reserved['pending']
            );
            $amount = round((float) $data['amount'], 2);

            if ($amount > $available) {
                throw ValidationException::withMessages([
                    'amount' => 'The refund exceeds the payment amount remaining after pending and approved refunds.',
                ]);
            }

            $id = DB::connection('tenant_sqlite')->table('payment_refunds')->insertGetId([
                'payment_id' => $recorded->id,
                'amount' => $amount,
                'reason' => $data['reason'],
                'reference' => $data['reference'] ?? null,
                'status' => 'pending',
                'requested_by' => Auth::guard('school')->id(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit('payment.refund_requested', 'payment_refund', $id, null, [
                'payment_id' => $recorded->id,
                'amount' => $amount,
                'reason' => $data['reason'],
            ]);

            return DB::connection('tenant_sqlite')->table('payment_refunds')->find($id);
        });

        return redirect($this->schoolPath($request, '/fees/invoices/' . $payment->invoice_id))
            ->with('success', 'Refund request submitted for independent approval.');
    }

    public function approveRefund(Request $request, int $refund)
    {
        $approved = DB::connection('tenant_sqlite')->transaction(function () use ($refund) {
            $record = DB::connection('tenant_sqlite')->table('payment_refunds')->where('id', $refund)->first();

            if (! $record || $record->status !== 'pending') {
                throw ValidationException::withMessages([
                    'refund' => 'This refund request is no longer pending.',
                ]);
            }

            $actorId = (int) Auth::guard('school')->id();
            if (! $this->canReviewRefund((int) $record->requested_by, $actorId)) {
                abort(403, 'The person who requested a refund cannot approve it. Another authorized manager must review it.');
            }

            $payment = Payment::findOrFail($record->payment_id);
            $reserved = $this->reservedRefundTotals((int) $payment->id);
            if (round($reserved['accepted'] + (float) $record->amount, 2) > round((float) $payment->amount, 2)) {
                throw ValidationException::withMessages([
                    'refund' => 'The approved refund total would exceed the original payment amount.',
                ]);
            }

            $changed = DB::connection('tenant_sqlite')->table('payment_refunds')
                ->where('id', $record->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'approved',
                    'reviewed_by' => $actorId,
                    'reviewed_at' => now(),
                    'updated_at' => now(),
                ]);
            if ($changed !== 1) {
                throw ValidationException::withMessages([
                    'refund' => 'This refund request has already been reviewed.',
                ]);
            }

            $refundAmount = round((float) $record->amount, 2);

            // Reverse the payment atomically. Do not calculate new totals from
            // a previously-read invoice row: concurrent refunds could overwrite
            // each other's balance changes.
            if (! $this->applyInvoiceRefund((int) $payment->invoice_id, $refundAmount)) {
                throw ValidationException::withMessages([
                    'refund' => 'The invoice payment totals have changed. Review the invoice before approving this refund.',
                ]);
            }

            $this->audit('payment.refund_approved', 'payment_refund', (int) $record->id, [
                'status' => 'pending',
            ], [
                'status' => 'approved',
                'payment_id' => $payment->id,
                'amount' => (float) $record->amount,
                'reviewed_by' => $actorId,
            ]);

            return $payment;
        });

        return redirect($this->schoolPath($request, '/fees/invoices/' . $approved->invoice_id))
            ->with('success', 'Refund approved and invoice balance updated.');
    }

    public function rejectRefund(Request $request, int $refund)
    {
        $payment = DB::connection('tenant_sqlite')->transaction(function () use ($refund) {
            $record = DB::connection('tenant_sqlite')->table('payment_refunds')->where('id', $refund)->first();
            if (! $record || $record->status !== 'pending') {
                throw ValidationException::withMessages([
                    'refund' => 'This refund request is no longer pending.',
                ]);
            }

            $actorId = (int) Auth::guard('school')->id();
            if (! $this->canReviewRefund((int) $record->requested_by, $actorId)) {
                abort(403, 'The person who requested a refund cannot reject their own request.');
            }

            $changed = DB::connection('tenant_sqlite')->table('payment_refunds')
                ->where('id', $record->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => $actorId,
                    'reviewed_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($changed !== 1) {
                throw ValidationException::withMessages([
                    'refund' => 'This refund request has already been reviewed.',
                ]);
            }

            $this->audit('payment.refund_rejected', 'payment_refund', (int) $record->id, [
                'status' => 'pending',
            ], [
                'status' => 'rejected',
                'payment_id' => $record->payment_id,
                'reviewed_by' => $actorId,
            ]);

            return Payment::findOrFail($record->payment_id);
        });

        return redirect($this->schoolPath($request, '/fees/invoices/' . $payment->invoice_id))
            ->with('success', 'Refund request rejected.');
    }

    public function settleRefund(Request $request, int $refund)
    {
        $data = $request->validate([
            'settlement_method' => ['required', Rule::in(['cash', 'bank_transfer', 'other'])],
            'settlement_reference' => ['required', 'string', 'min:3', 'max:120', Rule::unique('payment_refunds', 'settlement_reference')],
        ]);

        $payment = DB::connection('tenant_sqlite')->transaction(function () use ($refund, $data) {
            $record = DB::connection('tenant_sqlite')->table('payment_refunds')->where('id', $refund)->first();
            if (! $record || $record->status !== 'approved' || $record->settled_at !== null) {
                throw ValidationException::withMessages([
                    'refund' => 'Only approved refunds that have not yet been settled can be marked as settled.',
                ]);
            }

            $actorId = (int) Auth::guard('school')->id();
            if (! $this->canSettleRefund((int) $record->requested_by, (int) $record->reviewed_by, $actorId)) {
                abort(403, 'The requester and approver cannot record settlement. A different authorized staff member must confirm the refund transfer.');
            }

            $changed = DB::connection('tenant_sqlite')->table('payment_refunds')
                ->where('id', $record->id)
                ->where('status', 'approved')
                ->whereNull('settled_at')
                ->update([
                    'status' => 'settled',
                    'settlement_method' => $data['settlement_method'],
                    'settlement_reference' => $data['settlement_reference'],
                    'settled_by' => $actorId,
                    'settled_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($changed !== 1) {
                throw ValidationException::withMessages([
                    'refund' => 'This refund was already settled or its status has changed.',
                ]);
            }

            $this->audit('payment.refund_settled', 'payment_refund', (int) $record->id, [
                'status' => 'approved',
            ], [
                'status' => 'settled',
                'payment_id' => $record->payment_id,
                'amount' => (float) $record->amount,
                'settlement_method' => $data['settlement_method'],
                'settlement_reference' => $data['settlement_reference'],
                'settled_by' => $actorId,
            ]);

            return Payment::findOrFail($record->payment_id);
        });

        return redirect($this->schoolPath($request, '/fees/invoices/' . $payment->invoice_id))
            ->with('success', 'Refund settlement recorded successfully.');
    }


    public function receipt(Payment $payment)
    {
        $payment->load(['invoice.student', 'invoice.academicSession', 'invoice.term']);

        return view('tenant.fees.receipt', compact('payment'));
    }

    /**
     * Refunds that have been approved or settled reduce the amount that can
     * ever be refunded. Pending requests also reserve capacity until reviewed.
     * Rejected requests do not reserve any of the original payment.
     */
    /**
     * Apply a payment without allowing the invoice to become overpaid.
     * Returns false when the current outstanding balance cannot cover it.
     */
    private function applyInvoicePayment(int $invoiceId, float $amount): bool
    {
        $sqlAmount = number_format(round($amount, 2), 2, '.', '');

        return DB::connection('tenant_sqlite')->table('invoices')
            ->where('id', $invoiceId)
            ->where('status', '!=', 'paid')
            ->where('balance', '>=', $sqlAmount)
            ->increment('amount_paid', (float) $sqlAmount, [
                'balance' => DB::raw("balance - {$sqlAmount}"),
                'status' => DB::raw("CASE WHEN balance - {$sqlAmount} <= 0 THEN 'paid' ELSE 'partial' END"),
                'updated_at' => now(),
            ]) === 1;
    }

    /**
     * Reverse a previously recorded payment while preserving
     * total_amount = amount_paid + balance.
     */
    private function applyInvoiceRefund(int $invoiceId, float $amount): bool
    {
        $sqlAmount = number_format(round($amount, 2), 2, '.', '');

        return DB::connection('tenant_sqlite')->table('invoices')
            ->where('id', $invoiceId)
            ->where('amount_paid', '>=', $sqlAmount)
            ->decrement('amount_paid', (float) $sqlAmount, [
                'balance' => DB::raw("balance + {$sqlAmount}"),
                'status' => DB::raw("CASE WHEN amount_paid - {$sqlAmount} <= 0 THEN 'unpaid' ELSE 'partial' END"),
                'updated_at' => now(),
            ]) === 1;
    }

    private function reservedRefundTotals(int $paymentId): array
    {
        $totals = DB::connection('tenant_sqlite')->table('payment_refunds')
            ->where('payment_id', $paymentId)
            ->selectRaw("\n                COALESCE(SUM(CASE WHEN status IN ('approved', 'settled') THEN amount ELSE 0 END), 0) as accepted_amount,\n                COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending_amount\n            ")
            ->first();

        return [
            'accepted' => round((float) ($totals->accepted_amount ?? 0), 2),
            'pending' => round((float) ($totals->pending_amount ?? 0), 2),
        ];
    }

    private function refundableAmount(float $paymentAmount, float $approvedRefunds, float $pendingRefunds): float
    {
        return max(0, round($paymentAmount - $approvedRefunds - $pendingRefunds, 2));
    }

    private function canSettleRefund(int $requesterId, int $reviewerId, int $actorId): bool
    {
        return $actorId !== $requesterId && $actorId !== $reviewerId;
    }

    private function canReviewRefund(int $requesterId, int $actorId): bool
    {
        return $requesterId !== $actorId;
    }

    private function receiptNumber(): string
    {
        do {
            $number = 'SP-' . now()->format('Ymd') . '-' . strtoupper(Str::random(8));
        } while (Payment::where('receipt_no', $number)->exists());

        return $number;
    }

    private function audit(string $action, string $type, int $id, ?array $old, ?array $new): void
    {
        DB::connection('tenant_sqlite')->table('audit_logs')->insert([
            'user_id' => Auth::guard('school')->id(),
            'action' => $action,
            'entity_type' => $type,
            'entity_id' => $id,
            'old_value' => $old ? json_encode($old) : null,
            'new_value' => $new ? json_encode($new) : null,
            'ip_address' => request()->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function schoolPath(Request $request, string $path): string
    {
        return '/school/' . $request->route('school') . $path;
    }
}

<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\AttendanceRecord;
use App\Models\Tenant\Announcement;
use Illuminate\Http\Request;
use App\Models\Tenant\Guardian;
use App\Models\Tenant\ResultApproval;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ParentPortalController extends Controller
{
    public function dashboard()
    {
        $user = Auth::guard('school')->user();
        abort_unless($user && $user->role === 'parent', 403);

        $guardian = Guardian::query()
            ->where('user_id', $user->id)
            ->with(['students' => fn ($query) => $query
                ->with(['section', 'schoolClass'])
                ->orderBy('last_name')
                ->orderBy('first_name')])
            ->firstOrFail();

        $tenant = DB::connection('tenant_sqlite');

        $announcements = Announcement::query()
            ->visibleTo($user)
            ->with('author:id,name')
            ->latest('published_at')
            ->paginate(10, ['*'], 'announcements_page')
            ->withQueryString();

        $announcementReads = $tenant->table('announcement_reads')
            ->where('user_id', $user->id)
            ->whereIn('announcement_id', $announcements->pluck('id'))
            ->pluck('read_at', 'announcement_id');

        $studentIds = $guardian->students->pluck('id');
        $notifications = $tenant->table('parent_notifications')
            ->where('user_id', $user->id)
            ->whereIn('student_id', $studentIds)
            ->latest()
            ->paginate(20);
        $unreadNotificationCount = $tenant->table('parent_notifications')
            ->where('user_id', $user->id)
            ->whereIn('student_id', $studentIds)
            ->whereNull('read_at')
            ->count();
        $rankedAttendance = $tenant->table('attendance_records')
            ->select('attendance_records.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY student_id ORDER BY date DESC, id DESC) AS attendance_rank')
            ->whereIn('student_id', $studentIds);

        $attendance = AttendanceRecord::on('tenant_sqlite')
            ->fromSub($rankedAttendance, 'attendance_records')
            ->where('attendance_rank', '<=', 5)
            ->orderBy('student_id')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id');

        $attendanceSummary = $tenant->table('attendance_records')
            ->whereIn('student_id', $studentIds)
            ->select('student_id', 'status')
            ->selectRaw('COUNT(*) as record_count')
            ->groupBy('student_id', 'status')
            ->get()
            ->groupBy('student_id');

        $classIds = $guardian->students->pluck('class_id')->filter()->unique()->values();
        $timetable = $tenant->table('timetable_entries')
            ->join('subjects', 'subjects.id', '=', 'timetable_entries.subject_id')
            ->join('staff', 'staff.id', '=', 'timetable_entries.staff_id')
            ->leftJoin('users as teachers', 'teachers.id', '=', 'staff.user_id')
            ->join('academic_sessions', 'academic_sessions.id', '=', 'timetable_entries.academic_session_id')
            ->join('terms', 'terms.id', '=', 'timetable_entries.term_id')
            ->whereIn('timetable_entries.class_id', $classIds)
            ->where('academic_sessions.is_current', true)
            ->where('terms.is_current', true)
            ->orderByRaw("CASE timetable_entries.day_of_week WHEN 'Monday' THEN 1 WHEN 'Tuesday' THEN 2 WHEN 'Wednesday' THEN 3 WHEN 'Thursday' THEN 4 WHEN 'Friday' THEN 5 WHEN 'Saturday' THEN 6 ELSE 7 END")
            ->orderBy('timetable_entries.start_time')
            ->get([
                'timetable_entries.class_id',
                'timetable_entries.day_of_week',
                'timetable_entries.start_time',
                'timetable_entries.end_time',
                'timetable_entries.room',
                'subjects.name as subject_name',
                'teachers.name as teacher_name',
                'academic_sessions.name as session_name',
                'terms.name as term_name',
            ])
            ->groupBy('class_id');

        $invoices = $tenant->table('invoices as invoices')
            ->join('academic_sessions', 'academic_sessions.id', '=', 'invoices.academic_session_id')
            ->join('terms', 'terms.id', '=', 'invoices.term_id')
            ->whereIn('invoices.student_id', $studentIds)
            ->orderByDesc('academic_sessions.start_date')
            ->orderByDesc('terms.start_date')
            ->orderByDesc('invoices.id')
            ->get([
                'invoices.id',
                'invoices.student_id',
                'invoices.total_amount',
                'invoices.amount_paid',
                'invoices.balance',
                'invoices.status',
                'invoices.due_date',
                'academic_sessions.name as session_name',
                'terms.name as term_name',
            ])
            ->groupBy('student_id');

        $invoiceIds = $invoices->flatten(1)->pluck('id');
        $refundTotals = $tenant->table('payment_refunds')
            ->select('payment_id')
            ->selectRaw('SUM(amount) as refunded_amount')
            ->whereIn('status', ['approved', 'settled'])
            ->groupBy('payment_id');

        $payments = $tenant->table('payments as payments')
            ->join('invoices as invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->leftJoinSub($refundTotals, 'refund_totals', function ($join) {
                $join->on('refund_totals.payment_id', '=', 'payments.id');
            })
            ->whereIn('payments.invoice_id', $invoiceIds)
            ->orderByDesc('payments.paid_at')
            ->get([
                'payments.id',
                'payments.invoice_id',
                'payments.amount',
                'payments.method',
                'payments.receipt_no',
                'payments.paid_at',
                DB::raw('COALESCE(refund_totals.refunded_amount, 0) as refunded_amount'),
            ])
            ->groupBy('invoice_id');

        $refunds = $tenant->table('payment_refunds')
            ->join('payments', 'payments.id', '=', 'payment_refunds.payment_id')
            ->whereIn('payments.invoice_id', $invoiceIds)
            ->whereIn('payment_refunds.status', ['approved', 'settled'])
            ->orderByDesc('payment_refunds.created_at')
            ->get([
                'payments.invoice_id',
                'payment_refunds.amount',
                'payment_refunds.status',
                'payment_refunds.settled_at',
            ])
            ->groupBy('invoice_id');

        $publishedResults = $tenant->table('result_approvals as approvals')
            ->join('terms', 'terms.id', '=', 'approvals.term_id')
            ->join('academic_sessions', 'academic_sessions.id', '=', 'approvals.academic_session_id')
            ->whereIn('approvals.student_id', $studentIds)
            ->where('approvals.status', 'published')
            ->orderByDesc('academic_sessions.start_date')
            ->orderByDesc('terms.start_date')
            ->get([
                'approvals.student_id',
                'approvals.term_id',
                'approvals.academic_session_id',
                'terms.name as term_name',
                'academic_sessions.name as session_name',
            ])
            ->groupBy('student_id');

        return view('tenant.parent-portal.dashboard', compact(
            'guardian',
            'attendance',
            'attendanceSummary',
            'timetable',
            'publishedResults',
            'invoices',
            'payments',
            'refunds',
            'announcements',
            'announcementReads',
            'notifications',
            'unreadNotificationCount'
        ));
    }

    public function markAnnouncementRead(Request $request, int $announcement)
    {
        $user = Auth::guard('school')->user();
        abort_unless($user && $user->role === 'parent', 403);

        $record = Announcement::query()
            ->visibleTo($user)
            ->whereKey($announcement)
            ->firstOrFail();

        DB::connection('tenant_sqlite')->table('announcement_reads')->insertOrIgnore([
            'announcement_id' => $record->id,
            'user_id' => $user->id,
            'read_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect('/school/' . $request->route('school') . '/parent-portal')
            ->with('success', 'Announcement marked as read.');
    }
    public function markNotificationRead(Request $request, int $notification)
    {
        $user = Auth::guard('school')->user();
        abort_unless($user && $user->role === 'parent', 403);

        $guardian = Guardian::where('user_id', $user->id)->firstOrFail();
        $studentIds = $guardian->students()->pluck('students.id');

        $tenant = DB::connection('tenant_sqlite');
        $updated = $tenant->table('parent_notifications')
            ->where('id', $notification)
            ->where('user_id', $user->id)
            ->whereIn('student_id', $studentIds)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        abort_unless($updated === 1 || $tenant->table('parent_notifications')
            ->where('id', $notification)
            ->where('user_id', $user->id)
            ->whereIn('student_id', $studentIds)
            ->exists(), 404);

        return redirect('/school/' . $request->route('school') . '/parent-portal')
            ->with('success', 'Notification marked as read.');
    }

    public function markAllNotificationsRead(Request $request)
    {
        $user = Auth::guard('school')->user();
        abort_unless($user && $user->role === 'parent', 403);

        $guardian = Guardian::where('user_id', $user->id)->firstOrFail();
        $studentIds = $guardian->students()->pluck('students.id');

        DB::connection('tenant_sqlite')->table('parent_notifications')
            ->where('user_id', $user->id)
            ->whereIn('student_id', $studentIds)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return redirect('/school/' . $request->route('school') . '/parent-portal')
            ->with('success', 'All notifications marked as read.');
    }

    public function markAllAnnouncementsRead(Request $request)
    {
        $user = Auth::guard('school')->user();
        abort_unless($user && $user->role === 'parent', 403);

        $announcements = Announcement::query()->visibleTo($user)->get(['id']);
        $now = now();
        $reads = $announcements->map(fn ($announcement) => [
            'announcement_id' => $announcement->id,
            'user_id' => $user->id,
            'read_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        if ($reads !== []) {
            DB::connection('tenant_sqlite')->table('announcement_reads')->insertOrIgnore($reads);
        }

        return redirect('/school/' . $request->route('school') . '/parent-portal')
            ->with('success', 'All announcements marked as read.');
    }

}

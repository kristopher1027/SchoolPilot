<?php

use App\Http\Controllers\Platform\SchoolRegistrationController;
use App\Http\Controllers\Platform\PlatformAuthController;
use App\Http\Controllers\Platform\RegistrationReviewController;
use App\Http\Controllers\Platform\TenantManagementController;
use App\Http\Controllers\Platform\SubscriptionManagementController;
use App\Http\Controllers\Platform\SubscriptionPlanController;
use App\Http\Controllers\Platform\StorageMonitoringController;
use App\Http\Controllers\Tenant\StudentController;
use App\Http\Controllers\Tenant\GuardianController;
use App\Http\Controllers\Tenant\StaffController;
use App\Http\Controllers\Tenant\StaffHrController;
use App\Http\Controllers\Tenant\PayrollController;
use App\Http\Controllers\Tenant\AcademicController;
use App\Http\Controllers\Tenant\ScoreController;
use App\Http\Controllers\Tenant\CbtController;
use App\Http\Controllers\Tenant\CbtStudentAccessController;
use App\Http\Controllers\Tenant\CbtStudentAttemptController;
use App\Http\Controllers\Tenant\CbtManualMarkingController;
use App\Http\Controllers\Tenant\ResultController;
use App\Http\Controllers\Tenant\TeacherController;
use App\Http\Controllers\Tenant\AssignmentController;
use App\Http\Controllers\Tenant\AttendanceController;
use App\Http\Controllers\Tenant\TimetableController;
use App\Http\Controllers\Tenant\AnnouncementController;
use App\Http\Controllers\Tenant\FeeController;
use App\Http\Controllers\Tenant\ExpenseController;
use App\Http\Controllers\Tenant\AdmissionController;
use App\Http\Controllers\Tenant\LibraryController;
use App\Http\Controllers\Tenant\InventoryController;
use App\Http\Controllers\Tenant\TransportController;
use App\Http\Controllers\Tenant\ReportController;
use App\Http\Controllers\Tenant\ParentPortalController;
use App\Http\Controllers\Tenant\ParentPortalActivationController;
use App\Http\Controllers\Tenant\SchoolWebsiteController;
use App\Http\Controllers\Tenant\SchoolSettingsController;
use App\Http\Controllers\Tenant\FirstLoginPasswordController;
use App\Http\Controllers\Tenant\SchoolPasswordResetController;
use App\Http\Controllers\Tenant\SchoolAdminActivationController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\RoleMiddleware;
use App\Models\Tenant\AcademicSession;
use App\Models\Tenant\SchoolClass;
use App\Models\Tenant\Student;
use App\Models\Tenant\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

Route::get('/', function () {
    return view('landing');
});

Route::get('/register-school', [SchoolRegistrationController::class, 'create'])->name('school-registration.create');
Route::post('/register-school', [SchoolRegistrationController::class, 'store'])->middleware('throttle:5,10')->name('school-registration.store');


Route::prefix('platform')->name('platform.')->group(function () {
    Route::get('/login', [PlatformAuthController::class, 'create'])->name('login');
    Route::post('/login', [PlatformAuthController::class, 'store'])->middleware('throttle:5,10')->name('login.store');
    Route::middleware('auth:platform')->group(function () {
        Route::post('/logout', [PlatformAuthController::class, 'destroy'])->name('logout');
        Route::get('/registrations', [RegistrationReviewController::class, 'index'])->name('registrations.index');
        Route::get('/registrations/export', [RegistrationReviewController::class, 'export'])->name('registrations.export');
        Route::get('/registrations/{registration}', [RegistrationReviewController::class, 'show'])->name('registrations.show');
        Route::post('/registrations/{registration}/approve', [RegistrationReviewController::class, 'approve'])->name('registrations.approve');
        Route::post('/registrations/{registration}/reject', [RegistrationReviewController::class, 'reject'])->name('registrations.reject');
        Route::post('/registrations/{registration}/provision', [RegistrationReviewController::class, 'provision'])->name('registrations.provision');
        Route::get('/tenants', [TenantManagementController::class, 'index'])->name('tenants.index');
        Route::get('/tenants/activity/export', [TenantManagementController::class, 'exportActivity'])->name('tenants.activity.export');
        Route::get('/tenants/{tenant}', [TenantManagementController::class, 'show'])->name('tenants.show');
        Route::get('/subscriptions', [SubscriptionManagementController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions', [SubscriptionManagementController::class, 'store'])->name('subscriptions.store');
        Route::post('/subscriptions/{subscription}/cancel', [SubscriptionManagementController::class, 'cancel'])->whereNumber('subscription')->name('subscriptions.cancel');
        Route::get('/subscription-plans', [SubscriptionPlanController::class, 'index'])->name('subscription-plans.index');
        Route::get('/storage', [StorageMonitoringController::class, 'index'])->name('storage.index');
        Route::post('/subscription-plans', [SubscriptionPlanController::class, 'store'])->name('subscription-plans.store');
        Route::post('/subscription-plans/{plan}', [SubscriptionPlanController::class, 'update'])->whereNumber('plan')->name('subscription-plans.update');
        Route::post('/subscription-plans/{plan}/toggle', [SubscriptionPlanController::class, 'toggle'])->whereNumber('plan')->name('subscription-plans.toggle');
        Route::post('/tenants/{tenant}/suspend', [TenantManagementController::class, 'suspend'])->name('tenants.suspend');
        Route::post('/tenants/{tenant}/reactivate', [TenantManagementController::class, 'reactivate'])->name('tenants.reactivate');
    });
});

Route::get('/login', function () {
    return view('tenant.login');
});

Route::get('/password/forgot', [SchoolPasswordResetController::class, 'showRequestForm'])->name('school.password.request');
Route::post('/password/forgot', [SchoolPasswordResetController::class, 'sendResetLink'])
    ->middleware('throttle:5,10')
    ->name('school.password.email');

Route::post('/login', function (Request $request) {
    // Preserve the application's default connection while inspecting tenant databases.
    $previousDefaultConnection = Config::get('database.default');

    $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required', 'string'],
    ]);

    $email = strtolower(trim($credentials['email']));
    $tenantDirectory = rtrim((string) Config::get('tenancy.database.sqlite.path', database_path('tenants')), DIRECTORY_SEPARATOR);
    $matches = [];

    // Read only registered, active tenant metadata from the central database.
    $registeredTenants = DB::connection('central_sqlite')->table('tenants')->get(['data']);
    foreach ($registeredTenants as $registeredTenant) {
        $metadata = json_decode($registeredTenant->data ?? '{}', true);
        if (! is_array($metadata)) {
            continue;
        }

        $slug = $metadata['slug'] ?? null;
        $databaseName = $metadata['db_name'] ?? null;
        if (
            ! is_string($slug) ||
            ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) ||
            ($metadata['status'] ?? 'active') !== 'active' ||
            ! is_string($databaseName) ||
            ! preg_match('/^[a-zA-Z0-9_-]+\.sqlite$/', $databaseName)
        ) {
            continue;
        }

        $databasePath = $tenantDirectory . DIRECTORY_SEPARATOR . $databaseName;
        if (! is_file($databasePath)) {
            continue;
        }

        Config::set('database.connections.tenant_sqlite.database', $databasePath);
        DB::purge('tenant_sqlite');

        $user = DB::connection('tenant_sqlite')->table('users')
            ->where('email', $email)
            ->where('is_active', true)
            ->first();

        if ($user && Hash::check($credentials['password'], $user->password)) {
            $matches[] = ['slug' => $slug, 'user_id' => $user->id, 'role' => $user->role, 'must_change_password' => (bool) ($user->must_change_password ?? false)];
        }
    }

    // Keep support for the original Greenfield demo database before it is    // added to the central tenant registry.
    if (! collect($registeredTenants)->contains(function ($tenant) {
        $metadata = json_decode($tenant->data ?? '{}', true);
        return is_array($metadata) && ($metadata['slug'] ?? null) === 'greenfield';
    })) {
        $legacyDatabase = $tenantDirectory . DIRECTORY_SEPARATOR . 'greenfield.sqlite';
        if (is_file($legacyDatabase)) {
            Config::set('database.connections.tenant_sqlite.database', $legacyDatabase);
            DB::purge('tenant_sqlite');

            $user = DB::connection('tenant_sqlite')->table('users')
                ->where('email', $email)
                ->where('is_active', true)
                ->first();

            if ($user && Hash::check($credentials['password'], $user->password)) {
                $matches[] = ['slug' => 'greenfield', 'user_id' => $user->id, 'role' => $user->role, 'must_change_password' => (bool) ($user->must_change_password ?? false)];
            }
        }
    }

    if (count($matches) !== 1) {
        DB::purge('tenant_sqlite');
        Config::set('database.connections.tenant_sqlite.database', null);

        return back()
            ->withErrors(['email' => 'The email or password is incorrect, or the account is unavailable.'])
            ->onlyInput('email');
    }

    $match = $matches[0];
    $databasePath = $tenantDirectory . DIRECTORY_SEPARATOR . $match['slug'] . '.sqlite';

    // Resolve the registered database filename rather than trusting the URL slug.
    foreach ($registeredTenants as $registeredTenant) {
        $metadata = json_decode($registeredTenant->data ?? '{}', true);
        if (is_array($metadata) && ($metadata['slug'] ?? null) === $match['slug']) {
            $databasePath = $tenantDirectory . DIRECTORY_SEPARATOR . $metadata['db_name'];
            break;
        }
    }

    Config::set('database.connections.tenant_sqlite.database', $databasePath);
    Config::set('database.default', 'tenant_sqlite');
    DB::purge('tenant_sqlite');
    DB::setDefaultConnection('tenant_sqlite');

    $schoolUser = \App\Models\Tenant\User::query()->findOrFail($match['user_id']);
    Auth::guard('school')->login($schoolUser, $request->boolean('remember'));
    $request->session()->regenerate();
    $request->session()->put('_school_authenticated_slug', $match['slug']);

    DB::purge('tenant_sqlite');
    Config::set('database.default', $previousDefaultConnection);
    DB::setDefaultConnection($previousDefaultConnection);
    Config::set('database.connections.tenant_sqlite.database', null);

    return $match['must_change_password']
        ? redirect('/school/' . $match['slug'] . '/password/change')
        : redirect('/school/' . $match['slug']);
})->middleware('throttle:5,1');

Route::prefix('school/{school}')->group(function () {
        Route::get('/admin/activate/{token}', [SchoolAdminActivationController::class, 'show'])
            ->where('token', '[A-Za-z0-9]+')
            ->middleware(['signed', 'throttle:10,1'])
            ->name('school.admin.activate');
        Route::post('/admin/activate/{token}', [SchoolAdminActivationController::class, 'activate'])
            ->where('token', '[A-Za-z0-9]+')
            ->middleware(['signed', 'throttle:5,1']);
        Route::get('/password/reset/{token}', [SchoolPasswordResetController::class, 'showResetForm'])
            ->middleware(['signed', 'throttle:10,1'])
            ->name('school.password.reset');
        Route::post('/password/reset/{token}', [SchoolPasswordResetController::class, 'resetPassword'])
            ->middleware(['signed', 'throttle:5,1'])
            ->name('school.password.reset.update');
        Route::get('/admissions/apply', [AdmissionController::class, 'apply']);
        Route::post('/admissions/apply', [AdmissionController::class, 'submitApplication'])->middleware('throttle:5,1');

        Route::get('/staff/activate/{token}', [StaffActivationController::class, 'show'])
            ->where('token', '[A-Za-z0-9]+')
            ->middleware(['signed', 'throttle:10,1'])
            ->name('school.staff.activate');
        Route::post('/staff/activate/{token}', [StaffActivationController::class, 'activate'])
            ->where('token', '[A-Za-z0-9]+')
            ->middleware(['signed', 'throttle:5,1']);

        Route::get('/parent-portal/activate/{token}', [ParentPortalActivationController::class, 'show'])
            ->where('token', '[A-Za-z0-9]+')
            ->middleware(['signed', 'throttle:10,1'])
            ->name('school.parent-portal.activate');
        Route::post('/parent-portal/activate/{token}', [ParentPortalActivationController::class, 'activate'])
            ->where('token', '[A-Za-z0-9]+')
            ->middleware(['signed', 'throttle:5,1']);

        Route::get('/cbt/student-login', [CbtStudentAccessController::class, 'showLogin'])->middleware('throttle:20,1');
        Route::post('/cbt/student-login', [CbtStudentAccessController::class, 'login'])->middleware('throttle:5,1');
        Route::get('/cbt/student', [CbtStudentAccessController::class, 'dashboard']);
        Route::get('/cbt/student/{assessment}', [CbtStudentAttemptController::class, 'show'])->whereNumber('assessment');
        Route::post('/cbt/student/{assessment}/questions/{question}/answer', [CbtStudentAttemptController::class, 'saveAnswer'])->whereNumber('assessment')->whereNumber('question')->middleware('throttle:120,1');
        Route::post('/cbt/student/{assessment}/submit', [CbtStudentAttemptController::class, 'submit'])->whereNumber('assessment')->middleware('throttle:10,1');
        Route::post('/cbt/student-logout', [CbtStudentAccessController::class, 'logout']);

        // Public tenant website: all content is resolved from this school's database.
        Route::get('/website', [SchoolWebsiteController::class, 'publicHome']);
        Route::get('/website/pages/{slug}', [SchoolWebsiteController::class, 'publicPage']);
        Route::get('/website/news', [SchoolWebsiteController::class, 'publicNews']);
        Route::get('/website/gallery', [SchoolWebsiteController::class, 'publicGallery']);
        Route::get('/website/news/{slug}', [SchoolWebsiteController::class, 'publicPost']);
        Route::get('/website/events', [SchoolWebsiteController::class, 'publicEvents']);
        Route::get('/website/events/{slug}', [SchoolWebsiteController::class, 'publicEvent'])->where('slug', '[A-Za-z0-9-]+');
        Route::post('/website/events/{event}/register', [SchoolWebsiteController::class, 'registerForEvent'])->whereNumber('event')->middleware('throttle:5,1');

        // Keep old school-specific login bookmarks working after the universal login change.
        Route::get('/login', fn () => redirect('/login'));

        Route::get('/password/change', [FirstLoginPasswordController::class, 'edit'])
            ->middleware(['auth:school', EnsureActiveUser::class])
            ->name('school.password.change');
        Route::put('/password/change', [FirstLoginPasswordController::class, 'update'])
            ->middleware(['auth:school', EnsureActiveUser::class, 'throttle:5,1'])
            ->name('school.password.update');

        Route::middleware(['auth:school', EnsureActiveUser::class, RequirePasswordChange::class])->get('/', function () {
            $user = Auth::guard('school')->user();

            if ($user->role === 'parent') {
                return redirect('/school/' . request()->route('school') . '/parent-portal');
            }

            if (in_array($user->role, ['class_teacher', 'subject_teacher'], true)) {
                return redirect('/school/' . request()->route('school') . '/teacher-dashboard');
            }

            return redirect('/school/' . request()->route('school') . '/dashboard');
        });

        Route::middleware(['auth:school', EnsureActiveUser::class, RequirePasswordChange::class, EnsureActiveSubscription::class])->group(function () {
            Route::middleware(RoleMiddleware::class . ':school_admin')->group(function () {
                Route::get('/settings', [SchoolSettingsController::class, 'edit']);
                Route::put('/settings', [SchoolSettingsController::class, 'update']);
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal')->group(function () {
                Route::get('/website/manage', [SchoolWebsiteController::class, 'adminIndex']);
                Route::post('/website/settings', [SchoolWebsiteController::class, 'saveSettings']);
                Route::post('/website/pages', [SchoolWebsiteController::class, 'storePage']);
                Route::put('/website/pages/{page}', [SchoolWebsiteController::class, 'updatePage'])->whereNumber('page');
                Route::post('/website/pages/{page}/status', [SchoolWebsiteController::class, 'updatePageStatus'])->whereNumber('page');
                Route::post('/website/news', [SchoolWebsiteController::class, 'storePost']);                Route::put('/website/news/{post}', [SchoolWebsiteController::class, 'updatePost'])->whereNumber('post');
                Route::post('/website/gallery', [SchoolWebsiteController::class, 'storeGalleryItem']);
                Route::post('/website/gallery/{item}/status', [SchoolWebsiteController::class, 'updateGalleryStatus'])->whereNumber('item');
                Route::post('/website/news/{post}/status', [SchoolWebsiteController::class, 'updatePostStatus'])->whereNumber('post');
                Route::post('/website/events', [SchoolWebsiteController::class, 'storeEvent']);
                Route::put('/website/events/{event}', [SchoolWebsiteController::class, 'updateEventDetails'])->whereNumber('event');
                Route::post('/website/events/{event}/status', [SchoolWebsiteController::class, 'updateEvent'])->whereNumber('event');
                Route::post('/website/clubs', [SchoolWebsiteController::class, 'storeClub']);
                Route::post('/website/club-members', [SchoolWebsiteController::class, 'storeClubMember']);
                Route::post('/website/clubs/{club}/members/{member}/end', [SchoolWebsiteController::class, 'endClubMember'])->whereNumber('club')->whereNumber('member');
                Route::post('/website/registrations/{registration}', [SchoolWebsiteController::class, 'updateRegistration'])->whereNumber('registration');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,vice_principal,dean,hod,bursar')->group(function () {
                Route::get('/reports', [ReportController::class, 'index']);
                Route::get('/reports/export', [ReportController::class, 'export']);
            });

            Route::middleware(RoleMiddleware::class . ':parent')->group(function () {
                Route::get('/parent-portal', [ParentPortalController::class, 'dashboard']);
                Route::get('/parent-portal/results/{studentId}', [ResultController::class, 'reportCard'])->whereNumber('studentId');
                Route::post('/parent-portal/announcements/read-all', [ParentPortalController::class, 'markAllAnnouncementsRead']);
                Route::post('/parent-portal/announcements/{announcement}/read', [ParentPortalController::class, 'markAnnouncementRead'])->whereNumber('announcement');
                Route::post('/parent-portal/notifications/read-all', [ParentPortalController::class, 'markAllNotificationsRead']);
                Route::post('/parent-portal/notifications/{notification}/read', [ParentPortalController::class, 'markNotificationRead'])->whereNumber('notification');
            });

            Route::get('/announcements', [AnnouncementController::class, 'index']);
            Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->whereNumber('announcement');
            Route::middleware(RoleMiddleware::class . ':school_admin,principal')->group(function () {
                Route::get('/announcements/create', [AnnouncementController::class, 'create']);
                Route::post('/announcements', [AnnouncementController::class, 'store']);
                Route::post('/announcements/{announcement}/publish', [AnnouncementController::class, 'publish'])->whereNumber('announcement');
                Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->whereNumber('announcement');
            });

            Route::post('/logout', function (Request $request) {
                Auth::guard('school')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect('/login');
            });

            Route::get('/dashboard', function () {
                $totalStudents = Student::count();
                $totalStaff = User::whereIn('role', [
                    'principal', 'vice_principal', 'dean', 'hod',
                    'class_teacher', 'subject_teacher', 'bursar',
                ])->count();
                $totalClasses = SchoolClass::count();
                $currentSession = AcademicSession::where('is_current', true)->first();
                $schoolName = Schema::connection('tenant_sqlite')->hasTable('settings')
                    ? DB::connection('tenant_sqlite')->table('settings')->where('key', 'school_name')->value('value')
                    : null;

                return view('tenant.dashboard', compact(
                    'totalStudents',
                    'totalStaff',
                    'totalClasses',
                    'currentSession',
                    'schoolName'
                ));
            })->middleware(RoleMiddleware::class . ':school_admin,principal,vice_principal,dean,hod,class_teacher,subject_teacher,bursar');

            Route::get('/teacher-dashboard', [TeacherController::class, 'dashboard'])
                ->middleware(RoleMiddleware::class . ':class_teacher,subject_teacher');

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,dean')->group(function () {
                Route::get('/students', [StudentController::class, 'index']);
                Route::post('/students/{student}/cbt-pin', [CbtStudentAccessController::class, 'issuePin'])->whereNumber('student')->middleware('throttle:10,1');
                Route::get('/students/export', [StudentController::class, 'exportCsv']);
                Route::get('/students/import/template', [StudentController::class, 'downloadImportTemplate']);
                Route::post('/students/import', [StudentController::class, 'importCsv'])->middleware('throttle:5,1');
                Route::get('/students/create', [StudentController::class, 'create']);
                Route::post('/students', [StudentController::class, 'store']);
                Route::get('/students/{student}', [StudentController::class, 'show'])->whereNumber('student');
                Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->whereNumber('student');
                Route::put('/students/{student}', [StudentController::class, 'update'])->whereNumber('student');
                Route::post('/students/{student}/lifecycle', [StudentController::class, 'changeLifecycle'])->whereNumber('student');
                Route::post('/students/{student}/guardians', [GuardianController::class, 'attachToStudent'])->whereNumber('student');
                Route::delete('/students/{student}/guardians/{guardian}', [GuardianController::class, 'detachFromStudent'])->whereNumber('student')->whereNumber('guardian');
                Route::get('/parents', [GuardianController::class, 'index']);
                Route::get('/parents/{guardian}', [GuardianController::class, 'show'])->whereNumber('guardian');
                Route::get('/parents/create', [GuardianController::class, 'create']);
                Route::post('/parents', [GuardianController::class, 'store']);
                Route::get('/parents/{guardian}/edit', [GuardianController::class, 'edit'])->whereNumber('guardian');
                Route::put('/parents/{guardian}', [GuardianController::class, 'update'])->whereNumber('guardian');
                Route::post('/parents/{guardian}/portal-invitation', [GuardianController::class, 'resendPortalInvitation'])->whereNumber('guardian')->middleware('throttle:5,1');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,dean')->group(function () {
                Route::get('/admissions', [AdmissionController::class, 'index']);
                Route::get('/admissions/{application}', [AdmissionController::class, 'show'])->whereNumber('application');
                Route::put('/admissions/{application}/review', [AdmissionController::class, 'review'])->whereNumber('application');
                Route::post('/admissions/{application}/convert', [AdmissionController::class, 'convert'])->whereNumber('application');
            });


            Route::middleware(RoleMiddleware::class . ':school_admin,principal,vice_principal,dean,hod,class_teacher,subject_teacher,bursar')->group(function () {
                Route::get('/hr/leave', [StaffHrController::class, 'leaveIndex']);
                Route::post('/hr/leave', [StaffHrController::class, 'applyLeave'])->middleware('throttle:10,1');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal')->group(function () {
                Route::get('/hr/staff-attendance', [StaffHrController::class, 'attendanceIndex']);
                Route::post('/hr/staff-attendance', [StaffHrController::class, 'recordAttendance']);
                Route::post('/hr/leave-types', [StaffHrController::class, 'storeLeaveType']);
                Route::post('/hr/leave/{leave}/review', [StaffHrController::class, 'reviewLeave'])->whereNumber('leave');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal')->group(function () {
                Route::get('/staff', [StaffController::class, 'index']);
                Route::get('/staff/create', [StaffController::class, 'create']);
                Route::post('/staff', [StaffController::class, 'store']);
                Route::get('/staff/{staff}', [StaffController::class, 'show'])->whereNumber('staff');
                Route::get('/staff/{staff}/edit', [StaffController::class, 'edit'])->whereNumber('staff');
                Route::put('/staff/{staff}', [StaffController::class, 'update'])->whereNumber('staff');
                Route::post('/staff/{staff}/status', [StaffController::class, 'toggleStatus'])->whereNumber('staff');
                Route::post('/staff/{staff}/activation-invitation', [StaffController::class, 'resendActivation'])->whereNumber('staff')->middleware('throttle:5,1');

                Route::get('/academic', [AcademicController::class, 'index']);
                Route::post('/academic/sessions', [AcademicController::class, 'storeSession']);
                Route::post('/academic/terms', [AcademicController::class, 'storeTerm']);
                Route::post('/academic/sessions/{session}/current', [AcademicController::class, 'setCurrentSession'])->whereNumber('session');
                Route::post('/academic/terms/{term}/current', [AcademicController::class, 'setCurrentTerm'])->whereNumber('term');
                Route::post('/academic/classes', [AcademicController::class, 'storeClass']);
                Route::post('/academic/subjects', [AcademicController::class, 'storeSubject']);

                Route::get('/assignments', [AssignmentController::class, 'index']);
                Route::post('/assignments', [AssignmentController::class, 'store']);
            });


            Route::middleware(RoleMiddleware::class . ':school_admin,principal,bursar')->group(function () {
                Route::get('/payroll', [PayrollController::class, 'index']);
                Route::get('/payroll/reports/annual/export', [PayrollController::class, 'exportAnnualReport']);
                Route::post('/payroll/components', [PayrollController::class, 'storeComponent']);
                Route::post('/payroll/assignments', [PayrollController::class, 'storeAssignment']);
                Route::post('/payroll/periods', [PayrollController::class, 'storePeriod']);
                Route::get('/payroll/{period}', [PayrollController::class, 'show'])->whereNumber('period');
                Route::get('/payroll/{period}/export', [PayrollController::class, 'export'])->whereNumber('period');
                Route::post('/payroll/{period}/generate', [PayrollController::class, 'generate'])->whereNumber('period');
                Route::post('/payroll/{period}/approve', [PayrollController::class, 'approve'])->whereNumber('period');
                Route::post('/payroll/{period}/paid', [PayrollController::class, 'markPaid'])->whereNumber('period');
            });

            Route::middleware(RoleMiddleware::class . ':principal,vice_principal,dean,hod,class_teacher,subject_teacher,bursar,school_admin')->group(function () {
                Route::get('/payroll/payslips', [PayrollController::class, 'payslips']);
                Route::get('/payroll/payslips/{item}', [PayrollController::class, 'payslip'])->whereNumber('item');            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,bursar')->group(function () {
                Route::get('/expenses', [ExpenseController::class, 'index']);
                Route::post('/expenses', [ExpenseController::class, 'store']);
                Route::post('/expenses/{expense}/mark-paid', [ExpenseController::class, 'markPaid'])->whereNumber('expense');
                Route::get('/expenses/export', [ExpenseController::class, 'export']);
                Route::get('/fees', [FeeController::class, 'index']);
                Route::get('/fees/overdue', [FeeController::class, 'overdueInvoices']);
                Route::get('/fees/aging', [FeeController::class, 'invoiceAging']);
                Route::get('/fees/reconciliation', [FeeController::class, 'reconciliation']);
                Route::get('/fees/reconciliation/export', [FeeController::class, 'exportReconciliation']);
                Route::get('/fees/items/create', [FeeController::class, 'createFeeItem']);
                Route::post('/fees/items', [FeeController::class, 'storeFeeItem']);
                Route::get('/fees/invoices/create', [FeeController::class, 'createInvoice']);
                Route::post('/fees/invoices', [FeeController::class, 'storeInvoice']);
                Route::get('/fees/invoices/{invoice}', [FeeController::class, 'showInvoice'])->whereNumber('invoice');
                Route::post('/fees/invoices/{invoice}/payments', [FeeController::class, 'storePayment'])->whereNumber('invoice');
                Route::post('/fees/payments/{payment}/refunds', [FeeController::class, 'requestRefund'])->whereNumber('payment');
                Route::get('/fees/receipts/{payment}', [FeeController::class, 'receipt'])->whereNumber('payment');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal')->group(function () {
                Route::post('/fees/refunds/{refund}/approve', [FeeController::class, 'approveRefund'])->whereNumber('refund');
                Route::post('/fees/refunds/{refund}/reject', [FeeController::class, 'rejectRefund'])->whereNumber('refund');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,bursar')->group(function () {
                Route::post('/fees/refunds/{refund}/settle', [FeeController::class, 'settleRefund'])->whereNumber('refund');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,bursar,librarian')->group(function () {
                Route::get('/library', [LibraryController::class, 'index']);
                Route::post('/library/categories', [LibraryController::class, 'storeCategory']);
                Route::post('/library/books', [LibraryController::class, 'storeBook']);
                Route::post('/library/loans', [LibraryController::class, 'issue']);
                Route::post('/library/loans/{loan}/return', [LibraryController::class, 'returnCopy'])->whereNumber('loan');
                Route::post('/library/loans/{loan}/renew', [LibraryController::class, 'renew'])->whereNumber('loan');
                Route::post('/library/reservations', [LibraryController::class, 'reserve']);
            });


            Route::middleware(RoleMiddleware::class . ':school_admin,principal,bursar')->group(function () {
                Route::get('/inventory', [InventoryController::class, 'index']);
                Route::post('/inventory/categories', [InventoryController::class, 'storeCategory']);
                Route::post('/inventory/locations', [InventoryController::class, 'storeLocation']);
                Route::post('/inventory/suppliers', [InventoryController::class, 'storeSupplier']);
                Route::post('/inventory/items', [InventoryController::class, 'storeItem']);
                Route::post('/inventory/movements', [InventoryController::class, 'adjustStock']);
                Route::post('/inventory/purchase-requests', [InventoryController::class, 'requestPurchase']);
                Route::post('/inventory/purchase-requests/{purchaseRequest}/decision', [InventoryController::class, 'decidePurchaseRequest'])->whereNumber('purchaseRequest');
                Route::post('/inventory/purchase-orders', [InventoryController::class, 'createOrder']);
                Route::post('/inventory/purchase-orders/{purchaseOrder}/receive', [InventoryController::class, 'receiveOrder'])->whereNumber('purchaseOrder');
                Route::post('/inventory/assets', [InventoryController::class, 'storeAsset']);
                Route::post('/inventory/assets/{asset}/status', [InventoryController::class, 'updateAssetStatus'])->whereNumber('asset');
                Route::post('/inventory/assets/{asset}/maintenance', [InventoryController::class, 'storeMaintenance'])->whereNumber('asset');
            });


            Route::middleware(RoleMiddleware::class . ':school_admin,principal,bursar')->group(function () {
                Route::get('/transport', [TransportController::class, 'index']);
                Route::post('/transport/vehicles', [TransportController::class, 'storeVehicle']);
                Route::post('/transport/stops', [TransportController::class, 'storeStop']);
                Route::post('/transport/routes', [TransportController::class, 'storeRoute']);
                Route::post('/transport/assignments', [TransportController::class, 'assignStudent']);
                Route::post('/transport/assignments/{assignment}/end', [TransportController::class, 'endAssignment'])->whereNumber('assignment');
                Route::post('/transport/documents', [TransportController::class, 'storeDocument']);
                Route::post('/transport/trips', [TransportController::class, 'storeTrip']);
                Route::post('/transport/trips/{trip}/attendance', [TransportController::class, 'recordAttendance'])->whereNumber('trip');
                Route::post('/transport/incidents', [TransportController::class, 'storeIncident']);
                Route::post('/transport/incidents/{incident}', [TransportController::class, 'updateIncident'])->whereNumber('incident');
                Route::post('/transport/maintenance', [TransportController::class, 'storeMaintenance']);
            });
            Route::middleware(RoleMiddleware::class . ':parent')->get('/transport/my-children', [TransportController::class, 'parentIndex']);

            Route::get('/timetable', [TimetableController::class, 'index'])
                ->middleware(RoleMiddleware::class . ':school_admin,principal,vice_principal,dean,hod,class_teacher,subject_teacher');
            Route::middleware(RoleMiddleware::class . ':school_admin,principal')->group(function () {
                Route::get('/timetable/create', [TimetableController::class, 'create']);
                Route::post('/timetable', [TimetableController::class, 'store']);
                Route::delete('/timetable/{entry}', [TimetableController::class, 'destroy'])->whereNumber('entry');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,dean,hod,class_teacher')->group(function () {
                Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
                Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,dean,hod')->group(function () {
                Route::get('/cbt', [CbtController::class, 'index']);
                Route::post('/cbt/questions', [CbtController::class, 'storeQuestion']);
                Route::post('/cbt/assessments', [CbtController::class, 'storeAssessment']);
                Route::post('/cbt/assessments/{assessment}/questions', [CbtController::class, 'attachQuestion'])->whereNumber('assessment');
                Route::post('/cbt/assessments/{assessment}/publish', [CbtController::class, 'publish'])->whereNumber('assessment');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,dean,hod,class_teacher,subject_teacher')->group(function () {
                Route::get('/cbt/manual-marking', [CbtManualMarkingController::class, 'index']);
                Route::get('/cbt/manual-marking/{attemptId}', [CbtManualMarkingController::class, 'show'])->whereNumber('attemptId');
                Route::post('/cbt/manual-marking/{attemptId}/grade', [CbtManualMarkingController::class, 'grade'])->whereNumber('attemptId')->middleware('throttle:20,1');
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,dean,hod,class_teacher,subject_teacher')->group(function () {
                Route::get('/scores', [ScoreController::class, 'index']);
                Route::get('/scores/entry', [ScoreController::class, 'entry']);
                Route::post('/scores/store', [ScoreController::class, 'store']);
                Route::post('/scores/submit', [ScoreController::class, 'submitForApproval']);
            });

            Route::middleware(RoleMiddleware::class . ':school_admin,principal,vice_principal,dean,hod,class_teacher')->group(function () {
                Route::get('/results', [ResultController::class, 'index']);
                Route::get('/results/class', [ResultController::class, 'classResults']);
                Route::get('/results/report-card/{studentId}', [ResultController::class, 'reportCard']);
            });

            Route::post('/results/approve', [ResultController::class, 'approve'])
                ->middleware(RoleMiddleware::class . ':school_admin,principal,vice_principal,dean,hod,class_teacher');
        });
    });
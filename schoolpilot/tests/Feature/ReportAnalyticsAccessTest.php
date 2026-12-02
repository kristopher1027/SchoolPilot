<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenant\ReportController;
use App\Models\Tenant\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ReportAnalyticsAccessTest extends TestCase
{
    protected function tearDown(): void
    {
        Auth::guard('school')->logout();
        parent::tearDown();
    }

    public function test_bursar_report_data_is_limited_to_finance(): void
    {
        Auth::guard('school')->setUser(new User(['role' => 'bursar']));
        $controller = new ReportController();
        $method = new \ReflectionMethod($controller, 'visibleReportData');
        $method->setAccessible(true);

        $visible = $method->invoke($controller, [
            'finance' => ['collected' => 2500],
            'enrollment' => ['total' => 20],
            'admissions' => ['total' => 5],
            'attendance' => ['present' => 18],
            'academics' => ['average_score' => 70],
            'staff' => ['total' => 4],
        ]);

        $this->assertSame(['finance'], array_keys($visible));
        $this->assertSame(2500, $visible['finance']['collected']);
    }

    public function test_dean_report_data_is_limited_to_academic_and_enrollment_metrics(): void
    {
        Auth::guard('school')->setUser(new User(['role' => 'dean']));
        $controller = new ReportController();
        $method = new \ReflectionMethod($controller, 'visibleReportData');
        $method->setAccessible(true);

        $visible = $method->invoke($controller, [
            'finance' => ['collected' => 2500],
            'enrollment' => ['total' => 20],
            'admissions' => ['total' => 5],
            'attendance' => ['present' => 18],
            'academics' => ['average_score' => 70],
            'staff' => ['total' => 4],
        ]);

        $this->assertSame(['enrollment', 'attendance', 'academics', 'admissions'], array_keys($visible));
        $this->assertArrayNotHasKey('finance', $visible);
        $this->assertArrayNotHasKey('staff', $visible);
    }


    public function test_report_queries_and_filter_validation_use_the_active_tenant_database(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/Tenant/ReportController.php'));

        $this->assertStringNotContainsString('DB::table(', $source);
        $this->assertStringContainsString("DB::connection('tenant_sqlite')->table(", $source);
        $this->assertStringContainsString("Schema::connection('tenant_sqlite')->hasTable(", $source);
        $this->assertStringContainsString("'exists:tenant_sqlite.academic_sessions,id'", $source);
        $this->assertStringContainsString("'exists:tenant_sqlite.terms,id'", $source);
        $this->assertStringContainsString("'exists:tenant_sqlite.classes,id'", $source);
    }

    public function test_csv_export_escapes_spreadsheet_formula_prefixes(): void
    {
        $controller = new ReportController();
        $method = new \ReflectionMethod($controller, 'safeCsvValue');
        $method->setAccessible(true);

        $this->assertSame("'=SUM(A1:A2)", $method->invoke($controller, '=SUM(A1:A2)'));
        $this->assertSame('School name', $method->invoke($controller, 'School name'));
    }

    public function test_csv_rows_include_scalar_metrics_and_class_breakdowns(): void
    {
        $controller = new ReportController();
        $method = new \ReflectionMethod($controller, 'exportRows');
        $method->setAccessible(true);

        $rows = $method->invoke($controller, [
            'finance' => ['collected' => 2500],
            'enrollment' => [
                'by_class' => new Collection([
                    (object) ['class_name' => 'Primary 1', 'student_count' => 12],
                ]),
            ],
        ]);

        $this->assertContains(['finance', 'net_collected_after_refunds', 2500], $rows);
        $this->assertContains(['enrollment', 'by_class - class_name', 'Primary 1'], $rows);
        $this->assertContains(['enrollment', 'by_class - student_count', 12], $rows);
    }
}

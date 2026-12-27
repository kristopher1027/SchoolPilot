<?php

namespace Tests\Feature;

use App\Models\Platform\PlatformAdmin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlatformRegistrationReviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::connection('central_sqlite')->create('tenants', function ($table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::connection('central_sqlite')->create('platform_admins', function ($table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('support');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection('central_sqlite')->create('school_registration_requests', function ($table): void {
            $table->id();
            $table->string('school_name');
            $table->string('school_slug')->unique();
            $table->string('school_type');
            $table->string('contact_name');
            $table->string('contact_email');
            $table->string('contact_phone');
            $table->string('school_address')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->text('review_notes')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamp('provisioned_at')->nullable();
            $table->timestamps();
        });
    }

    private function createPlatformAdmin(string $role = 'developer'): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => 'Platform Operator',
            'email' => $role . '@schoolpilot.test',
            'password' => Hash::make('Secure-Platform-Password-2026'),
            'role' => $role,
        ]);
    }

    private function createRegistration(): int
    {
        return DB::connection('central_sqlite')->table('school_registration_requests')->insertGetId([
            'school_name' => 'Example Academy',
            'school_slug' => 'example-academy',
            'school_type' => 'combined',
            'contact_name' => 'School Owner',
            'contact_email' => 'owner@example.test',
            'contact_phone' => '+2348012345678',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_platform_admin_can_sign_in_and_view_pending_registrations(): void
    {
        $this->createPlatformAdmin();
        $this->createRegistration();

        $this->post('/platform/login', [
            'email' => 'developer@schoolpilot.test',
            'password' => 'Secure-Platform-Password-2026',
        ])->assertRedirect('/platform/registrations');

        $this->get('/platform/registrations')
            ->assertOk()
            ->assertSee('Example Academy')
            ->assertSee('Pending');
    }

    public function test_unauthenticated_visitors_are_redirected_to_platform_login(): void
    {
        $this->get('/platform/registrations')->assertRedirect('/platform/login');
    }

    public function test_developer_can_approve_a_pending_registration_without_creating_a_tenant(): void
    {
        $admin = $this->createPlatformAdmin();
        $registrationId = $this->createRegistration();

        Artisan::shouldReceive('call')
            ->once()
            ->with('school:create', \Mockery::on(function (array $arguments): bool {
                return ($arguments['name'] ?? null) === 'Example Academy'
                    && ($arguments['slug'] ?? null) === 'example-academy'
                    && ($arguments['email'] ?? null) === 'owner@example.test'
                    && ($arguments['--activation-email'] ?? null) === true
                    && ($arguments['--contact-name'] ?? null) === 'School Owner'
                    && ($arguments['--school-type'] ?? null) === 'combined'
                    && ($arguments['--contact-phone'] ?? null) === '+2348012345678'
                    && ($arguments['--school-address'] ?? null) === '';
            }))
            ->andReturn(1);

        $this->actingAs($admin, 'platform')
            ->post('/platform/registrations/' . $registrationId . '/approve', [
                'review_notes' => 'Application details reviewed.',
            ])
            ->assertRedirect('/platform/registrations?status=approved')
            ->assertSessionHas('status', 'Registration is approved, but provisioning failed. Review the provisioning logs and retry.');

        $this->assertDatabaseHas('school_registration_requests', [
            'id' => $registrationId,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
            'review_notes' => 'Application details reviewed.',
        ], 'central_sqlite');

        $this->assertDatabaseCount('tenants', 0, 'central_sqlite');
    }

    public function test_developer_can_reject_a_pending_registration_with_a_reason(): void
    {
        $admin = $this->createPlatformAdmin();
        $registrationId = $this->createRegistration();

        $this->actingAs($admin, 'platform')
            ->post('/platform/registrations/' . $registrationId . '/reject', [
                'review_notes' => 'Please provide valid school details.',
            ])
            ->assertRedirect('/platform/registrations');

        $this->assertDatabaseHas('school_registration_requests', [
            'id' => $registrationId,
            'status' => 'rejected',
            'reviewed_by' => $admin->id,
        ], 'central_sqlite');
    }

    public function test_support_admin_cannot_approve_registration_requests(): void
    {
        $admin = $this->createPlatformAdmin('support');
        $registrationId = $this->createRegistration();

        $this->actingAs($admin, 'platform')
            ->post('/platform/registrations/' . $registrationId . '/approve')
            ->assertForbidden();

        $this->assertDatabaseHas('school_registration_requests', [
            'id' => $registrationId,
            'status' => 'pending',
        ], 'central_sqlite');
    }

    public function test_a_registration_cannot_be_approved_twice_or_after_rejection(): void
    {
        $admin = $this->createPlatformAdmin();
        $registrationId = $this->createRegistration();

        $this->actingAs($admin, 'platform')
            ->post('/platform/registrations/' . $registrationId . '/reject', [
                'review_notes' => 'Duplicate application.',
            ])->assertRedirect('/platform/registrations');

        $this->actingAs($admin, 'platform')
            ->post('/platform/registrations/' . $registrationId . '/approve')
            ->assertConflict();

        $this->assertDatabaseHas('school_registration_requests', [
            'id' => $registrationId,
            'status' => 'rejected',
        ], 'central_sqlite');
    }

    public function test_developer_can_view_registration_details(): void
    {
        $admin = $this->createPlatformAdmin();
        $registrationId = $this->createRegistration();

        DB::connection('central_sqlite')->table('school_registration_requests')
            ->where('id', $registrationId)
            ->update([
                'school_address' => '12 Unity Road, Ibadan',
                'review_notes' => 'Documents received for review.',
            ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/registrations/' . $registrationId)
            ->assertOk()
            ->assertSee('Example Academy')
            ->assertSee('owner@example.test')
            ->assertSee('12 Unity Road, Ibadan')
            ->assertSee('Documents received for review.')
            ->assertSee('Back to registrations');
    }

    public function test_support_admin_can_view_registration_details_without_review_actions(): void
    {
        $admin = $this->createPlatformAdmin('support');
        $registrationId = $this->createRegistration();

        $this->actingAs($admin, 'platform')
            ->get('/platform/registrations/' . $registrationId)
            ->assertOk()
            ->assertSee('Example Academy')
            ->assertDontSee('Approve & provision')
            ->assertDontSee('Reject request');
    }

    public function test_registration_detail_returns_not_found_for_unknown_request(): void
    {
        $admin = $this->createPlatformAdmin();

        $this->actingAs($admin, 'platform')
            ->get('/platform/registrations/9999')
            ->assertNotFound();
    }

    public function test_registration_list_can_search_school_and_contact_fields_with_status_filter(): void
    {
        $admin = $this->createPlatformAdmin();
        $registrationId = $this->createRegistration();

        DB::connection('central_sqlite')->table('school_registration_requests')->insert([
            'school_name' => 'Riverside College',
            'school_slug' => 'riverside-college',
            'school_type' => 'secondary',
            'contact_name' => 'Another Contact',
            'contact_email' => 'another@example.test',
            'contact_phone' => '+2348098765432',
            'status' => 'approved',
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin, 'platform')
            ->get('/platform/registrations?status=pending&q=owner%40example.test')
            ->assertOk()
            ->assertSee('Example Academy')
            ->assertDontSee('Riverside College')
            ->assertSee('name="q" value="owner@example.test"', false)
            ->assertSee('name="status" value="pending"', false)
            ->assertSee('Showing 1–1 of 1 matching requests.');
    }

    public function test_registration_export_contains_only_the_selected_status_and_search_matches(): void
    {
        $admin = $this->createPlatformAdmin();
        $this->createRegistration();

        DB::connection('central_sqlite')->table('school_registration_requests')->insert([
            'school_name' => 'Riverside College',
            'school_slug' => 'riverside-college',
            'school_type' => 'secondary',
            'contact_name' => 'Another Contact',
            'contact_email' => 'another@example.test',
            'contact_phone' => '+2348098765432',
            'status' => 'approved',
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);

        $response = $this->actingAs($admin, 'platform')
            ->get('/platform/registrations/export?status=pending&q=owner%40example.test');

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertHeader('content-disposition');

        $this->assertStringContainsString('Example Academy', $response->streamedContent());
        $this->assertStringContainsString('owner@example.test', $response->streamedContent());
        $this->assertStringNotContainsString('Riverside College', $response->streamedContent());
    }

    public function test_registration_export_escapes_spreadsheet_formulas(): void
    {
        $admin = $this->createPlatformAdmin();
        $registrationId = $this->createRegistration();

        DB::connection('central_sqlite')->table('school_registration_requests')
            ->where('id', $registrationId)
            ->update(['contact_name' => '=HYPERLINK("https://example.test","click")']);

        $response = $this->actingAs($admin, 'platform')
            ->get('/platform/registrations/export?status=all');

        $response->assertOk();
        $this->assertStringContainsString("'=HYPERLINK", $response->streamedContent());
    }

    public function test_support_admin_can_export_registration_records_read_only(): void
    {
        $admin = $this->createPlatformAdmin('support');
        $this->createRegistration();

        $this->actingAs($admin, 'platform')
            ->get('/platform/registrations/export?status=all')
            ->assertOk();
    }

    public function test_registration_search_rejects_queries_longer_than_one_hundred_characters(): void
    {
        $admin = $this->createPlatformAdmin();

        $this->actingAs($admin, 'platform')
            ->get('/platform/registrations?q=' . str_repeat('a', 101))
            ->assertNotFound();
    }

}

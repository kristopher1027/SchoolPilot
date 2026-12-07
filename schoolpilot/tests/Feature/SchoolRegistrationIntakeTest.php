<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchoolRegistrationIntakeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::connection('central_sqlite')->create('tenants', function ($table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::connection('central_sqlite')->create('school_registration_requests', function ($table): void {
            $table->id();
            $table->string('school_name', 150);
            $table->string('school_slug', 80)->unique();
            $table->string('school_type', 40);
            $table->string('contact_name', 150);
            $table->string('contact_email', 180);
            $table->string('contact_phone', 40);
            $table->string('school_address', 500)->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_public_school_registration_form_is_available(): void
    {
        $this->get('/register-school')->assertOk()->assertSee('Register your school');
    }

    public function test_school_registration_is_saved_as_pending_without_provisioning_a_tenant(): void
    {
        $response = $this->post('/register-school', [
            'school_name' => 'Bright Future Academy',
            'school_slug' => 'bright-future-academy',
            'school_type' => 'combined',
            'contact_name' => 'Ada School Owner',
            'contact_email' => 'OWNER@EXAMPLE.TEST',
            'contact_phone' => '+2348012345678',
            'school_address' => 'Port Harcourt, Rivers State',
        ]);

        $response->assertRedirect('/register-school');
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('school_registration_requests', [
            'school_slug' => 'bright-future-academy',
            'contact_email' => 'owner@example.test',
            'status' => 'pending',
        ], 'central_sqlite');

        $this->assertDatabaseMissing('tenants', [
            'id' => 'bright-future-academy',
        ], 'central_sqlite');
    }

    public function test_registration_rejects_invalid_school_slug(): void
    {
        $this->from('/register-school')->post('/register-school', [
            'school_name' => 'Bright Future Academy',
            'school_slug' => '../outside',
            'school_type' => 'combined',
            'contact_name' => 'Ada School Owner',
            'contact_email' => 'owner@example.test',
            'contact_phone' => '+2348012345678',
        ])->assertRedirect('/register-school')->assertSessionHasErrors('school_slug');

        $this->assertDatabaseCount('school_registration_requests', 0, 'central_sqlite');
    }

    public function test_registration_rejects_a_slug_already_owned_by_an_active_tenant(): void
    {
        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'existing-tenant',
            'data' => json_encode(['slug' => 'bright-future-academy', 'status' => 'active']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->from('/register-school')->post('/register-school', [
            'school_name' => 'Bright Future Academy',
            'school_slug' => 'bright-future-academy',
            'school_type' => 'combined',
            'contact_name' => 'Ada School Owner',
            'contact_email' => 'owner@example.test',
            'contact_phone' => '+2348012345678',
        ])->assertRedirect('/register-school')->assertSessionHasErrors('school_slug');

        $this->assertDatabaseCount('school_registration_requests', 0, 'central_sqlite');
    }

    public function test_registration_rejects_a_duplicate_pending_slug(): void
    {
        DB::connection('central_sqlite')->table('school_registration_requests')->insert([
            'school_name' => 'Existing School',
            'school_slug' => 'bright-future-academy',
            'school_type' => 'combined',
            'contact_name' => 'Existing Contact',
            'contact_email' => 'existing@example.test',
            'contact_phone' => '+2348012345678',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->from('/register-school')->post('/register-school', [
            'school_name' => 'Bright Future Academy',
            'school_slug' => 'bright-future-academy',
            'school_type' => 'combined',
            'contact_name' => 'Ada School Owner',
            'contact_email' => 'owner@example.test',
            'contact_phone' => '+2348012345678',
        ])->assertRedirect('/register-school')->assertSessionHasErrors('school_slug');

        $this->assertDatabaseCount('school_registration_requests', 1, 'central_sqlite');
    }

    public function test_honeypot_submission_does_not_create_a_registration_request(): void
    {
        $this->post('/register-school', [
            'website' => 'https://spam.example',
        ])->assertRedirect('/register-school')->assertSessionHas('status');

        $this->assertDatabaseCount('school_registration_requests', 0, 'central_sqlite');
    }
}

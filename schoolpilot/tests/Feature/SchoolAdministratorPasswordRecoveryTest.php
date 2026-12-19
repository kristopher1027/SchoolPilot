<?php

namespace Tests\Feature;

use App\Mail\SchoolPasswordResetMail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SchoolAdministratorPasswordRecoveryTest extends TestCase
{
    private string $tenantDirectory;
    private string $alphaDatabase;
    private string $betaDatabase;
    private string $previousTenantDirectory;
    private string $previousCentralDatabase;
    private string $previousTenantDatabase;
    private string $previousDefaultConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = bin2hex(random_bytes(6));
        $this->tenantDirectory = sys_get_temp_dir() . '/schoolpilot-password-reset-' . $suffix;
        mkdir($this->tenantDirectory, 0700, true);
        $this->alphaDatabase = 'reset-alpha-' . $suffix . '.sqlite';
        $this->betaDatabase = 'reset-beta-' . $suffix . '.sqlite';

        $this->previousTenantDirectory = (string) config('tenancy.database.sqlite.path');
        $this->previousCentralDatabase = (string) config('database.connections.central_sqlite.database');
        $this->previousTenantDatabase = (string) config('database.connections.tenant_sqlite.database');
        $this->previousDefaultConnection = DB::getDefaultConnection();

        Config::set('tenancy.database.sqlite.path', $this->tenantDirectory);
        Config::set('session.driver', 'array');
        Config::set('database.connections.central_sqlite.database', ':memory:');
        DB::purge('central_sqlite');

        Schema::connection('central_sqlite')->create('tenants', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        $this->createTenant($this->alphaDatabase, 'alpha', 'admin-alpha@example.test');
        $this->createTenant($this->betaDatabase, 'beta', 'admin-beta@example.test');
    }

    protected function tearDown(): void
    {
        DB::purge('tenant_sqlite');
        DB::purge('central_sqlite');

        Config::set('database.connections.central_sqlite.database', $this->previousCentralDatabase);
        Config::set('tenancy.database.sqlite.path', $this->previousTenantDirectory);
        Config::set('database.connections.tenant_sqlite.database', $this->previousTenantDatabase);
        DB::setDefaultConnection($this->previousDefaultConnection);

        @unlink($this->tenantDirectory . '/' . $this->alphaDatabase);
        @unlink($this->tenantDirectory . '/' . $this->betaDatabase);
        @rmdir($this->tenantDirectory);

        parent::tearDown();
    }

    public function test_unique_school_administrator_receives_a_hashed_single_use_reset_token(): void
    {
        Mail::fake();

        $this->from('/password/forgot')->post('/password/forgot', [
            'email' => 'admin-alpha@example.test',
        ])->assertRedirect('/password/forgot')
            ->assertSessionHas('status', 'If an active school administrator account matches that email, a password reset link has been sent.');

        Mail::assertSent(SchoolPasswordResetMail::class, function (SchoolPasswordResetMail $mail): bool {
            $path = parse_url($mail->resetUrl, PHP_URL_PATH);
            return is_string($path) && str_contains($path, '/school/alpha/password/reset/');
        });

        $token = $this->tokenFromMail();
        $this->useTenant($this->alphaDatabase);

        $stored = DB::connection('tenant_sqlite')->table('school_password_reset_tokens')->first();
        $this->assertNotNull($stored);
        $this->assertSame(hash('sha256', $token), $stored->token_hash);
        $this->assertNotSame($token, $stored->token_hash);
        $this->assertNull($stored->used_at);
    }

    public function test_reset_changes_only_the_matching_tenant_and_rejects_token_reuse(): void
    {
        $token = 'alpha-reset-token-' . bin2hex(random_bytes(12));
        $this->insertResetToken($this->alphaDatabase, 1, $token);

        $url = URL::temporarySignedRoute('school.password.reset', now()->addHour(), [
            'school' => 'alpha',
            'token' => $token,
        ]);

        $this->get($url)->assertOk()->assertSee('Choose a new password');

        $this->post($url, [
            'password' => 'Another-Secure-Password-2026',
            'password_confirmation' => 'Another-Secure-Password-2026',
        ])->assertRedirect('/login');

        $this->useTenant($this->alphaDatabase);
        $alpha = DB::connection('tenant_sqlite')->table('users')->where('id', 1)->first();
        $this->assertTrue(Hash::check('Another-Secure-Password-2026', $alpha->password));
        $this->assertNotNull(DB::connection('tenant_sqlite')->table('school_password_reset_tokens')->value('used_at'));

        $this->useTenant($this->betaDatabase);
        $beta = DB::connection('tenant_sqlite')->table('users')->where('id', 1)->first();
        $this->assertTrue(Hash::check('Initial-Tenant-Password-2026', $beta->password));

        $this->post($url, [
            'password' => 'Third-Secure-Password-2026',
            'password_confirmation' => 'Third-Secure-Password-2026',
        ])->assertGone();
    }

    public function test_expired_reset_token_is_rejected(): void
    {
        $token = 'expired-reset-token-' . bin2hex(random_bytes(12));
        $this->insertResetToken($this->alphaDatabase, 1, $token, now()->subMinute());

        $url = URL::temporarySignedRoute('school.password.reset', now()->addHour(), [
            'school' => 'alpha',
            'token' => $token,
        ]);

        $this->get($url)->assertGone();
    }

    public function test_ambiguous_or_unknown_email_does_not_send_a_reset_email(): void
    {
        Mail::fake();

        $this->useTenant($this->betaDatabase);
        DB::connection('tenant_sqlite')->table('users')->insert([
            'id' => 2,
            'name' => 'Duplicate Administrator',
            'email' => 'admin-alpha@example.test',
            'password' => Hash::make('Initial-Tenant-Password-2026'),
            'role' => 'school_admin',
            'is_active' => true,
            'must_change_password' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->from('/password/forgot')->post('/password/forgot', ['email' => 'admin-alpha@example.test'])
            ->assertRedirect('/password/forgot')
            ->assertSessionHas('status');

        $this->from('/password/forgot')->post('/password/forgot', ['email' => 'not-found@example.test'])
            ->assertRedirect('/password/forgot')
            ->assertSessionHas('status');

        Mail::assertNothingSent();
    }

    private function createTenant(string $filename, string $slug, string $email): void
    {
        $path = $this->tenantDirectory . '/' . $filename;
        touch($path);
        $this->useTenant($filename);

        Schema::connection('tenant_sqlite')->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });

        Schema::connection('tenant_sqlite')->create('school_password_reset_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        DB::connection('tenant_sqlite')->table('users')->insert([
            'id' => 1,
            'name' => ucfirst($slug) . ' Administrator',
            'email' => $email,
            'password' => Hash::make('Initial-Tenant-Password-2026'),
            'role' => 'school_admin',
            'is_active' => true,
            'must_change_password' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => $slug . '-tenant',
            'data' => json_encode([
                'slug' => $slug,
                'status' => 'active',
                'db_name' => $filename,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertResetToken(string $database, int $userId, string $token, $expiresAt = null): void
    {
        $this->useTenant($database);
        DB::connection('tenant_sqlite')->table('school_password_reset_tokens')->insert([
            'user_id' => $userId,
            'token_hash' => hash('sha256', $token),
            'expires_at' => $expiresAt ?? now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function useTenant(string $database): void
    {
        Config::set('database.connections.tenant_sqlite.database', $this->tenantDirectory . '/' . $database);
        DB::purge('tenant_sqlite');
    }

    private function tokenFromMail(): string
    {
        $mail = null;
        Mail::assertSent(SchoolPasswordResetMail::class, function (SchoolPasswordResetMail $sent) use (&$mail): bool {
            $mail = $sent;
            return true;
        });

        $path = (string) parse_url($mail->resetUrl, PHP_URL_PATH);
        $token = basename($path);

        return $token;
    }
}

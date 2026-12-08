<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureActiveSubscription;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnsureActiveSubscriptionTest extends TestCase
{
    private string $directory;
    private string $centralPath;
    private string $previousCentralPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/schoolpilot-subscriptions-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700, true);
        $this->centralPath = $this->directory . '/central.sqlite';
        touch($this->centralPath);
        $this->previousCentralPath = (string) config('database.connections.central_sqlite.database');

        Config::set('database.connections.central_sqlite.database', $this->centralPath);
        DB::purge('central_sqlite');

        Schema::connection('central_sqlite')->create('tenants', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });
        Schema::connection('central_sqlite')->create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->string('school_id');
            $table->string('plan');
            $table->decimal('amount', 12, 2);
            $table->date('starts_at');
            $table->date('ends_at');
            $table->string('status')->default('active');
            $table->timestamps();
        });

        DB::connection('central_sqlite')->table('tenants')->insert([
            'id' => 'alpha-id',
            'data' => json_encode(['slug' => 'alpha']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Route::middleware(EnsureActiveSubscription::class)
            ->get('/_subscription-check/{school}', fn () => response('workspace'));
    }

    protected function tearDown(): void
    {
        DB::purge('central_sqlite');
        Config::set('database.connections.central_sqlite.database', $this->previousCentralPath);
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->directory);

        parent::tearDown();
    }

    private function createSubscription(string $status, string $startsAt, string $endsAt): void
    {
        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => 'alpha-id',
            'plan' => 'Standard',
            'amount' => 25000,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_active_subscription_allows_workspace_access(): void
    {
        $this->createSubscription('active', now()->subDay()->toDateString(), now()->addDay()->toDateString());

        $this->get('/_subscription-check/alpha')->assertOk()->assertSee('workspace');
    }

    public function test_active_free_trial_allows_workspace_access_through_its_last_day(): void
    {
        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => 'alpha-id',
            'plan' => 'Free Trial',
            'amount' => 0,
            'starts_at' => now()->subDays(29)->toDateString(),
            'ends_at' => now()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/_subscription-check/alpha')->assertOk()->assertSee('workspace');
    }

    public function test_future_paid_subscription_does_not_interrupt_an_active_trial(): void
    {
        $this->createSubscription('active', now()->toDateString(), now()->addDays(29)->toDateString());

        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => 'alpha-id',
            'plan' => 'Standard',
            'amount' => 25000,
            'starts_at' => now()->addDays(30)->toDateString(),
            'ends_at' => now()->addYear()->toDateString(),
            'status' => 'active',
            'created_at' => now()->addSecond(),
            'updated_at' => now()->addSecond(),
        ]);

        $this->get('/_subscription-check/alpha')->assertOk()->assertSee('workspace');
    }

    public function test_expired_free_trial_pauses_workspace_access(): void
    {
        DB::connection('central_sqlite')->table('subscriptions')->insert([
            'school_id' => 'alpha-id',
            'plan' => 'Free Trial',
            'amount' => 0,
            'starts_at' => now()->subDays(31)->toDateString(),
            'ends_at' => now()->subDay()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/_subscription-check/alpha')
            ->assertStatus(402)
            ->assertSee('School subscription needs attention')
            ->assertSee('trial expired')
            ->assertSee('30-day free trial has ended');
    }

    public function test_expired_subscription_pauses_workspace_access(): void
    {
        $this->createSubscription('active', now()->subMonth()->toDateString(), now()->subDay()->toDateString());

        $this->get('/_subscription-check/alpha')
            ->assertStatus(402)
            ->assertSee('School subscription needs attention');
    }

    public function test_cancelled_subscription_pauses_workspace_access(): void
    {
        $this->createSubscription('cancelled', now()->subDay()->toDateString(), now()->addMonth()->toDateString());

        $this->get('/_subscription-check/alpha')
            ->assertStatus(402)
            ->assertSee('School subscription needs attention');
    }

    public function test_future_subscription_does_not_activate_workspace_early(): void
    {
        $this->createSubscription('active', now()->addDay()->toDateString(), now()->addMonth()->toDateString());

        $this->get('/_subscription-check/alpha')
            ->assertStatus(402)
            ->assertSee('School subscription needs attention');
    }

    public function test_tenant_without_subscription_remains_accessible_during_rollout(): void
    {
        $this->get('/_subscription-check/alpha')->assertOk()->assertSee('workspace');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central_sqlite';

    public function up(): void
    {
        Schema::connection($this->connection)->create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 80);
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('currency', 3)->default('NGN');
            $table->string('billing_cycle', 20)->default('annual');
            $table->unsignedInteger('student_limit')->nullable();
            $table->unsignedInteger('database_quota_mb')->nullable();
            $table->unsignedInteger('file_storage_quota_mb')->nullable();
            $table->boolean('is_custom_pricing')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::connection($this->connection)->table('subscription_plans')->insert([
            [
                'code' => 'starter',
                'name' => 'Starter',
                'amount' => 120000,
                'currency' => 'NGN',
                'billing_cycle' => 'annual',
                'student_limit' => 200,
                'database_quota_mb' => 250,
                'file_storage_quota_mb' => 1024,
                'is_custom_pricing' => false,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'growth',
                'name' => 'Growth',
                'amount' => 220000,
                'currency' => 'NGN',
                'billing_cycle' => 'annual',
                'student_limit' => 500,
                'database_quota_mb' => 500,
                'file_storage_quota_mb' => 3072,
                'is_custom_pricing' => false,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'professional',
                'name' => 'Professional',
                'amount' => 360000,
                'currency' => 'NGN',
                'billing_cycle' => 'annual',
                'student_limit' => 1000,
                'database_quota_mb' => 1024,
                'file_storage_quota_mb' => 5120,
                'is_custom_pricing' => false,
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'enterprise',
                'name' => 'Enterprise',
                'amount' => null,
                'currency' => 'NGN',
                'billing_cycle' => 'annual',
                'student_limit' => null,
                'database_quota_mb' => null,
                'file_storage_quota_mb' => null,
                'is_custom_pricing' => true,
                'is_active' => true,
                'sort_order' => 4,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('subscription_plans');
    }
};

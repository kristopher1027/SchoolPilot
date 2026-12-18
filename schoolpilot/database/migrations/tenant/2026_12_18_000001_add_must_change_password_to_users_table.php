<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant_sqlite';

    public function up(): void
    {
        Schema::connection('tenant_sqlite')->table('users', function (Blueprint $table): void {
            $table->boolean('must_change_password')->default(false);
        });
    }

    public function down(): void
    {
        Schema::connection('tenant_sqlite')->table('users', function (Blueprint $table): void {
            $table->dropColumn('must_change_password');
        });
    }
};

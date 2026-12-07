<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central_sqlite';

    public function up(): void
    {
        Schema::connection($this->connection)->create('school_registration_requests', function (Blueprint $table) {
            $table->id();
            $table->string('school_name', 150);
            $table->string('school_slug', 80)->unique();
            $table->string('school_type', 40);
            $table->string('contact_name', 150);
            $table->string('contact_email', 180);
            $table->string('contact_phone', 40);
            $table->string('school_address', 500)->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('school_registration_requests');
    }
};

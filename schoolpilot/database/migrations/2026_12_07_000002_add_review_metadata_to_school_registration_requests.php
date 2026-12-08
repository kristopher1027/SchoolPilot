<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'central_sqlite';

    public function up(): void
    {
        Schema::connection($this->connection)->table('school_registration_requests', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->index();
            $table->text('review_notes')->nullable();
            $table->string('tenant_id')->nullable()->index();
            $table->timestamp('provisioned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('school_registration_requests', function (Blueprint $table) {
            $table->dropColumn(['reviewed_by', 'review_notes', 'tenant_id', 'provisioned_at']);
        });
    }
};

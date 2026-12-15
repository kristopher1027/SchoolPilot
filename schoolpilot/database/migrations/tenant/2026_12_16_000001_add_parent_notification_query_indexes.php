<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parent_notifications', function (Blueprint $table) {
            $table->index(
                ['user_id', 'student_id', 'created_at'],
                'parent_notifications_user_student_created_idx'
            );
            $table->index(
                ['user_id', 'student_id', 'read_at'],
                'parent_notifications_user_student_read_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('parent_notifications', function (Blueprint $table) {
            $table->dropIndex('parent_notifications_user_student_created_idx');
            $table->dropIndex('parent_notifications_user_student_read_idx');
        });
    }
};

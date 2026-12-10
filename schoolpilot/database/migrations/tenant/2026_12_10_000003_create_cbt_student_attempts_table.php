<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbt_student_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cbt_assessment_id')->constrained('cbt_assessments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('submitted_at')->nullable();
            $table->string('status', 20)->default('in_progress');
            $table->decimal('score', 8, 2)->default(0);
            $table->decimal('total_marks', 8, 2)->default(0);
            $table->boolean('requires_manual_marking')->default(false);
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();
            $table->unique(['cbt_assessment_id', 'student_id'], 'cbt_student_single_attempt_unique');
            $table->index(['student_id', 'status']);
        });

        Schema::create('cbt_student_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cbt_student_attempt_id')->constrained('cbt_student_attempts')->cascadeOnDelete();
            $table->foreignId('cbt_question_id')->constrained('cbt_questions')->cascadeOnDelete();
            $table->text('answer_text')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->decimal('marks_awarded', 8, 2)->default(0);
            $table->boolean('requires_manual_marking')->default(false);
            $table->timestamps();
            $table->unique(['cbt_student_attempt_id', 'cbt_question_id'], 'cbt_student_answer_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_student_answers');
        Schema::dropIfExists('cbt_student_attempts');
    }
};

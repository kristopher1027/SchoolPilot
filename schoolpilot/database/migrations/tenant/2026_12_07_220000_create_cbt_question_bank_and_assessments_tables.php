<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('question_type', 30);
            $table->text('prompt');
            $table->json('options')->nullable();
            $table->text('correct_answer')->nullable();
            $table->text('explanation')->nullable();
            $table->decimal('default_marks', 6, 2)->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['section_id', 'subject_id', 'is_active']);
        });

        Schema::create('cbt_assessments', function (Blueprint $table) {
            $table->id();
            $table->string('title', 180);
            $table->text('instructions')->nullable();
            $table->foreignId('class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('show_results')->default(true);
            $table->timestamps();
            $table->index(['class_id', 'subject_id', 'academic_session_id', 'term_id']);
            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('cbt_assessment_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cbt_assessment_id')->constrained('cbt_assessments')->cascadeOnDelete();
            $table->foreignId('cbt_question_id')->constrained('cbt_questions')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->decimal('marks', 6, 2);
            $table->timestamps();
            $table->unique(['cbt_assessment_id', 'cbt_question_id'], 'cbt_assessment_question_unique');
            $table->unique(['cbt_assessment_id', 'position'], 'cbt_assessment_position_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_assessment_questions');
        Schema::dropIfExists('cbt_assessments');
        Schema::dropIfExists('cbt_questions');
    }
};

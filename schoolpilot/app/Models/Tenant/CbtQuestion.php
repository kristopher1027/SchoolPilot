<?php

namespace App\\Models\\Tenant;

use Illuminate\\Database\\Eloquent\\Model;

class CbtQuestion extends Model
{
    protected $connection = 'tenant_sqlite';

    protected $fillable = [
        'section_id', 'subject_id', 'created_by', 'question_type',
        'prompt', 'options', 'correct_answer', 'explanation',
        'default_marks', 'is_active',
    ];

    protected $casts = [
        'options' => 'array',
        'default_marks' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function assessments()
    {
        return $this->belongsToMany(CbtAssessment::class, 'cbt_assessment_questions', 'cbt_question_id', 'cbt_assessment_id')
            ->withPivot(['position', 'marks'])
            ->withTimestamps();
    }
}

<?php

namespace App\\Models\\Tenant;

use Illuminate\\Database\\Eloquent\\Model;

class CbtAssessment extends Model
{
    protected $connection = 'tenant_sqlite';

    protected $fillable = [
        'title', 'instructions', 'class_id', 'subject_id',
        'academic_session_id', 'term_id', 'created_by',
        'duration_minutes', 'starts_at', 'ends_at', 'status',
        'shuffle_questions', 'show_results',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'shuffle_questions' => 'boolean',
        'show_results' => 'boolean',
    ];

    public function questions()
    {
        return $this->belongsToMany(CbtQuestion::class, 'cbt_assessment_questions', 'cbt_assessment_id', 'cbt_question_id')
            ->withPivot(['position', 'marks'])
            ->withTimestamps()
            ->orderByPivot('position');
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function academicSession()
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function term()
    {
        return $this->belongsTo(Term::class);
    }
}

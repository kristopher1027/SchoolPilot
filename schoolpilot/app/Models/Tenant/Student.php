<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    /** Tenant records must always resolve against the active school's database. */
    protected $connection = 'tenant_sqlite';

    protected $fillable = [
        'admission_no', 'first_name', 'last_name', 'middle_name', 'gender',
        'date_of_birth', 'photo_url', 'section_id', 'class_id', 'date_admitted', 'status',
        'address', 'blood_group', 'genotype', 'allergies',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'date_admitted' => 'date',
    ];

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function guardians()
    {
        return $this->belongsToMany(Guardian::class, 'student_parents', 'student_id', 'parent_id')
            ->withPivot('is_primary', 'relationship', 'is_emergency_contact', 'can_pickup')
            ->withTimestamps();
    }

    public function resultApprovals()
    {
        return $this->hasMany(ResultApproval::class);
    }

    public function enrollmentHistory()
    {
        return $this->hasMany(StudentEnrollmentHistory::class)->latest('effective_on')->latest('id');
    }
}

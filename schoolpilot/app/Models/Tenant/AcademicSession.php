<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class AcademicSession extends Model
{
    /** Academic records belong to the active school's tenant database. */
    protected $connection = 'tenant_sqlite';

    protected $fillable = ['name', 'start_date', 'end_date', 'is_current'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
    ];

    public function terms()
    {
        return $this->hasMany(Term::class);
    }
}

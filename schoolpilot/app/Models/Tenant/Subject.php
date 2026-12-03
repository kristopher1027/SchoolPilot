<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    /** Academic records belong to the active school's tenant database. */
    protected $connection = 'tenant_sqlite';

    protected $fillable = ['name', 'code', 'section_id', 'department_id'];

    public function section()
    {
        return $this->belongsTo(Section::class);
    }
}
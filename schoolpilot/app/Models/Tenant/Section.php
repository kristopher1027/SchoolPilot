<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class Section extends Model
{
    /** Academic records belong to the active school's tenant database. */
    protected $connection = 'tenant_sqlite';

    protected $fillable = ['name', 'code'];
}
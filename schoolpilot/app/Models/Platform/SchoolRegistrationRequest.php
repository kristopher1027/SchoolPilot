<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;

class SchoolRegistrationRequest extends Model
{
    protected $connection = 'central_sqlite';

    protected $fillable = [
        'school_name',
        'school_slug',
        'school_type',
        'contact_name',
        'contact_email',
        'contact_phone',
        'school_address',
        'status',
        'reviewed_by',
        'review_notes',
        'tenant_id',
        'provisioned_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'provisioned_at' => 'datetime',
    ];
}

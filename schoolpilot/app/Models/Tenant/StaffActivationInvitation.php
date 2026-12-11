<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class StaffActivationInvitation extends Model
{
    protected $connection = 'tenant_sqlite';

    protected $fillable = ['user_id', 'token_hash', 'expires_at', 'used_at'];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

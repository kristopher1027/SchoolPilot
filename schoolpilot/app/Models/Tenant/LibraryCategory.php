<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class LibraryCategory extends Model
{
    /** Library records belong to the active school's database. */
    protected $connection = 'tenant_sqlite';

    protected $fillable = ['name', 'description'];

    public function books()
    {
        return $this->hasMany(LibraryBook::class, 'category_id');
    }
}
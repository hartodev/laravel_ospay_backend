<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComplaintMessage extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['is_admin' => 'boolean'];
}

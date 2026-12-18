<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Hasil cek tagihan (pascabayar) yang menunggu dibayar. Nominal dikunci di server. */
class PascaInquiry extends Model
{
    protected $table = 'pasca_inquiries';

    protected $guarded = [];

    protected $casts = [
        'nominal' => 'integer',
        'admin' => 'integer',
        'price' => 'integer',
        'cost' => 'integer',
        'total_user' => 'integer',
        'total_agent' => 'integer',
        'detail' => 'array',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uuid ??= (string) Str::uuid();
        });
    }
}
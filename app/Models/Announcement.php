<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Pengumuman superadmin: notifikasi HP, dan tampil di Beranda web selama 7 hari. */
class Announcement extends Model
{
    public const AUDIENCES = ['all' => 'Semua pengguna', 'agen' => 'Agen saja', 'user' => 'Pelanggan saja'];

    public const WEB_DAYS = 7;

    protected $guarded = [];

    protected $hidden = ['created_by', 'devices', 'updated_at'];

    public function scopeFor(Builder $query, User $user): Builder
    {
        return $query->whereIn('audience', ['all', $user->role]);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

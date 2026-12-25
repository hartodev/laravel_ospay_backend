<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin IdeHelperDeposits
 */
class Deposits extends Model
{
    use HasFactory;

    protected $guarded = [];
       protected $casts = [
            'amount' => 'integer',
            'midtrans_response' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
            'fee_admin' => 'integer',
            'fee_service' => 'integer',
            'fee_gateway' => 'integer',
            'total' => 'integer',
    ];

    /** Biaya Midtrans yang sebenarnya tidak ditampilkan ke agen. */
    protected $hidden = ['fee_gateway'];

    /** Yang harus dibayar agen: nominal saldo + biaya. */
    public function payable(): int
    {
        return (int) ($this->total ?? $this->amount);
    }
    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Status Helpers
    |--------------------------------------------------------------------------
    */

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isSuccess(): bool
    {
        return $this->status === 'success';
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }
}

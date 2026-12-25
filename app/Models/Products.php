<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin IdeHelperProducts
 */
class Products extends Model
{
    use HasFactory;

    /** Produk yang sengaja tidak dijual (token PLN di bawah 20.000). Tetap tersembunyi walau sinkronisasi IAK mengaktifkannya. */
    public const HIDDEN_CODES = ['hpln5000', 'hpln10000', 'hpln15000'];

    protected $guarded = [];

    /** Harga modal dan data mentah IAK tidak ikut keluar di JSON API. */
    protected $hidden = [
        'base_price',
        'raw_response',
    ];
     protected $casts = [
            'base_price' => 'integer',
            'price_user' => 'integer',
            'price_agent' => 'integer',
            'price_guest' => 'integer',
            'raw_response' => 'array',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function transactions()
    {
        return $this->hasMany(Transactions::class, 'product_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Price Helpers
    |--------------------------------------------------------------------------
    */

    public function priceForRole(string $role): int
    {
        return match ($role) {
            'user' => $this->price_user,
            'agen' => $this->price_agent,
            default => throw new \InvalidArgumentException(
                "Role tidak memiliki harga produk: {$role}"
            ),
        };
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && ! in_array($this->product_code, self::HIDDEN_CODES, true);
    }

    /**
     * Produk yang benar-benar berasal dari IAK (sync API atau import price list).
     * Keduanya selalu mengisi raw_response; produk dummy/seeder/manual tidak.
     */
    public function scopeSyncedFromIak($query)
    {
        return $query->whereNotNull('raw_response');
    }

    /** Produk aktif DAN hasil sinkron IAK: satu-satunya yang boleh dijual. */
    public function scopeSellable($query)
    {
        return $query->where('status', 'active')->whereNotIn('product_code', self::HIDDEN_CODES)->syncedFromIak();
    }

    public function isSyncedFromIak(): bool
    {
        return ! empty($this->raw_response);
    }

    public function commissionRules()
    {
        return $this->hasMany(CommissionRule::class, 'product_id');
}
}

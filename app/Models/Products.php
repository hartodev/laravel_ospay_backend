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

    /** Tagihan yang wajib mengirim nominal ke IAK. OSPay belum punya isian nominalnya, jadi tidak dijual. */
    public const OPEN_AMOUNT_CODES = [
        'ASTRAPAY', 'DANA', 'DANAB', 'EZEETUNAI', 'GOPAY', 'GOPAYB', 'ISAKU', 'JAKONEPAY',
        'LINKAJA', 'NEOPAY', 'OVO', 'PAYTREN', 'SHOPEEPAY', 'SHOPEEPAYB',
    ];

    /** Layanan kembar: kode cadangan => kode utama yang ditampilkan ke pelanggan. */
    public const BACKUP_CODES = [
        'PLNPOSTPAIDB' => 'PLNPOSTPAID', 'PLNPOSTPAIDC' => 'PLNPOSTPAID',
        'BPJSB' => 'BPJS',
        'HPMTRIXB' => 'HPMTRIX', 'HPXLB' => 'HPXL',
        'HPTSELB' => 'HPTSEL', 'HPTSELC' => 'HPTSEL', 'HPTSELD' => 'HPTSEL', 'HPTSELE' => 'HPTSEL',
        'SPEEDYB' => 'SPEEDY', 'SPEEDYC' => 'SPEEDY',
        'PGASB' => 'PGAS', 'FNMEGAB' => 'FNMEGA', 'FNWOMB' => 'FNWOM',
        'AETRA' => 'PAMJAYA', 'PALYJA' => 'PAMJAYA',
        'WABDG' => 'PDAMKAB.BANDUNG', 'WACLCP' => 'PDAMKAB.CILACAP', 'WACLCPB' => 'PDAMKAB.CILACAP',
        'WAINDMAYU' => 'PDAMKAB.INDRAMAYU', 'WABANJAR' => 'PDAMKOTA.BANJAR',
        'PDAM.BATANG' => 'PDAMKAB.BATANG', 'PDAMKAB.KARAWANGB' => 'PDAMKAB.KARAWANG',
        'PDAMKOTA.BANDUNGB' => 'PDAMKOTA.BANDUNG', 'PDAMKOTA.MALANGB' => 'PDAMKOTA.MALANG',
        'PDAMKOTA.SAMPITPY' => 'PDAMKOTA.SAMPIT', 'PDAMKOTA.TANGERANGB' => 'PDAMKOTA.TANGERANG',
        'PDAMKOTA.YOGYAKARTAB' => 'PDAMKOTA.YOGYAKARTA',
    ];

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
            'hidden_by_admin' => 'boolean',
    ];

    public static function needsAmount(?string $code): bool
    {
        $code = strtoupper((string) $code);

        return in_array($code, self::OPEN_AMOUNT_CODES, true) || str_contains($code, 'SMCC_CHURCH');
    }

    /** Produk baru yang langsung disembunyikan saat masuk; admin bisa membukanya satu per satu. */
    public static function hiddenByDefault(?string $code, ?string $type): bool
    {
        return self::needsAmount($code)
            || isset(self::BACKUP_CODES[(string) $code])
            || str_starts_with(strtolower((string) $type), 'esim');
    }

    /** Belum ada untung untuk user atau agen. */
    public function lacksMargin(): bool
    {
        return $this->category === 'prepaid'
            && ($this->price_user <= $this->base_price || $this->price_agent <= $this->base_price);
    }

    /** Produk prabayar yang dijual tetapi belum ada untungnya. Dipakai dashboard, komisi, dan daftar produk. */
    public function scopeNeedsMargin($query)
    {
        return $query->sellable()->where('category', 'prepaid')
            ->where(fn ($q) => $q->whereColumn('price_user', '<=', 'base_price')
                ->orWhereColumn('price_agent', '<=', 'base_price'));
    }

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
        return $this->status === 'active' && ! $this->hidden_by_admin && ! in_array($this->product_code, self::HIDDEN_CODES, true);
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
        return $query->where('status', 'active')->where('hidden_by_admin', false)->whereNotIn('product_code', self::HIDDEN_CODES)->syncedFromIak();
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

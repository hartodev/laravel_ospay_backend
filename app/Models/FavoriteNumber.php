<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Nomor tujuan yang disimpan pelanggan atau agen. */
class FavoriteNumber extends Model
{
    public const MAX_PER_USER = 100;

    /** Jenis nomor: pilihan yang muncul di halaman beli hanya yang sejenis. */
    public const KINDS = [
        'hp' => 'Nomor HP',
        'pln' => 'Meter PLN',
        'tagihan' => 'ID tagihan',
        'lainnya' => 'Lainnya',
    ];

    protected $guarded = [];

    protected $hidden = ['user_id', 'created_at', 'updated_at'];

    protected $appends = ['kind_label'];

    public function getKindLabelAttribute(): string
    {
        return self::KINDS[$this->kind] ?? 'Lainnya';
    }

    public static function kindFor(?string $type, ?string $category = null): string
    {
        $type = strtolower((string) $type);

        return match (true) {
            $category === 'postpaid' || str_starts_with($type, 'pasca-') => 'tagihan',
            str_contains($type, 'pulsa'), str_contains($type, 'data'), str_contains($type, 'telpon'), str_contains($type, 'sms') => 'hp',
            str_contains($type, 'pln') => 'pln',
            default => 'lainnya',
        };
    }

    /** Buang spasi dan tanda hubung di nomor yang seluruhnya angka. ID game atau email dibiarkan. */
    public static function clean(string $number): string
    {
        $number = trim($number);
        $digits = preg_replace('/[\s\-.]+/', '', $number);

        if (preg_match('/^\+?\d+$/', (string) $digits) !== 1) {
            return $number;
        }

        return preg_replace('/^\+?62(?=8)/', '0', (string) $digits);
    }
}

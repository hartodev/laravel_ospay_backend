<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Mencatat perubahan harga produk ke tabel product_price_logs. */
class PriceHistory
{
    public const FIELDS = ['base_price', 'price_user', 'price_agent', 'price_guest'];

    /**
     * Catat hanya kolom harga yang benar-benar berubah.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function log(int $productId, array $before, array $after, string $source): void
    {
        $row = self::row($productId, $before, $after, $source);

        if ($row !== null) {
            DB::table('product_price_logs')->insert($row);
        }
    }

    /** @return array<string, mixed>|null */
    public static function row(int $productId, array $before, array $after, string $source): ?array
    {
        $old = [];
        $new = [];

        foreach (self::FIELDS as $f) {
            if (! array_key_exists($f, $after)) {
                continue;
            }

            $a = isset($before[$f]) ? (int) $before[$f] : null;
            $b = $after[$f] === null ? null : (int) $after[$f];

            if ($a !== $b) {
                $old[$f] = $a;
                $new[$f] = $b;
            }
        }

        if ($new === []) {
            return null;
        }

        return [
            'product_id' => $productId,
            'user_id' => Auth::id(),
            'source' => $source,
            'before' => json_encode($old),
            'after' => json_encode($new),
            'created_at' => now(),
        ];
    }
}

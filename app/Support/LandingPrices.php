<?php

namespace App\Support;

use App\Models\Products;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Harga contoh di landing page diambil dari database (harga tamu), bukan angka tetap.
 * Nominal yang tidak punya produk aktif ditampilkan tanpa harga.
 */
class LandingPrices
{
    private const PULSA = [5000, 10000, 25000, 50000, 100000, 200000];

    private const PLN = [20000, 50000, 100000, 200000];

    /** @return array{pulsa: array<int, array{0:int,1:int|null}>, pln: array<int, array{0:int,1:int|null}>} */
    public static function get(): array
    {
        try {
            return Cache::remember('landing.prices.v1', 300, fn () => [
                'pulsa' => self::build('pulsa', self::PULSA),
                'pln' => self::build('pln', self::PLN),
            ]);
        } catch (Throwable $e) {
            return [
                'pulsa' => array_map(fn ($n) => [$n, null], self::PULSA),
                'pln' => array_map(fn ($n) => [$n, null], self::PLN),
            ];
        }
    }

    /** @param array<int, int> $nominals */
    private static function build(string $type, array $nominals): array
    {
        $min = [];

        $rows = Products::query()
            ->sellable()
            ->where('category', 'prepaid')
            ->where('type', $type)
            ->whereNotNull('price_guest')
            ->whereColumn('price_guest', '>', 'base_price')
            ->get(['name', 'price_guest']);

        foreach ($rows as $p) {
            if (! preg_match('/\d{1,3}(?:\.\d{3})+|\d{4,7}/', (string) $p->name, $m)) {
                continue;
            }

            $n = (int) str_replace('.', '', $m[0]);
            $price = (int) $p->price_guest;

            if (in_array($n, $nominals, true) && ($min[$n] ?? PHP_INT_MAX) > $price) {
                $min[$n] = $price;
            }
        }

        return array_map(fn ($n) => [$n, $min[$n] ?? null], $nominals);
    }
}
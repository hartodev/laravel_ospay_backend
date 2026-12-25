<?php

namespace App\Services\Iak;

use App\Models\Products;
use App\Support\PriceHistory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class ProductSyncService
{
    public function __construct(private PriceListService $priceListService) {}

    /**
     * Sinkronisasi base_price + status produk prepaid dari IAK.
     *
     * Produk existing: HANYA base_price, status, raw_response yang
     * diupdate. price_user/price_agent/brand/type/name/description
     * TIDAK disentuh - itu wilayah admin (lihat AdminProductController).
     *
     * Produk baru: insert lengkap, price_user = price_agent = base_price
     * (margin 0, WAJIB di-review admin sebelum dijual).
     *
     * @return array{created: int, updated: int}
     *
     * @throws RuntimeException kalau IAK me-return error (rc != '00')
     */
    public function sync(): array
    {
        if (! config('iak.is_production')) {
            throw new RuntimeException('Sync dikunci: aplikasi ini memakai IAK sandbox, harganya tidak boleh menimpa harga asli.');
        }

        $response = $this->priceListService->getAll();

        $rc = $response['data']['rc'] ?? null;

        if ($rc !== '00') {
            throw new RuntimeException(
                'Gagal ambil price list dari IAK: '
                    . ($response['data']['message'] ?? 'unknown error')
            );
        }

        $items = collect($response['data']['pricelist'] ?? [])
            ->filter(fn($item) => is_array($item) && isset($item['product_code']));

        if ($items->isEmpty()) {
            throw new RuntimeException('IAK mengirim daftar harga kosong. Tidak ada yang diubah.');
        }

        $created = 0;
        $updated = 0;

        foreach ($items as $item) {
            $status = strtolower(trim($item['status'] ?? '')) === 'active'
                ? 'active'
                : 'inactive';

            $price = (int) ($item['product_price'] ?? 0);

            // Tanpa harga modal produk tidak bisa dijual dengan benar.
            if ($price <= 0) {
                $status = 'inactive';
            }

            $product = Products::where('product_code', $item['product_code'])->first();

            if ($product) {
                $before = $product->only(PriceHistory::FIELDS);
                $change = ['status' => $status, 'raw_response' => $item]
                    + ($price > 0 ? ['base_price' => $price] : []);

                // hidden_by_admin tidak disentuh: produk yang disembunyikan admin tetap tersembunyi.
                $product->update($change);
                PriceHistory::log($product->id, $before, $change, 'sync');

                $updated++;
            } else {
                Products::create([
                    'category' => 'prepaid',
                    'product_code' => $item['product_code'],
                    'brand' => $item['product_description'] ?? null,
                    'type' => $item['product_type'] ?? null,
                    'name' => $item['product_nominal'] ?? $item['product_code'],
                    'description' => $item['product_details'] ?? null,
                    'base_price' => $price,
                    'price_user' => $price,
                    'price_agent' => $price,
                    'status' => $status,
                    'hidden_by_admin' => Products::hiddenByDefault($item['product_code'], $item['product_type'] ?? null),
                    'raw_response' => $item,
                ]);

                $created++;
            }
        }

        Cache::forever('products.last_sync', [
            'at' => now()->toIso8601String(),
            'message' => "{$created} produk baru, {$updated} diperbarui.",
        ]);

        return ['created' => $created, 'updated' => $updated];
    }

    /**
     * Untuk tombol Sync: sesudah modal diperbarui, harga jual yang tertinggal langsung dinaikkan.
     *
     * @return array{created: int, updated: int}
     */
    public function syncAndReprice(): array
    {
        @set_time_limit(300);
        $result = $this->sync();

        try {
            Artisan::call('products:price-tiers', ['--repair' => true, '--apply' => true]);
        } catch (Throwable $e) {
            report($e);
        }

        return $result;
    }
}

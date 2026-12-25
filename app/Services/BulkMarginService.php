<?php

namespace App\Services;

use App\Models\Products;
use App\Support\PriceHistory;
use Illuminate\Support\Facades\DB;

/** Atur harga jual banyak produk prabayar sekaligus: pratinjau lalu simpan (harga lama dicadangkan). */
class BulkMarginService
{
    /** Untung bersih minimal. Di bawah ini jadwal harian akan menaikkannya lagi. */
    public const MIN_USER = 100;
    public const MIN_AGENT = 50;

    /**
     * @param  array<string, mixed>  $o  type, brand, user_flat, user_percent, agent_flat, agent_percent, guest_over
     * @return array{changed:int, samples:array<int, array<string, mixed>>, batch:?string}
     */
    public function run(array $o, bool $apply = false): array
    {
        $batch = $apply ? date('YmdHis') : null;
        $changed = 0;
        $samples = [];

        $work = function () use ($o, $apply, $batch, &$changed, &$samples) {
            Products::query()
                ->syncedFromIak()
                ->where('category', 'prepaid')
                ->where('base_price', '>', 0)
                ->when($o['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
                ->when($o['brand'] ?? null, fn ($q, $v) => $q->where('brand', $v))
                ->select(['id', 'product_code', 'name', ...PriceHistory::FIELDS])
                ->chunkById(500, function ($chunk) use ($o, $apply, $batch, &$changed, &$samples) {
                    $backup = [];
                    $logs = [];

                    foreach ($chunk as $p) {
                        $old = $p->only(PriceHistory::FIELDS);
                        $new = array_filter(
                            $this->prices($old, $o),
                            fn ($v, $k) => $v !== $old[$k],
                            ARRAY_FILTER_USE_BOTH
                        );

                        if ($new === []) {
                            continue;
                        }

                        $changed++;

                        if (count($samples) < 12) {
                            $samples[] = ['code' => $p->product_code, 'name' => $p->name, 'old' => $old, 'new' => $new + $old];
                        }

                        if ($apply) {
                            $backup[] = [
                                'batch' => $batch,
                                'product_id' => $p->id,
                                'price_user' => $old['price_user'],
                                'price_agent' => $old['price_agent'],
                                'price_guest' => $old['price_guest'],
                                'created_at' => now(),
                            ];
                            $logs[] = PriceHistory::row($p->id, $old, $new, 'massal');
                            DB::table('products')->where('id', $p->id)->update($new + ['updated_at' => now()]);
                        }
                    }

                    if ($backup !== []) {
                        DB::table('product_price_backups')->insert($backup);
                        DB::table('product_price_logs')->insert($logs);
                    }
                });
        };

        $apply ? DB::transaction($work) : $work();

        return ['changed' => $changed, 'samples' => $samples, 'batch' => $batch];
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $o
     * @return array<string, int>
     */
    public function prices(array $old, array $o): array
    {
        $cost = (int) $old['base_price'];
        $user = (int) $old['price_user'];
        $new = [];

        if ($this->filled($o, 'user')) {
            // Biaya QRIS ditutup harga user, jadi angka yang diisi admin adalah untung bersih.
            $fee = max(0.0, min(20.0, (float) config('pasca.gateway_fee_percent', 0.78))) / 100;
            $margin = max(self::MIN_USER, $this->margin($cost, $o, 'user'));
            $user = $this->up(($cost + $margin) / (1 - $fee), 100);
            $new['price_user'] = $user;
            $new['price_guest'] = $this->up($user + max(0, (int) ($o['guest_over'] ?? 300)), 100);
        }

        if ($this->filled($o, 'agent')) {
            $margin = max(self::MIN_AGENT, $this->margin($cost, $o, 'agent'));
            $agent = $this->up($cost + $margin, 50);
            // Harga agen selalu di bawah harga user, tetapi tidak pernah di bawah modal.
            $new['price_agent'] = max($cost + 1, min($agent, $user > $cost ? $user - 50 : $agent));
        }

        return $new;
    }

    private function filled(array $o, string $who): bool
    {
        return filled($o["{$who}_flat"] ?? null) || filled($o["{$who}_percent"] ?? null);
    }

    private function margin(int $cost, array $o, string $who): int
    {
        return (int) ($o["{$who}_flat"] ?? 0)
            + (int) ceil($cost * (float) ($o["{$who}_percent"] ?? 0) / 100);
    }

    private function up(float $price, int $step): int
    {
        return (int) (ceil(round($price, 4) / $step) * $step);
    }
}

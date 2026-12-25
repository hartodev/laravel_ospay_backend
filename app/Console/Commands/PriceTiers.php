<?php

namespace App\Console\Commands;

use App\Models\Products;
use App\Support\PriceHistory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Harga jual bertingkat menurut modal, per peran (user, agen, tamu). Default HANYA pratinjau.
 *
 *   php artisan products:price-tiers                      (pratinjau semua produk prepaid aktif)
 *   php artisan products:price-tiers --type=pulsa         (pratinjau satu jenis)
 *   php artisan products:price-tiers --apply              (simpan; harga lama dicadangkan, tercetak nomor batch)
 *   php artisan products:price-tiers --revert=BATCH       (kembalikan harga dari cadangan batch itu)
 *
 * Tiap harga hanya diisi kalau BELUM diatur (user/agen: masih sama dengan modal, tamu: masih kosong).
 * Pakai --force untuk menimpa yang sudah diatur.
 */
class PriceTiers extends Command
{
    /** [modal mulai dari, untung tetap, untung persen dari modal (0.006 = 0,6%), pembulatan ke atas] */
    public const TINGKAT_USER = [
        [0, 300, 0.0, 100],
        [10000, 350, 0.0, 100],
        [30000, 500, 0.0, 100],
        [100000, 600, 0.006, 500],
        [500000, 0, 0.005, 1000],
    ];

    public const TINGKAT_AGEN = [
        [0, 150, 0.0, 50],
        [10000, 200, 0.0, 50],
        [30000, 300, 0.0, 100],
        [100000, 400, 0.003, 100],
        [500000, 0, 0.0025, 500],
    ];

    protected $signature = 'products:price-tiers
        {--type= : Filter kolom type (persis, mis. pulsa, data, pln)}
        {--brand= : Filter kolom brand (persis, mis. Telkomsel)}
        {--fee=0.78 : Biaya QRIS (persen) yang ditutup harga user}
        {--guest-over-user=300 : Harga tamu = harga user + rupiah ini}
        {--force : Timpa juga harga yang sudah pernah diatur}
        {--repair : Naikkan hanya harga yang marginnya tipis/tamu di bawah user (untuk jadwal harian)}
        {--apply : Simpan perubahan (tanpa ini hanya pratinjau)}
        {--revert= : Kembalikan harga dari batch cadangan}';

    protected $description = 'Atur harga user/agen/tamu bertingkat menurut modal (pratinjau, terapkan, kembalikan).';

    /**
     * Harga dari tabel tingkat. $biayaPersen > 0 dibebankan ke pembeli (harga dibagi 1 - biaya).
     */
    public static function hitung(array $tingkat, int $modal, float $biayaPersen = 0.0): int
    {
        $t = $tingkat[0];

        foreach ($tingkat as $x) {
            if ($modal >= $x[0]) {
                $t = $x;
            }
        }

        [, $tetap, $persen, $bulat] = $t;

        $untung = max((float) $tetap, $persen * $modal);
        $rate = max(0.0, min(0.2, $biayaPersen / 100));
        $harga = (int) ceil(($modal + $untung) / (1 - $rate));
        $harga = (int) (ceil($harga / max(1, $bulat)) * max(1, $bulat));

        return max($harga, $modal + 1);
    }

    public function handle(): int
    {
        if ($this->option('revert') !== null) {
            return $this->kembalikan((string) $this->option('revert'));
        }

        $fee = (float) $this->option('fee');
        $atas = (int) $this->option('guest-over-user');
        $force = (bool) $this->option('force');
        $apply = (bool) $this->option('apply');
        $repair = (bool) $this->option('repair');
        $batch = date('YmdHis');

        if ($apply) {
            $this->pastikanTabelCadangan();
        }

        $query = Products::query()
            ->syncedFromIak()
            ->where('category', 'prepaid')
            ->where('status', 'active')
            ->where('base_price', '>', 0)
            ->when($this->option('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($this->option('brand'), fn ($q, $v) => $q->where('brand', $v));

        $diubah = 0;
        $jumlah = ['user' => 0, 'agen' => 0, 'tamu' => 0];
        $untungUser = 0;
        $untungAgen = 0;
        $contoh = [];

        $query->orderBy('id')->chunkById(500, function ($chunk) use ($fee, $atas, $force, $repair, $apply, $batch, &$diubah, &$jumlah, &$untungUser, &$untungAgen, &$contoh) {
            $cadangan = [];

            foreach ($chunk as $p) {
                $modal = (int) $p->base_price;
                $baru = [];

                $user = (int) $p->price_user;

                if ($force || $user <= $modal || ($repair && $user - (int) round($user * $fee / 100) - $modal < 100)) {
                    $user = self::hitung(self::TINGKAT_USER, $modal, $fee);
                    $baru['price_user'] = $user;
                    $jumlah['user']++;
                    $untungUser += $user - (int) round($user * $fee / 100) - $modal;
                }

                $agen = (int) $p->price_agent;

                if ($force || $agen <= $modal || ($repair && $agen - $modal < 50)) {
                    // Harga agen selalu di bawah harga user.
                    $agen = min(self::hitung(self::TINGKAT_AGEN, $modal), max($modal + 1, $user - 50));
                    $baru['price_agent'] = $agen;
                    $jumlah['agen']++;
                    $untungAgen += $agen - $modal;
                }

                if (($force || $p->price_guest === null || ($repair && (int) $p->price_guest < $user)) && $user > $modal) {
                    $baru['price_guest'] = (int) (ceil(($user + $atas) / 100) * 100);
                    $jumlah['tamu']++;
                }

                if ($baru === []) {
                    continue;
                }

                $diubah++;

                if (count($contoh) < 10) {
                    $contoh[] = [
                        $p->product_code,
                        $modal,
                        $baru['price_user'] ?? $p->price_user,
                        $baru['price_agent'] ?? $p->price_agent,
                        $baru['price_guest'] ?? ($p->price_guest ?? '-'),
                    ];
                }

                if ($apply) {
                    $cadangan[] = [
                        'batch' => $batch,
                        'product_id' => $p->id,
                        'price_user' => $p->price_user,
                        'price_agent' => $p->price_agent,
                        'price_guest' => $p->price_guest,
                        'created_at' => now(),
                    ];

                    Products::query()->whereKey($p->id)->update($baru);
                    PriceHistory::log($p->id, $p->only(PriceHistory::FIELDS), $baru, 'otomatis');
                }
            }

            if ($apply && $cadangan !== []) {
                DB::table('product_price_backups')->insert($cadangan);
            }
        });

        if ($diubah === 0) {
            $this->warn('Tidak ada produk yang perlu diubah. Cek --type/--brand, pastikan produk sudah disinkron dan aktif, atau pakai --force untuk menimpa harga lama.');

            return self::SUCCESS;
        }

        $this->table(['Kode', 'Modal', 'Harga user', 'Harga agen', 'Harga tamu'], $contoh);
        $this->line("Produk diubah: {$diubah} (user {$jumlah['user']}, agen {$jumlah['agen']}, tamu {$jumlah['tamu']})");

        if ($jumlah['user'] > 0) {
            $this->line('Rata-rata untung user setelah biaya QRIS: Rp' . number_format($untungUser / $jumlah['user'], 0, ',', '.'));
        }

        if ($jumlah['agen'] > 0) {
            $this->line('Rata-rata untung dari agen: Rp' . number_format($untungAgen / $jumlah['agen'], 0, ',', '.'));
        }

        if ($apply) {
            $this->info("Tersimpan. Nomor batch cadangan: {$batch}. Untuk mengembalikan: php artisan products:price-tiers --revert={$batch}");
        } else {
            $this->info('Ini hanya pratinjau. Tambahkan --apply untuk menyimpan (harga lama dicadangkan otomatis).');
        }

        return self::SUCCESS;
    }

    private function pastikanTabelCadangan(): void
    {
        if (Schema::hasTable('product_price_backups')) {
            return;
        }

        Schema::create('product_price_backups', function ($t) {
            $t->id();
            $t->string('batch', 20)->index();
            $t->unsignedBigInteger('product_id');
            $t->unsignedInteger('price_user')->nullable();
            $t->unsignedInteger('price_agent')->nullable();
            $t->unsignedInteger('price_guest')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    private function kembalikan(string $batch): int
    {
        if (! Schema::hasTable('product_price_backups')) {
            $this->error('Belum ada cadangan harga.');

            return self::FAILURE;
        }

        $n = 0;

        DB::table('product_price_backups')->where('batch', $batch)->orderBy('id')->chunkById(500, function ($rows) use (&$n) {
            $kini = Products::query()->whereIn('id', $rows->pluck('product_id'))->get()->keyBy('id');

            foreach ($rows as $r) {
                if ($kini->has($r->product_id)) {
                    PriceHistory::log((int) $r->product_id, $kini[$r->product_id]->only(PriceHistory::FIELDS), [
                        'price_user' => $r->price_user,
                        'price_agent' => $r->price_agent,
                        'price_guest' => $r->price_guest,
                    ], 'urungkan');
                }

                Products::query()->whereKey($r->product_id)->update([
                    'price_user' => $r->price_user,
                    'price_agent' => $r->price_agent,
                    'price_guest' => $r->price_guest,
                ]);
                $n++;
            }
        });

        if ($n === 0) {
            $this->warn("Batch {$batch} tidak ditemukan.");

            return self::FAILURE;
        }

        $this->info("Harga {$n} produk dikembalikan dari batch {$batch}.");

        return self::SUCCESS;
    }
}
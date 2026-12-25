<?php

namespace App\Console\Commands;

use App\Services\ReconciliationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class Reconcile extends Command
{
    protected $signature = 'ospay:rekon {--days=2 : Jumlah hari ke belakang yang dicek}';

    protected $description = 'Cocokkan catatan OSPay dengan Midtrans, IAK, dan mutasi saldo. Hanya membaca.';

    public function handle(ReconciliationService $service): int
    {
        $lock = Cache::lock('recon.run', 1800);

        if (! $lock->get()) {
            $this->warn('Rekonsiliasi lain sedang berjalan.');

            return self::SUCCESS;
        }

        try {
            $r = $service->run(max(1, min(31, (int) $this->option('days'))));
        } finally {
            $lock->release();
        }

        $this->info("Dicek {$r['checked']}, perbedaan terbuka {$r['open']}, gagal dihubungi {$r['errors']}.");

        return self::SUCCESS;
    }
}

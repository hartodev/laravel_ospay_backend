<?php

namespace App\Console\Commands;

use App\Models\Deposits;
use Illuminate\Console\Command;

class ExpireStaleDeposits extends Command
{
    protected $signature = 'deposits:expire-stale';

    protected $description = 'Tandai deposit QRIS pending yang tidak pernah dapat callback sebagai expired.';

    /**
     * Ambang waktu deposit dianggap basi.
     *
     * QRIS Midtrans biasanya expired dalam waktu singkat di sisi
     * Midtrans sendiri (callback expired akan datang duluan dalam
     * kondisi normal). Command ini murni fallback kalau callback
     * expired dari Midtrans tidak pernah sampai ke server kita.
     */
    protected int $staleMinutes = 60;

    public function handle(\App\Services\DepositService $depositService): int
    {
        $deposits = Deposits::query()
            ->where('status', 'pending')
            // VA berlaku 24 jam: tetap ditanyakan ke Midtrans tiap jam (callback bisa hilang).
            ->where(fn ($q) => $q->whereNotNull('bank')
                ->orWhere('created_at', '<=', now()->subMinutes($this->staleMinutes)))
            ->orderBy('id')
            ->limit(100)
            ->get();

        $this->info("Menemukan {$deposits->count()} deposit pending basi (> {$this->staleMinutes} menit).");

        foreach ($deposits as $deposit) {
            // Jangan expire-kan deposit yang ternyata sudah dibayar tapi callback-nya hilang.
            // Satu deposit bermasalah tidak boleh menghentikan yang lain.
            try {
                $deposit = $depositService->syncWithMidtrans($deposit);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }

            if ($deposit->status !== 'pending') {
                $this->line("Deposit #{$deposit->id} ({$deposit->transaction_number}) status Midtrans: {$deposit->status}.");
                continue;
            }

            // VA ditutup sendiri hanya kalau sudah lewat sehari dari batas bayarnya.
            if ($deposit->bank !== null
                && ($deposit->expires_at ?? $deposit->created_at->addDay())->addDay()->isFuture()) {
                continue;
            }

            $deposit->update(['status' => 'expired']);

            $this->line("Deposit #{$deposit->id} ({$deposit->transaction_number}) ditandai expired.");
        }

        return self::SUCCESS;
    }
}

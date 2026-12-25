<?php

namespace App\Console\Commands;

use App\Models\Transactions;
use App\Services\TransactionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class CheckPendingTransactions extends Command
{
    protected $signature =
    'transactions:check-pending';

    protected $description =
    'Check ulang transaksi IAK yang masih pending.';

    public function handle(
        TransactionService $transactionService
    ): int {
        /*
         * Hanya transaksi yang:
         *
         * 1. status IAK masih pending
         * 2. sudah lebih dari 2 menit
         *
         * yang dicek.
         */
        $pendingTransactions = Transactions::query()
            ->where('status', 'pending')

            ->where(
                'created_at',
                '<=',
                now()->subMinutes(2)
            )

            /*
             * USER:
             * hanya yang sudah paid.
             *
             * AGEN:
             * wallet flow langsung boleh check.
             */
            ->where(function ($query) {
                $query
                    ->where(
                        'payment_method',
                        'wallet'
                    )
                    ->orWhere(function ($query) {
                        $query
                            ->where(
                                'payment_method',
                                'midtrans'
                            )
                            ->where(
                                'payment_status',
                                'paid'
                            );
                    });
            })

            ->orderBy('checked_at')

            ->limit(100)

            ->get();

        /*
         * QRIS yang belum tercatat lunas ditanyakan ke Midtrans.
         * Menolong pembeli yang sudah bayar tetapi callback-nya hilang.
         */
        $unpaid = Transactions::query()
            ->where('status', 'pending')
            ->where('payment_method', 'midtrans')
            ->where('payment_status', 'pending')
            ->whereNotNull('midtrans_order_id')
            ->whereBetween('created_at', [now()->subDays(2), now()->subMinutes(2)])
            ->orderBy('checked_at')
            ->limit(60)
            ->get();

        $this->info("Menemukan {$unpaid->count()} QRIS yang belum tercatat lunas.");

        $this->alertStuck();

        $this->info(
            "Menemukan {$pendingTransactions->count()} "
                . "transaksi IAK pending."
        );

        foreach (
            $pendingTransactions->concat($unpaid)
            as $transaction
        ) {
            // Satu transaksi bermasalah tidak boleh menghentikan yang lain.
            try {
                $transactionService
                    ->refreshStatus($transaction);
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            $this->line(
                "Ref ID {$transaction->ref_id} "
                    . "dicek ulang."
            );
        }

        return self::SUCCESS;
    }

    /** Sudah dibayar tetapi lebih dari 24 jam belum selesai: perlu dicek admin (dicatat sekali sehari). */
    private function alertStuck(): void
    {
        $stuck = Transactions::query()
            ->where('status', 'pending')
            ->where('payment_status', 'paid')
            ->where('created_at', '<=', now()->subDay())
            ->limit(50)
            ->pluck('ref_id');

        if ($stuck->isNotEmpty() && Cache::add('trx.stuck.alert', 1, now()->addDay())) {
            Log::error('Transaksi sudah dibayar tetapi lebih dari 24 jam belum selesai.', [
                'ref_id' => $stuck->all(),
            ]);
        }
    }
}

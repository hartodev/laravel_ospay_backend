<?php

namespace App\Console\Commands;

use App\Models\Transactions;
use App\Services\Midtrans\RefundService;
use Illuminate\Console\Command;

class RetryFailedRefunds extends Command
{
    protected $signature = 'transactions:retry-refund';

    protected $description = 'Retry refund Midtrans yang gagal, atau yang tertunda lebih dari 10 menit.';

    public function handle(RefundService $refundService): int
    {
        $transactions = Transactions::query()
            ->where('payment_method', 'midtrans')
            // Tertunda lebih dari 10 menit berarti prosesnya terputus di tengah jalan.
            ->where(fn ($q) => $q->where('refund_status', 'failed')
                ->orWhere(fn ($w) => $w->where('refund_status', 'pending')
                    ->where('payment_status', 'paid')
                    ->where('updated_at', '<', now()->subMinutes(10))))
            ->oldest('updated_at')
            ->limit(50)
            ->get();

        $this->info("Menemukan {$transactions->count()} refund gagal untuk di-retry.");

        foreach ($transactions as $transaction) {
            $refundService->process($transaction);

            $transaction->refresh();
            $transaction->touch(); // Pindah ke belakang antrean, supaya yang lain dapat giliran.

            $this->line(
                "Transaction #{$transaction->id} (ref_id {$transaction->ref_id}) -> refund_status: {$transaction->refund_status}"
            );
        }

        return self::SUCCESS;
    }
}

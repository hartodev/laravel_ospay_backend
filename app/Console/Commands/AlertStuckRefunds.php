<?php

namespace App\Console\Commands;

use App\Models\Transactions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Catat peringatan kalau ada refund QRIS yang tertahan lebih dari 1 jam.
 * Tampil di log (level error) dan jumlahnya juga muncul di menu admin.
 */
class AlertStuckRefunds extends Command
{
    protected $signature = 'refunds:alert-stuck {--minutes=60}';

    protected $description = 'Catat peringatan untuk refund QRIS yang tertahan lebih dari batas waktu.';

    public function handle(): int
    {
        $limit = now()->subMinutes(max(1, (int) $this->option('minutes')));

        $stuck = Transactions::query()
            ->where('payment_method', 'midtrans')
            ->whereIn('refund_status', ['pending', 'failed', 'processing'])
            ->where('created_at', '<=', $limit)
            ->get(['id', 'ref_id', 'refund_amount', 'refund_status']);

        $this->info('Refund tertahan: ' . $stuck->count());

        if ($stuck->isNotEmpty()) {
            Log::error('Ada refund QRIS tertahan lebih dari batas waktu.', [
                'jumlah' => $stuck->count(),
                'total_rupiah' => (int) $stuck->sum('refund_amount'),
                'ref_id' => $stuck->pluck('ref_id')->take(20)->all(),
            ]);
        }

        return self::SUCCESS;
    }
}
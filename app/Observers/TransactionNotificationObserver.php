<?php

namespace App\Observers;

use App\Jobs\SendTransactionSuccessPush;
use App\Jobs\SendUserPush;
use App\Models\Transactions;

/**
 * Kirim push "Transaksi Berhasil" tepat saat status berubah jadi success
 * (callback IAK, cek status manual, atau job cron - semuanya lewat
 * $transaction->update([...]) di TransactionService).
 *
 * $afterCommit = true: observer baru jalan setelah DB::transaction commit,
 * jadi notifikasi tidak terkirim untuk transaksi yang akhirnya di-rollback.
 */
class TransactionNotificationObserver
{
    public bool $afterCommit = true;

    public function updated(Transactions $transaction): void
    {
        if (
            $transaction->wasChanged('status')
            && $transaction->status === 'success'
        ) {
            SendTransactionSuccessPush::dispatch($transaction->id);
        }

        try {
            $this->notifyFailedOrRefunded($transaction);
        } catch (\Throwable $e) {
            report($e); // Notifikasi hanya pelengkap.
        }
    }

    private function notifyFailedOrRefunded(Transactions $transaction): void
    {
        $name = $transaction->product?->name ?? 'Transaksi';
        $data = ['transaction_id' => $transaction->id, 'ref_id' => $transaction->ref_id];
        $refunded = $transaction->wasChanged('refund_status') && $transaction->refund_status === 'refunded';

        if ($refunded) {
            SendUserPush::dispatch(
                (int) $transaction->user_id,
                'Dana Dikembalikan',
                'Rp ' . number_format((int) $transaction->refund_amount, 0, ',', '.') . " untuk {$name} sedang dikembalikan ke cara bayar semula.",
                ['type' => 'transaction_refunded'] + $data
            );

            return;
        }

        // QRIS yang tidak pernah dibayar tidak perlu diberitahukan.
        if ($transaction->wasChanged('status') && $transaction->status === 'failed' && $transaction->payment_status === 'paid') {
            SendUserPush::dispatch(
                (int) $transaction->user_id,
                'Transaksi Gagal',
                $transaction->payment_method === 'wallet'
                    ? "{$name} gagal. Saldo kamu tidak terpotong."
                    : "{$name} gagal. Dana kamu akan dikembalikan.",
                ['type' => 'transaction_failed'] + $data
            );
        }
    }
}

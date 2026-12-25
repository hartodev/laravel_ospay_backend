<?php

namespace App\Observers;

use App\Jobs\SendUserPush;
use App\Models\Deposits;
use Throwable;

class DepositNotificationObserver
{
    public bool $afterCommit = true;

    public function updated(Deposits $deposit): void
    {
        if (! $deposit->wasChanged('status') || $deposit->status !== 'success') {
            return;
        }

        try {
            SendUserPush::dispatch(
                (int) $deposit->user_id,
                'Topup Berhasil',
                'Saldo Rp ' . number_format((int) $deposit->amount, 0, ',', '.') . ' sudah masuk.',
                ['type' => 'deposit_success', 'deposit_id' => $deposit->id, 'amount' => (int) $deposit->amount]
            );
        } catch (Throwable $e) {
            report($e); // Saldo sudah masuk; notifikasi hanya pelengkap.
        }
    }
}

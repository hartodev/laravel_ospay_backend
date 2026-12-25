<?php

namespace App\Services;

use App\Jobs\SendUserPush;
use App\Models\Complaint;
use App\Models\Transactions;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ComplaintService
{
    /** Satu transaksi hanya punya satu komplain yang masih terbuka. */
    public function open(User $user, Transactions $transaction, string $category, string $body): Complaint
    {
        return DB::transaction(function () use ($user, $transaction, $category, $body) {
            // Kunci transaksi: tombol yang ditekan dua kali tidak membuat dua komplain.
            Transactions::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if (Complaint::where('transaction_id', $transaction->id)->where('status', '!=', 'closed')->exists()) {
                throw ValidationException::withMessages(['message' => ['Transaksi ini sudah punya komplain yang belum selesai. Balas di komplain itu.']]);
            }

            $complaint = Complaint::create([
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'category' => $category,
                'status' => 'open',
                'last_reply_at' => now(),
            ]);
            $complaint->messages()->create(['user_id' => $user->id, 'is_admin' => false, 'body' => trim($body)]);

            return $complaint;
        });
    }

    public function reply(Complaint $complaint, User $author, string $body, bool $asAdmin): Complaint
    {
        $complaint = DB::transaction(function () use ($complaint, $author, $body, $asAdmin) {
            $locked = Complaint::query()->whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            if ($locked->isClosed()) {
                throw ValidationException::withMessages(['message' => ['Komplain ini sudah selesai. Buat komplain baru dari Detail Transaksi.']]);
            }

            $locked->messages()->create(['user_id' => $author->id, 'is_admin' => $asAdmin, 'body' => trim($body)]);
            $locked->update(['status' => $asAdmin ? 'answered' : 'open', 'last_reply_at' => now()]);

            return $locked;
        });

        if ($asAdmin) {
            $this->push($complaint, 'Komplain Dibalas', 'Admin membalas komplain kamu untuk transaksi ' . $complaint->transaction?->ref_id . '.');
        }

        return $complaint;
    }

    public function close(Complaint $complaint): bool
    {
        $changed = Complaint::query()->whereKey($complaint->id)->where('status', '!=', 'closed')
            ->update(['status' => 'closed', 'closed_at' => now(), 'updated_at' => now()]) === 1;

        if ($changed) {
            $this->push($complaint, 'Komplain Selesai', 'Komplain untuk transaksi ' . $complaint->transaction?->ref_id . ' sudah ditutup.');
        }

        return $changed;
    }

    private function push(Complaint $complaint, string $title, string $body): void
    {
        try {
            SendUserPush::dispatch((int) $complaint->user_id, $title, $body, [
                'type' => 'complaint_reply',
                'complaint_id' => $complaint->id,
                'transaction_id' => $complaint->transaction_id,
            ]);
        } catch (\Throwable $e) {
            report($e); // Notifikasi hanya pelengkap.
        }
    }
}

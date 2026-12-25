<?php

namespace App\Services;

use App\Models\Deposits;
use App\Models\ReconIssue;
use App\Models\Transactions;
use App\Models\WalletTransaction;
use App\Models\Wallets;
use App\Services\Midtrans\CreateTransactionVaService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Membandingkan catatan OSPay dengan Midtrans, IAK, dan mutasi saldo.
 * HANYA MEMBACA dan mencatat perbedaan. Tidak pernah mengubah transaksi atau saldo.
 */
class ReconciliationService
{
    public const LAST = 'recon.last';

    private const LIMIT = 500;

    private const PAID = ['settlement', 'capture', 'refund', 'partial_refund'];

    /** @var array<string, true> */
    private array $found = [];

    private int $checked = 0;

    private int $errors = 0;

    public function __construct(
        private CreateTransactionVaService $midtrans,
        private TransactionService $transactions,
    ) {}

    /** @return array{at:string, days:int, checked:int, open:int, errors:int, cut:bool} */
    public function run(int $days = 2): array
    {
        $this->found = [];
        $this->checked = $this->errors = 0;
        // Setengah jam terakhir dilewati: prosesnya bisa jadi memang belum selesai.
        $range = [now()->subDays($days), now()->subMinutes(30)];
        $cut = false;

        $trx = Transactions::query()->with('product')->whereBetween('created_at', $range)->latest('id')->limit(self::LIMIT)->get();
        $dep = Deposits::query()->whereBetween('created_at', $range)->latest('id')->limit(self::LIMIT)->get();
        $cut = $trx->count() === self::LIMIT || $dep->count() === self::LIMIT;

        foreach ($trx as $t) {
            if ($t->isMidtransPayment() && filled($t->midtrans_order_id)) {
                $this->attempt('transaction', $t->id, ['paid_not_recorded', 'recorded_not_paid', 'amount', 'refund_not_sent', 'refund_not_recorded'],
                    fn () => $this->payment('transaction', $t->id, (string) $t->ref_id, (string) $t->midtrans_order_id, (int) $t->sell_price, $t->payment_status === 'paid', $t));
            }

            if (in_array($t->status, ['success', 'failed'], true) && ! empty($t->iak_response)) {
                $this->attempt('transaction', $t->id, ['iak_success', 'iak_failed'], fn () => $this->supplier($t));
            }
        }

        foreach ($dep as $d) {
            $this->attempt('deposit', $d->id, ['paid_not_recorded', 'recorded_not_paid', 'amount'],
                fn () => $this->payment('deposit', $d->id, (string) $d->transaction_number, (string) $d->transaction_number, $d->payable(), $d->status === 'success'));
        }

        $this->wallets();

        $result = [
            'at' => now()->toIso8601String(),
            'days' => $days,
            'checked' => $this->checked,
            'open' => ReconIssue::where('status', 'open')->count(),
            'errors' => $this->errors,
            'cut' => $cut,
        ];
        Cache::forever(self::LAST, $result);

        if ($result['open'] > 0) {
            Log::error('Rekonsiliasi menemukan perbedaan.', $result);
        }

        return $result;
    }

    /** Pihak luar yang gagal dihubungi tidak dihitung sebagai perbedaan, dan temuan lama tidak ditutup. */
    private function attempt(string $type, int $id, array $kinds, callable $check): void
    {
        try {
            $check();
            $this->checked++;
        } catch (Throwable $e) {
            $this->errors++;
            Log::warning('Rekonsiliasi: satu data gagal dicek.', ['type' => $type, 'id' => $id, 'error' => mb_substr($e->getMessage(), 0, 200)]);

            return;
        }

        $this->closeGone($type, $id, $kinds);
    }

    private function payment(string $type, int $id, string $ref, string $order, int $expected, bool $paidHere, ?Transactions $t = null): void
    {
        try {
            $s = $this->midtrans->getStatus($order);
        } catch (Throwable $e) {
            // 404 = pembayaran tidak pernah dimulai pembeli.
            if ((int) $e->getCode() !== 404) {
                throw $e;
            }
            $s = [];
        }

        $status = (string) ($s['transaction_status'] ?? 'tidak ada');
        $paidThere = in_array($status, self::PAID, true) && ($s['fraud_status'] ?? '') !== 'deny';
        $amount = (int) round((float) ($s['gross_amount'] ?? 0));

        if ($paidThere && ! $paidHere) {
            $this->issue('paid_not_recorded', $type, $id, $ref, 'belum lunas', $status . ', ' . $this->rp($amount));

            return;
        }

        if ($paidHere && ! $paidThere) {
            $this->issue('recorded_not_paid', $type, $id, $ref, 'lunas, ' . $this->rp($expected), $status);

            return;
        }

        if (! $paidHere) {
            return;
        }

        if ($amount !== $expected) {
            $this->issue('amount', $type, $id, $ref, $this->rp($expected), $this->rp($amount));
        }

        if ($t === null) {
            return;
        }

        $refundedThere = in_array($status, ['refund', 'partial_refund'], true);

        // Refund yang dibayar manual oleh admin punya nomor referensi, jadi memang tidak ada di Midtrans.
        if ($t->isRefunded() && ! $refundedThere && blank($t->refund_reference)) {
            $this->issue('refund_not_sent', $type, $id, $ref, 'refund selesai', $status);
        } elseif (! $t->isRefunded() && $refundedThere) {
            $this->issue('refund_not_recorded', $type, $id, $ref, 'refund: ' . $t->refund_status, $status);
        }
    }

    private function supplier(Transactions $t): void
    {
        $there = $this->transactions->supplierStatus($t);

        if ($t->status === 'failed' && $there === 'success') {
            $this->issue('iak_success', 'transaction', $t->id, (string) $t->ref_id, 'gagal', 'sukses, modal ' . $this->rp((int) $t->base_price));
        } elseif ($t->status === 'success' && $there === 'failed') {
            $this->issue('iak_failed', 'transaction', $t->id, (string) $t->ref_id, 'sukses', 'gagal');
        }
    }

    private function wallets(): void
    {
        foreach (Wallets::query()->with('user')->cursor() as $w) {
            $last = (int) (WalletTransaction::where('wallet_id', $w->id)->latest('id')->value('balance_after') ?? 0);
            $held = (int) Transactions::where('user_id', $w->user_id)->where('payment_method', 'wallet')
                ->whereIn('status', ['pending', 'processing'])->sum('sell_price');
            $fresh = $w->fresh();
            $name = mb_substr((string) $w->user?->storeLabel(), 0, 80);

            // Saldo berubah selagi dihitung: dicek lagi di putaran berikutnya.
            if ((int) $fresh->balance !== (int) $w->balance || (int) $fresh->held_balance !== (int) $w->held_balance) {
                continue;
            }

            if ((int) $w->balance !== $last) {
                $this->issue('balance', 'agent', $w->user_id, $name, $this->rp((int) $w->balance), 'mutasi ' . $this->rp($last));
            }

            if ((int) $w->held_balance !== $held) {
                $this->issue('held', 'agent', $w->user_id, $name, $this->rp((int) $w->held_balance), 'transaksi ' . $this->rp($held));
            }

            $this->checked++;
            $this->closeGone('agent', $w->user_id, ['balance', 'held']);
        }
    }

    private function issue(string $kind, string $type, int $id, string $ref, string $ours, string $theirs): void
    {
        $this->found["{$kind}|{$type}|{$id}"] = true;
        $row = ReconIssue::firstOrNew(['kind' => $kind, 'subject_type' => $type, 'subject_id' => $id]);
        $changed = $row->exists && ($row->ours !== $ours || $row->theirs !== $theirs);

        // Yang sudah ditandai selesai admin tidak dibuka lagi, kecuali angkanya berubah.
        if (! $row->exists || $row->status === 'gone' || $changed) {
            $row->fill(['status' => 'open', 'resolved_by' => null, 'resolved_at' => null]);
        }

        $row->fill(['ref' => $ref, 'ours' => $ours, 'theirs' => $theirs])->save();
    }

    private function closeGone(string $type, int $id, array $kinds): void
    {
        $gone = array_filter($kinds, fn ($k) => ! isset($this->found["{$k}|{$type}|{$id}"]));

        ReconIssue::where('subject_type', $type)->where('subject_id', $id)->whereIn('kind', $gone)->where('status', 'open')
            ->update(['status' => 'gone', 'resolved_at' => now()]);
    }

    private function rp(int $n): string
    {
        return 'Rp ' . number_format($n, 0, ',', '.');
    }
}

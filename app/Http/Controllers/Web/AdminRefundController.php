<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Transactions;
use App\Services\Midtrans\RefundService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Superadmin: antrean pengembalian dana pembeli QRIS yang transaksinya gagal.
 *
 * Refund normalnya otomatis (RefundService + transactions:retry-refund tiap 15 menit).
 * Halaman ini untuk yang tertahan: lihat alasannya, coba lagi sekarang, atau tandai
 * selesai setelah admin mengembalikan uangnya sendiri (mis. lewat dashboard Midtrans).
 */
class AdminRefundController extends Controller
{
    /** Status yang masih butuh perhatian. */
    private const OPEN = ['pending', 'failed', 'processing'];

    public function index(Request $request)
    {
        $status = (string) $request->query('status', 'open');
        $q = trim((string) $request->query('q', ''));

        $query = Transactions::query()
            ->with(['user', 'product'])
            ->where('payment_method', 'midtrans');

        if ($status === 'open') {
            $query->whereIn('refund_status', self::OPEN);
        } elseif (in_array($status, ['pending', 'failed', 'processing', 'refunded'], true)) {
            $query->where('refund_status', $status);
        } else {
            $status = 'open';
            $query->whereIn('refund_status', self::OPEN);
        }

        if ($q !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $query->where(function ($w) use ($like) {
                $w->where('ref_id', 'like', $like)
                    ->orWhere('customer_id', 'like', $like)
                    ->orWhere('midtrans_order_id', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like));
            });
        }

        $open = Transactions::query()->where('payment_method', 'midtrans')->whereIn('refund_status', self::OPEN);

        return view('admin.refunds.index', [
            'rows' => $query->latest('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'q' => $q,
            'openCount' => (clone $open)->count(),
            'openAmount' => (int) (clone $open)->sum('refund_amount'),
            'failedCount' => Transactions::where('payment_method', 'midtrans')->where('refund_status', 'failed')->count(),
            'refundedMonth' => (int) Transactions::where('payment_method', 'midtrans')
                ->where('refund_status', 'refunded')
                ->where('refunded_at', '>=', now(config('app.display_timezone', 'Asia/Jakarta'))->startOfMonth()->setTimezone(config('app.timezone')))
                ->sum('refund_amount'),
        ]);
    }

    /** Coba kirim refund ke Midtrans sekarang (tanpa menunggu penjadwal 15 menit). */
    public function retry(Request $request, Transactions $transaction, RefundService $refunds)
    {
        if ($transaction->payment_method !== 'midtrans' || ! in_array($transaction->refund_status, ['pending', 'failed'], true)) {
            return back()->with('error', 'Transaksi ini tidak punya refund yang menunggu.');
        }

        $result = $refunds->process($transaction);

        Log::warning('Admin mencoba ulang refund.', [
            'admin_id' => $request->user()->id,
            'transaction_id' => $transaction->id,
            'refund_status' => $result->refund_status,
        ]);

        if ($result->refund_status === 'refunded') {
            return back()->with('success', 'Refund ' . $transaction->ref_id . ' berhasil dikirim ke Midtrans.');
        }

        return back()->with('error', 'Refund ' . $transaction->ref_id . ' belum berhasil: '
            . mb_substr((string) $result->refund_reason, 0, 200));
    }

    /** Admin sudah mengembalikan uang pembeli sendiri: catat dan tutup antrean. */
    public function complete(Request $request, Transactions $transaction)
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'min:3', 'max:100'],
        ], [
            'reference.required' => 'Nomor referensi pengembalian wajib diisi.',
            'reference.min' => 'Nomor referensi minimal 3 karakter.',
        ]);

        $done = DB::transaction(function () use ($transaction, $data, $request) {
            $locked = Transactions::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_method !== 'midtrans'
                || ! in_array($locked->refund_status, ['pending', 'failed', 'processing'], true)) {
                return false;
            }

            $locked->update([
                'refund_status' => 'refunded',
                'refunded_at' => now(),
                'refund_reference' => trim($data['reference']),
                'refund_processed_by' => $request->user()->id,
            ]);

            return true;
        });

        if (! $done) {
            return back()->with('error', 'Transaksi ini sudah selesai atau tidak punya refund yang menunggu.');
        }

        Log::warning('Admin menandai refund selesai manual.', [
            'admin_id' => $request->user()->id,
            'transaction_id' => $transaction->id,
            'reference' => trim($data['reference']),
        ]);

        return back()->with('success', 'Refund ' . $transaction->ref_id . ' ditandai selesai.');
    }
}
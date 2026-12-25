<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Transactions;
use App\Services\ReportService;
use App\Services\TransactionService;
use Illuminate\Http\Request;

/** Superadmin: semua transaksi (user, tamu, agen), detail, dan cek ulang status. */
class AdminTransactionController extends Controller
{
    public function index(Request $request, ReportService $report)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,processing,success,failed,macet'],
            'method' => ['nullable', 'in:wallet,midtrans'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = Transactions::query()->with(['user', 'product'])
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%' . addcslashes(trim($v), '%_\\') . '%';
                $q->where(fn ($w) => $w->where('ref_id', 'like', $like)
                    ->orWhere('customer_id', 'like', $like)
                    ->orWhere('sn', 'like', $like)
                    ->orWhere('midtrans_order_id', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->when($f['status'] ?? null, fn ($q, $v) => $v === 'macet'
                ? $q->where('status', 'pending')->where('payment_status', 'paid')
                : $q->where('status', $v))
            ->when($f['method'] ?? null, fn ($q, $v) => $q->where('payment_method', $v))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $report->bounds($v, $v)[0]))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', $report->bounds($v, $v)[1]));

        return view('admin.transactions.index', [
            'total' => (clone $query)->count(),
            'omzet' => (int) (clone $query)->where('status', 'success')->sum('sell_price'),
            'rows' => $query->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function show(Transactions $transaction, ReportService $report)
    {
        $transaction->load(['user.parentAgent', 'product']);
        $komisi = \App\Models\Commissions::where('transaction_id', $transaction->id)->first();
        $fee = $transaction->isMidtransPayment() ? (int) round($transaction->sell_price * $report->fee()) : 0;
        $iak = $transaction->iak_response ?? [];
        $iak = is_array($iak['data'] ?? null) ? $iak['data'] : $iak;

        return view('admin.transactions.show', [
            't' => $transaction,
            'komisi' => $komisi,
            'fee' => $fee,
            'laba' => $transaction->sell_price - $transaction->base_price - $fee - (int) $komisi?->amount,
            'iakCode' => is_array($iak) ? ($iak['response_code'] ?? $iak['rc'] ?? null) : null,
            'iakMessage' => is_array($iak) ? ($iak['message'] ?? null) : null,
        ]);
    }

    public function refresh(Transactions $transaction, TransactionService $service)
    {
        if ($transaction->status !== 'pending') {
            return back()->with('error', 'Transaksi ini sudah selesai, tidak perlu dicek ulang.');
        }

        try {
            $new = $service->refreshStatus($transaction);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Status belum bisa dicek. Coba lagi beberapa menit lagi.');
        }

        return back()->with($new->status === 'pending' ? 'warning' : 'success', $new->status === 'pending'
            ? 'Sudah dicek: transaksi masih menunggu.'
            : 'Sudah dicek: status sekarang ' . ($new->status === 'success' ? 'sukses' : 'gagal') . '.');
    }
}

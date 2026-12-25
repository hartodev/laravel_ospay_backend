<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Deposits;
use App\Services\DepositService;
use App\Services\ReportService;
use Illuminate\Http\Request;

/** Superadmin: semua topup saldo agen. */
class AdminDepositController extends Controller
{
    public function index(Request $request, ReportService $report)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,success,expired,cancelled'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = Deposits::query()->with('user')
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%' . addcslashes(trim($v), '%_\\') . '%';
                $q->where(fn ($w) => $w->where('transaction_number', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('store_name', 'like', $like)));
            })
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $report->bounds($v, $v)[0]))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', $report->bounds($v, $v)[1]));

        return view('admin.deposits.index', [
            'total' => (clone $query)->count(),
            'masuk' => (int) (clone $query)->where('status', 'success')->sum('amount'),
            'rows' => $query->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    /** Tanya Midtrans lagi. Saldo hanya masuk kalau Midtrans menyatakan lunas dan nominalnya sama. */
    public function refresh(Deposits $deposit, DepositService $service)
    {
        if ($deposit->status === 'success') {
            return back()->with('error', 'Deposit ini sudah berhasil.');
        }

        try {
            $new = $service->syncWithMidtrans($deposit, true);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Deposit belum bisa dicek. Coba lagi beberapa menit lagi.');
        }

        return $new->status === 'success'
            ? back()->with('success', 'Pembayaran ditemukan. Saldo agen sudah ditambah.')
            : back()->with('warning', 'Sudah dicek: Midtrans belum mencatat pembayaran yang cocok untuk deposit ini.');
    }
}

<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\ReportService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Superadmin: detail agen, mutasi saldo semua agen, dan koreksi saldo. */
class AdminWalletController extends Controller
{
    public function agent(User $user)
    {
        abort_unless($user->isAgent(), 404);
        $wallet = $user->wallet;
        $ledger = $wallet ? $wallet->transactions()->latest('id')->limit(15)->get() : collect();

        return view('admin.wallets.agent', [
            'a' => $user,
            'wallet' => $wallet,
            'ledger' => $ledger,
            // Saldo harus sama dengan catatan mutasi terakhir.
            'selisih' => $wallet ? (int) $wallet->balance - (int) ($ledger->first()?->balance_after ?? 0) : 0,
            'trx' => $user->transactions()->with('product')->latest('id')->limit(10)->get(),
            'trxCount' => $user->transactions()->where('status', 'success')->count(),
            'trxOmzet' => (int) $user->transactions()->where('status', 'success')->sum('sell_price'),
            'topup' => (int) $user->deposits()->where('status', 'success')->sum('amount'),
            'subCount' => $user->subUsers()->count(),
            'subUsers' => $user->subUsers()->latest('id')->limit(10)->get(),
            'komisiPending' => (int) $user->commissions()->where('status', 'pending')->sum('amount'),
            'komisiPaid' => (int) $user->commissions()->where('status', 'paid')->sum('amount'),
            'nonce' => (string) Str::uuid(),
        ]);
    }

    public function mutations(Request $request, ReportService $report)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:credit,debit'],
            'ref' => ['nullable', 'in:deposit,transaction,commission,koreksi'],
            'user' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = WalletTransaction::query()->with('wallet.user')
            ->when($f['q'] ?? null, function ($q, $v) {
                $like = '%' . addcslashes(trim($v), '%_\\') . '%';
                $q->where(fn ($w) => $w->where('description', 'like', $like)
                    ->orWhereHas('wallet.user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('store_name', 'like', $like)));
            })
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['ref'] ?? null, fn ($q, $v) => $q->where('reference_type', $v))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->whereHas('wallet', fn ($w) => $w->where('user_id', $v)))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $report->bounds($v, $v)[0]))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', $report->bounds($v, $v)[1]));

        return view('admin.wallets.mutations', [
            'masuk' => (int) (clone $query)->where('type', 'credit')->sum('amount'),
            'keluar' => (int) (clone $query)->where('type', 'debit')->sum('amount'),
            'rows' => $query->latest('id')->paginate(40)->withQueryString(),
        ]);
    }

    /** Koreksi saldo: wajib alasan dan password admin, tercatat di mutasi dan Log Aktivitas. */
    public function correct(Request $request, User $user, WalletService $wallets)
    {
        abort_unless($user->isAgent(), 404);

        $data = $request->validate([
            'direction' => ['required', 'in:tambah,kurang'],
            'amount' => ['required', 'integer', 'between:1,10000000'],
            'reason' => ['required', 'string', 'min:10', 'max:200'],
            'nonce' => ['required', 'uuid'],
            'current_password' => ['required', 'current_password:web'],
        ], [
            'amount.between' => 'Nominal koreksi Rp 1 sampai Rp 10.000.000.',
            'reason.min' => 'Alasan minimal 10 karakter.',
            'current_password.current_password' => 'Password kamu salah.',
        ]);

        // Formulir yang sama tidak boleh terkirim dua kali.
        if (! Cache::add('koreksi.' . $data['nonce'], 1, now()->addDay())) {
            return redirect()->route('admin.agents.show', $user)->with('error', 'Koreksi ini sudah dikirim. Cek mutasi saldo di bawah.');
        }

        $signed = $data['direction'] === 'tambah' ? (int) $data['amount'] : -(int) $data['amount'];

        try {
            DB::transaction(function () use ($request, $user, $wallets, $data, $signed) {
                $log = AdminLog::write($request, 'admin.agents.correct', $user, ['jumlah' => $signed, 'alasan' => $data['reason']]);
                $wallet = $wallets->adjust($user, $signed, 'koreksi', $log->id, 'Koreksi saldo: ' . $data['reason']);
                $log->update(['data' => $log->data + ['saldo_sesudah' => $wallet->balance]]);
            });
        } catch (ValidationException $e) {
            Cache::forget('koreksi.' . $data['nonce']);

            throw $e;
        }

        $request->attributes->set('admin_logged', true);

        return redirect()->route('admin.agents.show', $user)->with('success', 'Saldo ' . $user->storeLabel() . ' '
            . ($signed > 0 ? 'ditambah' : 'dikurangi') . ' Rp ' . number_format(abs($signed), 0, ',', '.') . '.');
    }
}

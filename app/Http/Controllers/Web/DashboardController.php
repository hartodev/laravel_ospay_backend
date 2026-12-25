<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Models\Transactions;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Satu URL /dashboard, isinya mengikuti role.
     */
    public function index(Request $request, WalletService $walletService)
    {
        $user = $request->user();

        if ($user->admin_scope === 'cs') {
            return redirect()->route('admin.complaints.index');
        }

        if ($user->isSuperAdmin()) {
            // Awal hari ini menurut WIB, diubah ke zona waktu penyimpanan.
            $today = now(config('app.display_timezone', 'Asia/Jakarta'))->startOfDay()->setTimezone(config('app.timezone'));
            $report = app(\App\Services\ReportService::class);
            $hariIni = now(config('app.display_timezone', 'Asia/Jakarta'))->format('Y-m-d');
            $mingguan = $report->daily(now(config('app.display_timezone', 'Asia/Jakarta'))->subDays(6)->format('Y-m-d'), $hariIni);

            return view('dashboard.superadmin', [
                'days' => $mingguan['days'],
                'today' => $mingguan['days'][$hariIni],
                'iakDown' => \App\Support\IakHealth::down(),
                'reconOpen' => \App\Models\ReconIssue::where('status', 'open')->count(),
                'trxStuck' => Transactions::where('status', 'pending')->where('payment_status', 'paid')->count(),
                'trxFailedToday' => Transactions::where('created_at', '>=', $today)->where('status', 'failed')->count(),
                'walletTotal' => (int) \App\Models\Wallets::sum('balance'),
                'walletHeld' => (int) \App\Models\Wallets::sum('held_balance'),
                'pendingAgents' => User::where('role', 'agen')->where('status', 'pending')->count(),
                'activeAgents' => User::where('role', 'agen')->where('status', 'active')->count(),
                'activeProducts' => Products::sellable()->count(),
                'needsPricing' => Products::needsMargin()->count(),
                'refundOpen' => Transactions::where('payment_method', 'midtrans')
                    ->whereIn('refund_status', ['pending', 'failed', 'processing'])->count(),
                'refundOpenAmount' => (int) Transactions::where('payment_method', 'midtrans')
                    ->whereIn('refund_status', ['pending', 'failed', 'processing'])->sum('refund_amount'),
                'iakBalance' => \Illuminate\Support\Facades\Cache::get('iak.balance'),
                'iakLow' => \App\Support\SystemSettings::all()['iak_low_balance'],
                'trxToday' => Transactions::where('created_at', '>=', $today)->count(),
                'trxSuccessToday' => Transactions::where('created_at', '>=', $today)
                    ->where('status', 'success')->count(),
            ]);
        }

        if ($user->isAgent()) {
            return view('dashboard.agen', [
                'wallet' => $walletService->getForAgent($user),
                'pendingCommission' => (int) $user->commissions()->where('status', 'pending')->sum('amount'),
                'paidCommission' => (int) $user->commissions()->where('status', 'paid')->sum('amount'),
                'subUserCount' => $user->subUsers()->count(),
                'latest' => $user->transactions()->with('product')->latest()->limit(5)->get(),
            ]);
        }

        return view('dashboard.user', [
            'total' => $user->transactions()->count(),
            'success' => $user->transactions()->where('status', 'success')->count(),
            'latest' => $user->transactions()->with('product')->latest()->limit(5)->get(),
        ]);
    }
}

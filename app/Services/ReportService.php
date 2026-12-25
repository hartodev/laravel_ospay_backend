<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Angka omzet dan laba. Tanggal memakai WIB, dihitung dari waktu pesanan dibuat.
 *
 * Laba = omzet - modal IAK - biaya QRIS - komisi agen - biaya QRIS topup.
 * Topup VA: biaya Midtrans dikurangi biaya yang dibayar agen, jadi bisa minus (= untung).
 * Biaya QRIS adalah perkiraan (persentase di config/pasca.php), bukan tagihan resmi Midtrans.
 */
class ReportService
{
    private const EMPTY = ['count' => 0, 'omzet' => 0, 'modal' => 0, 'fee' => 0, 'komisi' => 0, 'topup' => 0, 'topup_fee' => 0, 'laba' => 0];

    public static function tz(): string
    {
        return (string) config('app.display_timezone', 'Asia/Jakarta');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} batas waktu dalam zona penyimpanan [awal, akhir) */
    public function bounds(string $from, string $to): array
    {
        $app = config('app.timezone');

        return [
            CarbonImmutable::parse($from, self::tz())->startOfDay()->setTimezone($app),
            CarbonImmutable::parse($to, self::tz())->startOfDay()->addDay()->setTimezone($app),
        ];
    }

    /** @return array{total: array<string, int>, days: array<string, array<string, int>>} */
    public function daily(string $from, string $to): array
    {
        $range = $this->bounds($from, $to);
        $days = [];

        for ($d = CarbonImmutable::parse($from); $d->lte(CarbonImmutable::parse($to)); $d = $d->addDay()) {
            $days[$d->format('Y-m-d')] = self::EMPTY;
        }

        $fee = $this->fee();

        $trx = $this->success($range)
            ->selectRaw($this->day('t.created_at') . ' as d, COUNT(*) as c, SUM(t.sell_price) as omzet, SUM(t.base_price) as modal')
            ->selectRaw("SUM(CASE WHEN t.payment_method = 'midtrans' THEN ROUND(t.sell_price * ?) ELSE 0 END) as fee", [$fee])
            ->groupBy('d')->get();

        foreach ($trx as $r) {
            $days[$r->d] = ['count' => (int) $r->c, 'omzet' => (int) $r->omzet, 'modal' => (int) $r->modal, 'fee' => (int) $r->fee]
                + ($days[$r->d] ?? self::EMPTY);
        }

        $komisi = $this->success($range)->join('commissions as k', 'k.transaction_id', '=', 't.id')
            ->selectRaw($this->day('t.created_at') . ' as d, SUM(k.amount) as n')->groupBy('d')->pluck('n', 'd');

        $topup = DB::table('deposits')->where('status', 'success')
            ->whereRaw('COALESCE(paid_at, created_at) >= ? AND COALESCE(paid_at, created_at) < ?', $range)
            ->selectRaw($this->day('COALESCE(paid_at, created_at)') . ' as d, SUM(amount) as n')
            ->selectRaw('SUM(CASE WHEN bank IS NULL THEN ROUND(amount * ?) ELSE CAST(fee_gateway AS SIGNED) - CAST(fee_admin AS SIGNED) - CAST(fee_service AS SIGNED) END) as fee', [$fee])
            ->groupBy('d')->get();

        foreach ($komisi as $d => $n) {
            $days[$d]['komisi'] = (int) $n;
        }

        foreach ($topup as $r) {
            $days[$r->d]['topup'] = (int) $r->n;
            $days[$r->d]['topup_fee'] = (int) $r->fee;
        }

        $total = self::EMPTY;

        foreach ($days as $d => $r) {
            $r['laba'] = $r['omzet'] - $r['modal'] - $r['fee'] - $r['komisi'] - $r['topup_fee'];
            $days[$d] = $r;

            foreach ($total as $k => $n) {
                $total[$k] = $n + $r[$k];
            }
        }

        return ['total' => $total, 'days' => $days];
    }

    /** Per jenis produk, omzet terbesar dulu. */
    public function byType(string $from, string $to)
    {
        return $this->success($this->bounds($from, $to))
            ->leftJoin('products as p', 'p.id', '=', 't.product_id')
            ->leftJoin('commissions as k', 'k.transaction_id', '=', 't.id')
            ->selectRaw('p.type, COUNT(*) as c, SUM(t.sell_price) as omzet, SUM(t.base_price) as modal, SUM(COALESCE(k.amount, 0)) as komisi')
            ->selectRaw("SUM(CASE WHEN t.payment_method = 'midtrans' THEN ROUND(t.sell_price * ?) ELSE 0 END) as fee", [$this->fee()])
            ->groupBy('p.type')->orderByDesc('omzet')->get()
            ->map(function ($r) {
                $r->laba = (int) $r->omzet - (int) $r->modal - (int) $r->fee - (int) $r->komisi;

                return $r;
            });
    }

    /** Topup VA yang berhasil: biaya dari agen dibanding biaya Midtrans. */
    public function virtualAccounts(string $from, string $to)
    {
        return DB::table('deposits')->where('status', 'success')->whereNotNull('bank')
            ->whereRaw('COALESCE(paid_at, created_at) >= ? AND COALESCE(paid_at, created_at) < ?', $this->bounds($from, $to))
            ->selectRaw('bank, COUNT(*) as c, SUM(amount) as amount, SUM(fee_admin + fee_service) as collected, SUM(fee_gateway) as cost')
            ->groupBy('bank')->orderByDesc('amount')->get();
    }

    public function transactions(string $from, string $to)
    {
        return DB::table('transactions as t')
            ->leftJoin('products as p', 'p.id', '=', 't.product_id')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('commissions as k', 'k.transaction_id', '=', 't.id')
            ->where('t.created_at', '>=', $this->bounds($from, $to)[0])
            ->where('t.created_at', '<', $this->bounds($from, $to)[1])
            ->orderBy('t.id')
            ->select(['t.*', 'p.name as product', 'u.name as buyer', 'u.role', 'k.amount as komisi']);
    }

    public function fee(): float
    {
        return max(0.0, min(20.0, (float) config('pasca.gateway_fee_percent', 0.78))) / 100;
    }

    private function success(array $range)
    {
        return DB::table('transactions as t')->where('t.status', 'success')
            ->where('t.created_at', '>=', $range[0])->where('t.created_at', '<', $range[1]);
    }

    private function day(string $column): string
    {
        $minutes = CarbonImmutable::now(self::tz())->utcOffset() - CarbonImmutable::now(config('app.timezone'))->utcOffset();

        return "DATE_FORMAT(DATE_ADD({$column}, INTERVAL {$minutes} MINUTE), '%Y-%m-%d')";
    }
}

<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Superadmin: laporan omzet dan laba, ekspor Excel, dan Log Aktivitas. */
class AdminReportController extends Controller
{
    private const MAX_ROWS = 20000;

    public function index(Request $request, ReportService $report)
    {
        [$from, $to] = $this->range($request);

        return view('admin.reports.index', [
            'from' => $from, 'to' => $to,
            'types' => $report->byType($from, $to),
            'vas' => $report->virtualAccounts($from, $to),
            'feePercent' => $report->fee() * 100,
        ] + $report->daily($from, $to));
    }

    public function export(Request $request, ReportService $report)
    {
        [$from, $to] = $this->range($request);
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        if ($report->transactions($from, $to)->count() > self::MAX_ROWS) {
            return back()->with('error', 'Transaksi lebih dari ' . number_format(self::MAX_ROWS, 0, ',', '.') . ' baris. Pilih rentang tanggal yang lebih pendek.');
        }

        $data = $report->daily($from, $to);
        $book = new Spreadsheet;

        $kolom = ['Transaksi sukses', 'Omzet', 'Modal IAK', 'Biaya QRIS (perkiraan)', 'Komisi agen', 'Topup agen', 'Biaya topup bersih (perkiraan)', 'Laba (perkiraan)'];
        $sheet = $book->getActiveSheet()->setTitle('Harian');
        $this->row($sheet, 1, ['Tanggal', ...$kolom]);
        $n = 2;
        foreach ($data['days'] as $d => $r) {
            $this->row($sheet, $n++, [$d, ...array_values($this->ordered($r))]);
        }
        $this->row($sheet, $n, ['TOTAL', ...array_values($this->ordered($data['total']))]);
        $sheet->getStyle("A{$n}:I{$n}")->getFont()->setBold(true);
        $sheet->getStyle("B2:I{$n}")->getNumberFormat()->setFormatCode('#,##0');
        $this->finish($sheet, 9);

        $sheet = $book->createSheet()->setTitle('Per jenis');
        $this->row($sheet, 1, ['Jenis', 'Transaksi', 'Omzet', 'Modal IAK', 'Biaya QRIS (perkiraan)', 'Komisi agen', 'Laba (perkiraan)']);
        $n = 2;
        foreach ($report->byType($from, $to) as $r) {
            $this->row($sheet, $n++, [(string) $r->type, (int) $r->c, (int) $r->omzet, (int) $r->modal, (int) $r->fee, (int) $r->komisi, (int) $r->laba]);
        }
        $sheet->getStyle("B2:G{$n}")->getNumberFormat()->setFormatCode('#,##0');
        $this->finish($sheet, 7);

        $sheet = $book->createSheet()->setTitle('Transaksi');
        $this->row($sheet, 1, ['Waktu (WIB)', 'Ref ID', 'Pembeli', 'Peran', 'Produk', 'Nomor tujuan', 'Bayar lewat', 'Status', 'Status bayar', 'Refund', 'Harga jual', 'Modal', 'Komisi', 'SN']);
        $n = 2;
        foreach ($report->transactions($from, $to)->cursor() as $t) {
            $this->row($sheet, $n++, [
                Carbon::parse($t->created_at, config('app.timezone'))->setTimezone(ReportService::tz())->format('Y-m-d H:i:s'),
                (string) $t->ref_id, (string) $t->buyer, (string) $t->role, (string) $t->product, (string) $t->customer_id,
                $t->payment_method === 'wallet' ? 'Saldo' : 'QRIS', (string) $t->status, (string) $t->payment_status, (string) $t->refund_status,
                (int) $t->sell_price, (int) $t->base_price, (int) $t->komisi, (string) $t->sn,
            ]);
        }
        $sheet->getStyle("K2:M{$n}")->getNumberFormat()->setFormatCode('#,##0');
        $this->finish($sheet, 14);
        $book->setActiveSheetIndex(0);

        AdminLog::write($request, 'admin.reports.export', null, ['dari' => $from, 'sampai' => $to]);

        return response()->streamDownload(
            fn () => (new Xlsx($book))->save('php://output'),
            "Laporan_OSPay_{$from}_{$to}.xlsx",
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function logs(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:100'],
        ]);

        return view('admin.logs.index', [
            'rows' => AdminLog::query()->with('user')
                ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
                ->when($f['q'] ?? null, function ($q, $v) {
                    $like = '%' . addcslashes(trim($v), '%_\\') . '%';
                    $q->where(fn ($w) => $w->where('target_label', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)));
                })
                ->latest('id')->paginate(40)->withQueryString(),
        ]);
    }

    /** @return array{0: string, 1: string} */
    private function range(Request $request): array
    {
        $d = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $now = now(ReportService::tz());
        $to = $d['to'] ?? $now->format('Y-m-d');
        $from = $d['from'] ?? min($now->copy()->startOfMonth()->format('Y-m-d'), $to);

        if ($from > $to || Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 366) {
            throw ValidationException::withMessages(['from' => ['Tanggal awal harus sebelum tanggal akhir, paling lama satu tahun.']]);
        }

        return [$from, $to];
    }

    private function ordered(array $r): array
    {
        return array_map(fn ($k) => $r[$k], ['count', 'omzet', 'modal', 'fee', 'komisi', 'topup', 'topup_fee', 'laba']);
    }

    /** Teks selalu ditulis sebagai teks: nomor HP tidak kehilangan angka 0 dan "=..." tidak jadi rumus. */
    private function row($sheet, int $row, array $values): void
    {
        foreach (array_values($values) as $i => $v) {
            $sheet->setCellValueExplicit(chr(65 + $i) . $row, $v, is_int($v) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        }
    }

    private function finish($sheet, int $columns): void
    {
        $last = chr(64 + $columns);
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->freezePane('A2');
        for ($i = 0; $i < $columns; $i++) {
            $sheet->getColumnDimension(chr(65 + $i))->setWidth($i === 0 ? 20 : 18);
        }
    }
}

<?php

namespace App\Services;

use App\Models\Transactions;

/** Isi struk, dipakai halaman cetak, teks WhatsApp, dan aplikasi. Harga modal agen tidak pernah dimasukkan. */
class ReceiptService
{
    /** @return array{store:string, contact:?string, rows:list<array{0:string,1:string}>, token:?string, price:?int, needs_price:bool, text:string} */
    public function build(Transactions $t): array
    {
        $t->loadMissing(['user.parentAgent', 'product']);
        $u = $t->user;
        $isAgent = (bool) $u?->isAgent();
        $seller = $isAgent ? $u : $u?->parentAgent;
        $price = $isAgent ? $t->receipt_price : (int) $t->sell_price;
        $token = null;

        $rows = [
            ['No. transaksi', (string) $t->ref_id],
            ['Waktu', $t->created_at->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB'],
            ['Produk', (string) $t->product?->name],
            ['Nomor tujuan', (string) $t->customer_id],
        ];

        $d = is_array($t->bill_detail) ? $t->bill_detail : [];

        if (filled($d['customer_name'] ?? null)) {
            $rows[] = ['Nama', (string) $d['customer_name']];
        }

        if (filled($d['period'] ?? null)) {
            $rows[] = ['Periode', (string) $d['period']];
        }

        $bill = (int) ($d['bill'] ?? 0);

        if ($bill > 0 && $price !== null && $price >= $bill) {
            $rows[] = ['Tagihan', $this->rp($bill)];
            $rows[] = ['Biaya admin', $this->rp($price - $bill)];
        }

        $sn = trim((string) $t->sn);
        $pln = $d === [] && str_contains(strtolower($t->product?->type . ' ' . $t->product?->name), 'pln');
        $part = array_map('trim', explode('/', $sn));

        // SN token PLN: token/nama/tarif/daya/kwh
        if ($pln && preg_match('/^[\d\- ]{20,}$/', $part[0]) === 1) {
            $token = trim(chunk_split(preg_replace('/\D/', '', $part[0]), 4, ' '));
            foreach ([1 => 'Nama', 4 => 'Jumlah kWh'] as $i => $label) {
                if (filled($part[$i] ?? null)) {
                    $rows[] = [$label, $part[$i]];
                }
            }
            if (filled($part[2] ?? null)) {
                $rows[] = ['Tarif/daya', $part[2] . (filled($part[3] ?? null) ? '/' . $part[3] : '')];
            }
        } elseif ($sn !== '') {
            $rows[] = ['SN', $sn];
        }

        $store = $seller?->storeLabel() ?: (string) config('app.name');
        $lines = ['*' . $store . '*', 'STRUK PEMBAYARAN', ''];
        foreach ($rows as [$k, $v]) {
            $lines[] = $k . ': ' . $v;
        }
        if ($token !== null) {
            array_push($lines, '', 'TOKEN: ' . $token);
        }
        if ($price !== null) {
            array_push($lines, '', 'Total: ' . $this->rp($price));
        }
        array_push($lines, 'Status: BERHASIL', '', 'Terima kasih.');

        return [
            'store' => $store,
            'contact' => $seller?->phone,
            'rows' => $rows,
            'token' => $token,
            'price' => $price,
            'needs_price' => $isAgent && $price === null,
            'text' => implode("\n", $lines),
        ];
    }

    private function rp(int $n): string
    {
        return 'Rp ' . number_format($n, 0, ',', '.');
    }
}

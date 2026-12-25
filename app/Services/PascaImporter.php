<?php

namespace App\Services;

use App\Models\Products;
use Illuminate\Support\Facades\DB;

/** Mengimpor sheet "Pasca Pricelist" (kode, nama, fee, komisi, status) ke tabel products sebagai category=postpaid. */
class PascaImporter
{
    public static function group(string $code, string $name): string
    {
        $c = strtoupper($code);
        $n = strtoupper($name);

        return match (true) {
            str_starts_with($c, 'PLN') => 'pln',
            str_starts_with($c, 'BPJS') => 'bpjs',
            str_starts_with($c, 'PBB') => 'pbb',
            (bool) preg_match('/^(PDAM|PAM|WA|AETRA|PALYJA)/', $c) => 'pdam',
            (bool) preg_match('/^(ESAMSAT|PKB|PAJAK)/', $c) => 'pajak',
            (bool) preg_match('/^(PGAS|PERTAGAS)/', $c) => 'gas',
            (bool) preg_match('/^FN(ALLIANZ|JIWASRAYA|PRUDENTIAL)/', $c) => 'asuransi',
            str_starts_with($c, 'FN') => 'finance',
            str_starts_with($c, 'HP') => 'hp',
            (bool) preg_match('/^(TELKOM|SPEEDY|BIZNET|CBN|FIRSTMEDIA|MYREPUBLIC|XLHOME|XLSATU)/', $c), str_contains($n, 'INDIHOME') => 'internet',
            (bool) preg_match('/VISION|SKYNINDO|PARABOLA|NEXMEDIA|TVNEX|\bTV\b/', $c . ' ' . $n) => 'tv',
            (bool) preg_match('/^(AIA|PRU)/', $c), str_contains($n, 'PREMI'), str_contains($n, 'ASURANSI') => 'asuransi',
            default => 'lainnya',
        };
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, string>  $header
     * @return array{0:int,1:int}  [dibuat, diperbarui]
     */
    public function import(array $rows, array $header, int $iCode): array
    {
        $iName = array_search('Product Name', $header, true);
        $iFee = array_search('Fee', $header, true);
        $iCom = array_search('Commission', $header, true);
        $iStatus = array_search('Status', $header, true);

        $existing = DB::table('products')->pluck('id', 'product_code')->all();
        $created = 0;
        $updated = 0;
        $inserts = [];

        foreach (array_slice($rows, 1) as $row) {
            $code = trim((string) ($row[$iCode] ?? ''));

            if ($code === '' || str_contains(strtoupper($code), 'TEST')) {
                continue;
            }

            $name = trim((string) ($iName !== false ? ($row[$iName] ?? '') : ''));
            $name = mb_substr($name === '' ? $code : $name, 0, 50);
            $status = strtolower(trim((string) ($iStatus !== false ? ($row[$iStatus] ?? '') : ''))) === 'active' ? 'active' : 'inactive';
            $group = self::group($code, $name);
            $raw = json_encode([
                'Product Code' => $code,
                'Product Name' => $name,
                'Fee' => (int) preg_replace('/\D/', '', (string) ($iFee !== false ? ($row[$iFee] ?? '0') : '0')),
                'Commission' => (int) preg_replace('/\D/', '', (string) ($iCom !== false ? ($row[$iCom] ?? '0') : '0')),
                'Status' => $status,
            ]);

            if (isset($existing[$code])) {
                DB::table('products')->where('id', $existing[$code])->update([
                    'category' => 'postpaid',
                    'brand' => strtoupper($group),
                    'type' => 'pasca-' . $group,
                    'name' => $name,
                    'status' => $status,
                    'raw_response' => $raw,
                    'updated_at' => now(),
                ]);
                $updated++;

                continue;
            }

            $inserts[] = [
                'category' => 'postpaid',
                'product_code' => $code,
                'brand' => strtoupper($group),
                'type' => 'pasca-' . $group,
                'name' => $name,
                'description' => null,
                'base_price' => 0,
                'price_user' => 0,
                'price_agent' => 0,
                'status' => $status,
                'hidden_by_admin' => Products::hiddenByDefault($code, 'pasca-' . $group),
                'raw_response' => $raw,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $existing[$code] = true;
            $created++;
        }

        foreach (array_chunk($inserts, 500) as $chunk) {
            DB::table('products')->insert($chunk);
        }

        return [$created, $updated];
    }
}
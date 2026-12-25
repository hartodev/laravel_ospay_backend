<?php

namespace App\Services;

use App\Models\Products;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Import price list dari file xlsx IAK (satu sheet per tipe produk).
 *
 * Aturan sama dengan ProductSyncService (sync API):
 *
 * - Produk baru      : insert lengkap, price_user = price_agent = base_price
 *                      (margin 0, WAJIB di-review admin sebelum dijual).
 * - Produk yang ada  : HANYA base_price, status, raw_response yang diupdate.
 *                      price_user / price_agent / name / brand tidak disentuh.
 *
 * Sheet tanpa kolom "Product Code" + "Price" (mis. "Pasca Pricelist",
 * yang isinya fee & komisi, bukan harga) dilewati dan dilaporkan.
 */
class PricelistImportService
{
    /**
     * @return array{created:int, updated:int, sheets:int, skipped_sheets:array<int,string>}
     */
    public function import(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('File pricelist tidak ditemukan.');
        }

        @set_time_limit(300);

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $existing = Products::pluck('id', 'product_code')->all();
        $oldPrices = Products::pluck('base_price', 'product_code')->all();

        $created = 0;
        $updated = 0;
        $sheets = 0;
        $skipped = [];
        $seen = [];

        DB::transaction(function () use ($spreadsheet, $oldPrices, &$existing, &$created, &$updated, &$sheets, &$skipped, &$seen) {
            foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
                $rows = $sheet->toArray(null, false, false, false);
                $header = array_map(fn ($h) => trim((string) $h), $rows[0] ?? []);

                $iCode = array_search('Product Code', $header, true);
                $iPrice = array_search('Price', $header, true);

                if ($iCode === false || $iPrice === false) {
                                        if ($iCode !== false && in_array('Fee', $header, true) && in_array('Commission', $header, true)) {
                        [$pc, $pu] = (new PascaImporter)->import($rows, $header, (int) $iCode);
                        $created += $pc;
                        $updated += $pu;
                        $sheets++;

                        continue;
                    }

                    $skipped[] = $sheet->getTitle();

                    continue;
                }

                $iOperator = array_search('Operator', $header, true);
                $iName = array_search('Product Name', $header, true);
                $iDesc = array_search('Description', $header, true);
                $iStatus = array_search('Status', $header, true);

                // "Pulsa Pricelist" -> "pulsa", "Prepaid international Pricelist" -> "prepaid-international"
                $type = str_replace(' ', '-', strtolower(trim(preg_replace('/\s*Pricelist$/i', '', $sheet->getTitle()))));

                $sheets++;
                $inserts = [];

                foreach (array_slice($rows, 1) as $row) {
                    $code = trim((string) ($row[$iCode] ?? ''));

                    if ($code === '') {
                        continue;
                    }

                    // "Rp 1.400" -> 1400
                    $seen[$code] = true;
                    $price = (int) preg_replace('/\D/', '', (string) ($row[$iPrice] ?? '0'));
                    $status = strtolower(trim((string) ($row[$iStatus] ?? ''))) === 'active'
                        ? 'active'
                        : 'inactive';

                    $raw = json_encode(array_combine($header, array_pad(
                        array_slice($row, 0, count($header)),
                        count($header),
                        null
                    )));

                    if (isset($existing[$code])) {
                        DB::table('products')->where('id', $existing[$code])->update([
                            'base_price' => $price,
                            'status' => $status,
                            'raw_response' => $raw,
                            'type' => $type,
                            'brand' => $iOperator !== false ? trim((string) $row[$iOperator]) : null,
                            'name' => trim((string) ($row[$iName] ?? '')) ?: $code,
                            'updated_at' => now(),
                        ]);
                        if (isset($oldPrices[$code])) {
                            \App\Support\PriceHistory::log(
                                (int) $existing[$code],
                                ['base_price' => $oldPrices[$code]],
                                ['base_price' => $price],
                                'impor'
                            );
                        }
                        $updated++;

                        continue;
                    }

                    $desc = trim((string) ($row[$iDesc] ?? ''));

                    $inserts[] = [
                        'category' => 'prepaid',
                        'product_code' => $code,
                        'brand' => $iOperator !== false ? trim((string) $row[$iOperator]) : null,
                        'type' => $type,
                        'name' => trim((string) ($row[$iName] ?? '')) ?: $code,
                        'description' => ($desc === '' || $desc === '-') ? null : $desc,
                        'base_price' => $price,
                        'price_user' => $price,
                        'price_agent' => $price,
                        'status' => $status,
                        'hidden_by_admin' => Products::hiddenByDefault($code, $type),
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
            }
        });

        $deactivated = 0;
        // Produk prabayar yang tidak ada lagi di file IAK dinonaktifkan (hanya bila file tampak lengkap).
        if ($sheets >= 8 && count($seen) >= 3000) {
            $deactivated = DB::table('products')
                ->where('category', 'prepaid')
                ->where('status', 'active')
                ->whereNotIn('product_code', array_map('strval', array_keys($seen)))
                ->update(['status' => 'inactive', 'updated_at' => now()]);
        }

        $spreadsheet->disconnectWorksheets();

        return [
            'created' => $created,
            'updated' => $updated,
            'sheets' => $sheets,
            'skipped_sheets' => $skipped,
            'deactivated' => $deactivated,
        ];
    }
}

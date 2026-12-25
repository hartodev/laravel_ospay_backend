<?php

namespace App\Services\Midtrans;

use App\Models\Deposits;
use Midtrans\CoreApi;
use Midtrans\Transaction;

class CreateVaService extends Midtrans
{
    /**
     * Generate QRIS untuk deposit agen.
     */
    public function getQrisFor(
        Deposits $deposit
    ): array {
        $deposit->loadMissing('user');

        $params = [
            'payment_type' => 'qris',

            'transaction_details' => [
                'order_id' =>
                $deposit->transaction_number,

                'gross_amount' =>
                $deposit->amount,
            ],

            'item_details' => [[
                'id' => 'TOPUP_SALDO',

                'price' => $deposit->amount,

                'quantity' => 1,

                'name' => 'Top Up Saldo Agen',
            ]],

            'customer_details' => [
                'first_name' =>
                $deposit->user->name,

                'email' =>
                $deposit->user->email,
            ],

            'qris' => [
                'acquirer' => 'gopay',
            ],
        ];

        $response =
            CoreApi::charge($params);

        return json_decode(
            json_encode($response),
            true
        );
    }

    /** Buat Virtual Account untuk deposit agen. Mandiri memakai echannel, bank lain bank_transfer. */
    public function getVaFor(Deposits $deposit): array
    {
        $deposit->loadMissing('user');

        $items = collect([
            ['id' => 'TOPUP_SALDO', 'price' => (int) $deposit->amount, 'quantity' => 1, 'name' => 'Top Up Saldo Agen'],
            ['id' => 'BIAYA_ADMIN', 'price' => (int) $deposit->fee_admin, 'quantity' => 1, 'name' => 'Biaya admin'],
            ['id' => 'BIAYA_LAYANAN', 'price' => (int) $deposit->fee_service, 'quantity' => 1, 'name' => 'Biaya layanan'],
        ])->filter(fn (array $i) => $i['price'] > 0)->values()->all();

        $params = [
            'transaction_details' => [
                'order_id' => $deposit->transaction_number,
                'gross_amount' => $deposit->payable(),
            ],
            'item_details' => $items,
            'customer_details' => [
                'first_name' => $deposit->user->name,
                'email' => $deposit->user->email,
            ],
        ];

        $params += $deposit->bank === 'mandiri'
            ? ['payment_type' => 'echannel', 'echannel' => ['bill_info1' => 'Topup saldo', 'bill_info2' => 'OSPay']]
            : ['payment_type' => 'bank_transfer', 'bank_transfer' => ['bank' => $deposit->bank]];

        return json_decode(json_encode(CoreApi::charge($params)), true);
    }

    /** @return array{0: ?string, 1: ?string} [nomor VA atau kode bayar, kode biller khusus Mandiri] */
    public static function extractVa(array $response, string $bank): array
    {
        if ($bank === 'mandiri') {
            return filled($response['bill_key'] ?? null) && filled($response['biller_code'] ?? null)
                ? [(string) $response['bill_key'], (string) $response['biller_code']]
                : [null, null];
        }

        foreach ($response['va_numbers'] ?? [] as $va) {
            if (strtolower((string) ($va['bank'] ?? '')) === $bank && filled($va['va_number'] ?? null)) {
                return [(string) $va['va_number'], null];
            }
        }

        return [null, null];
    }

    /**
     * Tanya status transaksi langsung ke Midtrans (Status API).
     * Dipakai sebagai cadangan kalau callback tidak sampai
     * (mis. saat development di localhost).
     */
    public function getStatus(string $orderId): array
    {
        $response = Transaction::status($orderId);

        return json_decode(
            json_encode($response),
            true
        );
    }

    /**
     * Ambil URL QRIS.
     */
    public static function extractQrUrl(
        array $response
    ): ?string {
        foreach (
            $response['actions'] ?? []
            as $action
        ) {
            if (
                ($action['name'] ?? '') ===
                'generate-qr-code'
            ) {
                return $action['url'] ?? null;
            }
        }

        return null;
    }
}

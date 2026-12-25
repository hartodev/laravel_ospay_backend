<?php

namespace App\Support;

use App\Models\AppSetting;

/** Pengaturan topup agen: bank VA, biaya, dan batas nominal. Diubah superadmin dari menu Pengaturan Topup. */
class TopupSettings
{
    /** kode => [nama, bisa dibayar dari bank lain?] */
    public const BANKS = [
        'bri' => ['BRI', true],
        'bni' => ['BNI', true],
        'mandiri' => ['Mandiri', false],
        'cimb' => ['CIMB Niaga', true],
    ];

    private const KEY = 'topup';

    private const DEFAULT = [
        'banks' => [],
        'fee_admin' => 3000,
        'fee_service' => 1500,
        'min' => 10000,
        'max' => 10000000,
        'require_app_code' => false,
    ];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        try {
            $saved = AppSetting::getValue(self::KEY, []);
        } catch (\Throwable $e) {
            report($e);
            $saved = [];
        }

        return array_replace(self::DEFAULT, is_array($saved) ? $saved : []);
    }

    /** @param array<string, mixed> $data */
    public static function save(array $data): void
    {
        AppSetting::setValue(self::KEY, array_intersect_key($data, self::DEFAULT) + self::all());
    }

    /** @return list<string> bank yang sedang dinyalakan */
    public static function banks(): array
    {
        return array_values(array_intersect(array_keys(self::BANKS), (array) self::all()['banks']));
    }

    public static function bankName(?string $code): string
    {
        return self::BANKS[$code][0] ?? strtoupper((string) $code);
    }

    /** Biaya Midtrans yang sebenarnya untuk satu VA, sudah termasuk PPN. */
    public static function gatewayFee(): int
    {
        return (int) config('topup.va_gateway_fee', 4400);
    }

    /**
     * Pilihan bayar untuk halaman topup dan aplikasi.
     *
     * @return array<string, mixed>
     */
    public static function methods(): array
    {
        $s = self::all();
        $methods = [[
            'method' => 'qris', 'bank' => null, 'name' => 'QRIS', 'fee_admin' => 0, 'fee_service' => 0, 'fee_total' => 0,
            'note' => 'Dari aplikasi bank atau e-wallet apa pun',
        ]];

        foreach (self::banks() as $code) {
            $methods[] = [
                'method' => 'va', 'bank' => $code, 'name' => 'Virtual Account ' . self::bankName($code),
                'fee_admin' => (int) $s['fee_admin'], 'fee_service' => (int) $s['fee_service'],
                'fee_total' => (int) $s['fee_admin'] + (int) $s['fee_service'],
                'note' => self::BANKS[$code][1] ? 'Bisa dibayar dari bank mana pun' : 'Hanya dari rekening ' . self::bankName($code),
            ];
        }

        return ['min' => (int) $s['min'], 'max' => (int) $s['max'], 'methods' => $methods];
    }

    /** @return array<string, list<string>> cara bayar per kanal */
    public static function guide(string $bank): array
    {
        return match ($bank) {
            'bri' => [
                'BRImo' => ['Pilih menu BRIVA.', 'Masukkan nomor Virtual Account.', 'Pastikan nama dan total bayar sama, lalu masukkan PIN.'],
                'ATM BRI' => ['Pilih Transaksi Lain, Pembayaran, Lainnya, lalu BRIVA.', 'Masukkan nomor Virtual Account.', 'Pastikan total bayar sama, lalu pilih Ya.'],
                'Bank lain' => ['Pilih transfer antarbank, bank tujuan BRI.', 'Masukkan nomor Virtual Account sebagai nomor rekening.', 'Isi nominal persis sama dengan total bayar.'],
            ],
            'bni' => [
                'Aplikasi BNI' => ['Pilih Transfer, lalu Virtual Account Billing.', 'Masukkan nomor Virtual Account.', 'Pastikan nama dan total bayar sama, lalu masukkan PIN.'],
                'ATM BNI' => ['Pilih Menu Lain, Transfer, lalu Virtual Account Billing.', 'Masukkan nomor Virtual Account.', 'Pastikan total bayar sama, lalu pilih Ya.'],
                'Bank lain' => ['Pilih transfer antarbank, bank tujuan BNI.', 'Masukkan nomor Virtual Account sebagai nomor rekening.', 'Isi nominal persis sama dengan total bayar.'],
            ],
            'mandiri' => [
                "Livin' by Mandiri" => ['Pilih Bayar, lalu cari kode biller atau nama Midtrans.', 'Masukkan kode bayar.', 'Pastikan total bayar sama, lalu masukkan PIN.'],
                'ATM Mandiri' => ['Pilih Bayar/Beli, Lainnya, lalu Multi Payment.', 'Masukkan kode biller, lalu kode bayar.', 'Pastikan total bayar sama, lalu pilih Ya.'],
            ],
            'cimb' => [
                'OCTO Mobile' => ['Pilih Transfer, lalu Virtual Account atau rekening CIMB Niaga.', 'Masukkan nomor Virtual Account.', 'Pastikan nama dan total bayar sama, lalu masukkan PIN.'],
                'ATM CIMB Niaga' => ['Pilih Transfer, lalu rekening CIMB Niaga.', 'Masukkan nomor Virtual Account.', 'Isi nominal persis sama dengan total bayar.'],
                'Bank lain' => ['Pilih transfer antarbank, bank tujuan CIMB Niaga.', 'Masukkan nomor Virtual Account sebagai nomor rekening.', 'Isi nominal persis sama dengan total bayar.'],
            ],
            default => [],
        };
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Iak\CheckBalanceService;
use App\Support\IakHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cek saldo deposit IAK (dipakai bersama aplikasi lain), simpan hasilnya untuk
 * ditampilkan di dashboard superadmin, dan catat peringatan kalau di bawah batas.
 * Batas diatur di menu Pengaturan. Selama belum disimpan, IAK_LOW_BALANCE di .env yang dipakai.
 */
class CheckIakBalance extends Command
{
    protected $signature = 'iak:check-balance';

    protected $description = 'Cek saldo deposit IAK dan catat peringatan kalau hampir habis.';

    public function handle(CheckBalanceService $iak): int
    {
        try {
            $response = $iak->check();
        } catch (Throwable $e) {
            // IP yang ditolak sudah dicatat dan menutup penjualan di App\Services\Iak\Iak.
            if (! $e instanceof \App\Services\Iak\IakUnavailable) {
                Log::warning('Cek saldo IAK gagal.', ['error' => $e->getMessage()]);
                IakHealth::failed('IAK tidak bisa dihubungi');
            }

            $this->error('Cek saldo IAK gagal: ' . $e->getMessage());

            return self::FAILURE;
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : (array) $response;
        $rc = (string) ($data['rc'] ?? '');

        if ($rc !== '00' || ! isset($data['balance'])) {
            Log::warning('Cek saldo IAK tidak mengembalikan saldo.', ['rc' => $rc]);
            IakHealth::failed('IAK menolak permintaan (rc ' . ($rc !== '' ? $rc : '-') . ')');
            $this->error('IAK tidak mengembalikan saldo (rc ' . ($rc !== '' ? $rc : '-') . ').');

            return self::FAILURE;
        }

        IakHealth::markUp();
        $balance = (int) $data['balance'];
        $limit = \App\Support\SystemSettings::all()['iak_low_balance'];

        Cache::put('iak.balance', [
            'balance' => $balance,
            'checked_at' => now()->toIso8601String(),
        ], now()->addHours(12));

        $this->info('Saldo IAK: Rp ' . number_format($balance, 0, ',', '.') . ' (batas Rp ' . number_format($limit, 0, ',', '.') . ')');

        if ($balance < $limit) {
            Log::error('Saldo deposit IAK hampir habis.', ['saldo' => $balance, 'batas' => $limit]);
        }

        return self::SUCCESS;
    }
}
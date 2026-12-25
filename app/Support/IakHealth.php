<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Menghentikan penjualan selagi IAK tidak bisa dipakai, supaya pembeli tidak membayar produk yang tidak bisa dikirim.
 * Diperbarui iak:check-balance tiap 5 menit. Terbuka sendiri begitu IAK menjawab normal.
 */
class IakHealth
{
    private const KEY = 'iak.down';

    private const FAILS = 'iak.gagal_berturut';

    public const IP_REJECTED = 'IP server ditolak IAK';

    /** @return array{reason:string, ip:?string, since:string}|null */
    public static function down(): ?array
    {
        $d = Cache::get(self::KEY);

        return is_array($d) ? $d : null;
    }

    public static function markDown(string $reason): void
    {
        $old = self::down();
        $ip = $reason === self::IP_REJECTED ? self::publicIp() : null;

        // Dua jam: kalau penjadwal mati, penutupan tidak menempel selamanya.
        Cache::put(self::KEY, ['reason' => $reason, 'ip' => $ip ?? $old['ip'] ?? null, 'since' => $old['since'] ?? now()->toIso8601String()], now()->addHours(2));

        if ($old === null || $old['reason'] !== $reason) {
            Log::error('Penjualan dihentikan sementara: ' . $reason . '.', ['ip_server' => $ip]);
        }
    }

    /** Gangguan jaringan sesaat tidak langsung menutup penjualan: tunggu gagal dua kali berturut-turut. */
    public static function failed(string $reason): void
    {
        $n = (int) Cache::get(self::FAILS, 0) + 1;
        Cache::put(self::FAILS, $n, now()->addHour());

        if ($n >= 2 || self::down() !== null) {
            self::markDown($reason);
        }
    }

    public static function markUp(): void
    {
        Cache::forget(self::FAILS);

        if (Cache::pull(self::KEY) !== null) {
            Log::warning('IAK normal lagi, penjualan dibuka.');
        }
    }

    public static function assertUp(string $field = 'product'): void
    {
        if (self::down() !== null) {
            throw ValidationException::withMessages([$field => ['Penyedia produk sedang gangguan, jadi pembelian ditutup sementara. Belum ada pembayaran yang diambil. Coba lagi nanti.']]);
        }
    }

    private static function publicIp(): ?string
    {
        try {
            $r = Http::timeout(5)->withOptions(array_filter(['proxy' => config('iak.proxy')]))->get('https://api.ipify.org');
            $ip = trim($r->body());

            return $r->successful() && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
        } catch (\Throwable) {
            return null;
        }
    }
}

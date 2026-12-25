<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;

/** Pengaturan umum yang diubah dari menu Pengaturan. Selama belum disimpan, nilai .env yang dipakai. */
class SystemSettings
{
    private const KEY = 'system';

    /** Superadmin yang masuk lewat API harus masuk lagi setelah tidak aktif selama ini. */
    public const ADMIN_IDLE_HOURS = 12;

    /** @return array{iak_low_balance:int, login_days:int} */
    public static function all(): array
    {
        $saved = Cache::remember('setting.' . self::KEY, 300, function () {
            try {
                return (array) AppSetting::getValue(self::KEY, []);
            } catch (\Throwable $e) {
                report($e);

                return [];
            }
        });

        return [
            'iak_low_balance' => (int) ($saved['iak_low_balance'] ?? config('iak.low_balance', 100000)),
            'login_days' => (int) ($saved['login_days'] ?? 60),
        ];
    }

    /** @param array<string, int> $data */
    public static function save(array $data): void
    {
        AppSetting::setValue(self::KEY, $data);
        Cache::forget('setting.' . self::KEY);
    }

    /** Token aplikasi yang lama tidak dipakai dianggap habis masa berlakunya. */
    public static function tokenAlive($token): bool
    {
        $last = $token->last_used_at ?? $token->created_at;

        if ($last === null) {
            return false;
        }

        return $token->tokenable?->isSuperAdmin()
            ? $last->gt(now()->subHours(self::ADMIN_IDLE_HOURS))
            : $last->gt(now()->subDays(self::all()['login_days']));
    }
}

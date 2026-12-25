<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/** Hak admin terbatas. Yang tidak tertulis di sini berarti DITOLAK. */
class AdminScope
{
    public const LABELS = [
        'cs' => 'Layanan pelanggan',
        'keuangan' => 'Keuangan',
    ];

    public const HELP = [
        'cs' => 'Melihat dan mengecek transaksi, deposit, antrean refund. Mengurus pelanggan dan membalas komplain.',
        'keuangan' => 'Transaksi, deposit, mutasi, laporan, refund, rekonsiliasi, dan mencairkan komisi.',
    ];

    private const ALLOW = [
        'cs' => [
            'admin.security.*', 'admin.transactions.*', 'admin.deposits.*', 'admin.customers.*', 'admin.complaints.*',
            'admin.refunds.index',
        ],
        'keuangan' => [
            'admin.security.*', 'admin.transactions.*', 'admin.deposits.*', 'admin.mutations.*', 'admin.reports.*', 'admin.refunds.*',
            'admin.recon.*', 'admin.agents.index', 'admin.agents.show',
            'admin.commissions.index', 'admin.commissions.payout', 'admin.commissions.payout-all',
        ],
    ];

    public static function allows(User $user, ?string $route): bool
    {
        if (blank($user->admin_scope) || in_array($route, ['dashboard', 'guide.index'], true)) {
            return true;
        }

        return $route !== null && Str::is(self::ALLOW[$user->admin_scope] ?? [], $route);
    }
}

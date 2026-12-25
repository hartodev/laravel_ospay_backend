<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Console\Command;

/** Jalan darurat kalau HP dan semua kode cadangan hilang. Hanya bisa dari dalam server. */
class ResetTwoFactor extends Command
{
    protected $signature = 'admin:reset-2fa {email}';

    protected $description = 'Matikan 2FA satu akun superadmin.';

    public function handle(TwoFactorService $service): int
    {
        $user = User::where('email', $this->argument('email'))->where('role', 'superadmin')->first();

        if (! $user) {
            $this->error('Superadmin dengan email itu tidak ditemukan.');

            return self::FAILURE;
        }

        $service->disable($user);
        $this->info('2FA dimatikan. Aktifkan lagi setelah masuk.');

        return self::SUCCESS;
    }
}

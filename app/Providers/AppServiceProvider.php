<?php

namespace App\Providers;

use App\Models\Transactions;
use App\Observers\TransactionNotificationObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Token aplikasi yang lama tidak dipakai tidak berlaku lagi (menu Pengaturan).
        \Laravel\Sanctum\Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $valid) => $valid && \App\Support\SystemSettings::tokenAlive($token)
        );

        Transactions::observe(TransactionNotificationObserver::class);
        \App\Models\Deposits::observe(\App\Observers\DepositNotificationObserver::class);
    }
}

<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use App\Console\Commands\CheckPendingTransactions;
use App\Console\Commands\RetryFailedRefunds;
use App\Console\Commands\AlertStuckRefunds;
use App\Console\Commands\CheckIakBalance;
use App\Console\Commands\ExpireStaleDeposits;
use App\Console\Commands\SyncPriceList;
use App\Console\Commands\ImportPriceList;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{

    protected $commands = [
        CheckPendingTransactions::class,
        RetryFailedRefunds::class,
        ExpireStaleDeposits::class,
        SyncPriceList::class,
        ImportPriceList::class,
    ];

    /** Jam jadwal di bawah memakai WIB, bukan UTC. */
    protected function scheduleTimezone(): string
    {
        return config('app.display_timezone', 'Asia/Jakarta');
    }

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command(CheckPendingTransactions::class)->everyFiveMinutes()->withoutOverlapping();
        $schedule->command(RetryFailedRefunds::class)->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command(AlertStuckRefunds::class)->hourly()->withoutOverlapping();
        $schedule->command(CheckIakBalance::class)->everyThirtyMinutes()->withoutOverlapping();
        $schedule->command(ExpireStaleDeposits::class)->hourly()->withoutOverlapping();
        // Backup database setiap hari ke storage/app/cadangan.
        $schedule->command('ospay:backup')->dailyAt('02:00')->withoutOverlapping();
        $schedule->command('ospay:prune-tokens')->dailyAt('02:30');
        $schedule->command('ospay:rekon')->dailyAt('04:00')->withoutOverlapping();
        // Sinkron harian hanya bila IAK_PRODUCTION=true; daftar harga sandbox tidak boleh menimpa harga nyata.
        $schedule->command(SyncPriceList::class)->dailyAt('03:00')->withoutOverlapping()->when(fn () => (bool) config('iak.is_production'));
        // Setelah sinkron harga modal: produk baru / modal naik otomatis dapat harga jual yang masih beruntung.
        $schedule->command('products:price-tiers --repair --apply')->dailyAt('03:30')->withoutOverlapping()->appendOutputTo(storage_path('logs/price-tiers.log'));
    }
    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

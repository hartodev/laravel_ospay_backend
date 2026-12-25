<?php

namespace App\Console\Commands;

use App\Support\SystemSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneIdleTokens extends Command
{
    protected $signature = 'ospay:prune-tokens';

    protected $description = 'Hapus token aplikasi yang sudah lama tidak dipakai.';

    public function handle(): int
    {
        $n = DB::table('personal_access_tokens')
            ->whereRaw('COALESCE(last_used_at, created_at) < ?', [now()->subDays(SystemSettings::all()['login_days'])])
            ->delete();
        $this->info("Token dihapus: {$n}");

        return self::SUCCESS;
    }
}

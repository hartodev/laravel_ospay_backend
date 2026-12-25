<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // Test mengosongkan database. Kalau bukan database memori, berhenti sebelum ada yang terhapus.
        $db = $app['config']->get('database.default');

        if ($db !== 'sqlite' || $app['config']->get('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException("Test dibatalkan: memakai database {$db}, bukan memori. Jalankan php artisan config:clear.");
        }

        return $app;
    }
}

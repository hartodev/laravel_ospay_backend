<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** 2FA dan hak admin, rekonsiliasi, pengumuman, dan pengaman supaya catatan uang tidak ikut terhapus. */
return new class extends Migration
{
    /** tabel => [kolom, tabel induk] yang dulu cascadeOnDelete */
    private const UANG = [
        ['wallets', 'user_id', 'users'],
        ['deposits', 'user_id', 'users'],
        ['transactions', 'user_id', 'users'],
        ['commissions', 'agent_id', 'users'],
        ['commissions', 'transaction_id', 'transactions'],
        ['wallet_transactions', 'wallet_id', 'wallets'],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'admin_scope')) {
            Schema::table('users', function (Blueprint $table) {
                // Kosong = superadmin penuh.
                $table->string('admin_scope', 20)->nullable()->after('role');
                $table->text('two_factor_secret')->nullable()->after('password');
                $table->text('two_factor_recovery')->nullable()->after('two_factor_secret');
                $table->unsignedBigInteger('two_factor_step')->nullable()->after('two_factor_recovery');
            });
        }

        if (! Schema::hasTable('recon_issues')) {
            Schema::create('recon_issues', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 30);
                $table->string('subject_type', 20);
                $table->unsignedBigInteger('subject_id');
                $table->string('ref', 80);
                $table->string('ours', 120);
                $table->string('theirs', 120);
                // open = perlu dicek, done = ditandai selesai admin, gone = sudah cocok sendiri
                $table->string('status', 10)->default('open')->index();
                $table->string('note', 300)->nullable();
                $table->unsignedBigInteger('resolved_by')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
                $table->unique(['kind', 'subject_type', 'subject_id']);
            });
        }

        if (! Schema::hasTable('announcements')) {
            Schema::create('announcements', function (Blueprint $table) {
                $table->id();
                $table->string('title', 100);
                $table->string('body', 500);
                $table->string('audience', 10);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedInteger('devices')->default(0);
                $table->timestamps();
            });
        }

        $this->foreign('RESTRICT');
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('admin_scope')->orWhereNotNull('two_factor_secret')->exists()) {
            throw new RuntimeException('Sudah ada admin terbatas atau 2FA yang aktif. Matikan dulu sebelum dibatalkan.');
        }

        $this->foreign('CASCADE');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('recon_issues');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['admin_scope', 'two_factor_secret', 'two_factor_recovery', 'two_factor_step']));
    }

    private function foreign(string $rule): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::UANG as [$table, $column, $parent]) {
            $now = DB::selectOne('SELECT r.CONSTRAINT_NAME AS name, r.DELETE_RULE AS rule FROM information_schema.REFERENTIAL_CONSTRAINTS r
                JOIN information_schema.KEY_COLUMN_USAGE k ON k.CONSTRAINT_SCHEMA = r.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME AND k.TABLE_NAME = r.TABLE_NAME
                WHERE r.CONSTRAINT_SCHEMA = DATABASE() AND r.TABLE_NAME = ? AND k.COLUMN_NAME = ?', [$table, $column]);

            if ($now === null || $now->rule === $rule) {
                continue;
            }

            // Aturan baru dibuat dulu dengan nama lain, jadi tabel tidak pernah tanpa pengaman.
            $new = $table . '_' . $column . ($rule === 'RESTRICT' ? '_restrict' : '_foreign');
            DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$new}` FOREIGN KEY (`{$column}`) REFERENCES `{$parent}` (`id`) ON DELETE {$rule}");
            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$now->name}`");
        }
    }
};

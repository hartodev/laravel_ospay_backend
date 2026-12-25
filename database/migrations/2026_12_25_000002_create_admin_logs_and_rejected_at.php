<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** admin_logs: siapa mengubah apa. users.rejected_at: membedakan agen "ditolak" dari "dinonaktifkan". */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin_logs')) {
            Schema::create('admin_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('action', 100)->index();
                $table->string('target_type', 40)->nullable();
                $table->unsignedBigInteger('target_id')->nullable();
                $table->string('target_label', 190)->nullable();
                $table->boolean('success')->default(true);
                $table->json('data')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->nullable()->index();
                $table->index(['target_type', 'target_id']);
            });
        }

        if (! Schema::hasColumn('users', 'rejected_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('rejected_at')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        // Catatan admin tidak dihapus saat dibatalkan: isinya bukti koreksi saldo.
        if (Schema::hasColumn('users', 'rejected_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('rejected_at'));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Topup Virtual Account (deposits) dan PIN transaksi agen (users). */
return new class extends Migration
{
    private const DEPOSITS = ['bank', 'va_number', 'biller_code', 'fee_admin', 'fee_service', 'fee_gateway', 'total', 'expires_at'];

    private const USERS = ['pin_hash', 'pin_failed', 'pin_locked_until'];

    public function up(): void
    {
        if (! Schema::hasColumn('deposits', 'bank')) {
            Schema::table('deposits', function (Blueprint $table) {
                $table->string('bank', 20)->nullable()->after('payment_method');
                $table->string('va_number', 40)->nullable()->after('bank');
                $table->string('biller_code', 20)->nullable()->after('va_number');
                $table->unsignedInteger('fee_admin')->default(0)->after('amount');
                $table->unsignedInteger('fee_service')->default(0)->after('fee_admin');
                // Biaya Midtrans yang sebenarnya. Hanya untuk laporan superadmin.
                $table->unsignedInteger('fee_gateway')->default(0)->after('fee_service');
                // Yang dibayar agen. Kosong = sama dengan amount (deposit QRIS lama).
                $table->unsignedBigInteger('total')->nullable()->after('fee_gateway');
                $table->timestamp('expires_at')->nullable()->after('paid_at');
            });
        }

        if (! Schema::hasColumn('users', 'pin_hash')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('pin_hash')->nullable()->after('password');
                $table->unsignedTinyInteger('pin_failed')->default(0)->after('pin_hash');
                $table->timestamp('pin_locked_until')->nullable()->after('pin_failed');
            });
        }
    }

    public function down(): void
    {
        // Jangan dibuang kalau sudah ada topup VA: totalnya beda dari saldo yang masuk.
        if (Schema::hasColumn('deposits', 'bank')) {
            if (DB::table('deposits')->whereNotNull('bank')->exists()) {
                throw new RuntimeException('Sudah ada topup Virtual Account, jadi kolomnya tidak boleh dihapus.');
            }

            Schema::table('deposits', fn (Blueprint $table) => $table->dropColumn(self::DEPOSITS));
        }

        if (Schema::hasColumn('users', 'pin_hash')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn(self::USERS));
        }
    }
};

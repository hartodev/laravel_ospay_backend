<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Komplain, nomor favorit, harga jual di struk, dan penanda akun yang dihapus pemiliknya. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'closed_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->timestamp('closed_at')->nullable()->after('status'));
        }

        if (! Schema::hasColumn('transactions', 'receipt_price')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->unsignedBigInteger('receipt_price')->nullable()->after('sell_price'));
        }

        if (! Schema::hasTable('favorite_numbers')) {
            Schema::create('favorite_numbers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('kind', 30);
                $table->string('number', 50);
                $table->string('label', 60);
                $table->timestamps();
                $table->unique(['user_id', 'kind', 'number']);
            });
        }

        if (! Schema::hasTable('complaints')) {
            Schema::create('complaints', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('transaction_id')->index();
                $table->string('category', 30);
                // open = menunggu admin, answered = sudah dibalas, closed = selesai
                $table->string('status', 20)->default('open')->index();
                $table->timestamp('last_reply_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('complaint_messages')) {
            Schema::create('complaint_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('complaint_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('user_id');
                $table->boolean('is_admin')->default(false);
                $table->text('body');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('complaints') && DB::table('complaints')->exists()) {
            throw new RuntimeException('Sudah ada komplain yang masuk, jadi tabelnya tidak boleh dihapus.');
        }

        if (Schema::hasColumn('users', 'closed_at') && DB::table('users')->whereNotNull('closed_at')->exists()) {
            throw new RuntimeException('Sudah ada akun yang dihapus pemiliknya, jadi penandanya tidak boleh dihapus.');
        }

        Schema::dropIfExists('complaint_messages');
        Schema::dropIfExists('complaints');
        Schema::dropIfExists('favorite_numbers');

        if (Schema::hasColumn('transactions', 'receipt_price')) {
            Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('receipt_price'));
        }

        if (Schema::hasColumn('users', 'closed_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('closed_at'));
        }
    }
};

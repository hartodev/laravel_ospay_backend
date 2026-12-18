<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pasca_inquiries')) {
            Schema::create('pasca_inquiries', function (Blueprint $table) {
                $table->id();
                $table->string('uuid', 36)->unique();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('customer_id', 50);
                $table->string('ref_id', 40)->unique();
                $table->string('tr_id', 40)->nullable();
                $table->unsignedBigInteger('nominal')->default(0);
                $table->unsignedBigInteger('admin')->default(0);
                $table->unsignedBigInteger('price')->default(0);
                $table->unsignedBigInteger('cost')->default(0);
                $table->unsignedBigInteger('total_user')->default(0);
                $table->unsignedBigInteger('total_agent')->default(0);
                $table->json('detail')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('used_at')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('transactions', 'iak_tr_id')) {
                $table->string('iak_tr_id', 40)->nullable();
            }
            if (! Schema::hasColumn('transactions', 'bill_detail')) {
                $table->json('bill_detail')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pasca_inquiries');
    }
};
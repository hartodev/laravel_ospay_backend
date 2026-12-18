<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('transactions', 'refund_reference')) {
                $table->string('refund_reference', 100)->nullable()->after('refund_reason');
            }
            if (! Schema::hasColumn('transactions', 'refund_processed_by')) {
                $table->unsignedBigInteger('refund_processed_by')->nullable()->after('refund_reference');
            }
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (Schema::hasColumn('transactions', 'refund_processed_by')) {
                $table->dropColumn('refund_processed_by');
            }
            if (Schema::hasColumn('transactions', 'refund_reference')) {
                $table->dropColumn('refund_reference');
            }
        });
    }
};
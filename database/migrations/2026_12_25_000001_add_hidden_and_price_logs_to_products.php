<?php

use App\Models\Products;
use App\Services\PascaImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * hidden_by_admin   : keputusan admin "tidak dijual", terpisah dari status IAK (products.status).
 * product_price_logs: riwayat perubahan harga.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'hidden_by_admin')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('hidden_by_admin')->default(false)->after('status')->index();
            });
        }

        if (! Schema::hasTable('product_price_logs')) {
            Schema::create('product_price_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('source', 20)->index();
                $table->json('before');
                $table->json('after');
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        // Sama dengan tabel yang dibuat perintah products:price-tiers.
        if (! Schema::hasTable('product_price_backups')) {
            Schema::create('product_price_backups', function (Blueprint $table) {
                $table->id();
                $table->string('batch', 20)->index();
                $table->unsignedBigInteger('product_id');
                $table->unsignedInteger('price_user')->nullable();
                $table->unsignedInteger('price_agent')->nullable();
                $table->unsignedInteger('price_guest')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        $aktif = DB::table('products')->where('category', 'postpaid')->where('status', 'active')
            ->pluck('product_code')->flip();

        DB::table('products')->select(['id', 'category', 'product_code', 'name', 'type', 'brand', 'status', 'raw_response'])
            ->orderBy('id')->chunkById(500, function ($rows) use ($aktif) {
                $sembunyi = [];

                foreach ($rows as $p) {
                    $raw = json_decode((string) $p->raw_response, true) ?: [];
                    $iak = strtolower(trim((string) ($raw['Status'] ?? $raw['status'] ?? '')));

                    // IAK bilang aktif tetapi di OSPay nonaktif: dulu dimatikan admin, pertahankan.
                    $dimatikan = $p->status === 'inactive' && $iak === 'active';

                    // Layanan kembar hanya disembunyikan kalau layanan utamanya memang aktif.
                    $utama = Products::BACKUP_CODES[$p->product_code] ?? null;
                    $bawaan = $utama !== null
                        ? isset($aktif[$utama])
                        : Products::hiddenByDefault($p->product_code, $p->type);

                    if ($dimatikan || $bawaan) {
                        $sembunyi[] = $p->id;
                    }

                    if ($p->category === 'postpaid') {
                        $group = PascaImporter::group($p->product_code, $p->name);
                        if ($p->type !== 'pasca-' . $group) {
                            DB::table('products')->where('id', $p->id)
                                ->update(['type' => 'pasca-' . $group, 'brand' => strtoupper($group)]);
                        }
                    }
                }

                if ($sembunyi !== []) {
                    DB::table('products')->whereIn('id', $sembunyi)->update(['hidden_by_admin' => true]);
                }
            });
    }

    public function down(): void
    {
        // Kode lama belum mengenal kelompok "gas".
        DB::table('products')->where('type', 'pasca-gas')->update(['type' => 'pasca-lainnya', 'brand' => 'LAINNYA']);

        if (Schema::hasColumn('products', 'hidden_by_admin')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex(['hidden_by_admin']);
                $table->dropColumn('hidden_by_admin');
            });
        }

        Schema::dropIfExists('product_price_logs');
        // product_price_backups sengaja tidak dihapus: isinya cadangan harga.
    }
};

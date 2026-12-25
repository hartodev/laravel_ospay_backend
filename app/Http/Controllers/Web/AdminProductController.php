<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Services\PricelistImportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminProductController extends Controller
{
    /**
     * ?tab=tagihan     -> produk tagihan (tanpa harga tetap); selain itu prabayar
     * ?needs_pricing=1 -> hanya produk dijual yang belum ada untungnya
     * ?search=...      -> cari di name/product_code/brand
     * ?type=...        -> jenis produk
     * ?status=...      -> dijual/disembunyikan/gangguan
     */
    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'tagihan' ? 'tagihan' : 'prabayar';
        $category = $tab === 'tagihan' ? 'postpaid' : 'prepaid';

        $products = Products::query()
            ->where('category', $category)
            ->when($tab === 'prabayar' && $request->boolean('needs_pricing'), fn ($q) => $q->needsMargin())
            ->when($request->search, function ($q) use ($request) {
                $q->where(function ($q) use ($request) {
                    $q->where('name', 'like', "%{$request->search}%")
                        ->orWhere('product_code', 'like', "%{$request->search}%")
                        ->orWhere('brand', 'like', "%{$request->search}%");
                });
            })
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->status, fn ($q, $v) => match ($v) {
                'dijual', 'active' => $q->sellable(),
                'disembunyikan' => $q->where('hidden_by_admin', true),
                'gangguan', 'inactive' => $q->where('status', '!=', 'active'),
                default => $q,
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
            'tab' => $tab,
            'types' => Products::where('category', $category)->whereNotNull('type')->distinct()->orderBy('type')->pluck('type'),
            'counts' => [
                'prabayar' => Products::where('category', 'prepaid')->count(),
                'tagihan' => Products::where('category', 'postpaid')->count(),
            ],
            'sandbox' => ! config('iak.is_production'),
            'lastSync' => \Illuminate\Support\Facades\Cache::get('products.last_sync'),
        ]);
    }

    /**
     * Update harga jual dan/atau status.
     * base_price TIDAK bisa diubah manual - murni hasil sync/import.
     */
    public function update(Request $request, Products $product)
    {
        $data = $request->validate([
            'price_user' => ['sometimes', 'integer', 'min:0'],
            'price_agent' => ['sometimes', 'integer', 'min:0'],
            'price_guest' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        if (empty($data)) {
            throw ValidationException::withMessages([
                'data' => ['Tidak ada field yang diupdate.'],
            ]);
        }

        // Tidak diblokir kalau di bawah base_price (promo rugi disengaja),
        // tapi WAJIB ada peringatan supaya tidak ke-set tanpa sadar.
        $warnings = [];

        // Harga tamu kosong/0 = tidak dijual ke tamu.
        if (array_key_exists('price_guest', $data) && empty($data['price_guest'])) {
            $data['price_guest'] = null;
        }

        foreach (['price_user', 'price_agent', 'price_guest'] as $field) {
            if (! is_null($data[$field] ?? null) && $data[$field] < $product->base_price) {
                $warnings[] = "{$field} ({$data[$field]}) di bawah base_price ({$product->base_price}) - margin negatif.";
            }
        }

        // Status di form = keputusan admin. Status IAK (kolom status) tidak ikut diubah.
        if (isset($data['status'])) {
            if ($data['status'] === 'active' && Products::needsAmount($product->product_code)) {
                return back()->with('error', 'Layanan ini butuh isian nominal yang belum didukung OSPay, jadi belum bisa dijual.');
            }

            $data['hidden_by_admin'] = $data['status'] === 'inactive';
            unset($data['status']);

            if (! $data['hidden_by_admin'] && $product->status !== 'active') {
                $warnings[] = 'Produk belum tampil ke pelanggan karena masih nonaktif dari IAK.';
            }
        }

        // Tagihan tidak punya harga tetap.
        if ($product->category === 'postpaid') {
            unset($data['price_user'], $data['price_agent'], $data['price_guest']);
        }

        $before = $product->only(\App\Support\PriceHistory::FIELDS);
        $product->update($data);
        \App\Support\PriceHistory::log($product->id, $before, $data, 'admin');

        $redirect = back()->with('success', "Produk {$product->product_code} berhasil diupdate.");

        return $warnings ? $redirect->with('warning', implode(' ', $warnings)) : $redirect;
    }

    /**
     * Import pricelist dari file xlsx IAK.
     */
    public function import(Request $request, PricelistImportService $importService)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ]);

        try {
            $r = $importService->import($request->file('file')->getRealPath());

            // Modal berubah karena impor: segera naikkan harga jual yang tertinggal (tidak pernah menurunkan).
            try {
                \Illuminate\Support\Facades\Artisan::call('products:price-tiers', ['--repair' => true, '--apply' => true]);
            } catch (Throwable $e) {
                report($e);
            }
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Import gagal: ' . $e->getMessage());
        }

        $msg = "Import selesai ({$r['sheets']} sheet). Produk baru: {$r['created']}, diupdate: {$r['updated']}, dinonaktifkan karena tidak ada di file: {$r['deactivated']}.";

        $back = back()->with('success', $msg);

        return $r['skipped_sheets']
            ? $back->with('warning', 'Sheet dilewati: ' . implode(', ', $r['skipped_sheets']))
            : $back;
    }
}

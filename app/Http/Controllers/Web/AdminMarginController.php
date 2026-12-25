<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Products;
use App\Services\BulkMarginService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Superadmin: margin massal (pratinjau, simpan, urungkan) dan riwayat perubahan harga. */
class AdminMarginController extends Controller
{
    public function index(Request $request, BulkMarginService $service)
    {
        $preview = $request->boolean('lihat') ? $service->run($this->input($request)) : null;

        return view('admin.products.margin', [
            'preview' => $preview,
            'types' => $this->options('type'),
            'brands' => $this->options('brand', $request->query('type')),
            'batches' => DB::table('product_price_backups')
                ->selectRaw('batch, COUNT(*) as total, MIN(created_at) as at')
                ->groupBy('batch')->orderByDesc('batch')->limit(8)->get(),
        ]);
    }

    public function store(Request $request, BulkMarginService $service)
    {
        @set_time_limit(180);
        $input = $this->input($request);
        $r = $service->run($input, true);

        if ($r['changed'] === 0) {
            return redirect()->route('admin.products.margin')->with('warning', 'Tidak ada harga yang berubah.');
        }

        Log::warning('Admin mengubah harga massal.', ['admin_id' => $request->user()->id, 'batch' => $r['batch'], 'jumlah' => $r['changed']] + $input);

        return redirect()->route('admin.products.margin')
            ->with('success', number_format($r['changed'], 0, ',', '.') . " produk diperbarui. Nomor batch: {$r['batch']}.");
    }

    public function revert(Request $request)
    {
        @set_time_limit(180);
        $data = $request->validate(['batch' => ['required', 'digits_between:10,20', 'exists:product_price_backups,batch']]);

        Artisan::call('products:price-tiers', ['--revert' => $data['batch']]);

        Log::warning('Admin mengurungkan harga massal.', ['admin_id' => $request->user()->id, 'batch' => $data['batch']]);

        return redirect()->route('admin.products.margin')
            ->with('success', "Harga dikembalikan seperti sebelum batch {$data['batch']}.");
    }

    public function history(Request $request)
    {
        $rows = DB::table('product_price_logs as l')
            ->leftJoin('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->when($request->query('q'), function ($q, $v) {
                $like = '%' . addcslashes((string) $v, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('p.product_code', 'like', $like)->orWhere('p.name', 'like', $like));
            })
            ->when($request->query('source'), fn ($q, $v) => $q->where('l.source', $v))
            ->orderByDesc('l.id')
            ->select(['l.*', 'p.product_code', 'p.name', 'u.name as admin'])
            ->paginate(40)
            ->withQueryString();

        return view('admin.products.history', ['rows' => $rows]);
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        return $request->validate([
            'type' => ['nullable', 'string', 'max:60'],
            'brand' => ['nullable', 'string', 'max:100'],
            'user_flat' => ['nullable', 'required_without_all:user_percent,agent_flat,agent_percent', 'integer', 'between:0,1000000'],
            'user_percent' => ['nullable', 'numeric', 'between:0,50'],
            'agent_flat' => ['nullable', 'integer', 'between:0,1000000'],
            'agent_percent' => ['nullable', 'numeric', 'between:0,50'],
            'guest_over' => ['nullable', 'integer', 'between:0,1000000'],
        ], [
            'user_flat.required_without_all' => 'Isi minimal satu untung, untuk user atau agen.',
        ]);
    }

    private function options(string $column, ?string $type = null)
    {
        return Products::query()->where('category', 'prepaid')->whereNotNull($column)
            ->when($type, fn ($q, $v) => $q->where('type', $v))
            ->distinct()->orderBy($column)->pluck($column);
    }
}

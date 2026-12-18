<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PascaInquiry;
use App\Services\PascaService;
use Illuminate\Http\Request;

class PascaController extends Controller
{
    public function __construct(private PascaService $pasca) {}

    public function index(Request $request)
    {
        $groups = $this->pasca->groups();
        $keys = array_column($groups, 'group');
        $group = $request->query('group');
        $group = in_array($group, $keys, true) ? $group : ($keys[0] ?? null);

        return view('pasca.index', [
            'groups' => $groups,
            'group' => $group,
            'items' => $group ? $this->pasca->productList($group, (string) $request->query('q')) : [],
        ]);
    }

    public function inquiry(Request $request)
    {
        $d = $request->validate([
            'product' => ['required', 'string', 'max:80'],
            'customer_id' => ['required', 'string', 'max:40'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2020,2100'],
        ]);

        $cek = $this->pasca->inquireModel($request->user(), $d);

        return redirect()->route('pasca.bill', $cek->uuid);
    }

    public function bill(Request $request, string $uuid)
    {
        $cek = PascaInquiry::query()->where('uuid', $uuid)->where('user_id', $request->user()->id)->firstOrFail();

        return view('pasca.bill', [
            'bill' => $this->pasca->present($cek, $request->user()),
            'used' => $cek->used_at !== null,
        ]);
    }

    public function checkout(Request $request)
    {
        $d = $request->validate(['inquiry' => ['required', 'uuid']]);

        $trx = $this->pasca->checkout($request->user(), $d['inquiry']);

        return redirect()->route('transactions.show', $trx)->with('success', 'Transaksi dibuat.');
    }
}
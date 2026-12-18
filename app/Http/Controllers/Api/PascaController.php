<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PascaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tagihan (pascabayar): daftar layanan, cek tagihan, dan pembayaran. */
class PascaController extends Controller
{
    public function __construct(private readonly PascaService $pasca) {}

    /** GET /api/pasca/groups */
    public function groups(): JsonResponse
    {
        return response()->json($this->pasca->groups());
    }

    /** GET /api/pasca/products?group=pln&q=bandung */
    public function products(Request $request): JsonResponse
    {
        $f = $request->validate([
            'group' => ['nullable', 'string', 'max:20'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json($this->pasca->productList($f['group'] ?? null, $f['q'] ?? null));
    }

    /** POST /api/pasca/inquiry */
    public function inquiry(Request $request): JsonResponse
    {
        $d = $request->validate([
            'product_code' => ['required', 'string', 'max:80'],
            'customer_id' => ['required', 'string', 'max:40'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2020,2100'],
        ]);

        return response()->json($this->pasca->inquire($request->user(), [
            'product' => $d['product_code'],
            'customer_id' => $d['customer_id'],
            'month' => $d['month'] ?? null,
            'year' => $d['year'] ?? null,
        ]));
    }

    /** POST /api/pasca/checkout  { "inquiry": "uuid" } */
    public function checkout(Request $request): JsonResponse
    {
        $d = $request->validate(['inquiry' => ['required', 'uuid']]);

        $trx = $this->pasca->checkout($request->user(), $d['inquiry']);
        $trx->load('product');
        $trx->product?->makeHidden('base_price');

        return response()->json(['transaction' => $trx], 201);
    }
}
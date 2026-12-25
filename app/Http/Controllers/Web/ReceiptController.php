<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Transactions;
use App\Services\ReceiptService;
use Illuminate\Http\Request;

/** Struk transaksi yang berhasil, untuk web dan aplikasi. */
class ReceiptController extends Controller
{
    public function __construct(private ReceiptService $receipts) {}

    public function show(Request $request, Transactions $transaction)
    {
        $this->check($request, $transaction);
        $receipt = $this->receipts->build($transaction);

        return $request->is('api/*')
            ? response()->json($receipt)
            : view('transactions.receipt', ['t' => $transaction, 'r' => $receipt, 'isAgent' => $request->user()->isAgent()]);
    }

    /** Agen mengisi harga jual ke pelanggannya. Hanya untuk struk, tidak mengubah transaksi. */
    public function price(Request $request, Transactions $transaction)
    {
        $this->check($request, $transaction);
        abort_unless($request->user()->isAgent(), 403);

        $data = $request->validate(['price' => ['required', 'integer', 'between:1,100000000']], [
            'price.*' => 'Isi harga jual dengan angka, contoh 12000.',
        ]);
        $transaction->update(['receipt_price' => (int) $data['price']]);

        return $request->is('api/*')
            ? response()->json($this->receipts->build($transaction->fresh()))
            : redirect()->route('transactions.receipt', $transaction)->with('success', 'Harga jual di struk disimpan.');
    }

    private function check(Request $request, Transactions $transaction): void
    {
        abort_if((int) $transaction->user_id !== (int) $request->user()->id, 403);
        abort_unless($transaction->isSuccessful(), 404, 'Struk hanya untuk transaksi yang berhasil.');
    }
}

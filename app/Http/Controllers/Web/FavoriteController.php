<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FavoriteNumber;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Nomor favorit, untuk web dan aplikasi. */
class FavoriteController extends Controller
{
    public function index(Request $request)
    {
        $rows = FavoriteNumber::where('user_id', $request->user()->id)->orderBy('kind')->orderBy('label')->get();

        return $request->is('api/*')
            ? response()->json(['kinds' => FavoriteNumber::KINDS, 'data' => $rows])
            : view('favorites.index', ['rows' => $rows]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'number' => ['required', 'string', 'min:3', 'max:50'],
            'kind' => ['required', Rule::in(array_keys(FavoriteNumber::KINDS))],
        ], [
            'label.required' => 'Isi nama untuk nomor ini.',
            'number.required' => 'Nomor wajib diisi.',
        ]);

        $key = ['user_id' => $request->user()->id, 'kind' => $data['kind'], 'number' => FavoriteNumber::clean($data['number'])];

        if (! FavoriteNumber::where($key)->exists()
            && FavoriteNumber::where('user_id', $request->user()->id)->count() >= FavoriteNumber::MAX_PER_USER) {
            throw ValidationException::withMessages(['number' => ['Nomor favorit sudah penuh. Hapus yang tidak dipakai.']]);
        }

        // Nomor yang sudah ada hanya diganti namanya.
        $row = FavoriteNumber::updateOrCreate($key, ['label' => trim($data['label'])]);

        return $request->is('api/*')
            ? response()->json($row, 201)
            : back()->with('success', "{$row->label} disimpan di nomor favorit.");
    }

    public function destroy(Request $request, FavoriteNumber $favorite)
    {
        abort_if((int) $favorite->user_id !== (int) $request->user()->id, 403);
        $favorite->delete();

        return $request->is('api/*')
            ? response()->json(['message' => 'Nomor favorit dihapus.'])
            : back()->with('success', "{$favorite->label} dihapus dari nomor favorit.");
    }
}

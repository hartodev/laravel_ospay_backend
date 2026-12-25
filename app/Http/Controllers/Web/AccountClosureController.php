<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountClosureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Hapus akun, untuk web dan aplikasi. */
class AccountClosureController extends Controller
{
    public function __construct(private AccountClosureService $closure) {}

    public function show(Request $request)
    {
        $user = $request->user();

        return view('profile.close', [
            'user' => $user,
            'blockers' => $this->closure->blockers($user),
            'customers' => $user->isAgent() ? User::where('parent_agent_id', $user->id)->count() : 0,
        ]);
    }

    /** Aplikasi: alasan akun belum bisa dihapus, supaya bisa ditampilkan sebelum meminta password. */
    public function status(Request $request)
    {
        return response()->json(['blockers' => $this->closure->blockers($request->user())]);
    }

    public function destroy(Request $request)
    {
        $api = $request->is('api/*');
        $data = $request->validate([
            'close_password' => ['required', 'string'],
            'agree' => [$api ? 'nullable' : 'accepted'],
        ], [
            'close_password.required' => 'Masukkan password akun.',
            'agree.accepted' => 'Centang dulu bahwa Anda mengerti akibatnya.',
        ]);

        $this->closure->close($request->user(), $data['close_password']);

        if ($api) {
            return response()->json(['message' => 'Akun sudah dihapus.']);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Akun Anda sudah dihapus.');
    }
}

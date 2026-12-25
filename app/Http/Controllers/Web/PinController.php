<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\PinService;
use Illuminate\Http\Request;

/** PIN transaksi agen, untuk web dan aplikasi. */
class PinController extends Controller
{
    public function __construct(private PinService $pins) {}

    public function edit(Request $request)
    {
        return view('agen.pin.edit', ['hasPin' => $this->pins->isSet($request->user())]);
    }

    public function status(Request $request)
    {
        $u = $request->user();

        return response()->json([
            'has_pin' => $this->pins->isSet($u),
            'required' => (bool) \App\Support\TopupSettings::all()['require_app_code'],
            'locked_until' => $u->pin_locked_until?->isFuture() ? $u->pin_locked_until->toIso8601String() : null,
        ]);
    }

    public function sendCode(Request $request)
    {
        $this->pins->sendCode($request->user());
        $message = 'Kode dikirim ke ' . $request->user()->email . '. Berlaku ' . PinService::CODE_MINUTES . ' menit.';

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'password' => ['required', $request->expectsJson() ? 'current_password:sanctum' : 'current_password:web'],
            'current_pin' => ['nullable', 'digits:6'],
            'email_code' => ['nullable', 'digits:6'],
            'new_pin' => ['required', 'digits:6', 'confirmed'],
        ], [
            'password.current_password' => 'Password akun salah.',
            'new_pin.digits' => 'PIN harus 6 angka.',
            'new_pin.confirmed' => 'Ulangi PIN tidak sama.',
        ]);

        $this->pins->change($request->user(), $data['new_pin'], $data['current_pin'] ?? null, $data['email_code'] ?? null);
        $message = 'PIN transaksi tersimpan.';

        return $request->expectsJson() ? response()->json(['message' => $message]) : redirect()->route('agen.pin.edit')->with('success', $message);
    }
}

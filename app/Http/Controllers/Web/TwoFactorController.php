<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Verifikasi dua langkah superadmin: menyalakan, mematikan, dan memasukkan kode saat login. */
class TwoFactorController extends Controller
{
    private const PENDING = 'login.2fa';

    public function __construct(private TwoFactorService $service) {}

    /** Password sudah benar. Sesi login baru dibuat setelah kodenya juga benar. */
    public static function start(Request $request, User $user, bool $remember)
    {
        $request->session()->put(self::PENDING, ['id' => $user->id, 'remember' => $remember, 'until' => now()->addMinutes(5)->getTimestamp()]);

        return redirect()->route('login.2fa');
    }

    public function challenge(Request $request)
    {
        return $this->pending($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function verify(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Masukkan kodenya.']);
        $user = $this->pending($request);

        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => 'Waktu habis. Masuk lagi dari awal.']);
        }

        $this->service->verify($user, $data['code']);

        $remember = (bool) $request->session()->pull(self::PENDING)['remember'];
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function show(Request $request)
    {
        $user = $request->user();
        $on = $this->service->enabled($user);
        $secret = null;

        if (! $on) {
            $secret = $request->session()->get('2fa.secret') ?: Totp::secret();
            $request->session()->put('2fa.secret', $secret);
        }

        return view('admin.security.show', [
            'on' => $on,
            'secret' => $secret,
            'uri' => $secret ? Totp::uri($secret, $user->email, (string) config('app.name')) : null,
            'left' => count((array) $user->two_factor_recovery),
            'codes' => $request->session()->get('2fa.codes'),
        ]);
    }

    public function enable(Request $request)
    {
        $data = $this->input($request);
        $secret = (string) $request->session()->get('2fa.secret');

        if ($secret === '' || $this->service->enabled($request->user())) {
            return redirect()->route('admin.security.show');
        }

        $codes = $this->service->enable($request->user(), $secret, $data['code']);
        $request->session()->forget('2fa.secret');

        return redirect()->route('admin.security.show')->with('2fa.codes', $codes)->with('success', '2FA sudah aktif.');
    }

    public function disable(Request $request)
    {
        $data = $this->input($request);
        $this->service->verify($request->user(), $data['code']);
        $this->service->disable($request->user());

        return redirect()->route('admin.security.show')->with('success', '2FA dimatikan.');
    }

    /** @return array<string, string> */
    private function input(Request $request): array
    {
        return $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'code' => ['required', 'string', 'max:20'],
        ], [
            'current_password.current_password' => 'Password salah.',
            'code.required' => 'Masukkan kodenya.',
        ]);
    }

    private function pending(Request $request): ?User
    {
        $p = $request->session()->get(self::PENDING);

        if (! is_array($p) || $p['until'] < now()->getTimestamp()) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        $user = User::find($p['id']);

        return $user && $user->isSuperAdmin() && $user->isActive() && $this->service->enabled($user) ? $user : null;
    }
}

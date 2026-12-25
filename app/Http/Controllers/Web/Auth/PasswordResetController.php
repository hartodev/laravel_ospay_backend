<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * Lupa password lewat email (halaman web + endpoint untuk aplikasi mobile).
 *
 * Jawaban permintaan tautan selalu sama, ada atau tidaknya emailnya,
 * supaya keberadaan akun tidak bisa ditebak.
 */
class PasswordResetController extends Controller
{
    private const SENT = 'Jika email itu terdaftar, tautan untuk mengatur ulang password sudah dikirim. Periksa kotak masuk dan folder spam.';

    /** Kirim tautan kalau akunnya ada dan aktif. Tidak pernah membocorkan hasilnya. */
    private function sendLink(string $email): void
    {
        $user = User::where('email', $email)->first();

        if (! $user
            || ! $user->isActive()
            || ! in_array($user->role, ['superadmin', 'agen', 'user'], true)) {
            return;
        }

        try {
            Password::broker()->sendResetLink(['email' => $user->email]);
        } catch (Throwable $e) {
            report($e);
            Log::warning('Email reset password gagal dikirim.', ['user_id' => $user->id]);
        }
    }

    public function showForgot()
    {
        return view('auth.forgot-password');
    }

    public function sendLinkWeb(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $this->sendLink($data['email']);

        return back()->with('success', self::SENT);
    }

    /** POST /api/forgot-password (aplikasi mobile). */
    public function sendLinkApi(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $this->sendLink($data['email']);

        return response()->json(['message' => self::SENT]);
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak sama.',
        ]);

        $status = Password::broker()->reset(
            $data,
            function (User $user, string $password) {
                // remember_token baru: "ingat saya" di browser lain ikut hangus.
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => \Illuminate\Support\Str::random(60),
                ])->save();
                // Semua perangkat harus masuk ulang dengan password baru.
                $user->tokens()->delete();
                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')
                ->with('success', 'Password berhasil diubah. Silakan masuk dengan password baru.');
        }

        return back()->withInput($request->only('email'))
            ->withErrors(['email' => 'Tautan tidak valid atau sudah kedaluwarsa. Minta tautan baru.']);
    }
}
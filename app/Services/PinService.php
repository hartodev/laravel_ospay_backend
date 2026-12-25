<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PinCodeNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** PIN transaksi agen: 6 angka, diminta setiap memakai saldo. Lima kali salah = terkunci 15 menit. */
class PinService
{
    public const MAX_FAILED = 5;
    public const LOCK_MINUTES = 15;
    public const CODE_MINUTES = 10;

    public function isSet(User $user): bool
    {
        return filled($user->pin_hash);
    }

    /** Lempar ValidationException kalau PIN salah, terkunci, atau belum dibuat. */
    public function assertValid(User $user, ?string $pin, string $field = 'pin'): void
    {
        // Pesan disimpan dulu, dilempar SESUDAH transaksi: hitungan salah tidak boleh ikut dibatalkan.
        $message = DB::transaction(function () use ($user, $pin) {
            $u = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $this->isSet($u)) {
                return 'Buat PIN transaksi dulu di menu Profil.';
            }

            $until = $u->pin_locked_until;

            if ($until && $until->isFuture()) {
                return 'PIN terkunci karena terlalu sering salah. Coba lagi dalam ' . (now()->diffInMinutes($until) + 1) . ' menit.';
            }

            if (! is_string($pin) || preg_match('/^\d{6}$/', $pin) !== 1) {
                return 'Masukkan PIN 6 angka.';
            }

            if (Hash::check($pin, $u->pin_hash)) {
                if ($u->pin_failed > 0 || $until) {
                    $u->forceFill(['pin_failed' => 0, 'pin_locked_until' => null])->save();
                }

                return null;
            }

            $failed = $u->pin_failed + 1;
            $locked = $failed >= self::MAX_FAILED;
            $u->forceFill([
                'pin_failed' => $locked ? 0 : $failed,
                'pin_locked_until' => $locked ? now()->addMinutes(self::LOCK_MINUTES) : null,
            ])->save();

            return $locked
                ? 'PIN salah ' . self::MAX_FAILED . ' kali. PIN terkunci ' . self::LOCK_MINUTES . ' menit.'
                : 'PIN salah. Sisa ' . (self::MAX_FAILED - $failed) . ' percobaan.';
        });

        if ($message !== null) {
            throw ValidationException::withMessages([$field => [$message]]);
        }
    }

    /** Kirim kode ke email untuk agen yang lupa PIN. */
    public function sendCode(User $user): void
    {
        if (! Cache::add('pin.kirim.' . $user->id, 1, now()->addMinute())) {
            throw ValidationException::withMessages(['email_code' => ['Kode baru saja dikirim. Tunggu satu menit.']]);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($this->codeKey($user), ['hash' => Hash::make($code), 'left' => 5], now()->addMinutes(self::CODE_MINUTES));

        try {
            $user->notify(new PinCodeNotification($code));
        } catch (\Throwable $e) {
            report($e);
            Cache::forget($this->codeKey($user));

            throw ValidationException::withMessages(['email_code' => ['Email gagal dikirim. Coba lagi nanti atau hubungi admin.']]);
        }
    }

    /**
     * Buat atau ganti PIN. Password selalu diperiksa oleh controller.
     * Kalau sudah punya PIN: wajib PIN lama ATAU kode dari email.
     */
    public function change(User $user, string $new, ?string $current, ?string $code): void
    {
        if ($this->isWeak($new)) {
            throw ValidationException::withMessages(['new_pin' => ['PIN terlalu mudah ditebak. Jangan pakai angka berurutan atau angka yang sama.']]);
        }

        if ($this->isSet($user)) {
            filled($code) ? $this->assertCode($user, (string) $code) : $this->assertValid($user, $current, 'current_pin');
        }

        $user->forceFill(['pin_hash' => Hash::make($new), 'pin_failed' => 0, 'pin_locked_until' => null])->save();
        Cache::forget($this->codeKey($user));
    }

    public function isWeak(string $pin): bool
    {
        return preg_match('/^(\d)\1{5}$/', $pin) === 1
            || str_contains('01234567890', $pin)
            || str_contains('09876543210', $pin);
    }

    private function assertCode(User $user, string $code): void
    {
        $lock = Cache::lock('pin.cek.' . $user->id, 10);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['email_code' => ['Coba lagi sebentar.']]);
        }

        try {
            $saved = Cache::get($this->codeKey($user));

            if (! is_array($saved) || $saved['left'] <= 0) {
                throw ValidationException::withMessages(['email_code' => ['Kode sudah tidak berlaku. Minta kode baru.']]);
            }

            if (! Hash::check($code, $saved['hash'])) {
                Cache::put($this->codeKey($user), ['left' => $saved['left'] - 1] + $saved, now()->addMinutes(self::CODE_MINUTES));

                throw ValidationException::withMessages(['email_code' => ['Kode dari email salah.']]);
            }
        } finally {
            $lock->release();
        }
    }

    private function codeKey(User $user): string
    {
        return 'pin.kode.' . $user->id;
    }
}

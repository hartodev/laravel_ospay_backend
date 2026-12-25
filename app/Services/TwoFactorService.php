<?php

namespace App\Services;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Verifikasi dua langkah untuk superadmin. */
class TwoFactorService
{
    private const MAX_TRY = 5;

    public function enabled(User $user): bool
    {
        return filled($user->two_factor_secret);
    }

    /** @return list<string> kode cadangan, hanya ditampilkan sekali */
    public function enable(User $user, string $secret, string $code): array
    {
        $this->guard($user);
        $step = Totp::match($secret, $this->digits($code));

        if ($step === null) {
            $this->fail($user, 'Kode salah. Pastikan jam di HP memakai waktu otomatis.');
        }

        RateLimiter::clear($this->key($user));
        $codes = $this->newCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery' => $this->hashes($codes),
            'two_factor_step' => $step,
        ])->save();

        return $codes;
    }

    /** Terima kode dari aplikasi autentikator, atau satu kode cadangan (hangus setelah dipakai). */
    public function verify(User $user, string $input, string $field = 'code'): void
    {
        $this->guard($user, $field);

        $ok = DB::transaction(function () use ($user, $input) {
            $u = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $step = Totp::match((string) $u->two_factor_secret, $this->digits($input), $u->two_factor_step);

            if ($step !== null) {
                $u->forceFill(['two_factor_step' => $step])->save();

                return true;
            }

            $hash = $this->hashes([$input])[0];
            $left = array_values(array_filter((array) $u->two_factor_recovery, fn ($h) => ! hash_equals((string) $h, $hash)));

            if (count($left) === count((array) $u->two_factor_recovery)) {
                return false;
            }

            $u->forceFill(['two_factor_recovery' => $left])->save();

            return true;
        });

        if (! $ok) {
            $this->fail($user, 'Kode salah atau sudah dipakai.', $field);
        }

        RateLimiter::clear($this->key($user));
        $user->refresh();
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery' => null, 'two_factor_step' => null])->save();
    }

    private function guard(User $user, string $field = 'code'): void
    {
        if (RateLimiter::tooManyAttempts($this->key($user), self::MAX_TRY)) {
            throw ValidationException::withMessages([$field => ['Terlalu sering salah. Coba lagi dalam '
                . (int) ceil(RateLimiter::availableIn($this->key($user)) / 60) . ' menit.']]);
        }
    }

    private function fail(User $user, string $message, string $field = 'code'): never
    {
        RateLimiter::hit($this->key($user), 900);

        throw ValidationException::withMessages([$field => [$message]]);
    }

    private function key(User $user): string
    {
        return '2fa|' . $user->id;
    }

    private function digits(string $code): string
    {
        return preg_replace('/\s+/', '', $code);
    }

    /** @return list<string> */
    private function newCodes(): array
    {
        return array_map(fn () => strtolower(Str::random(5) . '-' . Str::random(5)), range(1, 8));
    }

    /** @param list<string> $codes @return list<string> */
    private function hashes(array $codes): array
    {
        return array_map(fn ($c) => hash_hmac('sha256', strtolower(preg_replace('/\s+/', '', $c)), (string) config('app.key')), $codes);
    }
}

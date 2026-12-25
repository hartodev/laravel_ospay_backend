<?php

namespace App\Support;

/** Kode 6 angka yang berganti tiap 30 detik (RFC 6238), cocok dengan Google Authenticator dan sejenisnya. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(): string
    {
        $out = '';

        for ($i = 0; $i < 32; $i++) {
            $out .= self::ALPHABET[random_int(0, 31)];
        }

        return $out;
    }

    public static function at(string $secret, int $step): string
    {
        $bits = '';

        foreach (str_split(strtoupper($secret)) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }

        $key = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr(bindec($byte));
            }
        }

        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Langkah waktu yang cocok, atau null. Toleransi satu langkah untuk jam HP yang sedikit meleset. */
    public static function match(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $now = intdiv(now()->getTimestamp(), 30);

        foreach ([$now, $now - 1, $now + 1] as $step) {
            // Kode yang sudah pernah dipakai tidak berlaku lagi.
            if (($lastStep === null || $step > $lastStep) && hash_equals(self::at($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $email, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $email) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
    }
}

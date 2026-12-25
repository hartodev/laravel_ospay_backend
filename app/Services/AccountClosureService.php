<?php

namespace App\Services;

use App\Models\Commissions;
use App\Models\Complaint;
use App\Models\Deposits;
use App\Models\FavoriteNumber;
use App\Models\PascaInquiry;
use App\Models\Transactions;
use App\Models\User;
use App\Models\Wallets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Hapus akun atas permintaan pemiliknya.
 *
 * Baris users TIDAK dihapus: transaksi, deposit, dan mutasi saldo ikut terhapus kalau barisnya hilang.
 * Data pribadinya diganti, catatan keuangannya tetap.
 */
class AccountClosureService
{
    /** @return list<string> alasan akun belum bisa dihapus */
    public function blockers(User $user): array
    {
        $out = [];
        $wallet = Wallets::where('user_id', $user->id)->first();

        if ($wallet && ((int) $wallet->balance !== 0 || (int) $wallet->held_balance !== 0)) {
            $out[] = 'Saldo masih Rp ' . number_format((int) $wallet->balance, 0, ',', '.') . '. Habiskan dulu atau hubungi admin.';
        }

        if (Transactions::where('user_id', $user->id)->whereIn('status', ['pending', 'processing'])->exists()) {
            $out[] = 'Masih ada transaksi yang berjalan. Tunggu sampai selesai.';
        }

        if (Transactions::where('user_id', $user->id)->whereIn('refund_status', ['pending', 'processing', 'failed'])->exists()) {
            $out[] = 'Masih ada pengembalian dana yang belum selesai.';
        }

        if (Deposits::where('user_id', $user->id)->where('status', 'pending')->exists()) {
            $out[] = 'Masih ada topup yang menunggu pembayaran. Tunggu sampai kedaluwarsa.';
        }

        if (Commissions::where('agent_id', $user->id)->where('status', 'pending')->exists()) {
            $out[] = 'Masih ada komisi yang belum dicairkan. Hubungi admin.';
        }

        return $out;
    }

    public function close(User $user, ?string $password): void
    {
        if (! $user->isUser() && ! $user->isAgent()) {
            throw ValidationException::withMessages(['close_password' => ['Akun ini tidak bisa dihapus dari sini.']]);
        }

        if (! is_string($password) || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['close_password' => ['Password salah.']]);
        }

        DB::transaction(function () use ($user) {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            // Saldo dikunci sampai selesai, jadi pembelian tidak bisa menyelip.
            Wallets::where('user_id', $user->id)->lockForUpdate()->first();

            if ($reasons = $this->blockers($locked)) {
                throw ValidationException::withMessages(['close_password' => $reasons]);
            }

            $email = $locked->email;

            // Pelanggan toko tetap bisa memakai akunnya sebagai pelanggan umum.
            User::where('parent_agent_id', $locked->id)->update(['parent_agent_id' => null]);

            $locked->tokens()->delete();
            DB::table('device_tokens')->where('user_id', $locked->id)->delete();
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            FavoriteNumber::where('user_id', $locked->id)->delete();
            PascaInquiry::where('user_id', $locked->id)->delete();
            Complaint::where('user_id', $locked->id)->where('status', '!=', 'closed')
                ->update(['status' => 'closed', 'closed_at' => now()]);

            $locked->forceFill([
                'name' => 'Akun dihapus #' . $locked->id,
                'email' => 'dihapus-' . $locked->id . '@akun.invalid',
                'email_verified_at' => null,
                'phone' => null,
                'store_name' => null,
                'subdomain' => null,
                'parent_agent_id' => null,
                'password' => Str::random(64),
                'remember_token' => Str::random(60),
                'pin_hash' => null,
                'pin_failed' => 0,
                'pin_locked_until' => null,
                'status' => 'suspended',
                'closed_at' => now(),
            ])->save();
        });

        Log::warning('Akun dihapus oleh pemiliknya.', ['user_id' => $user->id]);
    }
}

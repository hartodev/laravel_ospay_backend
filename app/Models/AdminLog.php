<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Catatan tindakan superadmin. Hanya ditambah, tidak pernah diubah atau dihapus dari aplikasi. */
class AdminLog extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'admin.agents.approve' => 'Menyetujui agen',
        'admin.agents.reject' => 'Menolak agen',
        'admin.agents.suspend' => 'Menonaktifkan agen',
        'admin.agents.activate' => 'Mengaktifkan agen',
        'admin.agents.correct' => 'Koreksi saldo',
        'admin.agents.clear-pin' => 'Menghapus PIN agen',
        'admin.topup.update' => 'Mengubah pengaturan topup',
        'admin.products.update' => 'Mengubah produk',
        'admin.products.sync' => 'Sync harga IAK',
        'admin.products.import' => 'Import pricelist',
        'admin.products.margin.store' => 'Margin massal',
        'admin.products.margin.revert' => 'Mengurungkan margin massal',
        'admin.commissions.store' => 'Menyimpan aturan komisi',
        'admin.commissions.update' => 'Mengubah aturan komisi',
        'admin.commissions.destroy' => 'Menghapus aturan komisi',
        'admin.commissions.backfill' => 'Menghitung ulang komisi',
        'admin.commissions.payout' => 'Mencairkan komisi',
        'admin.commissions.payout-all' => 'Mencairkan semua komisi',
        'admin.refunds.retry' => 'Mencoba ulang refund',
        'admin.refunds.complete' => 'Menandai refund selesai',
        'admin.transactions.refresh' => 'Cek ulang transaksi',
        'admin.deposits.refresh' => 'Cek ulang deposit',
        'admin.customers.block' => 'Memblokir pelanggan',
        'admin.customers.unblock' => 'Membuka blokir pelanggan',
        'admin.customers.reset' => 'Mengirim tautan reset password',
        'admin.security.enable' => 'Menyalakan 2FA',
        'admin.security.disable' => 'Mematikan 2FA',
        'admin.admins.store' => 'Menambah admin',
        'admin.admins.update' => 'Mengubah hak admin',
        'admin.settings.update' => 'Mengubah pengaturan',
        'admin.content.page.update' => 'Mengubah halaman atau panduan',
        'admin.content.guide.reset' => 'Mengembalikan panduan bawaan',
        'admin.announcements.store' => 'Mengirim pengumuman',
        'admin.announcements.destroy' => 'Menghapus pengumuman',
        'admin.recon.run' => 'Menjalankan rekonsiliasi',
        'admin.recon.done' => 'Menutup temuan rekonsiliasi',
        'admin.complaints.reply' => 'Membalas komplain',
        'admin.complaints.close' => 'Menutup komplain',
        'admin.reports.export' => 'Mengunduh laporan Excel',
    ];

    private const RAHASIA = '/password|token|secret|key|otp|pin/i';

    protected $guarded = [];

    protected $casts = [
        'data' => 'array',
        'success' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->action] ?? $this->action;
    }

    /** @param array<string, mixed> $data */
    public static function write(Request $request, string $action, ?Model $target = null, array $data = [], bool $success = true): self
    {
        $label = $target === null ? null : ($target->ref_id ?? $target->transaction_number ?? $target->product_code
            ?? $target->email ?? $target->title ?? $target->name ?? null);

        return self::create([
            'user_id' => $request->user()?->id,
            'action' => Str::limit($action, 100, ''),
            'target_type' => $target === null ? null : class_basename($target),
            'target_id' => $target?->getKey(),
            'target_label' => $label === null ? null : Str::limit((string) $label, 180),
            'success' => $success,
            'data' => self::clean($data) ?: null,
            'ip' => $request->ip(),
        ]);
    }

    /**
     * Rahasia dibuang, teks panjang dipotong.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function clean(array $data): array
    {
        $out = [];

        foreach ($data as $k => $v) {
            if (preg_match(self::RAHASIA, (string) $k) === 1 || str_starts_with((string) $k, '_') || $v === null || $v === '') {
                continue;
            }

            $out[$k] = match (true) {
                $v instanceof \Illuminate\Http\UploadedFile => 'file: ' . Str::limit($v->getClientOriginalName(), 80),
                is_scalar($v) => is_string($v) ? Str::limit($v, 200) : $v,
                is_array($v) && array_filter($v, 'is_scalar') === $v => Str::limit(implode(', ', $v), 200),
                default => '(data)',
            };
        }

        return array_slice($out, 0, 30, true);
    }
}

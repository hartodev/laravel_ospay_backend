<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu perbedaan antara catatan OSPay dengan Midtrans, IAK, atau mutasi saldo. */
class ReconIssue extends Model
{
    /** jenis => [judul, yang harus dilakukan] */
    public const KINDS = [
        'paid_not_recorded' => ['Sudah dibayar, OSPay belum mencatat', 'Kalau masih pending, buka lalu tekan Cek ulang. Kalau sudah gagal atau kedaluwarsa, uangnya perlu dikembalikan lewat dashboard Midtrans.'],
        'recorded_not_paid' => ['Tercatat lunas, Midtrans bilang belum', 'Periksa di dashboard Midtrans sebelum melakukan apa pun.'],
        'amount' => ['Nominal pembayaran berbeda', 'Cocokkan nominalnya di dashboard Midtrans.'],
        'refund_not_sent' => ['Refund tercatat selesai, Midtrans belum mengembalikan', 'Periksa di Midtrans apakah dana sudah kembali ke pembeli.'],
        'refund_not_recorded' => ['Midtrans sudah mengembalikan dana, OSPay belum mencatat', 'Selesaikan di Antrean Refund.'],
        'iak_success' => ['Gagal di OSPay, sukses di IAK', 'Produk sudah terkirim dan modal terpakai. Hubungi pelanggan atau catat sebagai kerugian.'],
        'iak_failed' => ['Sukses di OSPay, gagal di IAK', 'Pelanggan mungkin belum menerima produk. Hubungi IAK, lalu kembalikan dananya bila perlu.'],
        'balance' => ['Saldo agen tidak sama dengan mutasi terakhir', 'Buka detail agen dan periksa mutasinya sebelum melakukan koreksi.'],
        'held' => ['Saldo ditahan tidak sama dengan transaksi berjalan', 'Buka detail agen dan periksa transaksi yang masih pending.'],
    ];

    protected $guarded = [];

    protected $casts = ['resolved_at' => 'datetime'];

    public function title(): string
    {
        return self::KINDS[$this->kind][0] ?? $this->kind;
    }

    public function action(): string
    {
        return self::KINDS[$this->kind][1] ?? '';
    }

    public function url(): ?string
    {
        return match ($this->subject_type) {
            'transaction' => route('admin.transactions.show', $this->subject_id),
            'deposit' => route('admin.deposits.index', ['q' => $this->ref]),
            'agent' => route('admin.agents.show', $this->subject_id),
            default => null,
        };
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Komplain pelanggan atau agen untuk satu transaksi. */
class Complaint extends Model
{
    public const CATEGORIES = [
        'belum_masuk' => 'Produk belum masuk',
        'sn_bermasalah' => 'Token atau SN tidak bisa dipakai',
        'pembayaran' => 'Sudah bayar tetapi status belum berubah',
        'refund' => 'Pengembalian dana',
        'lainnya' => 'Lainnya',
    ];

    public const STATUSES = ['open' => 'Menunggu admin', 'answered' => 'Sudah dibalas', 'closed' => 'Selesai'];

    protected $guarded = [];

    protected $casts = ['last_reply_at' => 'datetime', 'closed_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transactions::class, 'transaction_id');
    }

    public function messages()
    {
        return $this->hasMany(ComplaintMessage::class)->orderBy('id');
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Lainnya';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** @return array<string, mixed> bentuk untuk aplikasi */
    public function toApi(bool $withMessages = false): array
    {
        $t = $this->transaction;

        return [
            'id' => $this->id,
            'category' => $this->category,
            'category_label' => $this->categoryLabel(),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'created_at' => $this->created_at,
            'last_reply_at' => $this->last_reply_at,
            'transaction' => $t === null ? null : [
                'id' => $t->id,
                'ref_id' => $t->ref_id,
                'customer_id' => $t->customer_id,
                'status' => $t->status,
                'product_name' => $t->product?->name,
            ],
        ] + ($withMessages ? ['messages' => $this->messages->map(fn (ComplaintMessage $m) => [
            'id' => $m->id,
            'from_admin' => $m->is_admin,
            'body' => $m->body,
            'created_at' => $m->created_at,
        ])->all()] : []);
    }
}

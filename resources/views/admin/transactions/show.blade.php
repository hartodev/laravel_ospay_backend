@extends('layouts.app')
@section('title', 'Detail Transaksi')

@section('content')
@php
    $tz = config('app.display_timezone', 'Asia/Jakarta');
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs((int) $n), 0, ',', '.');
    $sukses = $t->status === 'success';
    $data = [
        'Ref ID' => $t->ref_id,
        'Produk' => ($t->product?->name ?? '-') . ' (' . ($t->product?->product_code ?? '-') . ')',
        'Nomor tujuan' => $t->customer_id,
        'SN / token' => $t->sn ?: '-',
        'Dibuat' => $t->created_at->timezone($tz)->format('d M Y H:i:s'),
        'Terakhir dicek' => $t->checked_at?->timezone($tz)->format('d M Y H:i:s') ?? '-',
        'Cara bayar' => $t->payment_method === 'wallet' ? 'Saldo agen' : 'QRIS (Midtrans)',
        'Order ID Midtrans' => $t->midtrans_order_id ?: '-',
        'Jawaban IAK' => trim(($iakCode !== null ? "[{$iakCode}] " : '') . (is_scalar($iakMessage) ? $iakMessage : '')) ?: '-',
    ];
@endphp
<div class="mb-4 flex flex-wrap items-center gap-3">
    <a href="{{ route('admin.transactions.index') }}" class="btn-secondary btn-sm">&larr; Semua transaksi</a>
    @include('partials.badge', ['status' => $t->status])
    @if ($t->status === 'pending')
        <form method="POST" action="{{ route('admin.transactions.refresh', $t) }}" onsubmit="this.querySelector('button').disabled = true">
            @csrf <button class="btn-primary btn-sm">Cek ulang status</button>
        </form>
    @endif
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="card p-6 text-sm lg:col-span-2">
        <dl class="space-y-3">
            @foreach ($data as $k => $v)
                <div class="flex justify-between gap-4"><dt class="shrink-0 text-slate-500">{{ $k }}</dt><dd class="text-right font-semibold break-all">{{ $v }}</dd></div>
            @endforeach
            @if ($t->failure_reason)<div class="flex justify-between gap-4"><dt class="shrink-0 text-slate-500">Alasan gagal</dt><dd class="text-right font-semibold text-red-700">{{ $t->failure_reason }}</dd></div>@endif
        </dl>
    </div>
    <div class="space-y-4 text-sm">
        <div class="card p-5">
            <div class="mb-3 font-semibold">Uang</div>
            <dl class="space-y-2">
                <div class="flex justify-between"><dt class="text-slate-500">Harga jual</dt><dd>{{ $rp($t->sell_price) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Modal IAK</dt><dd>{{ $rp($t->base_price) }}</dd></div>
                @if ($fee)<div class="flex justify-between"><dt class="text-slate-500">Biaya QRIS (perkiraan)</dt><dd>{{ $rp($fee) }}</dd></div>@endif
                @if ($komisi)<div class="flex justify-between"><dt class="text-slate-500">Komisi agen</dt><dd>{{ $rp($komisi->amount) }}</dd></div>@endif
                <div class="flex justify-between border-t border-slate-200 pt-2 font-bold"><dt>{{ $sukses ? 'Laba' : 'Laba kalau sukses' }}</dt><dd class="{{ $laba < 0 ? 'text-red-700' : '' }}">{{ $rp($laba) }}</dd></div>
            </dl>
        </div>
        <div class="card p-5">
            <div class="mb-2 font-semibold">Pembeli</div>
            <div>{{ $t->user?->name ?? '-' }}</div>
            <div class="text-slate-500">{{ $t->user?->email }}</div>
            @if ($t->user?->isAgent())<a class="link" href="{{ route('admin.agents.show', $t->user) }}">Buka detail agen</a>
            @elseif ($t->user?->parentAgent)<div class="text-slate-500">Pelanggan toko <a class="link" href="{{ route('admin.agents.show', $t->user->parentAgent) }}">{{ $t->user->parentAgent->storeLabel() }}</a></div>@endif
        </div>
        @foreach (\App\Models\Complaint::where('transaction_id', $t->id)->latest('id')->get() as $complaint)
            <a class="card block p-5 hover:border-brand-300" href="{{ route('admin.complaints.show', $complaint) }}"><b>Komplain:</b> {{ $complaint->categoryLabel() }} ({{ $complaint->statusLabel() }})</a>
        @endforeach
        @if ($t->refund_status !== 'not_required')
            <div class="card p-5">
                <div class="mb-2 font-semibold">Refund</div>
                @include('partials.badge', ['status' => $t->refund_status]) <b>{{ $rp($t->refund_amount) }}</b>
                @if ($t->refund_reason)<div class="mt-2 text-red-700">{{ \Illuminate\Support\Str::limit($t->refund_reason, 160) }}</div>@endif
                <a class="link mt-2 block" href="{{ route('admin.refunds.index', ['q' => $t->ref_id, 'status' => $t->refund_status]) }}">Buka antrean refund</a>
            </div>
        @endif
    </div>
</div>
@endsection

@extends('layouts.app')
@section('title', 'Semua Transaksi')

@section('content')
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp
<form method="GET" class="card p-4 mb-4 grid gap-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
    @if (request('user'))<input type="hidden" name="user" value="{{ request('user') }}">@endif
    <input name="q" value="{{ request('q') }}" placeholder="Ref ID, nomor tujuan, SN, pembeli" class="field sm:col-span-3 lg:col-span-2">
    <select name="status" class="field" aria-label="Status">
        <option value="">Semua status</option>
        @foreach (['success' => 'Sukses', 'pending' => 'Pending', 'macet' => 'Dibayar, belum selesai', 'failed' => 'Gagal'] as $k => $l)
            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>
        @endforeach
    </select>
    <select name="method" class="field" aria-label="Cara bayar">
        <option value="">QRIS dan saldo</option>
        <option value="midtrans" @selected(request('method') === 'midtrans')>QRIS</option>
        <option value="wallet" @selected(request('method') === 'wallet')>Saldo agen</option>
    </select>
    <input type="date" name="from" value="{{ request('from') }}" aria-label="Dari tanggal" class="field">
    <input type="date" name="to" value="{{ request('to') }}" aria-label="Sampai tanggal" class="field">
    <div class="flex gap-2 sm:col-span-3 lg:col-span-6">
        <button class="btn-primary">Cari</button>
        <a href="{{ route('admin.transactions.index') }}" class="btn-secondary">Bersihkan</a>
    </div>
    @foreach ($errors->all() as $e)<p class="text-red-700 sm:col-span-3 lg:col-span-6">{{ $e }}</p>@endforeach
</form>
<p class="mb-3 text-sm text-slate-600"><b>{{ number_format($total, 0, ',', '.') }}</b> transaksi, omzet sukses <b>{{ $rp($omzet) }}</b></p>

<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Waktu</th><th>Produk</th><th>Pembeli</th><th>Bayar</th><th class="!text-right">Harga</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $t)
            <tr>
                <td class="whitespace-nowrap">{{ $t->created_at->timezone($tz)->format('d M Y H:i') }}</td>
                <td><div class="font-medium">{{ $t->product?->name ?? '-' }}</div><div class="text-xs text-slate-500">{{ $t->ref_id }} &middot; {{ $t->customer_id }}</div></td>
                <td>{{ $t->user?->name ?? '-' }}<div class="text-xs text-slate-500">{{ $t->user?->isAgent() ? 'Agen' : 'User' }}</div></td>
                <td>{{ $t->payment_method === 'wallet' ? 'Saldo' : 'QRIS' }}@if ($t->payment_status === 'pending')<div class="text-xs text-slate-500">belum dibayar</div>@endif</td>
                <td class="text-right whitespace-nowrap font-semibold">{{ $rp($t->sell_price) }}</td>
                <td>@include('partials.badge', ['status' => $t->status])</td>
                <td class="text-right"><a href="{{ route('admin.transactions.show', $t) }}" class="btn-secondary btn-sm">Detail</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">Tidak ada transaksi yang cocok.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

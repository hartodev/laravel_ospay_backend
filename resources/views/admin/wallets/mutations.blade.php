@extends('layouts.app')
@section('title', 'Mutasi Saldo')

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp
<form method="GET" class="card p-4 mb-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-6">
    @if (request('user'))<input type="hidden" name="user" value="{{ request('user') }}">@endif
    <input name="q" value="{{ request('q') }}" placeholder="Agen, toko, keterangan" class="field lg:col-span-2">
    <select name="ref" class="field" aria-label="Jenis">
        <option value="">Semua jenis</option>
        @foreach (['deposit' => 'Topup', 'transaction' => 'Transaksi', 'commission' => 'Komisi', 'koreksi' => 'Koreksi'] as $k => $l)<option value="{{ $k }}" @selected(request('ref') === $k)>{{ $l }}</option>@endforeach
    </select>
    <select name="type" class="field" aria-label="Arah">
        <option value="">Masuk dan keluar</option>
        <option value="credit" @selected(request('type') === 'credit')>Masuk</option>
        <option value="debit" @selected(request('type') === 'debit')>Keluar</option>
    </select>
    <input type="date" name="from" value="{{ request('from') }}" aria-label="Dari tanggal" class="field">
    <input type="date" name="to" value="{{ request('to') }}" aria-label="Sampai tanggal" class="field">
    <div class="flex gap-2 sm:col-span-2 lg:col-span-6"><button class="btn-primary">Cari</button><a href="{{ route('admin.mutations.index') }}" class="btn-secondary">Bersihkan</a></div>
</form>
<p class="mb-3 text-sm text-slate-600">Masuk <b>{{ $rp($masuk) }}</b>, keluar <b>{{ $rp($keluar) }}</b></p>
@include('admin.wallets._ledger', ['ledger' => $rows, 'withAgent' => true])
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

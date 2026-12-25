@extends('layouts.app')
@section('title', 'Deposit Agen')

@section('content')
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp
<form method="GET" class="card p-4 mb-4 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-5">
    @if (request('user'))<input type="hidden" name="user" value="{{ request('user') }}">@endif
    <input name="q" value="{{ request('q') }}" placeholder="Nomor DP-, nama agen, toko" class="field sm:col-span-2">
    <select name="status" class="field" aria-label="Status">
        <option value="">Semua status</option>
        @foreach (['success' => 'Berhasil', 'pending' => 'Menunggu bayar', 'expired' => 'Kedaluwarsa', 'cancelled' => 'Dibatalkan'] as $k => $l)
            <option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>
        @endforeach
    </select>
    <input type="date" name="from" value="{{ request('from') }}" aria-label="Dari tanggal" class="field">
    <input type="date" name="to" value="{{ request('to') }}" aria-label="Sampai tanggal" class="field">
    <div class="flex gap-2 sm:col-span-2 lg:col-span-5"><button class="btn-primary">Cari</button><a href="{{ route('admin.deposits.index') }}" class="btn-secondary">Bersihkan</a></div>
</form>
<p class="mb-3 text-sm text-slate-600"><b>{{ number_format($total, 0, ',', '.') }}</b> deposit, saldo masuk <b>{{ $rp($masuk) }}</b></p>

<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Waktu</th><th>Agen</th><th>Nomor</th><th>Metode</th><th class="!text-right">Nominal</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $d)
            <tr>
                <td class="whitespace-nowrap">{{ $d->created_at->timezone($tz)->format('d M Y H:i') }}@if ($d->paid_at)<div class="text-xs text-slate-500">dibayar {{ $d->paid_at->timezone($tz)->format('d M H:i') }}</div>@endif</td>
                <td>@if ($d->user)<a class="link" href="{{ route('admin.agents.show', $d->user) }}">{{ $d->user->storeLabel() }}</a><div class="text-xs text-slate-500">{{ $d->user->name }}</div>@else - @endif</td>
                <td>{{ $d->transaction_number }}</td>
                <td>{{ $d->bank ? 'VA ' . \App\Support\TopupSettings::bankName($d->bank) : strtoupper($d->payment_method) }}@if ($d->bank && $d->va_number)<div class="text-xs text-slate-500">{{ $d->biller_code ? $d->biller_code . ' / ' : '' }}{{ $d->va_number }}</div>@endif</td>
                <td class="text-right whitespace-nowrap font-semibold">{{ $rp($d->amount) }}@if ($d->payable() !== $d->amount)<div class="text-xs font-normal text-slate-500">dibayar {{ $rp($d->payable()) }}</div>@endif</td>
                <td>@include('partials.badge', ['status' => $d->status])</td>
                <td class="text-right">
                    @if ($d->status !== 'success')
                        <form method="POST" action="{{ route('admin.deposits.refresh', $d) }}" onsubmit="this.querySelector('button').disabled = true">
                            @csrf <button class="btn-secondary btn-sm">Cek ulang</button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">Tidak ada deposit yang cocok.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

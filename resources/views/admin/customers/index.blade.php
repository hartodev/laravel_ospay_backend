@extends('layouts.app')
@section('title', 'Pelanggan')

@section('content')
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); @endphp
<form method="GET" class="card p-4 mb-4 grid gap-3 text-sm sm:grid-cols-4">
    @if (request('agent'))<input type="hidden" name="agent" value="{{ request('agent') }}">@endif
    <input name="q" value="{{ request('q') }}" placeholder="Nama, email, nomor HP" class="field sm:col-span-2">
    <select name="status" class="field" aria-label="Status">
        <option value="">Semua status</option>
        <option value="active" @selected(request('status') === 'active')>Aktif</option>
        <option value="suspended" @selected(request('status') === 'suspended')>Diblokir</option>
    </select>
    <button class="btn-primary">Cari</button>
</form>
<p class="mb-3 text-sm text-slate-600"><b>{{ number_format($total, 0, ',', '.') }}</b> pelanggan</p>

<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Nama</th><th>Kontak</th><th>Toko</th><th class="!text-right">Transaksi sukses</th><th>Status</th><th>Daftar</th><th>Aksi</th></tr></thead>
        <tbody>
        @forelse ($rows as $c)
            <tr>
                <td class="font-semibold">{{ $c->name }}</td>
                <td>{{ $c->email }}<div class="text-xs text-slate-500">{{ $c->phone }}</div></td>
                <td>@if ($c->parentAgent)<a class="link" href="{{ route('admin.agents.show', $c->parentAgent) }}">{{ $c->parentAgent->storeLabel() }}</a>@else Umum @endif</td>
                <td class="text-right"><a class="link" href="{{ route('admin.transactions.index', ['user' => $c->id]) }}">{{ number_format($c->sukses, 0, ',', '.') }}</a></td>
                <td>@include('partials.badge', ['status' => $c->isActive() ? 'active' : 'diblokir'])</td>
                <td class="whitespace-nowrap">{{ $c->created_at?->timezone($tz)->format('d M Y') }}</td>
                <td>
                    <div class="flex gap-2">
                        @if ($c->isActive())
                            <form method="POST" action="{{ route('admin.customers.reset', $c) }}">@csrf <button class="btn-secondary btn-sm whitespace-nowrap">Kirim reset password</button></form>
                            <form method="POST" action="{{ route('admin.customers.block', $c) }}" onsubmit="return confirm('Blokir pelanggan ini? Ia langsung dikeluarkan dari semua perangkat.')">@csrf <button class="btn-danger btn-sm">Blokir</button></form>
                        @else
                            <form method="POST" action="{{ route('admin.customers.unblock', $c) }}">@csrf <button class="btn-primary btn-sm whitespace-nowrap">Buka blokir</button></form>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">Tidak ada pelanggan yang cocok.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

@extends('layouts.app')
@section('title', 'Riwayat Harga')

@section('content')
@php
    $tab = 'riwayat';
    $rp = fn ($n) => $n === null ? 'kosong' : 'Rp ' . number_format((int) $n, 0, ',', '.');
    $kolom = ['base_price' => 'Modal', 'price_user' => 'User', 'price_agent' => 'Agen', 'price_guest' => 'Tamu'];
    $asal = ['admin' => 'Diubah admin', 'massal' => 'Margin massal', 'sync' => 'Sync IAK', 'impor' => 'Import Excel', 'otomatis' => 'Penyesuaian otomatis', 'urungkan' => 'Diurungkan'];
@endphp
@include('admin.products._tabs')

<form method="GET" class="card p-4 mb-4 grid sm:grid-cols-4 gap-3 text-sm">
    <input name="q" value="{{ request('q') }}" placeholder="Cari nama / kode produk" class="field sm:col-span-2">
    <select name="source" class="field" aria-label="Asal perubahan">
        <option value="">Semua asal</option>
        @foreach ($asal as $k => $v)<option value="{{ $k }}" @selected(request('source') === $k)>{{ $v }}</option>@endforeach
    </select>
    <button class="btn-primary">Cari</button>
</form>

<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Waktu</th><th>Produk</th><th>Perubahan</th><th>Asal</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            @php $lama = json_decode($r->before, true) ?: []; $baru = json_decode($r->after, true) ?: []; @endphp
            <tr>
                <td class="whitespace-nowrap">{{ \Carbon\Carbon::parse($r->created_at)->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y H:i') }}</td>
                <td><div class="font-medium">{{ $r->name ?? 'Produk terhapus' }}</div><div class="text-xs text-slate-500">{{ $r->product_code }}</div></td>
                <td>@foreach ($baru as $k => $v)<div class="whitespace-nowrap">{{ $kolom[$k] ?? $k }}: {{ $rp($lama[$k] ?? null) }} &rarr; <b>{{ $rp($v) }}</b></div>@endforeach</td>
                <td>{{ $asal[$r->source] ?? $r->source }}@if ($r->admin)<div class="text-xs text-slate-500">{{ $r->admin }}</div>@endif</td>
            </tr>
        @empty
            <tr><td colspan="4" class="empty">Belum ada perubahan harga.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

@extends('layouts.app')
@section('title', 'Pengaturan')

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp
<div class="grid max-w-5xl gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('admin.settings.update') }}" class="card space-y-4 p-6">
        @csrf @method('PUT')
        <div>
            @include('partials.input', ['name' => 'iak_low_balance', 'label' => 'Peringatan saldo IAK di bawah (Rp)', 'type' => 'number', 'min' => 0, 'value' => $s['iak_low_balance'], 'required' => true])
            <p class="mt-1 text-xs text-slate-500">Peringatan merah muncul di Beranda superadmin. Saldo dicek tiap 30 menit.</p>
        </div>
        <div>
            @include('partials.input', ['name' => 'login_days', 'label' => 'Aplikasi HP keluar otomatis setelah tidak dipakai (hari)', 'type' => 'number', 'min' => 7, 'value' => $s['login_days'], 'required' => true])
            <p class="mt-1 text-xs text-slate-500">Antara 7 dan 365 hari. Agen dan pelanggan yang tetap memakai aplikasi tidak akan dikeluarkan.</p>
        </div>
        <button class="btn-primary">Simpan</button>
    </form>
    <div class="card space-y-4 p-6 text-sm">
        <h2 class="text-base font-semibold">Pengaturan lain</h2>
        <div class="flex justify-between gap-4"><span>Topup {{ $rp($topup['min']) }} sampai {{ $rp($topup['max']) }}<br><span class="text-slate-500">Bank VA: {{ $banks ? strtoupper(implode(', ', $banks)) : 'belum ada yang dinyalakan' }}</span></span><a class="link shrink-0" href="{{ route('admin.topup.edit') }}">Ubah</a></div>
        <div class="flex justify-between gap-4"><span>Margin harga</span><a class="link shrink-0" href="{{ route('admin.products.margin') }}">Ubah</a></div>
        <div class="flex justify-between gap-4"><span>Aturan komisi</span><a class="link shrink-0" href="{{ route('admin.commissions.index') }}">Ubah</a></div>
        <div class="flex justify-between gap-4"><span>Hak admin</span><a class="link shrink-0" href="{{ route('admin.admins.index') }}">Ubah</a></div>
    </div>
</div>
@endsection

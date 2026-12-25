@extends('layouts.app')
@section('title', 'Rincian Tagihan')
@section('content')
@php
    $d = $bill['detail'];
    $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
@endphp
<div class="max-w-xl space-y-5">
    <section class="card space-y-4 p-6 sm:p-8">
        <div>
            <div class="text-sm text-slate-500">{{ $bill['product']['name'] }}</div>
            <div class="text-lg font-bold tracking-tight text-slate-900">{{ $bill['customer_id'] }}</div>
            @if (! empty($d['customer_name']))<div class="text-sm text-slate-600">a.n. {{ $d['customer_name'] }}</div>@endif
            @if (! empty($d['period']))<div class="text-sm text-slate-600">Periode: {{ $d['period'] }}</div>@endif
        </div>

        <dl class="divide-y divide-slate-100 text-sm">
            <div class="flex justify-between py-2"><dt class="text-slate-500">Tagihan</dt><dd class="font-semibold">{{ $rp($d['bill']) }}</dd></div>
            <div class="flex justify-between py-2"><dt class="text-slate-500">Biaya admin</dt><dd class="font-semibold">{{ $rp($d['admin_fee']) }}</dd></div>
            @if (($d['service_fee'] ?? 0) > 0)
                <div class="flex justify-between py-2"><dt class="text-slate-500">Biaya layanan</dt><dd class="font-semibold">{{ $rp($d['service_fee']) }}</dd></div>
            @endif
            <div class="flex justify-between py-3 text-base"><dt class="font-semibold text-slate-900">Total bayar</dt><dd class="font-extrabold text-slate-900">{{ $rp($bill['total']) }}</dd></div>
        </dl>

        @if (! empty($d['info']))
            <div class="rounded-xl bg-slate-50 p-4 text-sm text-slate-600">
                @foreach ($d['info'] as $k => $v)
                    <div class="flex justify-between gap-4 py-0.5"><span class="capitalize text-slate-500">{{ str_replace('_', ' ', $k) }}</span><span class="text-right">{{ $v }}</span></div>
                @endforeach
            </div>
        @endif

        @error('inquiry')<p class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror

        @if ($used)
            <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">Tagihan ini sudah dipakai untuk pesanan. Lihat menu Riwayat.</p>
        @elseif ($bill['expires_in_seconds'] <= 0)
            <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">Hasil cek sudah kedaluwarsa. Cek tagihan sekali lagi.</p>
            <a href="{{ route('pasca.index') }}" class="btn-primary block w-full py-3 text-center">Cek ulang</a>
        @else
            <form method="POST" action="{{ route('pasca.checkout') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="inquiry" value="{{ $bill['id'] }}">
                <p class="text-sm text-slate-500">
                    @if ($bill['payment'] === 'wallet') Pembayaran dipotong dari saldo wallet Anda. @else Setelah klik bayar, Anda mendapat QRIS dengan nominal {{ $rp($bill['total']) }}. @endif
                    Berlaku {{ (int) ceil($bill['expires_in_seconds'] / 60) }} menit.
                </p>
                @include('partials.pin')
                <button class="btn-primary w-full py-3 text-base">{{ $bill['payment'] === 'wallet' ? 'Bayar ' . $rp($bill['total']) : 'Lanjut bayar ' . $rp($bill['total']) }}</button>
            </form>
        @endif
        <a href="{{ route('pasca.index') }}" class="btn-secondary block w-full py-3 text-center">Kembali</a>
    </section>
</div>
@endsection
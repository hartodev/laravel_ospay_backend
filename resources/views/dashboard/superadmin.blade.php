@extends('layouts.app')
@section('title', 'Dashboard Superadmin')

@section('content')
{{-- Dua hal yang butuh tindakan admin diletakkan paling depan --}}
@if ($iakDown)
<div class="mb-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
    <b>Penjualan ditutup sementara: {{ $iakDown['reason'] }}</b>, sejak {{ \Carbon\Carbon::parse($iakDown['since'])->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M H:i') }} WIB.
    @if ($iakDown['ip']) Daftarkan IP <b class="font-mono">{{ $iakDown['ip'] }}</b> di IAK Developer. @endif
    Dicek tiap 5 menit dan terbuka sendiri begitu IAK normal.
</div>
@endif
@if (! empty($iakBalance))
@php $iakRendah = (int) $iakBalance['balance'] < ($iakLow ?? 100000); @endphp
<div class="mb-4 rounded-xl border px-4 py-3 text-sm {{ $iakRendah ? 'border-red-300 bg-red-50 text-red-900' : 'border-slate-200 bg-white text-slate-600' }}">
    Saldo deposit IAK: <b>Rp {{ number_format((int) $iakBalance['balance'], 0, ',', '.') }}</b>
    <span class="text-xs opacity-70">(dicek {{ \Carbon\Carbon::parse($iakBalance['checked_at'])->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M H:i') }}, dipakai bersama aplikasi lain)</span>
    @if ($iakRendah) &mdash; <b>hampir habis, segera isi saldo IAK.</b> @endif
</div>
@endif
@if (blank(auth()->user()->two_factor_secret))
<a href="{{ route('admin.security.show') }}" class="mb-4 block rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 hover:border-amber-400"><b>Akun ini belum memakai verifikasi dua langkah.</b> Nyalakan sekarang &rarr;</a>
@endif
@if ($reconOpen > 0)
<a href="{{ route('admin.recon.index') }}" class="mb-4 block rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 hover:border-red-400"><b>{{ $reconOpen }} catatan tidak cocok</b> dengan Midtrans, IAK, atau mutasi saldo. Periksa &rarr;</a>
@endif
@if (($refundOpen ?? 0) > 0)
<a href="{{ route('admin.refunds.index') }}"
   class="mb-4 block rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 hover:border-red-400">
    <b>{{ $refundOpen }} refund pembeli menunggu</b> (total Rp {{ number_format($refundOpenAmount ?? 0, 0, ',', '.') }}). Buka antrean refund &rarr;
</a>
@endif
<div class="grid gap-4 md:grid-cols-2 mb-4">
    <a href="{{ route('admin.agents.index', ['status' => 'pending']) }}"
       class="card card-pad transition-colors {{ $pendingAgents ? 'border-amber-300 bg-amber-50/60 hover:border-amber-400' : 'hover:border-brand-600/40' }}">
        <div class="stat-label">Agen menunggu persetujuan</div>
        <div class="stat-value text-4xl {{ $pendingAgents ? '!text-amber-700' : '' }}">{{ $pendingAgents }}</div>
        <div class="mt-3 text-sm font-semibold {{ $pendingAgents ? 'text-amber-800' : 'text-slate-500' }}">
            {{ $pendingAgents ? 'Tinjau pendaftaran' : 'Tidak ada antrean' }}
        </div>
    </a>
    <a href="{{ route('admin.products.index', ['needs_pricing' => 1]) }}"
       class="card card-pad transition-colors {{ $needsPricing ? 'border-amber-300 bg-amber-50/60 hover:border-amber-400' : 'hover:border-brand-600/40' }}">
        <div class="stat-label">Produk aktif belum diberi margin</div>
        <div class="stat-value text-4xl {{ $needsPricing ? '!text-amber-700' : '' }}">{{ number_format($needsPricing, 0, ',', '.') }}</div>
        <div class="mt-3 text-sm font-semibold {{ $needsPricing ? 'text-amber-800' : 'text-slate-500' }}">
            {{ $needsPricing ? 'Atur harga jual' : 'Semua produk sudah punya margin' }}
        </div>
    </a>
</div>

@php $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs((int) $n), 0, ',', '.'); @endphp
@if ($trxStuck > 0)
    <a href="{{ route('admin.transactions.index', ['status' => 'macet']) }}" class="mb-4 block rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 hover:border-amber-400"><b>{{ $trxStuck }} transaksi sudah dibayar tetapi belum selesai.</b> Lihat &rarr;</a>
@endif
<div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    @foreach ([
        ['Omzet hari ini', $rp($today['omzet']), $today['count'] . ' transaksi sukses'],
        ['Laba hari ini (perkiraan)', $rp($today['laba']), 'setelah biaya QRIS dan komisi'],
        ['Gagal hari ini', $trxFailedToday, 'termasuk QRIS yang tidak dibayar'],
        ['Total saldo agen', $rp($walletTotal), 'Ditahan ' . $rp($walletHeld)],
    ] as [$l, $v, $s])
        <div class="card card-pad"><div class="stat-label">{{ $l }}</div><div class="stat-value text-xl">{{ $v }}</div><div class="mt-1 text-xs text-slate-500">{{ $s }}</div></div>
    @endforeach
</div>

@php $maks = max(1, max(array_column($days, 'omzet'))); @endphp
<div class="card card-pad mb-4">
    <div class="mb-4 flex items-center justify-between"><div class="stat-label">Omzet 7 hari terakhir</div><a href="{{ route('admin.reports.index') }}" class="link text-sm">Laporan lengkap</a></div>
    <div class="flex items-end gap-2 border-b border-slate-200" style="height:140px">
        @foreach ($days as $d => $r)
            <div class="group relative flex h-full flex-1 items-end justify-center" tabindex="0" aria-label="{{ \Carbon\Carbon::parse($d)->format('d M') }}: omzet {{ $rp($r['omzet']) }}">
                <div class="w-full bg-brand-600" style="max-width:36px;border-radius:4px 4px 0 0;height:{{ $r['omzet'] > 0 ? max(2, round($r['omzet'] / $maks * 100, 1)) : 0 }}%"></div>
                <div class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-lg bg-slate-900 px-3 py-2 text-xs text-white group-hover:block group-focus:block">{{ $rp($r['omzet']) }}<br>{{ $r['count'] }} transaksi, laba {{ $rp($r['laba']) }}</div>
            </div>
        @endforeach
    </div>
    <div class="mt-2 flex gap-2 text-xs text-slate-500">@foreach ($days as $d => $r)<div class="flex-1 text-center">{{ \Carbon\Carbon::parse($d)->format('d/m') }}</div>@endforeach</div>
</div>

<div class="grid gap-4 sm:grid-cols-3">
    <div class="card card-pad">
        <div class="stat-label">Agen aktif</div>
        <div class="stat-value">{{ $activeAgents }}</div>
    </div>
    <div class="card card-pad">
        <div class="stat-label">Transaksi hari ini</div>
        <div class="stat-value">{{ $trxToday }}
            <span class="text-sm font-medium text-slate-500">{{ $trxSuccessToday }} sukses</span>
        </div>
    </div>
    <div class="card card-pad">
        <div class="stat-label">Produk aktif</div>
        <div class="stat-value">{{ number_format($activeProducts, 0, ',', '.') }}</div>
    </div>
</div>
@endsection

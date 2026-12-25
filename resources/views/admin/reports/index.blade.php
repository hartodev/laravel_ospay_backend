@extends('layouts.app')
@section('title', 'Laporan')

@section('content')
@php $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs((int) $n), 0, ',', '.'); $angka = fn ($n) => number_format((int) $n, 0, ',', '.'); @endphp
<form method="GET" class="card p-4 mb-5 flex flex-wrap items-end gap-3 text-sm">
    <label><span class="mb-1 block text-xs text-slate-500">Dari</span><input type="date" name="from" value="{{ $from }}" class="field"></label>
    <label><span class="mb-1 block text-xs text-slate-500">Sampai</span><input type="date" name="to" value="{{ $to }}" class="field"></label>
    <button class="btn-primary">Tampilkan</button>
    <a href="{{ route('admin.reports.export', ['from' => $from, 'to' => $to]) }}" class="btn-secondary">Unduh Excel</a>
    @foreach ($errors->all() as $e)<p class="w-full text-red-700">{{ $e }}</p>@endforeach
</form>

<div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    @foreach ([['Omzet', $rp($total['omzet']), $angka($total['count']) . ' transaksi sukses'], ['Modal IAK', $rp($total['modal']), ''], ['Biaya QRIS dan komisi', $rp($total['fee'] + $total['topup_fee'] + $total['komisi']), 'Komisi agen ' . $rp($total['komisi'])], ['Laba (perkiraan)', $rp($total['laba']), 'Topup agen ' . $rp($total['topup'])]] as [$l, $v, $s])
        <div class="card card-pad"><div class="stat-label">{{ $l }}</div><div class="stat-value text-xl">{{ $v }}</div><div class="mt-1 text-xs text-slate-500">{{ $s }}</div></div>
    @endforeach
</div>
<p class="mb-6 text-sm text-slate-500">Laba = omzet - modal - biaya QRIS - komisi. Biaya QRIS dihitung {{ str_replace('.', ',', (string) round($feePercent, 2)) }}% dari pembayaran, jadi bisa sedikit berbeda dari tagihan Midtrans. Topup agen bukan omzet; biaya VA yang dibayar agen sudah mengurangi biaya Midtrans.</p>

<h2 class="mb-3 text-lg font-bold">Per jenis produk</h2>
<div class="table-wrap mb-8">
    <table class="table">
        <thead><tr><th>Jenis</th><th class="!text-right">Transaksi</th><th class="!text-right">Omzet</th><th class="!text-right">Modal</th><th class="!text-right">Biaya QRIS</th><th class="!text-right">Komisi</th><th class="!text-right">Laba</th></tr></thead>
        <tbody>
        @forelse ($types as $t)
            <tr><td>{{ $t->type ?? '-' }}</td><td class="text-right">{{ $angka($t->c) }}</td><td class="text-right">{{ $angka($t->omzet) }}</td><td class="text-right">{{ $angka($t->modal) }}</td><td class="text-right">{{ $angka($t->fee) }}</td><td class="text-right">{{ $angka($t->komisi) }}</td><td class="text-right font-semibold {{ $t->laba < 0 ? 'text-red-700' : '' }}">{{ $angka($t->laba) }}</td></tr>
        @empty
            <tr><td colspan="7" class="empty">Belum ada transaksi sukses di rentang ini.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

@if ($vas->isNotEmpty())
    <h2 class="mb-3 text-lg font-bold">Topup Virtual Account</h2>
    <div class="table-wrap mb-8">
        <table class="table">
            <thead><tr><th>Bank</th><th class="!text-right">Topup</th><th class="!text-right">Saldo masuk</th><th class="!text-right">Biaya dari agen</th><th class="!text-right">Biaya Midtrans</th><th class="!text-right">Selisih</th></tr></thead>
            <tbody>
            @foreach ($vas as $v)
                <tr><td>{{ \App\Support\TopupSettings::bankName($v->bank) }}</td><td class="text-right">{{ $angka($v->c) }}</td><td class="text-right">{{ $angka($v->amount) }}</td><td class="text-right">{{ $angka($v->collected) }}</td><td class="text-right">{{ $angka($v->cost) }}</td><td class="text-right font-semibold {{ $v->collected < $v->cost ? 'text-red-700' : '' }}">{{ $angka($v->collected - $v->cost) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

<h2 class="mb-3 text-lg font-bold">Per hari</h2>
<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Tanggal</th><th class="!text-right">Transaksi</th><th class="!text-right">Omzet</th><th class="!text-right">Modal</th><th class="!text-right">Biaya QRIS</th><th class="!text-right">Komisi</th><th class="!text-right">Topup agen</th><th class="!text-right">Laba</th></tr></thead>
        <tbody>
        @foreach (array_reverse($days, true) as $d => $r)
            <tr><td class="whitespace-nowrap">{{ \Carbon\Carbon::parse($d)->format('d M Y') }}</td><td class="text-right">{{ $angka($r['count']) }}</td><td class="text-right">{{ $angka($r['omzet']) }}</td><td class="text-right">{{ $angka($r['modal']) }}</td><td class="text-right">{{ $angka($r['fee'] + $r['topup_fee']) }}</td><td class="text-right">{{ $angka($r['komisi']) }}</td><td class="text-right">{{ $angka($r['topup']) }}</td><td class="text-right font-semibold {{ $r['laba'] < 0 ? 'text-red-700' : '' }}">{{ $angka($r['laba']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection

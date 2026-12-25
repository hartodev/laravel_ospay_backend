@extends('layouts.app')
@section('title', 'Detail Agen')

@section('content')
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs((int) $n), 0, ',', '.'); @endphp
<div class="mb-5 flex flex-wrap items-center gap-3">
    <a href="{{ route('admin.agents.index') }}" class="btn-secondary btn-sm">&larr; Semua agen</a>
    <h2 class="text-xl font-bold">{{ $a->storeLabel() }}</h2>
    @include('partials.badge', ['status' => $a->rejected_at && $a->isSuspended() ? 'ditolak' : $a->status])
</div>

@if ($selisih !== 0)
    <div class="mb-5 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900"><b>Saldo tidak sama dengan catatan mutasi</b> (selisih {{ $rp($selisih) }}). Periksa mutasi sebelum melakukan koreksi.</div>
@endif

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    @foreach ([
        ['Saldo', $rp($wallet?->balance), 'Ditahan ' . $rp($wallet?->held_balance)],
        ['Total topup', $rp($topup), 'yang berhasil'],
        ['Belanja lewat saldo', $rp($trxOmzet), number_format($trxCount, 0, ',', '.') . ' transaksi sukses'],
        ['Komisi menunggu', $rp($komisiPending), 'Sudah cair ' . $rp($komisiPaid)],
    ] as [$l, $v, $s])
        <div class="card card-pad"><div class="stat-label">{{ $l }}</div><div class="stat-value text-xl">{{ $v }}</div><div class="mt-1 text-xs text-slate-500">{{ $s }}</div></div>
    @endforeach
</div>

<div class="mb-8 grid gap-6 lg:grid-cols-2">
    <div class="card p-5 text-sm">
        <div class="mb-3 font-semibold">Profil</div>
        <dl class="space-y-2">
            @foreach (['Nama' => $a->name, 'Email' => $a->email, 'Nomor HP' => $a->phone ?: '-', 'Alamat toko' => $a->storeHost() ?: '-', 'Daftar' => $a->created_at?->timezone($tz)->format('d M Y H:i') ?? '-'] as $k => $v)
                <div class="flex justify-between gap-4"><dt class="text-slate-500">{{ $k }}</dt><dd class="text-right font-semibold break-all">{{ $v }}</dd></div>
            @endforeach
        </dl>
        <div class="mt-4 flex flex-wrap gap-3">
            <a class="link" href="{{ route('admin.transactions.index', ['user' => $a->id]) }}">Semua transaksi</a>
            <a class="link" href="{{ route('admin.deposits.index', ['user' => $a->id]) }}">Semua deposit</a>
            <a class="link" href="{{ route('admin.mutations.index', ['user' => $a->id]) }}">Semua mutasi</a>
        </div>
        <div class="mt-4 flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
            <span class="text-slate-500">PIN transaksi: <b>{{ filled($a->pin_hash) ? 'sudah dibuat' : 'belum dibuat' }}</b></span>
            @if (filled($a->pin_hash))
                <button form="hapus-pin" class="btn-secondary btn-sm">Hapus PIN</button>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('admin.agents.correct', $a) }}" class="card p-5 text-sm"
          onsubmit="if (! confirm('Simpan koreksi saldo ini?')) return false; this.querySelector('button').disabled = true">
        @csrf
        <input type="hidden" name="nonce" value="{{ $nonce }}">
        <div class="font-semibold">Koreksi saldo</div>
        @if ($wallet)
            <p class="mb-3 mt-1 text-slate-500">Alasan terlihat oleh agen di mutasi saldonya, dan tercatat di Log Aktivitas.</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <select name="direction" class="field" aria-label="Arah koreksi">
                    <option value="tambah" @selected(old('direction') === 'tambah')>Tambah saldo</option>
                    <option value="kurang" @selected(old('direction') === 'kurang')>Kurangi saldo</option>
                </select>
                <input type="number" name="amount" min="1" max="10000000" value="{{ old('amount') }}" placeholder="Nominal (Rp)" required class="field">
                <input name="reason" value="{{ old('reason') }}" minlength="10" maxlength="200" placeholder="Alasan, minimal 10 karakter" required class="field sm:col-span-2">
                <input type="password" name="current_password" autocomplete="current-password" placeholder="Password kamu" required class="field">
                <button class="btn-primary">Simpan koreksi</button>
            </div>
        @else
            <p class="mt-1 text-slate-500">Agen ini belum punya saldo karena belum disetujui.</p>
        @endif
        @foreach ($errors->all() as $e)<p class="mt-2 text-red-700">{{ $e }}</p>@endforeach
    </form>
</div>

<form id="hapus-pin" method="POST" action="{{ route('admin.agents.clear-pin', $a) }}" onsubmit="return confirm('Hapus PIN agen ini? Pastikan yang meminta memang pemilik akunnya.')">@csrf</form>

<h2 class="mb-3 text-lg font-bold">Mutasi terakhir</h2>
@include('admin.wallets._ledger')

<h2 class="mb-3 mt-8 text-lg font-bold">Transaksi terakhir</h2>
<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Waktu</th><th>Produk</th><th class="!text-right">Harga</th><th>Status</th></tr></thead>
        <tbody>
        @forelse ($trx as $t)
            <tr>
                <td class="whitespace-nowrap">{{ $t->created_at->timezone($tz)->format('d M Y H:i') }}</td>
                <td><a class="link" href="{{ route('admin.transactions.show', $t) }}">{{ $t->product?->name ?? $t->ref_id }}</a><div class="text-xs text-slate-500">{{ $t->customer_id }}</div></td>
                <td class="text-right whitespace-nowrap">{{ $rp($t->sell_price) }}</td>
                <td>@include('partials.badge', ['status' => $t->status])</td>
            </tr>
        @empty
            <tr><td colspan="4" class="empty">Belum ada transaksi.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<h2 class="mb-3 mt-8 text-lg font-bold">Pelanggan toko ({{ $subCount }})</h2>
<div class="card p-5 text-sm">
    @forelse ($subUsers as $s)
        <div class="flex justify-between gap-4 border-b border-slate-100 py-2 last:border-0"><span class="font-medium">{{ $s->name }}</span><span class="text-slate-500">{{ $s->email }}</span></div>
    @empty
        <p class="text-slate-500">Belum ada pelanggan.</p>
    @endforelse
    @if ($subCount > $subUsers->count())<a class="link mt-3 inline-block" href="{{ route('admin.customers.index', ['agent' => $a->id]) }}">Lihat semua</a>@endif
</div>
@endsection

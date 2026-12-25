@extends('layouts.app')
@section('title', 'Antrean Refund')

@section('content')
@error('reference')
    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{{ $message }}</div>
@enderror
<div class="grid sm:grid-cols-3 gap-4 mb-6">
    <div class="card p-5 {{ $openCount ? 'border-amber-300 bg-amber-50/60' : '' }}">
        <div class="text-sm text-slate-500">Refund menunggu</div>
        <div class="text-2xl font-bold mt-1 {{ $openCount ? 'text-amber-700' : '' }}">{{ number_format($openCount, 0, ',', '.') }}</div>
        <div class="text-xs text-slate-400 mt-1">Total Rp {{ number_format($openAmount, 0, ',', '.') }}</div>
    </div>
    <div class="card p-5 {{ $failedCount ? 'border-red-300 bg-red-50/60' : '' }}">
        <div class="text-sm text-slate-500">Refund otomatis gagal</div>
        <div class="text-2xl font-bold mt-1 {{ $failedCount ? 'text-red-700' : '' }}">{{ number_format($failedCount, 0, ',', '.') }}</div>
        <div class="text-xs text-slate-400 mt-1">Dicoba ulang otomatis tiap 15 menit</div>
    </div>
    <div class="card p-5">
        <div class="text-sm text-slate-500">Sudah dikembalikan bulan ini</div>
        <div class="text-2xl font-bold mt-1">Rp {{ number_format($refundedMonth, 0, ',', '.') }}</div>
    </div>
</div>

<div class="mb-5 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
    Pembeli QRIS yang transaksinya gagal di IAK, atau yang membayar setelah pesanannya kedaluwarsa,
    dikembalikan uangnya otomatis lewat Midtrans.
    Kalau tertahan, klik <b>Coba lagi</b>. Kalau Midtrans menolak, kembalikan uangnya sendiri
    (dashboard Midtrans atau transfer), lalu klik <b>Tandai selesai</b> dan isi nomor referensinya.
    Jangan tandai selesai sebelum uang pembeli benar-benar dikembalikan.
</div>

<form method="GET" action="{{ route('admin.refunds.index') }}" class="flex flex-wrap items-end gap-3 mb-5 text-sm">
    <div>
        <label class="block text-xs text-slate-500 mb-1">Status</label>
        <select name="status" class="field" onchange="this.form.submit()">
            @foreach (['open' => 'Perlu ditangani', 'pending' => 'Menunggu', 'failed' => 'Gagal', 'processing' => 'Diproses', 'refunded' => 'Sudah dikembalikan'] as $k => $label)
                <option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs text-slate-500 mb-1">Cari</label>
        <input name="q" value="{{ $q }}" placeholder="Kode transaksi, tujuan, pembeli" class="field w-64">
    </div>
    <button class="btn-secondary">Cari</button>
</form>

<div class="table-wrap">
    <table class="table">
        <thead>
            <tr>
                <th>Waktu</th>
                <th>Transaksi</th>
                <th>Pembeli</th>
                <th class="text-right">Refund</th>
                <th>Status</th>
                <th>Alasan</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        @forelse ($rows as $t)
            <tr>
                <td class="whitespace-nowrap">{{ $t->created_at->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y H:i') }}</td>
                <td>
                    <div class="font-medium">{{ $t->product?->name ?? '-' }}</div>
                    <div class="text-xs text-slate-400"><a class="link" href="{{ route('admin.transactions.show', $t) }}">{{ $t->ref_id }}</a> &middot; {{ $t->customer_id }}</div>
                </td>
                <td>{{ $t->user?->name ?? '-' }}<div class="text-xs text-slate-400">{{ $t->user?->email }}</div></td>
                <td class="text-right font-semibold whitespace-nowrap">Rp {{ number_format((int) $t->refund_amount, 0, ',', '.') }}</td>
                <td>
                    @include('partials.badge', ['status' => $t->refund_status])
                    @if ($t->refund_status === 'refunded' && $t->refunded_at)
                        <div class="text-xs text-slate-400 mt-1">{{ $t->refunded_at->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y H:i') }}</div>
                    @endif
                </td>
                <td class="text-xs text-slate-600 max-w-xs">
                    @if ($t->failure_reason)<div><span class="text-slate-400">Transaksi:</span> {{ \Illuminate\Support\Str::limit($t->failure_reason, 120) }}</div>@endif
                    @if ($t->refund_reason)<div class="text-red-700"><span class="text-slate-400">Refund:</span> {{ \Illuminate\Support\Str::limit($t->refund_reason, 160) }}</div>@endif
                    @if ($t->refund_reference)<div><span class="text-slate-400">Referensi:</span> {{ $t->refund_reference }}</div>@endif
                </td>
                <td class="text-right">
                    @if (in_array($t->refund_status, ['pending', 'failed'], true))
                        <form method="POST" action="{{ route('admin.refunds.retry', $t) }}" class="inline"
                              onsubmit="this.querySelector('button').disabled = true">
                            @csrf
                            <button class="btn-primary btn-sm">Coba lagi</button>
                        </form>
                    @endif
                    @if (in_array($t->refund_status, ['pending', 'failed', 'processing'], true))
                        <details class="mt-2 text-left">
                            <summary class="btn-secondary btn-sm inline-block cursor-pointer">Tandai selesai</summary>
                            <form method="POST" action="{{ route('admin.refunds.complete', $t) }}" class="mt-2 space-y-2"
                                  onsubmit="return confirm('Pastikan uang Rp {{ number_format((int) $t->refund_amount, 0, ',', '.') }} sudah dikembalikan ke pembeli. Lanjutkan?')">
                                @csrf
                                <input name="reference" required minlength="3" maxlength="100"
                                       placeholder="No. referensi pengembalian" class="field field-sm w-56">
                                <button class="btn-primary btn-sm">Simpan</button>
                            </form>
                        </details>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">{{ $status === 'open' ? 'Tidak ada refund yang menunggu.' : 'Tidak ada data.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection
@extends('layouts.app')
@section('title', 'Margin Massal')

@section('content')
@php $rp = fn ($n) => $n === null ? '-' : 'Rp ' . number_format((int) $n, 0, ',', '.'); $tab = 'margin'; @endphp
@include('admin.products._tabs')

<form method="GET" class="card p-5 mb-6 text-sm">
    <input type="hidden" name="lihat" value="1">
    <div class="grid gap-4 sm:grid-cols-2">
        <label><span class="label">Jenis produk</span>
            <select name="type" class="field" onchange="this.form.lihat.disabled = true; this.form.submit()">
                <option value="">Semua jenis prabayar</option>
                @foreach ($types as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $t }}</option>@endforeach
            </select></label>
        <label><span class="label">Operator / merek</span>
            <select name="brand" class="field">
                <option value="">Semua</option>
                @foreach ($brands as $b)<option value="{{ $b }}" @selected(request('brand') === $b)>{{ $b }}</option>@endforeach
            </select></label>
        <label><span class="label">Untung bersih dari user (Rp)</span>
            <input type="number" min="0" name="user_flat" value="{{ request('user_flat') }}" placeholder="contoh: 500" class="field"></label>
        <label><span class="label">Tambahan untung user (% dari modal)</span>
            <input type="number" min="0" max="50" step="0.01" name="user_percent" value="{{ request('user_percent') }}" placeholder="boleh kosong" class="field"></label>
        <label><span class="label">Untung dari agen (Rp)</span>
            <input type="number" min="0" name="agent_flat" value="{{ request('agent_flat') }}" placeholder="contoh: 200" class="field"></label>
        <label><span class="label">Tambahan untung agen (% dari modal)</span>
            <input type="number" min="0" max="50" step="0.01" name="agent_percent" value="{{ request('agent_percent') }}" placeholder="boleh kosong" class="field"></label>
        <label><span class="label">Harga tamu = harga user + (Rp)</span>
            <input type="number" min="0" name="guest_over" value="{{ request('guest_over', 300) }}" class="field"></label>
    </div>
    <p class="mt-4 text-slate-500">Harga user sudah menutup biaya QRIS {{ str_replace('.', ',', (string) config('pasca.gateway_fee_percent')) }}%. Yang dikosongkan tidak diubah. Untung minimal Rp {{ \App\Services\BulkMarginService::MIN_USER }} (user) dan Rp {{ \App\Services\BulkMarginService::MIN_AGENT }} (agen).</p>
    @foreach ($errors->all() as $e)<p class="mt-2 text-red-700">{{ $e }}</p>@endforeach
    <button class="btn-secondary mt-4">Lihat pratinjau</button>
</form>

@if ($preview)
    <h2 class="text-lg font-bold mb-3">Pratinjau: {{ number_format($preview['changed'], 0, ',', '.') }} produk akan berubah</h2>
    @if ($preview['changed'] > 0)
        <div class="table-wrap mb-4">
            <table class="table">
                <thead><tr><th>Contoh produk</th><th class="text-right">Modal</th><th class="text-right">User</th><th class="text-right">Agen</th><th class="text-right">Tamu</th></tr></thead>
                <tbody>
                @foreach ($preview['samples'] as $s)
                    <tr>
                        <td><div class="font-medium">{{ $s['name'] }}</div><div class="text-xs text-slate-500">{{ $s['code'] }}</div></td>
                        <td class="text-right whitespace-nowrap">{{ $rp($s['old']['base_price']) }}</td>
                        @foreach (['price_user', 'price_agent', 'price_guest'] as $k)
                            <td class="text-right whitespace-nowrap">
                                @if ($s['old'][$k] !== $s['new'][$k])<div class="text-xs text-slate-400 line-through">{{ $rp($s['old'][$k]) }}</div>@endif
                                {{ $rp($s['new'][$k]) }}
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <form method="POST" action="{{ route('admin.products.margin.store') }}" class="mb-8"
              onsubmit="if (! confirm('Simpan harga baru?')) return false; this.querySelector('button').disabled = true">
            @csrf
            @foreach (['type', 'brand', 'user_flat', 'user_percent', 'agent_flat', 'agent_percent', 'guest_over'] as $k)
                <input type="hidden" name="{{ $k }}" value="{{ request($k) }}">
            @endforeach
            <button class="btn-primary">Simpan harga {{ number_format($preview['changed'], 0, ',', '.') }} produk</button>
        </form>
    @endif
@endif

<h2 class="text-lg font-bold mb-3">Perubahan massal terakhir</h2>
<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Waktu</th><th>Batch</th><th class="text-right">Produk</th><th></th></tr></thead>
        <tbody>
        @forelse ($batches as $b)
            <tr>
                <td class="whitespace-nowrap">{{ \Carbon\Carbon::parse($b->at)->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y H:i') }}</td>
                <td>{{ $b->batch }}</td>
                <td class="text-right">{{ number_format($b->total, 0, ',', '.') }}</td>
                <td class="text-right">
                    <form method="POST" action="{{ route('admin.products.margin.revert') }}"
                          onsubmit="return confirm('Kembalikan harga seperti sebelum batch ini? Perubahan sesudahnya pada produk yang sama ikut tertimpa.')">
                        @csrf <input type="hidden" name="batch" value="{{ $b->batch }}">
                        <button class="btn-secondary btn-sm">Urungkan</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="empty">Belum ada perubahan massal.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection

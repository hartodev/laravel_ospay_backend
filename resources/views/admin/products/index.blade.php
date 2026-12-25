@extends('layouts.app')
@section('title', 'Produk & Harga')

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp
@include('admin.products._tabs')

<div class="grid md:grid-cols-2 gap-4 mb-6">
    <form method="POST" action="{{ route('admin.products.sync') }}" class="card p-4 text-sm"
          onsubmit="this.querySelector('button').disabled = true">
        @csrf
        <div class="font-semibold mb-1">Sync dari IAK</div>
        @if ($sandbox)
            <p class="text-amber-800 mb-3">Dikunci: aplikasi ini memakai IAK sandbox (uji coba). Harga sandbox tidak boleh menimpa harga asli.</p>
            <button type="button" class="btn-primary" disabled>Sync sekarang</button>
        @else
            <p class="text-slate-500 mb-3">Mengambil harga modal dan status terbaru untuk produk prabayar. Harga jual yang tertinggal dinaikkan otomatis. Produk yang kamu sembunyikan tetap tersembunyi.</p>
            <button class="btn-primary">Sync sekarang</button>
        @endif
        @if ($lastSync)
            <p class="mt-3 text-xs text-slate-500">Terakhir: {{ \Carbon\Carbon::parse($lastSync['at'])->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y H:i') }}, {{ $lastSync['message'] }}</p>
        @endif
    </form>

    <form method="POST" action="{{ route('admin.products.import') }}" enctype="multipart/form-data"
          class="card p-4 text-sm" onsubmit="this.querySelector('button').disabled = true">
        @csrf
        <div class="font-semibold mb-1">Import dari file pricelist (.xlsx)</div>
        <p class="text-slate-500 mb-3">Aturannya sama dengan sync, ditambah daftar layanan tagihan.</p>
        <div class="flex gap-2">
            <input type="file" name="file" accept=".xlsx" required class="flex-1 text-sm">
            <button class="btn-secondary">Import</button>
        </div>
        @error('file')<p class="text-red-600 text-xs mt-1">{{ $message }}</p>@enderror
    </form>
</div>

@if ($tab === 'tagihan')
    <div class="mb-4 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
        Harga tagihan tidak disimpan di sini. Totalnya dihitung saat pelanggan menekan "Cek tagihan".
        Untung minimal sekarang: user <b>{{ $rp(config('pasca.margin_user')) }}</b>, agen <b>{{ $rp(config('pasca.margin_agent')) }}</b>.
    </div>
@endif

<form method="GET" class="card p-4 mb-4 grid sm:grid-cols-5 gap-3 text-sm items-center">
    @if ($tab === 'tagihan')<input type="hidden" name="tab" value="tagihan">@endif
    <input name="search" value="{{ request('search') }}" placeholder="Cari nama / kode / operator" class="field sm:col-span-2">
    <select name="type" class="field" aria-label="Jenis">
        <option value="">Semua jenis</option>
        @foreach ($types as $t)
            <option value="{{ $t }}" @selected(request('type') === $t)>{{ $tab === 'tagihan' ? (config('pasca.groups')[substr($t, 6)] ?? $t) : $t }}</option>
        @endforeach
    </select>
    <select name="status" class="field" aria-label="Status">
        <option value="">Semua status</option>
        <option value="dijual" @selected(request('status') === 'dijual')>Dijual</option>
        <option value="disembunyikan" @selected(request('status') === 'disembunyikan')>Disembunyikan admin</option>
        <option value="gangguan" @selected(request('status') === 'gangguan')>Nonaktif dari IAK</option>
    </select>
    <button class="btn-primary">Filter</button>
    @if ($tab === 'prabayar')
        <label class="flex items-center gap-2 sm:col-span-5"><input type="checkbox" name="needs_pricing" value="1" @checked(request()->boolean('needs_pricing'))> Hanya yang belum ada margin</label>
    @endif
</form>

<div class="table-wrap">
    <table class="table">
        <thead>
            <tr>
                <th>{{ $tab === 'tagihan' ? 'Layanan' : 'Produk' }}</th>
                @if ($tab === 'tagihan')
                    <th class="text-right">Biaya admin IAK</th>
                    <th class="text-right">Komisi IAK</th>
                    <th>Harga ke pelanggan</th>
                @else
                    <th class="text-right">Harga beli</th>
                    <th>Harga user</th>
                    <th>Harga agen</th>
                    <th>Harga tamu</th>
                @endif
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        @forelse ($products as $p)
            @php
                $nol = $tab === 'prabayar' && $p->base_price <= 0;
                $needs = $tab === 'prabayar' && $p->lacksMargin();
            @endphp
            <tr class="{{ $nol ? 'bg-red-50' : ($needs ? 'bg-amber-50' : '') }}">
                <td>
                    <div class="font-medium">{{ $p->name }}</div>
                    <div class="text-xs text-slate-500">{{ $p->product_code }} &middot; {{ $tab === 'tagihan' ? (config('pasca.groups')[substr($p->type, 6)] ?? $p->type) : $p->type . ' - ' . $p->brand }}</div>
                </td>
                @if ($tab === 'tagihan')
                    <td class="text-right whitespace-nowrap">{{ $rp($p->raw_response['Fee'] ?? 0) }}</td>
                    <td class="text-right whitespace-nowrap">{{ $rp($p->raw_response['Commission'] ?? 0) }}</td>
                    <td class="text-slate-500">Dihitung saat cek tagihan</td>
                @else
                    <td class="text-right whitespace-nowrap">
                        {{ $rp($p->base_price) }}
                        @if ($nol)<div class="text-xs font-semibold text-red-700">Modal kosong, sync ulang</div>@endif
                    </td>
                    <td><input form="f{{ $p->id }}" type="number" min="0" name="price_user" value="{{ $p->price_user }}" aria-label="Harga user" class="field field-sm w-28"></td>
                    <td><input form="f{{ $p->id }}" type="number" min="0" name="price_agent" value="{{ $p->price_agent }}" aria-label="Harga agen" class="field field-sm w-28"></td>
                    <td><input form="f{{ $p->id }}" type="number" min="0" name="price_guest" value="{{ $p->price_guest }}" aria-label="Harga tamu" placeholder="kosong = tidak dijual" class="field field-sm w-32"></td>
                @endif
                <td>
                    @if (\App\Models\Products::needsAmount($p->product_code))
                        <span class="text-xs text-slate-500">Disembunyikan: butuh isian nominal, belum didukung</span>
                    @elseif (in_array($p->product_code, \App\Models\Products::HIDDEN_CODES, true))
                        <span class="text-xs text-slate-500">Tidak dijual (diatur di kode)</span>
                    @else
                        <select form="f{{ $p->id }}" name="status" aria-label="Status jual" class="field field-sm">
                            <option value="active" @selected(! $p->hidden_by_admin)>Dijual</option>
                            <option value="inactive" @selected($p->hidden_by_admin)>Disembunyikan</option>
                        </select>
                    @endif
                    @if ($p->status !== 'active')<div class="mt-1 text-xs font-semibold text-amber-700">Nonaktif dari IAK</div>@endif
                </td>
                <td>
                    <form id="f{{ $p->id }}" method="POST" action="{{ route('admin.products.update', $p) }}">
                        @csrf @method('PATCH')
                        @unless ($tab === 'tagihan' && \App\Models\Products::needsAmount($p->product_code))
                            <button class="btn-primary btn-sm">Simpan</button>
                        @endunless
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">Tidak ada produk yang cocok.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $products->links() }}</div>
@endsection

@extends('layouts.app')
@section('title', 'Bayar Tagihan')
@section('content')
<div class="max-w-3xl space-y-5">
    @if (empty($groups))
        <div class="card p-8 text-center text-slate-500">Belum ada layanan tagihan yang tersedia. Hubungi admin untuk mengimpor daftar harga IAK.</div>
    @else
        <div class="flex flex-wrap gap-2">
            @foreach ($groups as $g)
                <a href="{{ route('pasca.index', ['group' => $g['group']]) }}" class="chip {{ $group === $g['group'] ? 'chip-on' : '' }}">
                    {{ $g['label'] }} <span class="ml-1.5 text-xs opacity-70">{{ $g['count'] }}</span>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('pasca.index') }}" class="flex gap-2">
            <input type="hidden" name="group" value="{{ $group }}">
            <input name="q" value="{{ request('q') }}" placeholder="Cari nama layanan (contoh: bandung)" class="field flex-1">
            <button class="btn-secondary px-5">Cari</button>
        </form>

        <form method="POST" action="{{ route('pasca.inquiry') }}" class="card space-y-5 p-6 sm:p-8">
            @csrf
            <div>
                <label for="product" class="label">Layanan</label>
                <select id="product" name="product" required class="field" onchange="document.getElementById('extra-bpjs').hidden = !(this.selectedOptions[0] && this.selectedOptions[0].dataset.group === 'bpjs'); document.getElementById('extra-pbb').hidden = !(this.selectedOptions[0] && this.selectedOptions[0].dataset.group === 'pbb');">
                    <option value="">Pilih layanan</option>
                    @foreach ($items as $it)
                        <option value="{{ $it['code'] }}" data-group="{{ $it['group'] }}" @selected(old('product') === $it['code'])>{{ $it['name'] }}</option>
                    @endforeach
                </select>
                @error('product')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="customer_id" class="label">Nomor pelanggan / ID tagihan</label>
                <input id="customer_id" name="customer_id" value="{{ old('customer_id', request('number')) }}" required maxlength="40" autocomplete="off" inputmode="text"
                       placeholder="Nomor meter / ID pelanggan / nomor kontrak" class="field">
                @error('customer_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @include('partials.favorites', ['kind' => 'tagihan', 'target' => 'customer_id'])
            </div>
            <div id="extra-bpjs" hidden>
                <label for="month" class="label">Jumlah bulan (BPJS)</label>
                <input id="month" name="month" type="number" min="1" max="12" value="{{ old('month', 1) }}" class="field">
            </div>
            <div id="extra-pbb" hidden>
                <label for="year" class="label">Tahun pajak (PBB)</label>
                <input id="year" name="year" type="number" min="2020" max="2100" value="{{ old('year', now()->year) }}" class="field">
            </div>
            <p class="text-sm text-slate-500">Tagihan dicek dulu ke penyedia. Anda melihat rincian dan total bayar sebelum membayar.</p>
            <button class="btn-primary w-full py-3 text-base">Cek tagihan</button>
        </form>
    @endif
</div>
@endsection
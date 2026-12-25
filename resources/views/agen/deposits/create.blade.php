@extends('layouts.app')
@section('title', 'Top Up Saldo')

@section('content')
@php
    $nominals = array_filter([50000, 100000, 250000, 500000, 1000000], fn ($n) => $n >= $topup['min'] && $n <= $topup['max']);
    $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
    $dipilih = old('method', 'qris');
@endphp
<form method="POST" action="{{ route('agen.deposits.store') }}" class="grid max-w-4xl gap-6 lg:grid-cols-5" onsubmit="this.querySelector('[data-kirim]').disabled = true">
    @csrf

    {{-- Ringkasan: saldo masuk, biaya, dan total bayar ikut berubah --}}
    <section class="relative overflow-hidden rounded-3xl bg-brand-500 p-6 text-white shadow-lg shadow-brand-500/25 sm:p-8 lg:col-span-2 lg:self-start">
        <div class="pointer-events-none absolute -right-12 -top-12 size-44 rounded-full bg-white/10"></div>
        <div class="relative text-sm text-blue-100">Total bayar</div>
        <div id="total" class="relative mt-1 text-3xl font-extrabold tracking-tight">Rp 0</div>
        <dl class="relative mt-5 space-y-2 text-sm text-blue-50">
            <div class="flex justify-between"><dt>Saldo masuk</dt><dd id="masuk" class="font-semibold">Rp 0</dd></div>
            <div class="flex justify-between" data-biaya><dt>Biaya admin</dt><dd id="admin" class="font-semibold">Rp 0</dd></div>
            <div class="flex justify-between" data-biaya><dt>Biaya layanan</dt><dd id="layanan" class="font-semibold">Rp 0</dd></div>
        </dl>
    </section>

    <section class="card card-pad space-y-6 lg:col-span-3">
        <div>
            <h2 class="mb-3 font-bold tracking-tight text-slate-900">Pilih nominal</h2>
            <div class="grid grid-cols-2 gap-3">
                @foreach ($nominals as $n)
                    <button type="button" data-nominal="{{ $n }}"
                            class="nominal rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left text-sm font-semibold text-slate-700 transition hover:border-brand-300">{{ $rp($n) }}</button>
                @endforeach
            </div>
        </div>

        @include('partials.input', ['name' => 'amount', 'label' => 'atau masukkan nominal lain (' . $rp($topup['min']) . ' - ' . $rp($topup['max']) . ')', 'type' => 'number', 'min' => $topup['min'], 'required' => true])

        <fieldset>
            <legend class="mb-3 font-bold tracking-tight text-slate-900">Bayar lewat</legend>
            <div class="space-y-3">
                @foreach ($topup['methods'] as $m)
                    @php $key = $m['bank'] ?? 'qris'; @endphp
                    <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-slate-200 p-4 text-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50">
                        <input type="radio" name="method" value="{{ $key }}" data-admin="{{ $m['fee_admin'] }}" data-layanan="{{ $m['fee_service'] }}" @checked($dipilih === $key)>
                        <span class="flex-1"><span class="block font-semibold text-slate-900">{{ $m['name'] }}</span><span class="block text-xs text-slate-500">{{ $m['note'] }}</span></span>
                        <span class="text-right text-xs text-slate-500">{{ $m['fee_total'] ? 'Biaya ' . $rp($m['fee_total']) : 'Tanpa biaya' }}</span>
                    </label>
                @endforeach
            </div>
            @error('method')<p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            @error('payment')<p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
        </fieldset>

        <p class="text-xs text-slate-500">Saldo bertambah otomatis setelah pembayaran diterima.</p>
        <button data-kirim class="btn-primary w-full py-3 text-base">Lanjut bayar</button>
    </section>
</form>

@push('scripts')
<script>
    (() => {
        const $ = (id) => document.getElementById(id), input = $('amount');
        const tiles = document.querySelectorAll('[data-nominal]'), radios = document.querySelectorAll('[name=method]');
        const fmt = (n) => 'Rp ' + (n || 0).toLocaleString('id-ID');
        const sync = () => {
            const v = parseInt(input.value, 10) || 0, r = document.querySelector('[name=method]:checked');
            const a = +(r?.dataset.admin || 0), l = +(r?.dataset.layanan || 0);
            $('masuk').textContent = fmt(v); $('admin').textContent = fmt(a); $('layanan').textContent = fmt(l);
            $('total').textContent = fmt(v ? v + a + l : 0);
            document.querySelectorAll('[data-biaya]').forEach((e) => e.style.display = a + l ? '' : 'none');
            tiles.forEach((t) => ['!border-brand-500', '!bg-brand-50', '!text-brand-700'].forEach((c) => t.classList.toggle(c, +t.dataset.nominal === v)));
        };
        tiles.forEach((t) => t.addEventListener('click', () => { input.value = t.dataset.nominal; sync(); }));
        radios.forEach((r) => r.addEventListener('change', sync));
        input.addEventListener('input', sync);
        sync();
    })();
</script>
@endpush
@endsection

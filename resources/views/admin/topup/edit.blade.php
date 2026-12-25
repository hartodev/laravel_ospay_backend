@extends('layouts.app')
@section('title', 'Pengaturan Topup')

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); $banks = old('banks', $s['banks']); $untung = $s['fee_admin'] + $s['fee_service'] - $cost; @endphp
<form method="POST" action="{{ route('admin.topup.update') }}" class="max-w-3xl space-y-6 text-sm">
    @csrf @method('PUT')
    @if ($errors->any())<div class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-red-900">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <section class="card p-6">
        <h2 class="mb-1 font-semibold">Bank Virtual Account</h2>
        <p class="mb-4 text-slate-500">Nyalakan hanya bank yang sudah aktif di akun Midtrans produksi. QRIS selalu tersedia.</p>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (\App\Support\TopupSettings::BANKS as $code => [$name, $any])
                <label class="flex items-center gap-3 rounded-xl border border-slate-200 p-3">
                    <input type="checkbox" name="banks[]" value="{{ $code }}" @checked(in_array($code, (array) $banks, true))>
                    <span><b>{{ $name }}</b><span class="block text-xs text-slate-500">{{ $any ? 'Bisa dibayar dari bank mana pun' : 'Hanya dari rekening ' . $name }}</span></span>
                </label>
            @endforeach
        </div>
    </section>

    <section class="card p-6">
        <h2 class="mb-1 font-semibold">Biaya per topup VA</h2>
        <p class="mb-4 text-slate-500">Dibayar agen di luar nominal saldo. Biaya Midtrans {{ $rp($cost) }}, jadi {{ $untung >= 0 ? 'untung' : 'rugi' }} OSPay sekarang <b class="{{ $untung < 0 ? 'text-red-700' : '' }}">{{ $rp(abs($untung)) }}</b> per topup.</p>
        <div class="grid gap-4 sm:grid-cols-2">
            @include('partials.input', ['name' => 'fee_admin', 'label' => 'Biaya admin (Rp)', 'type' => 'number', 'min' => 0, 'value' => $s['fee_admin'], 'required' => true])
            @include('partials.input', ['name' => 'fee_service', 'label' => 'Biaya layanan (Rp)', 'type' => 'number', 'min' => 0, 'value' => $s['fee_service'], 'required' => true])
        </div>
    </section>

    <section class="card p-6">
        <h2 class="mb-4 font-semibold">Batas nominal topup</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @include('partials.input', ['name' => 'min', 'label' => 'Paling kecil (Rp)', 'type' => 'number', 'min' => 10000, 'value' => $s['min'], 'required' => true])
            @include('partials.input', ['name' => 'max', 'label' => 'Paling besar (Rp)', 'type' => 'number', 'min' => 10000, 'value' => $s['max'], 'required' => true])
        </div>
    </section>

    <section class="card p-6">
        <h2 class="mb-1 font-semibold">PIN agen di aplikasi HP</h2>
        <p class="mb-4 text-slate-500">Di web PIN selalu wajib. {{ $agentsPin }} dari {{ $agents }} agen aktif sudah membuat PIN.</p>
        <label class="flex items-start gap-3"><input type="checkbox" name="require_app_code" value="1" class="mt-1" @checked(old('require_app_code', $s['require_app_code']))>
            <span>Wajibkan PIN di aplikasi<span class="block text-xs text-slate-500">Nyalakan setelah aplikasi versi baru dipakai agen. Aplikasi lama tidak punya kolom PIN dan tidak akan bisa bertransaksi.</span></span></label>
    </section>
    <button class="btn-primary">Simpan pengaturan</button>
</form>
@endsection

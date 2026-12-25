@extends('layouts.app')
@section('title', 'Detail Deposit')

@section('content')
@php
    $tz = config('app.display_timezone', 'Asia/Jakarta');
    $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
    $total = $deposit->payable();
    $va = $deposit->bank !== null;
    $nomor = $deposit->biller_code
        ? [['Kode biller', $deposit->biller_code], ['Kode bayar', $deposit->va_number]]
        : [['Nomor Virtual Account', $deposit->va_number]];
@endphp
<div class="grid max-w-4xl gap-6 md:grid-cols-2">
    <div class="card divide-y divide-slate-100 self-start text-sm">
        <div class="dl-row"><div class="dl-key">No. transaksi</div><div class="font-mono">{{ $deposit->transaction_number }}</div></div>
        <div class="dl-row"><div class="dl-key">Bayar lewat</div><div>{{ $va ? 'Virtual Account ' . \App\Support\TopupSettings::bankName($deposit->bank) : 'QRIS' }}</div></div>
        <div class="dl-row"><div class="dl-key">Saldo masuk</div><div class="font-medium">{{ $rp($deposit->amount) }}</div></div>
        @if ($deposit->fee_admin)<div class="dl-row"><div class="dl-key">Biaya admin</div><div>{{ $rp($deposit->fee_admin) }}</div></div>@endif
        @if ($deposit->fee_service)<div class="dl-row"><div class="dl-key">Biaya layanan</div><div>{{ $rp($deposit->fee_service) }}</div></div>@endif
        <div class="dl-row"><div class="dl-key">Total bayar</div><div class="font-bold">{{ $rp($total) }}</div></div>
        <div class="dl-row"><div class="dl-key">Status</div>@include('partials.badge', ['status' => $deposit->status])</div>
        <div class="dl-row"><div class="dl-key">Dibuat</div><div>{{ $deposit->created_at->timezone($tz)->format('d M Y H:i') }}</div></div>
        @if ($deposit->paid_at)
            <div class="dl-row"><div class="dl-key">Dibayar</div><div>{{ $deposit->paid_at->timezone($tz)->format('d M Y H:i') }}</div></div>
        @endif
    </div>

    @if ($deposit->isPending() && $va)
        <div class="space-y-4">
            <div class="card space-y-4 p-6">
                @foreach ($nomor as [$label, $nilai])
                    <div>
                        <div class="text-sm text-slate-500">{{ $label }}</div>
                        <div class="mt-1 flex items-center justify-between gap-3"><span class="break-all font-mono text-2xl font-bold tracking-tight">{{ $nilai }}</span><button type="button" data-copy="{{ $nilai }}" class="btn-secondary btn-sm">Salin</button></div>
                    </div>
                @endforeach
                <div>
                    <div class="text-sm text-slate-500">Total bayar, harus persis</div>
                    <div class="mt-1 flex items-center justify-between gap-3"><span class="text-2xl font-bold">{{ $rp($total) }}</span><button type="button" data-copy="{{ $total }}" class="btn-secondary btn-sm">Salin</button></div>
                </div>
                @if ($deposit->expires_at)
                    <div class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">Bayar sebelum <b>{{ $deposit->expires_at->timezone($tz)->format('d M Y H:i') }} WIB</b><span id="sisa" data-sampai="{{ $deposit->expires_at->getTimestamp() }}"></span></div>
                @endif
                <p class="text-xs text-slate-500">Halaman ini berubah sendiri setelah pembayaran diterima.</p>
            </div>
            <div class="card p-6 text-sm">
                <div class="mb-3 font-semibold">Cara bayar</div>
                @foreach (\App\Support\TopupSettings::guide($deposit->bank) as $kanal => $langkah)
                    <details class="border-t border-slate-100 py-3 first:border-0" @if ($loop->first) open @endif>
                        <summary class="cursor-pointer font-medium">{{ $kanal }}</summary>
                        <ol class="mt-2 list-decimal space-y-1 pl-5 text-slate-600">@foreach ($langkah as $l)<li>{{ $l }}</li>@endforeach</ol>
                    </details>
                @endforeach
                <p class="mt-2 text-xs text-slate-500">Nama menu di aplikasi bank bisa sedikit berbeda.</p>
            </div>
        </div>
    @elseif ($deposit->isPending() && $deposit->qr_url)
        <div class="card p-5 text-center">
            <div class="font-semibold mb-2">Scan QRIS untuk membayar</div>
            <img src="{{ $deposit->qr_url }}" alt="QRIS" class="mx-auto w-56 h-56 object-contain">
            <div class="text-xs text-slate-500 mt-2">Halaman diperbarui otomatis setelah pembayaran diterima.</div>
        </div>
    @endif
</div>

<a href="{{ route('agen.deposits.index') }}" class="inline-block mt-6 text-sm link">&larr; Semua deposit</a>

@if ($deposit->isPending())
    @push('scripts')
        <script>
            (() => {
                // Muat ulang tiap 15 detik, hanya saat halaman sedang dilihat dan paling lama 20 menit.
                const mulai = Date.now();
                setInterval(() => { if (!document.hidden && Date.now() - mulai < 1200000) fetch(location.href, { credentials: 'same-origin' }).then((r) => r.text()).then((t) => { if (!t.includes('data-menunggu')) location.reload(); }).catch(() => {}); }, 15000);
                document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
                    try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'Tersalin'; setTimeout(() => b.textContent = 'Salin', 1500); } catch (e) {}
                }));
                const s = document.getElementById('sisa');
                if (!s) return;
                const hitung = () => {
                    const d = Math.max(0, s.dataset.sampai - Math.floor(Date.now() / 1000)), p = (n) => String(n).padStart(2, '0');
                    s.textContent = d ? ' (sisa ' + p(Math.floor(d / 3600)) + ':' + p(Math.floor(d % 3600 / 60)) + ':' + p(d % 60) + ')' : ' (waktu habis)';
                };
                hitung(); setInterval(hitung, 1000);
            })();
        </script>
    @endpush
    <span data-menunggu hidden></span>
@endif
@endsection

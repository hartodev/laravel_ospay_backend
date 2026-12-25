@extends('layouts.app')
@section('title', 'Struk')

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp
<style>
    #struk { width: 80mm; max-width: 100%; }
    #struk.kecil { width: 58mm; }
    @media print {
        @page { margin: 0; }
        aside, header, nav, h1, .tanpa-cetak, [role=status], [role=alert] { display: none !important; }
        html, body { background: #fff !important; }
        main, main > div { margin: 0 !important; padding: 0 !important; max-width: none !important; }
        #struk { border: 0 !important; border-radius: 0 !important; box-shadow: none !important; padding: 3mm !important; color: #000 !important; }
        #struk * { color: #000 !important; }
    }
</style>
<div class="flex flex-wrap items-start gap-6">
    <div id="struk" class="card p-5 text-xs text-slate-900">
        <div class="text-center">
            <div class="text-base font-bold">{{ $r['store'] }}</div>
            @if ($r['contact'])<div>{{ $r['contact'] }}</div>@endif
            <div class="mt-1">STRUK PEMBAYARAN</div>
        </div>
        <div class="my-3 border-t border-dashed border-slate-400"></div>
        <dl class="space-y-1.5">
            @foreach ($r['rows'] as [$k, $v])
                <div class="flex justify-between gap-3"><dt class="shrink-0">{{ $k }}</dt><dd class="min-w-0 break-words text-right font-semibold [overflow-wrap:anywhere]">{{ $v }}</dd></div>
            @endforeach
        </dl>
        @if ($r['token'])
            <div class="mt-3 border-t border-dashed border-slate-400 pt-2 text-center">
                <div>TOKEN</div>
                <div class="text-lg font-bold leading-tight">{{ $r['token'] }}</div>
            </div>
        @endif
        @if ($r['price'] !== null)
            <div class="mt-3 flex justify-between border-t border-dashed border-slate-400 pt-2 text-sm font-bold"><span>Total</span><span>{{ $rp($r['price']) }}</span></div>
        @endif
        <div class="mt-3 text-center">BERHASIL<br>Terima kasih</div>
    </div>

    <div class="tanpa-cetak min-w-64 max-w-sm flex-1 space-y-4">
        @if ($isAgent)
            <form method="POST" action="{{ route('transactions.receipt.price', $t) }}" class="card space-y-3 p-5">
                @csrf @method('PUT')
                @include('partials.input', ['name' => 'price', 'label' => 'Harga jual ke pelanggan (Rp)', 'type' => 'number', 'min' => 1, 'value' => $t->receipt_price, 'required' => true])
                <p class="text-xs text-slate-500">Harga beli Anda {{ $rp($t->sell_price) }}, tidak tampil di struk. {{ $r['needs_price'] ? 'Selama belum diisi, struk tidak memuat total.' : '' }}</p>
                <button class="btn-primary">Simpan harga</button>
            </form>
        @endif
        <div class="card space-y-3 p-5">
            <div class="flex gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="kertas" value="80" checked> Kertas 80 mm</label>
                <label class="flex items-center gap-2"><input type="radio" name="kertas" value="58"> 58 mm</label>
            </div>
            <button type="button" onclick="window.print()" class="btn-primary w-full">Cetak</button>
            <a href="https://wa.me/?text={{ rawurlencode($r['text']) }}" target="_blank" rel="noopener" class="btn-secondary w-full">Bagikan ke WhatsApp</a>
            <a href="{{ route('transactions.show', $t) }}" class="link block text-center text-sm">Kembali ke transaksi</a>
        </div>
    </div>
</div>
@push('scripts')
<script>
    (() => {
        const struk = document.getElementById('struk'), pilih = document.querySelectorAll('[name=kertas]');
        const pakai = (v) => struk.classList.toggle('kecil', v === '58');
        try { const v = localStorage.getItem('ospay_kertas'); if (v === '58') { pilih[1].checked = true; pakai(v); } } catch (e) {}
        pilih.forEach((p) => p.addEventListener('change', () => { pakai(p.value); try { localStorage.setItem('ospay_kertas', p.value); } catch (e) {} }));
    })();
</script>
@endpush
@endsection

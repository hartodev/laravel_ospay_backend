@php
    $tabAktif = 'bg-brand-600 text-white';
    $tabBiasa = 'bg-white text-slate-600 border border-slate-200 hover:text-brand-700';
@endphp
<div class="mb-5 flex flex-wrap gap-2 text-sm font-semibold">
    @foreach ([
        ['Prabayar', route('admin.products.index'), 'prabayar'],
        ['Tagihan', route('admin.products.index', ['tab' => 'tagihan']), 'tagihan'],
        ['Margin massal', route('admin.products.margin'), 'margin'],
        ['Riwayat harga', route('admin.products.history'), 'riwayat'],
    ] as [$label, $url, $key])
        <a href="{{ $url }}" class="rounded-full px-4 py-2 {{ $tab === $key ? $tabAktif : $tabBiasa }}">{{ $label }}@isset($counts[$key]) ({{ number_format($counts[$key], 0, ',', '.') }})@endisset</a>
    @endforeach
</div>

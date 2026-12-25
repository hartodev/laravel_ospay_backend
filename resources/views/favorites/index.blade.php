@extends('layouts.app')
@section('title', 'Nomor Favorit')

@section('content')
<div class="grid max-w-5xl gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('favorites.store') }}" class="card h-fit space-y-4 p-6">
        @csrf
        <h2 class="font-semibold">Tambah nomor</h2>
        @include('partials.input', ['name' => 'label', 'label' => 'Nama', 'required' => true, 'placeholder' => 'contoh: Ibu, Meter rumah'])
        <div>
            <label for="kind" class="label">Jenis</label>
            <select id="kind" name="kind" class="field">
                @foreach (\App\Models\FavoriteNumber::KINDS as $k => $label)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        @include('partials.input', ['name' => 'number', 'label' => 'Nomor', 'required' => true])
        <button class="btn-primary">Simpan</button>
    </form>
    <div class="space-y-3 lg:col-span-2">
        @forelse ($rows as $f)
            <div class="card flex items-center justify-between gap-4 p-4">
                <div class="min-w-0">
                    <div class="truncate font-semibold text-slate-900">{{ $f->label }}</div>
                    <div class="truncate text-sm text-slate-500">{{ $f->number }} &middot; {{ $f->kind_label }}</div>
                </div>
                <form method="POST" action="{{ route('favorites.destroy', $f) }}" onsubmit="return confirm('Hapus nomor ini dari favorit?')">@csrf @method('DELETE') <button class="btn-danger btn-sm">Hapus</button></form>
            </div>
        @empty
            <div class="card p-12 text-center text-slate-500">Belum ada nomor favorit. Tambahkan di sini atau dari Detail Transaksi.</div>
        @endforelse
    </div>
</div>
@endsection

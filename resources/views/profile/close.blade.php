@extends('layouts.app')
@section('title', 'Hapus Akun')

@section('content')
<div class="max-w-2xl space-y-5">
    <div class="card space-y-4 p-6 text-sm leading-relaxed text-slate-700">
        <p><b>Yang dihapus:</b> nama, email, nomor HP, password, PIN, nomor favorit, dan sambungan notifikasi di HP. Anda langsung keluar dari semua perangkat.</p>
        <p><b>Yang disimpan:</b> catatan transaksi, topup, dan komplain, tanpa nama dan kontak Anda, karena diperlukan untuk pembukuan.</p>
        @if ($user->isAgent())
            <p><b>Toko Anda ditutup.</b> Alamat toko tidak bisa dibuka lagi. {{ $customers > 0 ? $customers . ' pelanggan toko Anda tetap bisa masuk sebagai pelanggan umum.' : '' }}</p>
        @endif
        <p>Akun yang sudah dihapus tidak bisa dikembalikan.</p>
    </div>

    @if ($blockers)
        <div class="card border-amber-200 bg-amber-50 p-6 text-sm text-amber-900">
            <div class="mb-2 font-semibold">Akun belum bisa dihapus:</div>
            <ul class="list-disc space-y-1 pl-5">@foreach ($blockers as $b)<li>{{ $b }}</li>@endforeach</ul>
        </div>
    @else
        <form method="POST" action="{{ route('profile.close.destroy') }}" class="card space-y-4 p-6" onsubmit="return confirm('Hapus akun ini untuk selamanya?')">
            @csrf @method('DELETE')
            @include('partials.input', ['name' => 'close_password', 'label' => 'Password akun', 'type' => 'password', 'required' => true])
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="agree" value="1" required class="mt-0.5"> Saya mengerti akun ini tidak bisa dikembalikan.</label>
            @error('agree')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            <button class="btn-danger">Hapus akun saya</button>
        </form>
    @endif
    <a href="{{ route('profile.edit') }}" class="link text-sm">Batal, kembali ke profil</a>
</div>
@endsection

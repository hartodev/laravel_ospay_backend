@extends('layouts.public')
@section('title', 'Hapus akun')

@section('content')
<div class="card mx-auto max-w-2xl space-y-4 p-6 text-sm leading-relaxed text-slate-700 sm:p-8">
    <h1 class="text-2xl font-bold tracking-tight text-slate-900">Hapus akun {{ config('app.name') }}</h1>
    <ol class="list-decimal space-y-1 pl-5">
        <li>Masuk ke akun Anda.</li>
        <li>Buka <b>Profil</b>, lalu pilih <b>Hapus akun</b>.</li>
        <li>Masukkan password dan konfirmasi. Akun langsung dihapus.</li>
    </ol>
    <p>Saldo harus kosong dan tidak ada transaksi, topup, atau pengembalian dana yang masih berjalan.</p>
    <p><b>Yang dihapus:</b> nama, email, nomor HP, password, PIN, nomor favorit, dan sambungan notifikasi.</p>
    <p><b>Yang disimpan:</b> catatan transaksi, topup, dan komplain, tanpa nama dan kontak Anda, untuk pembukuan.</p>
    <a href="{{ auth()->check() ? route('profile.close') : route('login') }}" class="btn-primary">{{ auth()->check() ? 'Buka halaman hapus akun' : 'Masuk' }}</a>
</div>
@endsection

@extends('layouts.split')
@section('title', 'Kode verifikasi')

@section('eyebrow', 'Verifikasi dua langkah')
@section('headline', 'Satu langkah lagi.')
@section('lead', 'Akun superadmin dilindungi kode dari HP Anda.')

@section('back')
    <a href="{{ route('login') }}" class="hover:text-brand-700">Kembali ke halaman masuk</a>
@endsection

@section('subtitle', 'Buka aplikasi autentikator, lalu masukkan 6 angka yang tampil.')

@section('content')
<form method="POST" action="{{ route('login.2fa.verify') }}" class="space-y-4">
    @csrf
    <div>
        <label for="code" class="label">Kode</label>
        <input id="code" name="code" required autofocus autocomplete="one-time-code" maxlength="20" class="field text-lg">
        @error('code')<p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
    </div>
    <button class="btn-primary h-12 w-full">Masuk</button>
    <p class="text-sm text-slate-500">HP hilang? Masukkan salah satu kode cadangan di kolom yang sama.</p>
</form>
@endsection

@extends('layouts.guest')
@section('title', 'Lupa password')

@section('content')
<p class="text-sm text-slate-600 mb-5">Masukkan email akun Anda. Kami kirim tautan untuk mengatur ulang password.</p>
<form method="POST" action="{{ route('password.email') }}" class="space-y-4">
    @csrf
    @include('partials.input', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'placeholder' => 'nama@email.com'])
    <button class="btn-primary w-full">Kirim tautan</button>
</form>
@endsection

@section('footer')
    <a class="link" href="{{ route('login') }}">Kembali ke halaman masuk</a>
@endsection
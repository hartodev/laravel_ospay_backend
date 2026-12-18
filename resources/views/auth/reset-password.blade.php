@extends('layouts.guest')
@section('title', 'Atur ulang password')

@section('content')
<form method="POST" action="{{ route('password.update') }}" class="space-y-4">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <input type="hidden" name="email" value="{{ old('email', $email) }}">
    @error('email')<p class="text-sm font-medium text-red-600">{{ $message }}</p>@enderror
    <p class="text-sm text-slate-600">Akun: <b>{{ old('email', $email) }}</b></p>
    @include('partials.input', ['name' => 'password', 'label' => 'Password baru', 'type' => 'password', 'required' => true, 'placeholder' => 'Minimal 8 karakter'])
    @include('partials.input', ['name' => 'password_confirmation', 'label' => 'Ulangi password baru', 'type' => 'password', 'required' => true])
    <button class="btn-primary w-full">Simpan password baru</button>
</form>
@endsection

@section('footer')
    <a class="link" href="{{ route('password.request') }}">Minta tautan baru</a>
@endsection
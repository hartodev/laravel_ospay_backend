@extends('layouts.app')
@section('title', $hasPin ? 'Ganti PIN' : 'Buat PIN')

@section('content')
<div class="max-w-xl space-y-6">
    <form method="POST" action="{{ route('agen.pin.update') }}" class="card space-y-4 p-6">
        @csrf @method('PUT')
        <p class="text-sm text-slate-600">PIN 6 angka diminta setiap kali saldo dipakai. Salah {{ \App\Services\PinService::MAX_FAILED }} kali, PIN terkunci {{ \App\Services\PinService::LOCK_MINUTES }} menit.</p>
        @if ($hasPin)
            <div class="grid gap-4 sm:grid-cols-2">
                @include('partials.input', ['name' => 'current_pin', 'label' => 'PIN lama', 'type' => 'password'])
                @include('partials.input', ['name' => 'email_code', 'label' => 'atau kode dari email', 'type' => 'text', 'placeholder' => 'kalau lupa PIN'])
            </div>
        @endif
        <div class="grid gap-4 sm:grid-cols-2">
            @include('partials.input', ['name' => 'new_pin', 'label' => 'PIN baru', 'type' => 'password', 'required' => true])
            @include('partials.input', ['name' => 'new_pin_confirmation', 'label' => 'Ulangi PIN baru', 'type' => 'password', 'required' => true])
        </div>
        @include('partials.input', ['name' => 'password', 'label' => 'Password akun', 'type' => 'password', 'required' => true])
        <button class="btn-primary">Simpan PIN</button>
    </form>

    @if ($hasPin)
        <form method="POST" action="{{ route('agen.pin.code') }}" class="card flex flex-wrap items-center justify-between gap-3 p-6 text-sm">
            @csrf
            <span class="text-slate-600">Lupa PIN? Kode akan dikirim ke <b>{{ auth()->user()->email }}</b>.</span>
            <button class="btn-secondary">Kirim kode</button>
        </form>
    @endif
</div>
@endsection

@extends('layouts.app')
@section('title', 'Tim Admin')

@section('content')
@php $pilihan = \App\Support\AdminScope::LABELS + ['penuh' => 'Superadmin penuh']; @endphp
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        @foreach ($rows as $a)
            <div class="card p-5 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-semibold text-slate-900">{{ $a->name }} @if ($a->id === auth()->id())<span class="font-normal text-slate-500">(Anda)</span>@endif</div>
                        <div class="break-all text-slate-500">{{ $a->email }}</div>
                    </div>
                    <div class="text-right">
                        <div class="font-semibold">{{ $pilihan[$a->admin_scope ?: 'penuh'] ?? $a->admin_scope }}</div>
                        <div class="{{ $a->two_factor_secret ? 'text-emerald-700' : 'text-amber-700' }}">{{ $a->two_factor_secret ? '2FA aktif' : '2FA belum aktif' }}{{ $a->isActive() ? '' : ', dinonaktifkan' }}</div>
                    </div>
                </div>
                @if ($a->id !== auth()->id())
                    <details class="mt-4 border-t border-slate-100 pt-3">
                        <summary class="cursor-pointer font-semibold text-brand-700">Ubah hak</summary>
                        <form method="POST" action="{{ route('admin.admins.update', $a) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                            @csrf @method('PUT')
                            <label>Hak<select name="scope" class="field mt-1">@foreach ($pilihan as $k => $l)<option value="{{ $k }}" @selected(($a->admin_scope ?: 'penuh') === $k)>{{ $l }}</option>@endforeach</select></label>
                            <label>Status<select name="status" class="field mt-1"><option value="active" @selected($a->isActive())>Aktif</option><option value="suspended" @selected(! $a->isActive())>Dinonaktifkan</option></select></label>
                            <label>Password Anda<input type="password" name="current_password" required autocomplete="off" class="field mt-1"></label>
                            <label class="flex items-end gap-2 pb-2.5"><input type="checkbox" name="reset_2fa" value="1"> Matikan 2FA-nya (HP hilang)</label>
                            <div><button class="btn-primary btn-sm">Simpan</button></div>
                        </form>
                    </details>
                @endif
            </div>
        @endforeach
    </div>
    <form method="POST" action="{{ route('admin.admins.store') }}" class="card h-fit space-y-4 p-6 text-sm">
        @csrf
        <h2 class="text-base font-semibold">Tambah admin</h2>
        @include('partials.input', ['name' => 'name', 'label' => 'Nama', 'required' => true])
        @include('partials.input', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true])
        @include('partials.input', ['name' => 'password', 'label' => 'Password awal', 'type' => 'password', 'required' => true])
        <div class="space-y-2">
            @foreach ($pilihan as $k => $l)
                <label class="flex items-start gap-2"><input type="radio" name="scope" value="{{ $k }}" @checked(old('scope', 'cs') === $k) class="mt-1"><span><b>{{ $l }}</b><span class="block text-slate-500">{{ \App\Support\AdminScope::HELP[$k] ?? 'Semua menu, termasuk harga, pengaturan, dan tim admin.' }}</span></span></label>
            @endforeach
        </div>
        @include('partials.input', ['name' => 'current_password', 'label' => 'Password Anda', 'type' => 'password', 'required' => true])
        <button class="btn-primary">Tambah</button>
    </form>
</div>
@endsection

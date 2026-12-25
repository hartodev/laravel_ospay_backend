@extends('layouts.app')
@section('title', 'Komplain #' . $c->id)

@section('content')
<div class="max-w-3xl space-y-4">
    <div class="flex flex-wrap items-center gap-3 text-sm">
        <a href="{{ route('complaints.index') }}" class="btn-secondary btn-sm">&larr; Semua komplain</a>
        <span class="font-semibold">{{ $c->categoryLabel() }}</span>
        <span class="text-slate-500">{{ $c->statusLabel() }}</span>
        @if ($c->transaction)<a class="link" href="{{ route('transactions.show', $c->transaction) }}">{{ $c->transaction->product?->name }}, {{ $c->transaction->customer_id }}</a>@endif
    </div>
    <div class="card p-5 sm:p-6">
        @include('partials.complaint-thread', ['c' => $c, 'admin' => false])
    </div>
    @if ($c->isClosed())
        <p class="text-sm text-slate-500">Komplain ini sudah selesai. Kalau masalahnya muncul lagi, buat komplain baru dari Detail Transaksi.</p>
    @else
        <form method="POST" action="{{ route('complaints.reply', $c) }}" class="card space-y-3 p-5" onsubmit="this.querySelector('button').disabled = true">
            @csrf
            <label for="message" class="label">Balas</label>
            <textarea id="message" name="message" rows="3" maxlength="1000" required class="field">{{ old('message') }}</textarea>
            @error('message')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            <button class="btn-primary">Kirim</button>
        </form>
    @endif
</div>
@endsection

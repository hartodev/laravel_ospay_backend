@extends('layouts.app')
@section('title', 'Komplain #' . $c->id)

@section('content')
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        <div class="flex flex-wrap items-center gap-3 text-sm">
            <a href="{{ route('admin.complaints.index') }}" class="btn-secondary btn-sm">&larr; Semua komplain</a>
            <span class="font-semibold">{{ $c->categoryLabel() }}</span><span class="text-slate-500">{{ $c->statusLabel() }}</span>
        </div>
        <div class="card p-5 sm:p-6">@include('partials.complaint-thread', ['c' => $c, 'admin' => true])</div>
        @unless ($c->isClosed())
            <form method="POST" action="{{ route('admin.complaints.reply', $c) }}" class="card space-y-3 p-5">
                @csrf
                <label for="message" class="label">Balasan</label>
                <textarea id="message" name="message" rows="4" maxlength="2000" required class="field">{{ old('message') }}</textarea>
                @error('message')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="close" value="1"> Masalah sudah selesai, tutup komplain setelah dibalas</label>
                <button class="btn-primary">Kirim balasan</button>
            </form>
            <form method="POST" action="{{ route('admin.complaints.close', $c) }}" onsubmit="return confirm('Tutup komplain ini tanpa membalas?')">
                @csrf <button class="btn-secondary btn-sm">Tutup tanpa membalas</button>
            </form>
        @endunless
    </div>
    <div class="space-y-4 text-sm">
        <div class="card p-5">
            <div class="mb-2 font-semibold">Transaksi</div>
            @if ($t = $c->transaction)
                <div>{{ $t->product?->name }}</div>
                <div class="text-slate-500">{{ $t->customer_id }}</div>
                <div class="my-2">@include('partials.badge', ['status' => $t->status])</div>
                @if ($t->refund_status !== 'not_required')<div class="mb-2">Refund: @include('partials.badge', ['status' => $t->refund_status])</div>@endif
                <a class="link" href="{{ route('admin.transactions.show', $t) }}">Buka detail transaksi</a>
            @else Transaksi tidak ditemukan. @endif
        </div>
        <div class="card p-5">
            <div class="mb-2 font-semibold">Pelapor</div>
            <div>{{ $c->user?->name ?? '-' }}</div>
            <div class="text-slate-500">{{ $c->user?->email }}</div>
            <div class="text-slate-500">{{ $c->user?->phone }}</div>
            @if ($c->user?->isAgent())<a class="link" href="{{ route('admin.agents.show', $c->user) }}">Buka detail agen</a>
            @elseif ($c->user?->parentAgent)<div class="text-slate-500">Pelanggan toko {{ $c->user->parentAgent->storeLabel() }}</div>@endif
        </div>
    </div>
</div>
@endsection

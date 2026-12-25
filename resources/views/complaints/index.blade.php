@extends('layouts.app')
@section('title', 'Komplain')

@section('content')
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); @endphp
<p class="mb-4 text-sm text-slate-600">Komplain dibuat dari halaman Detail Transaksi. <a class="link" href="{{ route('transactions.index') }}">Pilih transaksinya</a></p>
<div class="max-w-3xl space-y-3">
    @forelse ($rows as $c)
        <a href="{{ route('complaints.show', $c) }}" class="card flex items-center justify-between gap-4 p-4 hover:border-brand-300">
            <span class="min-w-0">
                <span class="block truncate font-semibold text-slate-900">{{ $c->transaction?->product?->name ?? 'Transaksi' }}</span>
                <span class="block truncate text-sm text-slate-500">{{ $c->categoryLabel() }} &middot; {{ $c->transaction?->customer_id }}</span>
                <span class="block text-xs text-slate-400">{{ $c->last_reply_at?->timezone($tz)->format('d M Y H:i') }}</span>
            </span>
            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-semibold {{ ['open' => 'bg-amber-50 text-amber-800', 'answered' => 'bg-emerald-50 text-emerald-700'][$c->status] ?? 'bg-slate-100 text-slate-600' }}">{{ $c->statusLabel() }}</span>
        </a>
    @empty
        <div class="card p-12 text-center text-slate-500">Belum ada komplain.</div>
    @endforelse
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

@extends('layouts.app')
@section('title', 'Komplain')

@section('content')
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); @endphp
<div class="mb-4 flex flex-wrap gap-2">
    @foreach (\App\Models\Complaint::STATUSES + ['all' => 'Semua'] as $k => $label)
        <a href="{{ route('admin.complaints.index', ['status' => $k]) }}" class="chip {{ $status === $k ? 'chip-on' : '' }}">{{ $label }} <span class="ml-1.5 text-xs opacity-70">{{ $k === 'all' ? $counts->sum() : ($counts[$k] ?? 0) }}</span></a>
    @endforeach
</div>
<form method="GET" class="card mb-4 flex gap-3 p-4">
    <input type="hidden" name="status" value="{{ $status }}">
    <input name="q" value="{{ $q }}" placeholder="Ref ID, nomor tujuan, nama, email" class="field flex-1">
    <button class="btn-primary">Cari</button>
</form>
<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Pelapor</th><th>Masalah</th><th>Transaksi</th><th>Status transaksi</th><th>Pesan terakhir</th><th></th></tr></thead>
        <tbody>
        @forelse ($rows as $c)
            <tr>
                <td class="font-semibold">{{ $c->user?->name ?? '-' }}<div class="text-xs font-normal text-slate-500">{{ $c->user?->isAgent() ? 'Agen' : 'Pelanggan' }}</div></td>
                <td>{{ $c->categoryLabel() }}<div class="text-xs text-slate-500">{{ $c->statusLabel() }}</div></td>
                <td>{{ $c->transaction?->product?->name }}<div class="text-xs text-slate-500">{{ $c->transaction?->customer_id }}</div></td>
                <td>@include('partials.badge', ['status' => $c->transaction?->status])</td>
                <td class="whitespace-nowrap">{{ $c->last_reply_at?->timezone($tz)->format('d M Y H:i') }}</td>
                <td><a class="btn-secondary btn-sm" href="{{ route('admin.complaints.show', $c) }}">Buka</a></td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">Tidak ada komplain di sini.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

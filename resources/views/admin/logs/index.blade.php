@extends('layouts.app')
@section('title', 'Log Aktivitas')

@section('content')
<form method="GET" class="card p-4 mb-4 grid gap-3 text-sm sm:grid-cols-4">
    <input name="q" value="{{ request('q') }}" placeholder="Admin atau yang diubah" class="field sm:col-span-2">
    <select name="action" class="field" aria-label="Tindakan">
        <option value="">Semua tindakan</option>
        @foreach (\App\Models\AdminLog::LABELS as $k => $l)<option value="{{ $k }}" @selected(request('action') === $k)>{{ $l }}</option>@endforeach
    </select>
    <button class="btn-primary">Cari</button>
</form>
<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Waktu</th><th>Admin</th><th>Tindakan</th><th>Yang diubah</th><th>Isian</th></tr></thead>
        <tbody>
        @forelse ($rows as $r)
            <tr>
                <td class="whitespace-nowrap">{{ $r->created_at->timezone(config('app.display_timezone', 'Asia/Jakarta'))->format('d M Y H:i:s') }}</td>
                <td>{{ $r->user?->name ?? '-' }}<div class="text-xs text-slate-500">{{ $r->ip }}</div></td>
                <td>{{ $r->label() }}@unless ($r->success)<div class="text-xs font-semibold text-red-700">Tidak berhasil</div>@endunless</td>
                <td>{{ $r->target_label ?? '-' }}</td>
                <td class="text-xs text-slate-600">@foreach ($r->data ?? [] as $k => $v)<div>{{ $k }}: {{ is_bool($v) ? ($v ? 'ya' : 'tidak') : $v }}</div>@endforeach</td>
            </tr>
        @empty
            <tr><td colspan="5" class="empty">Belum ada catatan.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

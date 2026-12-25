@extends('layouts.app')
@section('title', 'Pengumuman')

@section('content')
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); @endphp
<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('admin.announcements.store') }}" class="card h-fit space-y-4 p-6 text-sm" onsubmit="return confirm('Kirim pengumuman ini sekarang? Notifikasi yang sudah masuk HP tidak bisa ditarik.')">
        @csrf
        <div>
            <label for="audience" class="label">Dikirim ke</label>
            <select id="audience" name="audience" class="field">@foreach (\App\Models\Announcement::AUDIENCES as $k => $l)<option value="{{ $k }}" @selected(old('audience') === $k)>{{ $l }} ({{ $count[$k] }} memakai aplikasi)</option>@endforeach</select>
        </div>
        @include('partials.input', ['name' => 'title', 'label' => 'Judul (paling panjang 60 huruf)', 'required' => true])
        <div>
            <label for="body" class="label">Isi (paling panjang 300 huruf)</label>
            <textarea id="body" name="body" rows="4" maxlength="300" required class="field">{{ old('body') }}</textarea>
            @error('body')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <button class="btn-primary">Kirim</button>
        <p class="text-xs text-slate-500">Masuk sebagai notifikasi HP, dan tampil di Beranda web selama {{ \App\Models\Announcement::WEB_DAYS }} hari.</p>
    </form>
    <div class="space-y-3 lg:col-span-2">
        @forelse ($rows as $a)
            <div class="card flex items-start justify-between gap-4 p-5 text-sm">
                <div class="min-w-0">
                    <div class="font-semibold text-slate-900">{{ $a->title }}</div>
                    <div class="mt-1 whitespace-pre-line break-words text-slate-600">{{ $a->body }}</div>
                    <div class="mt-2 text-xs text-slate-500">{{ $a->created_at->timezone($tz)->format('d M Y H:i') }}, {{ \App\Models\Announcement::AUDIENCES[$a->audience] ?? $a->audience }}, {{ $a->devices }} penerima, oleh {{ $a->author?->name ?? '-' }}</div>
                </div>
                <form method="POST" action="{{ route('admin.announcements.destroy', $a) }}" onsubmit="return confirm('Hapus dari Beranda?')">@csrf @method('DELETE') <button class="btn-danger btn-sm">Hapus</button></form>
            </div>
        @empty
            <div class="card p-12 text-center text-slate-500">Belum ada pengumuman.</div>
        @endforelse
        {{ $rows->links() }}
    </div>
</div>
@endsection

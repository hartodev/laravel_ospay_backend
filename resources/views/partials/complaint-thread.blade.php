{{-- Percakapan komplain. $c = Complaint, $admin = dilihat superadmin --}}
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); @endphp
<div class="space-y-4">
    @foreach ($c->messages as $m)
        @php $mine = $m->is_admin === $admin; @endphp
        <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
            <div class="max-w-[85%] rounded-2xl px-4 py-3 text-sm {{ $mine ? 'bg-brand-50 text-slate-900' : 'bg-slate-100 text-slate-900' }}">
                <div class="mb-1 text-xs text-slate-500">{{ $m->is_admin ? 'Admin' : ($admin ? $c->user?->name : 'Anda') }} &middot; {{ $m->created_at?->timezone($tz)->format('d M Y H:i') }}</div>
                <div class="whitespace-pre-line break-words">{{ $m->body }}</div>
            </div>
        </div>
    @endforeach
</div>

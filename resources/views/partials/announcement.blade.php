{{-- Pengumuman terbaru di Beranda. Bisa ditutup, dan tidak muncul lagi di browser itu. --}}
@php
    $pengumuman = \App\Models\Announcement::for(auth()->user())->where('created_at', '>=', now()->subDays(\App\Models\Announcement::WEB_DAYS))->latest('id')->first();
@endphp
@if ($pengumuman)
    <div id="pengumuman" data-id="{{ $pengumuman->id }}" class="mb-5 flex items-start justify-between gap-4 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-slate-800">
        <div class="min-w-0"><b>{{ $pengumuman->title }}</b><div class="whitespace-pre-line break-words">{{ $pengumuman->body }}</div></div>
        <button type="button" class="shrink-0 font-semibold text-brand-700">Tutup</button>
    </div>
    <script>
        (() => {
            const el = document.getElementById('pengumuman'), key = 'ospay_pengumuman';
            try { if (localStorage.getItem(key) === el.dataset.id) { el.remove(); return; } } catch (e) {}
            el.querySelector('button').addEventListener('click', () => { try { localStorage.setItem(key, el.dataset.id); } catch (e) {} el.remove(); });
        })();
    </script>
@endif

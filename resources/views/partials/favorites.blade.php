{{-- Pilihan nomor favorit. Pakai: @include('partials.favorites', ['kind' => 'hp', 'target' => 'customer_id']) --}}
@php
    $favorites = \App\Models\FavoriteNumber::where('user_id', auth()->id())->where('kind', $kind)->orderBy('label')->limit(30)->get();
@endphp
@if ($favorites->isNotEmpty())
    <div class="mt-3">
        <div class="mb-1.5 text-xs text-slate-500">Nomor favorit</div>
        <div class="flex gap-2 overflow-x-auto pb-1">
            @foreach ($favorites as $f)
                <button type="button" data-favorite="{{ $f->number }}" data-target="{{ $target }}" title="{{ $f->number }}"
                        class="shrink-0 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-left text-sm hover:border-brand-400">
                    <span class="block max-w-40 truncate font-semibold text-slate-800">{{ $f->label }}</span>
                    <span class="block max-w-40 truncate text-xs text-slate-500">{{ $f->number }}</span>
                </button>
            @endforeach
        </div>
    </div>
    @once
        @push('scripts')
            <script>
                document.querySelectorAll('[data-favorite]').forEach((b) => b.addEventListener('click', () => {
                    const input = document.getElementById(b.dataset.target);
                    input.value = b.dataset.favorite;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                }));
            </script>
        @endpush
    @endonce
@endif

@extends(auth()->check() ? 'layouts.app' : 'layouts.public')
@section('title', 'Panduan')

@section('content')
@guest
    <h1 class="mb-6 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Panduan</h1>
@endguest

<div class="grid gap-4 sm:grid-cols-2">
    @forelse ($guides as $slug => $g)
        <a href="{{ route('guide.show', $slug) }}" class="card p-5 transition hover:border-brand-300">
            <div class="font-semibold text-slate-900">{{ $g->title }}</div>
            <p class="mt-1 text-sm text-slate-600">{{ \App\Support\Guides::ALL[$slug][1] }}</p>
        </a>
    @empty
        <p class="text-sm text-slate-500">Belum ada panduan.</p>
    @endforelse
</div>

@include('guides._support')
@endsection

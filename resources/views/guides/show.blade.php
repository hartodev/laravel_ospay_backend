@extends(auth()->check() ? 'layouts.app' : 'layouts.public')
@section('title', e($page->title))

@section('content')
<div class="max-w-3xl">
    <a href="{{ route('guide.index') }}" class="link mb-4 inline-block text-sm">&larr; Semua panduan</a>
    @guest
        <h1 class="mb-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ $page->title }}</h1>
    @endguest
    @if ($page->intro)
        <p class="mb-5 text-slate-600">{{ $page->intro }}</p>
    @endif

    <details class="card mb-6 p-5 text-sm" open>
        <summary class="cursor-pointer font-semibold text-slate-900">Daftar isi</summary>
        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
            @foreach ($page->sections as $i => $s)
                <li><a class="link" href="#bagian-{{ $i + 1 }}">{{ $s['title'] }}</a></li>
            @endforeach
        </ul>
    </details>

    @foreach ($page->sections as $i => $s)
        <section id="bagian-{{ $i + 1 }}" class="card mb-4 p-5" style="scroll-margin-top: 7rem">
            <h2 class="text-lg font-semibold text-slate-900">{{ $s['title'] }}</h2>
            @foreach ($s['paragraphs'] ?? [] as $p)
                <p class="mt-3 leading-relaxed text-slate-700" style="white-space: pre-line">{{ $p }}</p>
            @endforeach
        </section>
    @endforeach

    @include('guides._support')
</div>
@endsection

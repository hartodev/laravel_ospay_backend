@extends('layouts.app')
@section('title', 'Keamanan Akun')

@section('content')
<div class="max-w-3xl space-y-5">
    @if ($codes)
        <div class="card border-amber-300 bg-amber-50 p-6 text-sm text-amber-900">
            <div class="mb-2 font-semibold">Simpan kode cadangan ini sekarang. Tidak ditampilkan lagi.</div>
            <p class="mb-3">Dipakai kalau HP hilang. Tiap kode berlaku satu kali. Simpan di kertas atau tempat aman, jangan di HP yang sama.</p>
            <div class="grid max-w-sm grid-cols-2 gap-2 font-mono text-base">@foreach ($codes as $c)<span>{{ $c }}</span>@endforeach</div>
        </div>
    @endif

    @if ($on)
        <div class="card p-6 text-sm">
            <h2 class="mb-2 text-base font-semibold">Verifikasi dua langkah aktif</h2>
            <p class="text-slate-600">Setiap masuk, akun ini meminta kode dari HP. Sisa kode cadangan: <b>{{ $left }}</b>.</p>
        </div>
        <form method="POST" action="{{ route('admin.security.disable') }}" class="card space-y-4 p-6">
            @csrf @method('DELETE')
            <h2 class="font-semibold">Matikan, atau pindah ke HP lain</h2>
            <p class="text-sm text-slate-500">Untuk pindah HP: matikan dulu, lalu nyalakan lagi dan pindai QR dengan HP baru.</p>
            @include('partials.input', ['name' => 'current_password', 'label' => 'Password Anda', 'type' => 'password', 'required' => true])
            @include('partials.input', ['name' => 'code', 'label' => 'Kode dari HP atau kode cadangan', 'required' => true])
            <button class="btn-danger">Matikan 2FA</button>
        </form>
    @else
        <form method="POST" action="{{ route('admin.security.enable') }}" class="card space-y-5 p-6">
            @csrf
            <div>
                <h2 class="font-semibold">Nyalakan verifikasi dua langkah</h2>
                <p class="mt-1 text-sm text-slate-500">Walau password bocor, orang lain tetap tidak bisa masuk tanpa HP Anda.</p>
            </div>
            <ol class="list-decimal space-y-4 pl-5 text-sm">
                <li>Pasang <b>Google Authenticator</b> atau aplikasi autentikator lain di HP.</li>
                <li>Pindai QR ini dari aplikasi tersebut.
                    <div id="qr" class="my-3 block w-fit rounded-xl bg-white p-3 ring-1 ring-slate-200"></div>
                    <div class="text-slate-500">Tidak bisa memindai? Ketik kunci ini: <span class="break-all font-mono text-slate-900">{{ trim(chunk_split($secret, 4, ' ')) }}</span></div>
                </li>
                <li>Masukkan 6 angka yang tampil dan password Anda.</li>
            </ol>
            <div class="grid gap-4 sm:grid-cols-2">
                @include('partials.input', ['name' => 'code', 'label' => 'Kode 6 angka', 'required' => true])
                @include('partials.input', ['name' => 'current_password', 'label' => 'Password Anda', 'type' => 'password', 'required' => true])
            </div>
            <button class="btn-primary">Nyalakan 2FA</button>
        </form>
        @push('scripts')
            <script src="{{ asset('js/qrcode.js') }}"></script>
            <script>
                (() => {
                    const q = qrcode(0, 'M');
                    q.addData(@json($uri));
                    q.make();
                    document.getElementById('qr').innerHTML = q.createSvgTag({ cellSize: 4, margin: 0 });
                })();
            </script>
        @endpush
    @endif
</div>
@endsection

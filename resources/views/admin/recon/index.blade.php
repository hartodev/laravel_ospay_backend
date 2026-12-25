@extends('layouts.app')
@section('title', 'Rekonsiliasi')

@section('content')
@php $tz = config('app.display_timezone', 'Asia/Jakarta'); @endphp
<div class="card mb-5 flex flex-wrap items-end justify-between gap-4 p-5 text-sm">
    <div>
        <p class="max-w-xl text-slate-600">Mencocokkan catatan OSPay dengan Midtrans, IAK, dan mutasi saldo. Berjalan sendiri tiap pukul 04.00 WIB dan tidak pernah mengubah transaksi atau saldo.</p>
        <p class="mt-2">
            @if ($last)
                Terakhir {{ \Carbon\Carbon::parse($last['at'])->timezone($tz)->format('d M Y H:i') }} WIB: {{ $last['checked'] }} data dicek{{ $last['errors'] ? ', ' . $last['errors'] . ' gagal dihubungi' : '' }}{{ $last['cut'] ? '. Datanya terlalu banyak, pilih jumlah hari yang lebih kecil' : '' }}.
            @else Belum pernah dijalankan. @endif
        </p>
    </div>
    <form method="POST" action="{{ route('admin.recon.run') }}" class="flex items-end gap-2">
        @csrf
        <label class="block">Hari ke belakang<input type="number" name="days" value="2" min="1" max="31" class="field mt-1 !block !w-32"></label>
        <button class="btn-primary">Periksa sekarang</button>
    </form>
</div>
<div class="mb-4 flex gap-2">
    <a href="{{ route('admin.recon.index') }}" class="chip {{ $status === 'open' ? 'chip-on' : '' }}">Perlu dicek</a>
    <a href="{{ route('admin.recon.index', ['status' => 'selesai']) }}" class="chip {{ $status === 'selesai' ? 'chip-on' : '' }}">Selesai</a>
</div>
<div class="space-y-3">
    @forelse ($rows as $r)
        <div class="card p-5 text-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="font-semibold text-slate-900">{{ $r->title() }}</div>
                    <a class="link break-all" href="{{ $r->url() }}">{{ $r->ref }}</a>
                </div>
                <div class="text-xs text-slate-500">{{ $r->created_at->timezone($tz)->format('d M Y H:i') }}</div>
            </div>
            <dl class="mt-3 grid gap-x-6 gap-y-1 sm:grid-cols-2">
                <div><dt class="inline text-slate-500">OSPay:</dt> <dd class="inline font-semibold">{{ $r->ours }}</dd></div>
                <div><dt class="inline text-slate-500">Pembanding:</dt> <dd class="inline font-semibold">{{ $r->theirs }}</dd></div>
            </dl>
            @if ($r->status === 'open')
                <p class="mt-3 text-slate-600">{{ $r->action() }}</p>
                <form method="POST" action="{{ route('admin.recon.done', $r) }}" class="mt-3 flex flex-wrap gap-2">
                    @csrf <input name="note" required minlength="5" maxlength="300" placeholder="Hasil pemeriksaan" class="field min-w-0 flex-1"><button class="btn-secondary">Tandai selesai</button>
                </form>
            @else
                <p class="mt-3 text-slate-600">{{ $r->status === 'gone' ? 'Sudah cocok dengan sendirinya.' : 'Catatan: ' . $r->note }}</p>
            @endif
        </div>
    @empty
        <div class="card p-12 text-center text-slate-500">{{ $status === 'open' ? 'Tidak ada perbedaan yang perlu dicek.' : 'Belum ada yang selesai.' }}</div>
    @endforelse
</div>
<div class="mt-6">{{ $rows->links() }}</div>
@endsection

@php $tz = config('app.display_timezone', 'Asia/Jakarta'); $nama = ['deposit' => 'Topup', 'transaction' => 'Transaksi', 'commission' => 'Komisi', 'koreksi' => 'Koreksi']; @endphp
<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Waktu</th>@if ($withAgent ?? false)<th>Agen</th>@endif<th>Jenis</th><th class="!text-right">Jumlah</th><th class="!text-right">Saldo sesudah</th><th>Keterangan</th></tr></thead>
        <tbody>
        @forelse ($ledger as $l)
            <tr>
                <td class="whitespace-nowrap">{{ $l->created_at->timezone($tz)->format('d M Y H:i') }}</td>
                @if ($withAgent ?? false)<td>@if ($l->wallet?->user)<a class="link" href="{{ route('admin.agents.show', $l->wallet->user) }}">{{ $l->wallet->user->storeLabel() }}</a>@else - @endif</td>@endif
                <td>{{ $nama[$l->reference_type] ?? $l->reference_type }}</td>
                <td class="text-right whitespace-nowrap font-semibold {{ $l->type === 'credit' ? 'text-emerald-700' : 'text-red-700' }}">{{ $l->type === 'credit' ? '+' : '-' }} Rp {{ number_format($l->amount, 0, ',', '.') }}</td>
                <td class="text-right whitespace-nowrap">Rp {{ number_format($l->balance_after, 0, ',', '.') }}</td>
                <td>{{ $l->description }}@if ($l->reference_type === 'transaction' && $l->reference_id) <a class="link" href="{{ route('admin.transactions.show', $l->reference_id) }}">lihat</a>@endif</td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">Belum ada mutasi.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

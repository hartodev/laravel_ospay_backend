@php
    $wa = preg_replace('/^0/', '62', (string) preg_replace('/\D/', '', (string) ($support['whatsapp'] ?? '')));
@endphp
@if ($wa !== '' || filled($support['email'] ?? null))
    <section class="card mt-6 p-5 text-sm" id="kontak">
        <h2 class="font-semibold text-slate-900">Masih butuh bantuan?</h2>
        <p class="mt-1 text-slate-600">Siapkan kode transaksi, nomor tujuan, dan waktunya. Jangan kirim password atau PIN.</p>
        <div class="mt-4 flex flex-wrap items-center gap-3">
            @if ($wa !== '')
                <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="btn-primary btn-sm">WhatsApp {{ $support['whatsapp'] }}</a>
            @endif
            @if (filled($support['email'] ?? null))
                <a href="mailto:{{ $support['email'] }}" class="btn-secondary btn-sm">{{ $support['email'] }}</a>
            @endif
            @if (filled($support['hours'] ?? null))
                <span class="text-slate-500">Jam layanan: {{ $support['hours'] }}</span>
            @endif
        </div>
    </section>
@endif

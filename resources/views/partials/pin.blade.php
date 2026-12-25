{{-- Kolom PIN transaksi, hanya untuk agen. --}}
@if (auth()->user()->isAgent())
    @if (filled(auth()->user()->pin_hash))
        <div>
            <label for="pin" class="label">PIN transaksi</label>
            <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" required
                   placeholder="6 angka" class="field @error('pin') !border-red-400 @enderror">
            @error('pin')<p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            <a href="{{ route('agen.pin.edit') }}" class="link mt-1.5 inline-block text-xs">Lupa PIN?</a>
        </div>
    @else
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            Buat PIN transaksi dulu supaya saldomu aman. <a href="{{ route('agen.pin.edit') }}" class="font-semibold underline">Buat PIN sekarang</a>
        </div>
    @endif
@endif

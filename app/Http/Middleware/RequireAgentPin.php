<?php

namespace App\Http\Middleware;

use App\Services\PinService;
use App\Support\TopupSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PIN diminta setiap agen memakai saldo (beli produk, bayar tagihan).
 *
 * Web      : selalu wajib.
 * Aplikasi : wajib kalau dinyalakan superadmin. Sebelum itu aplikasi lama yang belum
 *            punya kolom PIN tetap jalan, tetapi PIN yang dikirim tetap diperiksa.
 */
class RequireAgentPin
{
    public function __construct(private PinService $pins) {}

    public function handle(Request $request, Closure $next, string $from = 'web'): Response
    {
        $user = $request->user();

        if ($user?->isAgent()
            && ($from === 'web' || $request->filled('pin') || TopupSettings::all()['require_app_code'])) {
            $pin = $request->input('pin');
            $this->pins->assertValid($user, is_scalar($pin) ? (string) $pin : null);
        }

        return $next($request);
    }
}

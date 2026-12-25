<?php

namespace App\Http\Middleware;

use App\Support\AdminScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Menolak halaman /admin yang tidak termasuk hak admin terbatas. */
class CheckAdminScope
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AdminScope::allows($request->user(), $request->route()?->getName())) {
            return $next($request);
        }

        $message = 'Akun Anda tidak punya hak untuk ini. Minta superadmin utama.';

        if ($request->isMethodSafe() || $request->expectsJson()) {
            abort(403, $message);
        }

        return back()->with('error', $message);
    }
}

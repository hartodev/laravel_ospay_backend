<?php

namespace App\Http\Middleware;

use App\Models\AdminLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Mencatat setiap perubahan yang dilakukan superadmin (web dan API). Halaman yang hanya dibuka tidak dicatat. */
class LogAdminAction
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        // Diambil sebelum diproses: data yang dihapus tetap diketahui namanya.
        $target = collect($request->route()?->parameters() ?? [])->first(fn ($p) => $p instanceof Model);
        $data = $request->except(['admin_logged']);

        $response = $next($request);

        if ($request->attributes->get('admin_logged')) {
            return $response;
        }

        try {
            $gagal = $response->getStatusCode() >= 400
                || ($request->hasSession() && (in_array('error', (array) $request->session()->get('_flash.new', []), true)
                    || in_array('errors', (array) $request->session()->get('_flash.new', []), true)));

            AdminLog::write(
                $request,
                $request->route()?->getName() ?: $request->method() . ' ' . $request->route()?->uri(),
                $target,
                $data,
                ! $gagal
            );
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }
}

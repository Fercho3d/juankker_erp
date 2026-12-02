<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La e.firma sólo la usa su dueño, con verificación en dos pasos activa y
 * confirmada (código + captcha) hace menos de MINUTOS. Nadie de soporte la usa
 * "entrando como" el cliente.
 */
class EfirmaProtegida
{
    public const MINUTOS = 15;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->has('impersonator_id')) {
            abort(403, __('Por seguridad, la e.firma no se puede usar entrando como otro usuario.'));
        }

        if (! $request->user()->tieneDosPasos()) {
            $request->session()->put('url.intended', route('sat.index'));

            return redirect()->route('dos-pasos.mostrar')
                ->with('status', __('Para usar tu e.firma activa primero la verificación en dos pasos.'));
        }

        if (! self::confirmada($request) && ! $request->routeIs('sat.confirmar')) {
            return $request->isMethod('GET')
                ? response()->view('sat-descarga.confirmar', [], 200)
                : redirect()->route('sat.index')->withErrors(['codigo' => __('Por seguridad confirma tu identidad otra vez.')]);
        }

        return $next($request);
    }

    public static function confirmada(Request $request): bool
    {
        $at = (int) $request->session()->get('efirma.confirmada_at');

        return $at > 0 && now()->timestamp - $at < self::MINUTOS * 60;
    }
}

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

        $vuelta = $request->isMethod('GET') ? $request->fullUrl() : route('sat.index');
        if (! $request->user()->tieneDosPasos()) {
            $request->session()->put('url.intended', $vuelta);

            return redirect()->route('dos-pasos.mostrar')
                ->with('status', __('Para usar tu e.firma activa primero la verificación en dos pasos.'));
        }

        if (! self::confirmada($request) && ! $request->routeIs('sat.confirmar')) {
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $vuelta); // al confirmar regresa aquí

                return response()->view('sat-descarga.confirmar', [], 200);
            }

            return ($request->routeIs('sat.*') ? redirect()->route('sat.index') : back())
                ->withErrors(['codigo' => __('Por seguridad confirma tu identidad otra vez.')]);
        }

        return $next($request);
    }

    public static function confirmada(Request $request): bool
    {
        $at = (int) $request->session()->get('efirma.confirmada_at');

        return $at > 0 && now()->timestamp - $at < self::MINUTOS * 60;
    }
}

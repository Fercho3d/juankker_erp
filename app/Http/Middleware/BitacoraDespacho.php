<?php

namespace App\Http\Middleware;

use App\Models\BitacoraContable;
use App\Models\Contribuyente;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anota en la bitácora del contribuyente cada cambio que sale bien (POST o
 * DELETE que regresa con mensaje y sin errores). El detalle es el mensaje que
 * vio el usuario, que ya dice qué pasó ("3 CFDI nuevos, 2 pólizas hechas").
 */
class BitacoraDespacho
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $id = $request->route('contribuyente');
        $nuevos = $request->hasSession() ? (array) $request->session()->get('_flash.new', []) : [];
        if ($request->isMethodSafe() || ! $id || ! $response instanceof RedirectResponse || in_array('errors', $nuevos, true)) {
            return $response;
        }
        $user = $request->user();
        $c = Contribuyente::where('organization_id', $user?->organization_id)->find($id);
        if ($c) {
            BitacoraContable::create(['organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'user_id' => $user->id,
                'accion' => (string) $request->route()->getName(), 'ip' => $request->ip(),
                'detalle' => in_array('status', $nuevos, true) ? mb_substr((string) $request->session()->get('status'), 0, 500) : null]);
        }

        return $response;
    }
}

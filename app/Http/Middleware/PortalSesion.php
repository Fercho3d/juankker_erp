<?php

namespace App\Http\Middleware;

use App\Support\PortalCliente;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sesión del portal del cliente: un correo con algún acceso, por unas horas. */
class PortalSesion
{
    public function handle(Request $request, Closure $next): Response
    {
        $email = $request->session()->get(PortalCliente::SESION);
        $desde = (int) $request->session()->get(PortalCliente::DESDE);
        if (! $email || now()->timestamp - $desde > PortalCliente::HORAS * 3600 || PortalCliente::accesos($email)->isEmpty()) {
            $request->session()->forget([PortalCliente::SESION, PortalCliente::DESDE]);

            return redirect()->route('portal.login')->with('status', $email ? __('Tu sesión terminó: pide un enlace nuevo.') : null);
        }

        return $next($request);
    }
}

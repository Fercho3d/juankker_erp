<?php

namespace App\Http\Middleware;

use App\Support\TokenDespacho;
use Closure;
use Illuminate\Http\Request;

/** El CRM y su MCP no aceptan los tokens de la API del despacho. */
class SinTokenDelDespacho
{
    public function handle(Request $request, Closure $next)
    {
        abort_if(TokenDespacho::esDeDespacho($request->user()), 403, __('Este token es de la API del despacho.'));

        return $next($request);
    }
}

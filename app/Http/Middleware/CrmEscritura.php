<?php

namespace App\Http\Middleware;

use App\Support\TokenDelCrm;
use Closure;
use Illuminate\Http\Request;

/** Rechaza los cambios hechos con un token de solo lectura. */
class CrmEscritura
{
    public function handle(Request $request, Closure $next)
    {
        abort_if(TokenDelCrm::soloLectura($request->user()), 403, 'Este token es de solo lectura.');

        return $next($request);
    }
}

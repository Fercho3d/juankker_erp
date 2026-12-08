<?php

namespace App\Http\Middleware;

use App\Support\TokenDespacho;
use Closure;
use Illuminate\Http\Request;

/** API del despacho: exige un token del despacho con la habilidad ('leer' o 'escribir'). */
class TokenDelDespacho
{
    public function handle(Request $request, Closure $next, string $habilidad = 'leer')
    {
        $user = $request->user();
        abort_unless(TokenDespacho::puede($user, 'despacho:'.$habilidad), 403, $habilidad === 'escribir'
            ? __('Este token no puede hacer cambios. Crea uno con permiso de escritura en Despacho → API.')
            : __('Usa un token de la API del despacho (Despacho → API).'));
        abort_if($user->organization && ! $user->organization->is_active, 403, __('La cuenta de la empresa está desactivada.'));

        return $next($request);
    }
}

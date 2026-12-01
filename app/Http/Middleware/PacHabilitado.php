<?php

namespace App\Http\Middleware;

use App\Models\PacCuenta;
use Closure;
use Illuminate\Http\Request;

/**
 * El módulo `cfdi` del plan da acceso a las facturas; timbrar y cancelar
 * exigen además la cuenta con el PAC habilitada por el superadmin
 * (`pac:timbrar` revisa también vigencia y saldo; `pac:cancelar`, sólo que esté activa).
 */
class PacHabilitado
{
    public function handle(Request $request, Closure $next, string $accion = 'timbrar')
    {
        $cuenta = PacCuenta::where('organization_id', $request->user()->organization_id)->first();
        $bloqueo = ! $cuenta ? PacCuenta::bloqueoSinCuenta()
            : ($accion === 'cancelar' ? $cuenta->bloqueoParaCancelar() : $cuenta->bloqueoParaTimbrar());

        if ($bloqueo) {
            return $request->expectsJson()
                ? response()->json(['message' => $bloqueo], 403)
                : back()->withInput()->withErrors(['pac' => $bloqueo]);
        }

        return $next($request);
    }
}

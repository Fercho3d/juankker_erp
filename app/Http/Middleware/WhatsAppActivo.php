<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** La pantalla del WhatsApp con IA sólo existe con el módulo encendido (`WHATSAPP_IA_ACTIVO`). */
class WhatsAppActivo
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('services.whatsapp.activo'), 404);

        return $next($request);
    }
}

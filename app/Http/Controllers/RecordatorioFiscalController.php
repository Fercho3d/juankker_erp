<?php

namespace App\Http\Controllers;

use App\Mail\RecordatorioFiscalMail;
use App\Models\RecordatorioFiscal;
use App\Rules\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Recordatorio mensual del calendario fiscal por correo: doble confirmación
 * (nadie recibe nada sin abrir el enlace) y baja con un clic en cada correo.
 * El token de baja va en claro: sólo sirve para dejar de recibir el correo.
 */
class RecordatorioFiscalController extends Controller
{
    public function suscribir(Request $request)
    {
        $datos = $request->validate(['email' => 'required|email:rfc|max:190', 'acepto' => 'accepted', 'cf-turnstile-response' => [new Turnstile]]);
        $correo = mb_strtolower(trim($datos['email']));
        $r = RecordatorioFiscal::firstOrNew(['email' => $correo]);

        // Ya confirmado y activo: no se le vuelve a escribir (ni se revela si existía).
        if (! $r->exists || $r->baja_at || ! $r->confirmado_at) {
            $token = Str::random(64);
            $r->fill(['token_confirmar' => hash('sha256', $token), 'token_baja' => $r->token_baja ?: Str::random(64),
                'baja_at' => null, 'confirmado_at' => null, 'ip' => $request->ip()])->save();
            try {
                Mail::to($correo)->send(new RecordatorioFiscalMail($r, null, route('herramientas.recordatorio.confirmar', $token)));
            } catch (Throwable $e) {
                Log::warning('Recordatorio fiscal: no salió la confirmación: '.$e->getMessage());
            }
        }

        return back()->with('recordatorio', __('Te mandamos un correo: abre el enlace para confirmar y empezar a recibir el calendario.'));
    }

    public function confirmar(string $token)
    {
        $r = RecordatorioFiscal::where('token_confirmar', hash('sha256', $token))->first();
        if ($r) {
            $r->update(['token_confirmar' => null, 'confirmado_at' => now(), 'baja_at' => null]);
        }

        return redirect()->route('herramientas.calendario')->with('recordatorio', $r
            ? __('Listo: cada mes te llegará lo que vence. Puedes darte de baja desde cualquier correo.')
            : __('El enlace ya se usó o no es válido.'));
    }

    public function baja(string $token)
    {
        RecordatorioFiscal::where('token_baja', $token)->whereNull('baja_at')->update(['baja_at' => now()]);

        return redirect()->route('herramientas.calendario')->with('recordatorio', __('Te diste de baja: ya no recibirás el calendario fiscal.'));
    }
}

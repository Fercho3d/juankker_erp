<?php

namespace App\Jobs;

use App\Models\WhatsappConversacion;
use App\Support\WhatsApp\Asistente;
use App\Support\WhatsApp\ClienteWhatsApp;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Contesta el último mensaje de una conversación. Se despacha después de
 * responderle a Meta, que reintenta si el webhook tarda.
 */
class ResponderWhatsApp
{
    use Dispatchable;

    public function __construct(public readonly int $conversacionId)
    {
    }

    public function handle(Asistente $asistente): void
    {
        $conversacion = WhatsappConversacion::with('cuenta')->find($this->conversacionId);
        if (! $conversacion || $conversacion->conPersona() || ! $conversacion->cuenta->conectada() || ! self::hayCupo($conversacion)) {
            return;
        }

        $texto = $asistente->responder($conversacion);
        if ($texto === null) {
            return;
        }

        try {
            ClienteWhatsApp::enviar($conversacion->cuenta, $conversacion->telefono, $texto);
            $conversacion->mensajes()->create(['rol' => 'asistente', 'texto' => $texto]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Tope de respuestas por cliente y por empresa al día, para que nadie dispare el gasto. */
    public static function hayCupo(WhatsappConversacion $conversacion): bool
    {
        $dia = now('America/Mexico_City')->toDateString();
        $segundos = now('America/Mexico_City')->secondsUntilEndOfDay() + 60;

        return RateLimiter::attempt("wa-cliente:{$conversacion->id}:{$dia}", (int) config('services.whatsapp.por_cliente'), fn () => true, $segundos)
            && RateLimiter::attempt("wa-empresa:{$conversacion->organization_id}:{$dia}", (int) config('services.whatsapp.por_empresa'), fn () => true, $segundos);
    }
}

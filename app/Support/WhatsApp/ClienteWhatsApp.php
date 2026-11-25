<?php

namespace App\Support\WhatsApp;

use App\Models\WhatsappCuenta;
use Illuminate\Support\Facades\Http;

/** Manda mensajes de texto por la API de WhatsApp Cloud de Meta. */
class ClienteWhatsApp
{
    public static function enviar(WhatsappCuenta $cuenta, string $telefono, string $texto): void
    {
        Http::withToken($cuenta->token)->timeout(15)
            ->post('https://graph.facebook.com/'.config('services.whatsapp.graph').'/'.$cuenta->phone_number_id.'/messages', [
                'messaging_product' => 'whatsapp',
                'to' => self::destino($telefono),
                'type' => 'text',
                'text' => ['body' => mb_substr($texto, 0, 4096), 'preview_url' => false],
            ])->throw();
    }

    /**
     * Los celulares de México llegan como 521 + 10 dígitos, pero Meta sólo
     * entrega si se le escribe al 52 + 10 dígitos.
     */
    public static function destino(string $telefono): string
    {
        return preg_match('/^521(\d{10})$/', $telefono, $m) ? '52'.$m[1] : $telefono;
    }
}

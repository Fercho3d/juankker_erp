<?php

namespace App\Http\Controllers;

use App\Jobs\ResponderWhatsApp;
use App\Models\WhatsappConversacion;
use App\Models\WhatsappCuenta;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Webhook de la API Cloud de WhatsApp. Meta manda aquí los mensajes de todos
 * los números; cada uno se enruta a su empresa por `phone_number_id` y sólo se
 * acepta si la firma cuadra con el secreto de la app de esa cuenta.
 */
class WhatsAppWebhookController extends Controller
{
    /** Meta verifica la URL una vez, con el token que la pantalla le muestra a la empresa. */
    public function verificar(Request $request)
    {
        $valido = $request->query('hub_mode') === 'subscribe'
            && WhatsappCuenta::where('verify_token', (string) $request->query('hub_verify_token'))->exists();

        return $valido
            ? response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain'])
            : response('', 403);
    }

    public function recibir(Request $request)
    {
        $cambios = collect($request->json('entry', []))->flatMap(fn ($e) => $e['changes'] ?? [])
            ->map(fn ($c) => $c['value'] ?? [])->filter(fn ($v) => isset($v['metadata']['phone_number_id']));

        $cuentas = WhatsappCuenta::whereIn('phone_number_id', $cambios->pluck('metadata.phone_number_id')->unique())
            ->get()->filter(fn (WhatsappCuenta $c) => $c->conectada() && self::firmaValida($request, $c->app_secret))
            ->keyBy('phone_number_id');

        if ($cambios->isNotEmpty() && $cuentas->isEmpty()) {
            return response('', 403);
        }

        foreach ($cambios as $valor) {
            if ($cuenta = $cuentas->get($valor['metadata']['phone_number_id'])) {
                $this->guardar($cuenta, $valor);
            }
        }

        return response('', 200);
    }

    private static function firmaValida(Request $request, string $secreto): bool
    {
        $firma = (string) $request->header('X-Hub-Signature-256');

        return $firma !== '' && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secreto), $firma);
    }

    /** Guarda cada mensaje una sola vez (Meta reintenta) y despacha la respuesta. */
    private function guardar(WhatsappCuenta $cuenta, array $valor): void
    {
        $nombres = collect($valor['contacts'] ?? [])->mapWithKeys(fn ($c) => [$c['wa_id'] ?? '' => Arr::get($c, 'profile.name')]);

        foreach ($valor['messages'] ?? [] as $mensaje) {
            $telefono = preg_replace('/\D/', '', (string) ($mensaje['from'] ?? ''));
            if ($telefono === '' || empty($mensaje['id'])) {
                continue;
            }

            $conversacion = WhatsappConversacion::firstOrCreate(
                ['whatsapp_cuenta_id' => $cuenta->id, 'telefono' => $telefono],
                ['organization_id' => $cuenta->organization_id],
            );
            if ($nombre = $nombres->get($telefono)) {
                $conversacion->update(['nombre' => Str::limit($nombre, 120, '')]);
            }

            $nuevo = $conversacion->mensajes()->firstOrCreate(
                ['wa_id' => $mensaje['id']],
                ['rol' => 'cliente', 'texto' => self::texto($mensaje)],
            );
            if ($nuevo->wasRecentlyCreated) {
                ResponderWhatsApp::dispatchAfterResponse($conversacion->id);
            }
        }
    }

    /** Sólo se lee texto; de lo demás el asistente sabe qué llegó para decirlo. */
    private static function texto(array $mensaje): string
    {
        return match ($mensaje['type'] ?? '') {
            'text' => Str::limit((string) Arr::get($mensaje, 'text.body'), 2000),
            'button' => (string) Arr::get($mensaje, 'button.text'),
            'interactive' => (string) (Arr::get($mensaje, 'interactive.button_reply.title') ?? Arr::get($mensaje, 'interactive.list_reply.title')),
            default => '(El cliente mandó un mensaje de tipo "'.($mensaje['type'] ?? '?').'", que el asistente no puede ver; pídele que lo escriba.)',
        };
    }
}

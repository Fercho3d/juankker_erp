<?php

namespace App\Support\WhatsApp;

use Anthropic\Client;
use App\Models\Product;
use App\Models\WhatsappConversacion;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Contesta un chat de WhatsApp con Claude. Sabe lo que la empresa escribió de
 * su negocio y, si tiene catálogo en el ERP, consulta precios y existencias.
 * Cuando hace falta una persona, le pasa la conversación al equipo.
 */
class Asistente
{
    private const INSTRUCCIONES = <<<'TXT'
        Atiendes el WhatsApp de un negocio en México. Contestas a sus clientes en
        español de México, cordial y breve: mensajes de chat de 1 a 4 líneas, sin
        títulos ni tablas, con *negritas* de WhatsApp sólo si ayudan.

        Contesta sólo con lo que dice la información del negocio y lo que regresen
        tus herramientas. Si no sabes algo (un precio, una existencia, un horario),
        dilo y ofrece que alguien del equipo le confirme; nunca lo inventes. No
        prometas descuentos, entregas ni apartados que el negocio no ofrezca.

        Usa pasar_a_persona cuando el cliente pida hablar con alguien, quiera
        comprar, agendar o cotizar algo que tú no puedes cerrar, tenga una queja, o
        cuando no puedas ayudarle. Después de usarla, dile que alguien del equipo le
        escribe en breve.

        Si te piden algo ajeno al negocio, contéstalo en una línea y regresa a cómo
        puedes ayudarle.
        TXT;

    private const HERRAMIENTA_PERSONA = [
        'name' => 'pasar_a_persona',
        'description' => 'Avisa al equipo del negocio para que una persona continúe la conversación. Úsala cuando el cliente quiere comprar, agendar, cotizar algo especial, tiene una queja, pide hablar con alguien, o no puedes ayudarle.',
        'inputSchema' => [
            'type' => 'object',
            'properties' => [
                'motivo' => ['type' => 'string', 'description' => 'Por qué hace falta una persona, en una frase.'],
                'resumen' => ['type' => 'string', 'description' => 'Qué quiere el cliente y qué datos dio (nombre, producto, cantidad, fecha), para que el equipo no le vuelva a preguntar.'],
            ],
            'required' => ['motivo', 'resumen'],
            'additionalProperties' => false,
        ],
        'strict' => true,
    ];

    private const HERRAMIENTA_PRODUCTOS = [
        'name' => 'buscar_productos',
        'description' => 'Busca en el catálogo del negocio por nombre, código o descripción y regresa precio y existencias de hasta 8 productos.',
        'inputSchema' => [
            'type' => 'object',
            'properties' => [
                'texto' => ['type' => 'string', 'description' => 'Palabras a buscar, por ejemplo "aceite 5w30" o un código.'],
            ],
            'required' => ['texto'],
            'additionalProperties' => false,
        ],
        'strict' => true,
    ];

    /** Dólares por millón de tokens (entrada, salida), sólo para el log. */
    private const PRECIOS = ['haiku' => [0.10, 0.50], 'sonnet' => [2, 10], 'opus' => [4, 20]];

    private const HISTORIAL = 20;

    private const VUELTAS = 4;

    public function __construct(private readonly ?Client $cliente = null)
    {
    }

    /**
     * La respuesta al último mensaje del cliente, o null si Claude no pudo
     * contestar (queda en el log y no se le manda nada al cliente).
     */
    public function responder(WhatsappConversacion $conversacion): ?string
    {
        $cuenta = $conversacion->cuenta;
        $conCatalogo = Product::where('organization_id', $cuenta->organization_id)->where('activo', true)->exists();
        $herramientas = $conCatalogo ? [self::HERRAMIENTA_PRODUCTOS, self::HERRAMIENTA_PERSONA] : [self::HERRAMIENTA_PERSONA];
        $mensajes = $this->historial($conversacion);
        if (! $mensajes) {
            return null;
        }

        try {
            for ($vuelta = 0; $vuelta < self::VUELTAS; $vuelta++) {
                $respuesta = $this->pedir($cuenta->nombre_negocio, (string) $cuenta->info_negocio, $herramientas, $mensajes);
                if ($respuesta->stopReason !== 'tool_use') {
                    return $this->texto($respuesta);
                }

                $mensajes[] = ['role' => 'assistant', 'content' => $respuesta->content];
                $mensajes[] = ['role' => 'user', 'content' => collect($respuesta->content)
                    ->filter(fn ($b) => $b->type === 'tool_use')
                    ->map(fn ($b) => [
                        'type' => 'tool_result',
                        'toolUseID' => $b->id,
                        'content' => $this->ejecutar($b->name, (array) $b->input, $conversacion),
                    ])->values()->all()];
            }
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return null;
    }

    /** Los últimos mensajes, empezando por uno del cliente como pide la API. */
    private function historial(WhatsappConversacion $conversacion): array
    {
        return $conversacion->mensajes()->latest('id')->limit(self::HISTORIAL)->get()->reverse()
            ->skipUntil(fn ($m) => $m->rol === 'cliente')
            ->map(fn ($m) => ['role' => $m->rol === 'cliente' ? 'user' : 'assistant', 'content' => $m->texto])
            ->values()->all();
    }

    private function pedir(string $negocio, string $info, array $herramientas, array $mensajes)
    {
        $modelo = config('services.whatsapp.modelo');
        $cliente = $this->cliente ?? new Client(apiKey: config('services.anthropic.key') ?: throw new RuntimeException('Falta ANTHROPIC_API_KEY.'));
        // Si Claude declina una respuesta, el servidor la reintenta con otro
        // modelo en la misma llamada. Haiku no tiene ese respaldo.
        $respaldo = str_contains($modelo, 'haiku') ? [] : ['betas' => ['server-side-fallback-2026-07-01'], 'fallbacks' => 'default'];

        $respuesta = $cliente->beta->messages->create(...[
            'model' => $modelo,
            'maxTokens' => 16000,
            'system' => [
                ['type' => 'text', 'text' => self::INSTRUCCIONES],
                ['type' => 'text', 'text' => "Negocio: {$negocio}\n\nInformación del negocio:\n".($info ?: '(sin información todavía)'), 'cacheControl' => ['type' => 'ephemeral']],
            ],
            'outputConfig' => ['effort' => 'low'],
            'tools' => $herramientas,
            'messages' => $mensajes,
        ] + $respaldo);

        $precio = collect(self::PRECIOS)->first(fn ($p, $familia) => str_contains($modelo, $familia), [4, 20]);
        $uso = $respuesta->usage;
        Log::info('whatsapp-ia', [
            'modelo' => $respuesta->model,
            'entrada' => $uso->inputTokens,
            'cache' => $uso->cacheReadInputTokens,
            'salida' => $uso->outputTokens,
            'usd' => round(($uso->inputTokens * $precio[0] + $uso->outputTokens * $precio[1]) / 1e6, 5),
        ]);

        return $respuesta;
    }

    private function texto($respuesta): ?string
    {
        if ($respuesta->stopReason === 'refusal') {
            return null;
        }
        $texto = collect($respuesta->content)->filter(fn ($b) => $b->type === 'text')->map(fn ($b) => $b->text)->implode("\n");

        return trim($texto) ?: null;
    }

    private function ejecutar(string $herramienta, array $entrada, WhatsappConversacion $conversacion): string
    {
        return match ($herramienta) {
            'buscar_productos' => self::buscarProductos($conversacion->organization_id, (string) ($entrada['texto'] ?? '')),
            'pasar_a_persona' => Persona::avisar($conversacion, (string) ($entrada['motivo'] ?? ''), (string) ($entrada['resumen'] ?? '')),
            default => "Herramienta desconocida: {$herramienta}",
        };
    }

    /** Cada palabra tiene que aparecer en el nombre, el código o la descripción. */
    public static function buscarProductos(int $organizationId, string $texto): string
    {
        $palabras = collect(preg_split('/\s+/', Str::limit(trim($texto), 80, '')))->filter()->take(5);
        if ($palabras->isEmpty()) {
            return 'Indica qué producto buscar.';
        }

        $productos = Product::where('organization_id', $organizationId)->where('activo', true)
            ->where(fn ($q) => $palabras->each(fn ($p) => $q->where(fn ($q) => $q->where('nombre', 'like', "%{$p}%")
                ->orWhere('codigo', 'like', "%{$p}%")->orWhere('descripcion', 'like', "%{$p}%"))))
            ->withSum(['variants' => fn ($q) => $q->where('activo', true)], 'stock_actual')
            ->orderBy('nombre')->limit(8)->get();

        if ($productos->isEmpty()) {
            return "No hay productos que coincidan con \"{$texto}\".";
        }

        return $productos->map(fn (Product $p) => collect([
            $p->nombre,
            $p->codigo ? "código {$p->codigo}" : null,
            '$'.number_format((float) $p->precio_venta, 2).' '.($p->unidad_medida ? "por {$p->unidad_medida}" : ''),
            'existencias: '.rtrim(rtrim(number_format((float) $p->variants_sum_stock_actual, 2, '.', ''), '0'), '.'),
        ])->filter()->implode(' · '))->implode("\n");
    }
}

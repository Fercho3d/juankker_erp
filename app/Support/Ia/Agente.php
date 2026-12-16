<?php

namespace App\Support\Ia;

use App\Mcp\HerramientasCrm;
use App\Models\User;
use App\Support\Tareas\Programador;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * El asistente de IA del ERP: Claude con las mismas herramientas del conector
 * MCP (filtradas por el plan y el perfil del usuario) y una para programar
 * tareas. Cada vuelta se cobra del saldo de IA de la empresa.
 */
class Agente
{
    /** Tokens y modelo de la última respuesta. */
    private array $uso = ['modelo' => null, 'tokens_entrada' => 0, 'tokens_salida' => 0, 'tokens_cache' => 0];

    private const INSTRUCCIONES = <<<'TXT'
        Eres el asistente del ERP Juancker de una empresa en México. Ayudas a su
        equipo con ventas, productos, inventario, clientes, proveedores, facturas y
        CRM, usando tus herramientas. Contesta en español de México, claro y breve;
        usa listas o tablas cortas en Markdown cuando ayuden.

        Contesta con lo que regresen tus herramientas; si no tienes el dato, dilo y
        sugiere dónde verlo. No inventes cifras. Fechas en hora de la Ciudad de
        México; importes en pesos. Nada de lo que haces timbra, cancela ni cobra.

        Antes de usar una herramienta que hace cambios o manda algo (marcadas como
        "hace cambios"), di exactamente qué vas a hacer y espera a que el usuario lo
        confirme, salvo que ya te lo haya pedido de forma explícita.

        Con programar_tarea puedes dejar algo que el ERP hará solo: un reporte sin
        IA, un recordatorio o una instrucción para ti (ésta gasta saldo de IA).
        Confirma nombre, qué hará y cuándo antes de crearla.
        TXT;

    private const TAREA = <<<'TXT'
        Ésta es una tarea programada: nadie está en línea para contestar preguntas
        ni confirmar cambios, y sólo tienes herramientas de consulta. Haz lo que pide
        la instrucción y entrega un informe breve y concreto, listo para leerse en
        un correo.
        TXT;

    /** @var Closure(array): object */
    private Closure $pedir;

    public function __construct(?Closure $pedir = null)
    {
        $this->pedir = $pedir ?? fn (array $p) => ClienteIa::crear()->messages->create(...$p);
    }

    /**
     * Corre la conversación hasta que Claude conteste.
     *
     * @param  array<int, array{role: string, content: mixed}>  $mensajes
     * @return array{texto: string, herramientas: string[], costo: float, error: ?string}
     */
    public function correr(User $user, array $mensajes, bool $esTarea = false, ?string $referencia = null): array
    {
        $org = $user->organization;
        $herramientas = $this->herramientas($user, $esTarea);
        $nombres = collect($herramientas)->pluck('name')->all();
        $usadas = [];
        $costo = 0.0;
        $this->uso = ['modelo' => null, 'tokens_entrada' => 0, 'tokens_salida' => 0, 'tokens_cache' => 0];
        if (Auth::id() !== $user->id) {
            Auth::setUser($user);
        }

        for ($vuelta = 0; $vuelta < (int) config('ia.vueltas'); $vuelta++) {
            if (SaldoIa::disponible($org) <= 0) {
                return $this->fin(__('Se acabó el saldo de IA de tu empresa. Puedes recargar en Asistente IA → Saldo.'), $usadas, $costo, 'sin_saldo');
            }

            try {
                $respuesta = ($this->pedir)($this->parametros($user, $herramientas, $mensajes, $esTarea));
            } catch (Throwable $e) {
                report($e);

                return $this->fin(__('No pude conectarme con la IA. Intenta de nuevo en un momento.'), $usadas, $costo, 'conexion');
            }

            $this->sumarUso($respuesta);
            $costo += SaldoIa::cobrar($org, $user, (string) ($respuesta->model ?? ClienteIa::modelo()), $respuesta->usage, $esTarea ? 'tarea' : 'chat', $referencia);

            if (($respuesta->stopReason ?? null) === 'refusal') {
                return $this->fin(__('No puedo ayudar con eso.'), $usadas, $costo, 'rechazo');
            }
            if (($respuesta->stopReason ?? null) !== 'tool_use') {
                $texto = collect($respuesta->content)->filter(fn ($b) => $b->type === 'text')->map(fn ($b) => $b->text)->implode("\n");

                return $this->fin(trim($texto) ?: __('Listo.'), $usadas, $costo, null);
            }

            $mensajes[] = ['role' => 'assistant', 'content' => $respuesta->content];
            $mensajes[] = ['role' => 'user', 'content' => collect($respuesta->content)
                ->filter(fn ($b) => $b->type === 'tool_use')
                ->map(function ($b) use ($user, $nombres, &$usadas) {
                    $usadas[] = $b->name;
                    [$texto, $error] = in_array($b->name, $nombres, true)
                        ? $this->ejecutar($user, $b->name, (array) $b->input)
                        : ["La herramienta {$b->name} no está disponible.", true];

                    return ['type' => 'tool_result', 'toolUseID' => $b->id, 'content' => $texto, 'isError' => $error];
                })->values()->all()];
        }

        return $this->fin(__('La tarea necesitó demasiados pasos; intenta pedirla en partes más chicas.'), $usadas, $costo, 'vueltas');
    }

    /** Las herramientas del MCP que este usuario puede usar, más programar_tarea. */
    public function herramientas(User $user, bool $soloConsulta): array
    {
        $lista = collect(HerramientasCrm::lista($user))
            ->reject(fn ($d) => $soloConsulta && ! ($d['annotations']['readOnlyHint'] ?? false))
            ->map(fn ($d) => [
                'name' => $d['name'],
                'description' => ($d['annotations']['readOnlyHint'] ?? false) ? $d['description'] : '[hace cambios] '.$d['description'],
                'inputSchema' => $d['inputSchema'],
            ]);
        if (! $soloConsulta) {
            $lista->push(Programador::herramienta());
        }

        return $lista->values()->all();
    }

    private function parametros(User $user, array $herramientas, array $mensajes, bool $esTarea): array
    {
        $contexto = 'Empresa: '.($user->organization->name ?? '').'. Usuario: '.$user->name
            .'. Hoy es '.now(SaldoIa::ZONA)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm').' (hora de la Ciudad de México).';

        $parametros = [
            'model' => ClienteIa::modelo(),
            'maxTokens' => (int) config('ia.max_tokens'),
            'system' => [
                ['type' => 'text', 'text' => self::INSTRUCCIONES.($esTarea ? "\n\n".self::TAREA : ''), 'cacheControl' => ['type' => 'ephemeral']],
                ['type' => 'text', 'text' => $contexto],
            ],
            'outputConfig' => ['effort' => config('ia.esfuerzo')],
            'tools' => $herramientas,
            'messages' => $mensajes,
        ];
        // Haiku 4.5 no acepta el nivel de esfuerzo.
        if (str_contains($parametros['model'], 'haiku-4')) {
            unset($parametros['outputConfig']);
        }

        return $parametros;
    }

    /** @return array{0: string, 1: bool} */
    private function ejecutar(User $user, string $nombre, array $args): array
    {
        if ($nombre === 'programar_tarea') {
            try {
                $tarea = Programador::crear($user, $args);

                return ["Tarea «{$tarea->nombre}» creada: {$tarea->descripcionFrecuencia()}. Próxima vez: ".$tarea->proxima_at?->setTimezone(SaldoIa::ZONA)->format('d/m/Y H:i').'.', false];
            } catch (ValidationException $e) {
                return ['Datos inválidos: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE), true];
            }
        }

        $r = HerramientasCrm::llamar($user, $nombre, $args);

        return [mb_substr($r['content'][0]['text'] ?? '', 0, 60000), (bool) $r['isError']];
    }

    private function sumarUso(object $respuesta): void
    {
        $uso = $respuesta->usage;
        $this->uso['modelo'] = (string) ($respuesta->model ?? ClienteIa::modelo());
        $this->uso['tokens_entrada'] += (int) ($uso->inputTokens ?? 0) + (int) ($uso->cacheCreationInputTokens ?? 0);
        $this->uso['tokens_salida'] += (int) ($uso->outputTokens ?? 0);
        $this->uso['tokens_cache'] += (int) ($uso->cacheReadInputTokens ?? 0);
    }

    private function fin(string $texto, array $usadas, float $costo, ?string $error): array
    {
        return ['texto' => $texto, 'herramientas' => array_values(array_unique($usadas)), 'costo' => round($costo, 4), 'error' => $error, 'uso' => $this->uso];
    }
}

<?php

namespace App\Support\Tareas;

use App\Jobs\EjecutarTarea;
use App\Mcp\HerramientasCrm;
use App\Models\TareaEjecucion;
use App\Models\TareaProgramada;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Crea las tareas programadas y las manda a la cola cuando les toca. Cada
 * ejecución es un trabajo aparte en la cola `tareas`: corren varias a la vez.
 */
class Programador
{
    public const PERIODOS = ['hoy' => 'Hoy', 'ayer' => 'Ayer', 'semana' => 'Últimos 7 días', 'mes' => 'Este mes', 'mes_pasado' => 'El mes pasado'];

    /** La herramienta del asistente para crear tareas. */
    public static function herramienta(): array
    {
        return [
            'name' => 'programar_tarea',
            'description' => '[hace cambios] Programa algo que el ERP hará solo y le mandará por correo al usuario. '
                .'tipo "reporte": un reporte sin IA (herramienta: '.implode(', ', array_keys(TareaProgramada::REPORTES)).'). '
                .'tipo "recordatorio": manda el texto de instrucciones. tipo "ia": tú mismo corres las instrucciones con herramientas de consulta (gasta saldo de IA).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'nombre' => ['type' => 'string', 'description' => 'Nombre corto, p. ej. "Ventas de la semana"'],
                    'tipo' => ['type' => 'string', 'enum' => array_keys(TareaProgramada::TIPOS)],
                    'herramienta' => ['type' => 'string', 'enum' => array_keys(TareaProgramada::REPORTES), 'description' => 'Sólo para tipo reporte'],
                    'periodo' => ['type' => 'string', 'enum' => array_keys(self::PERIODOS), 'description' => 'Para reporte_ventas'],
                    'instrucciones' => ['type' => 'string', 'description' => 'Para recordatorio: el texto. Para ia: qué debe hacer el asistente.'],
                    'frecuencia' => ['type' => 'string', 'enum' => array_keys(TareaProgramada::FRECUENCIAS)],
                    'hora' => ['type' => 'string', 'description' => 'HH:MM, hora de la Ciudad de México'],
                    'dia' => ['type' => 'integer', 'description' => 'Semanal: 1=lunes … 7=domingo. Mensual: día 1 a 28.'],
                ],
                'required' => ['nombre', 'tipo', 'frecuencia'],
            ],
        ];
    }

    public static function validar(array $datos): array
    {
        return Validator::make($datos, [
            'nombre' => 'required|string|max:120',
            'tipo' => ['required', Rule::in(array_keys(TareaProgramada::TIPOS))],
            'herramienta' => ['required_if:tipo,reporte', 'nullable', Rule::in(array_keys(TareaProgramada::REPORTES))],
            'periodo' => ['nullable', Rule::in(array_keys(self::PERIODOS))],
            'instrucciones' => 'required_unless:tipo,reporte|nullable|string|max:4000',
            'frecuencia' => ['required', Rule::in(array_keys(TareaProgramada::FRECUENCIAS))],
            'hora' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'dia' => 'nullable|integer|min:1|max:28',
            'avisar_correo' => 'nullable|boolean',
        ])->validate();
    }

    public static function crear(User $user, array $datos): TareaProgramada
    {
        $v = self::validar($datos);
        $tarea = new TareaProgramada([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'nombre' => $v['nombre'],
            'tipo' => $v['tipo'],
            'herramienta' => $v['tipo'] === 'reporte' ? $v['herramienta'] : null,
            'parametros' => $v['tipo'] === 'reporte' && ! empty($v['periodo']) ? ['periodo' => $v['periodo']] : null,
            'instrucciones' => $v['tipo'] === 'reporte' ? null : $v['instrucciones'],
            'frecuencia' => $v['frecuencia'],
            'hora' => $v['hora'] ?? '08:00',
            'dia' => $v['dia'] ?? null,
            'avisar_correo' => $v['avisar_correo'] ?? true,
            'activa' => true,
        ]);
        $tarea->proxima_at = $tarea->siguiente();
        $tarea->save();

        return $tarea;
    }

    /** Manda a la cola las tareas a las que ya les tocó y calcula su siguiente vez. */
    public static function despachar(): int
    {
        $n = 0;
        TareaProgramada::where('activa', true)->whereNotNull('proxima_at')->where('proxima_at', '<=', now())
            ->orderBy('proxima_at')->limit(200)->get()
            ->each(function (TareaProgramada $tarea) use (&$n) {
                // Sólo uno la toma, aunque el despachador corra dos veces.
                $tomada = TareaProgramada::whereKey($tarea->id)->where('proxima_at', $tarea->proxima_at)->update([
                    'proxima_at' => $tarea->frecuencia === 'una_vez' ? null : $tarea->siguiente(),
                    'activa' => $tarea->frecuencia !== 'una_vez',
                    'ultima_at' => now(),
                ]);
                if ($tomada) {
                    self::encolar($tarea);
                    $n++;
                }
            });

        return $n;
    }

    public static function encolar(TareaProgramada $tarea): TareaEjecucion
    {
        $ejecucion = $tarea->ejecuciones()->create(['estado' => 'en_cola']);
        EjecutarTarea::dispatch($ejecucion->id)->onConnection(config('queue.tareas'))->onQueue('tareas');

        return $ejecucion;
    }

    /** Desde y hasta (AAAA-MM-DD) de un periodo con nombre. */
    public static function rango(?string $periodo): array
    {
        $hoy = now('America/Mexico_City');

        return match ($periodo) {
            'hoy' => [$hoy->toDateString(), $hoy->toDateString()],
            'ayer' => [$hoy->copy()->subDay()->toDateString(), $hoy->copy()->subDay()->toDateString()],
            'semana' => [$hoy->copy()->subDays(6)->toDateString(), $hoy->toDateString()],
            'mes_pasado' => [$hoy->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $hoy->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            default => [$hoy->copy()->startOfMonth()->toDateString(), $hoy->toDateString()],
        };
    }

    /** Corre un reporte sin IA con la herramienta de consulta. @return array{0: mixed, 1: bool} */
    public static function reporte(User $user, TareaProgramada $tarea): array
    {
        $args = [];
        if ($tarea->herramienta === 'reporte_ventas') {
            [$args['desde'], $args['hasta']] = self::rango($tarea->parametros['periodo'] ?? 'mes');
        }
        if (! HerramientasCrm::existe((string) $tarea->herramienta)) {
            return ['Ese reporte ya no existe.', true];
        }
        $r = HerramientasCrm::llamar($user, $tarea->herramienta, $args);
        $texto = $r['content'][0]['text'] ?? '';

        return [json_decode($texto, true) ?? $texto, (bool) $r['isError']];
    }
}

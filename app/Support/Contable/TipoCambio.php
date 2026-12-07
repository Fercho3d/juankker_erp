<?php

namespace App\Support\Contable;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tipo de cambio del dólar que Banco de México publica en el DOF (servicio
 * público de indicadores del SIDOF, sin llave). Se guarda en `tipos_cambio`;
 * el valor de una fecha es el publicado ese día o, si no hubo publicación
 * (fin de semana, día inhábil), el último anterior. Otras monedas: a mano.
 */
class TipoCambio
{
    public const URL = 'https://sidof.segob.gob.mx/dof/sidof/indicadores/158/%s/%s';

    /** Monedas que se pueden traer solas. */
    public const DOF = ['USD'];

    public static function dof(string $moneda, Carbon $fecha): ?float
    {
        if (! in_array($moneda, self::DOF, true)) {
            return null;
        }
        $fecha = $fecha->copy()->startOfDay()->min(now()->startOfDay());
        $buscar = fn () => DB::table('tipos_cambio')->where('moneda', $moneda)->whereBetween('fecha', [$fecha->copy()->subDays(10)->toDateString(), $fecha->toDateString()])
            ->orderByDesc('fecha')->first();
        $guardado = $buscar();
        if ($guardado && $guardado->fecha === $fecha->toDateString()) {
            return (float) $guardado->valor;
        }
        // Una consulta por fecha cada 6 horas: un domingo no tiene publicación y no se insiste
        Cache::remember('tipo-cambio-dof:'.$fecha->toDateString(), now()->addHours(6), function () use ($fecha) {
            self::traer($fecha->copy()->subDays(10), $fecha);

            return true;
        });

        return ($r = $buscar()) ? (float) $r->valor : null;
    }

    /** Baja y guarda lo publicado en el rango. */
    public static function traer(Carbon $desde, Carbon $hasta): int
    {
        try {
            $r = Http::timeout(8)->acceptJson()->get(sprintf(self::URL, $desde->format('d-m-Y'), $hasta->format('d-m-Y')));
            $filas = collect($r->successful() ? ($r->json('ListaIndicadores') ?? []) : [])
                ->filter(fn ($i) => (int) ($i['codTipoIndicador'] ?? 0) === 158 && is_numeric($i['valor'] ?? null))
                ->map(fn ($i) => ['moneda' => 'USD', 'fecha' => Carbon::createFromFormat('d-m-Y', $i['fecha'])->toDateString(),
                    'valor' => (float) $i['valor'], 'created_at' => now(), 'updated_at' => now()])->values()->all();
        } catch (Throwable $e) {
            Log::warning('Tipo de cambio del DOF: '.$e->getMessage());

            return 0;
        }
        DB::table('tipos_cambio')->upsert($filas, ['moneda', 'fecha'], ['valor', 'updated_at']);

        return count($filas);
    }
}

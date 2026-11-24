<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Reparte llamadas en los días y horas de citas (crm.llamadas): martes,
 * miércoles y viernes desde las 11, sin pasar de `por_semana`, sin horas que
 * ya pasaron ni días de `sin_llamadas`.
 */
class AgendaDeLlamadas
{
    /** @var array<string, int> llamadas ya puestas por día (Y-m-d) */
    private array $ocupados = [];

    public function __construct(private CarbonInterface $desde)
    {
    }

    /** El siguiente hueco libre, en orden. */
    public function siguiente(): Carbon
    {
        $dia = Carbon::instance($this->desde)->startOfDay();
        while (true) {
            while ($this->esDiaDeLlamadas($dia) && ($n = $this->ocupados[$dia->toDateString()] ?? 0) < $this->cupoDelDia($dia)) {
                $this->ocupados[$dia->toDateString()] = $n + 1;
                $hora = $this->hora($dia, $n);
                if ($hora->isFuture()) {
                    return $hora;
                }
            }
            $dia->addDay();
        }
    }

    /** Primer día de llamadas en o después de la fecha, a la primera hora. */
    public static function primerDiaDesde(CarbonInterface $fecha): Carbon
    {
        return (new self($fecha))->siguiente();
    }

    /** La n-ésima llamada del día (las horas se repiten si el cupo es mayor). */
    private function hora(CarbonInterface $dia, int $n): Carbon
    {
        $horas = config('crm.llamadas.horas');
        [$h, $m] = explode(':', $horas[$n % count($horas)]);

        return Carbon::instance($dia)->setTime((int) $h, (int) $m);
    }

    private function esDiaDeLlamadas(CarbonInterface $dia): bool
    {
        return in_array($dia->dayOfWeekIso, config('crm.llamadas.dias'), true)
            && ! in_array($dia->format('m-d'), config('crm.llamadas.sin_llamadas', []), true)
            && $dia->gte(today());
    }

    /** 10 a la semana en 3 días: 4, 3 y 3. */
    private function cupoDelDia(CarbonInterface $dia): int
    {
        $dias = config('crm.llamadas.dias');
        $porSemana = (int) config('crm.llamadas.por_semana');
        $posicion = array_search($dia->dayOfWeekIso, $dias, true);

        return intdiv($porSemana, count($dias)) + ($posicion < $porSemana % count($dias) ? 1 : 0);
    }
}

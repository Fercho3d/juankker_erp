<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Algo que el ERP hace solo: un reporte (una herramienta de consulta, sin IA),
 * un recordatorio, o una instrucción para el asistente de IA (gasta saldo).
 * Corre en la cola `tareas`, varias a la vez, y avisa por correo.
 */
class TareaProgramada extends Model
{
    public const ZONA = 'America/Mexico_City';

    public const TIPOS = ['reporte' => 'Reporte (sin IA)', 'recordatorio' => 'Recordatorio', 'ia' => 'Con el asistente de IA'];

    public const FRECUENCIAS = ['una_vez' => 'Una vez', 'cada_hora' => 'Cada hora', 'diaria' => 'Diario', 'semanal' => 'Cada semana', 'mensual' => 'Cada mes'];

    /** Reportes sin IA: herramienta de consulta y sus parámetros por omisión. */
    public const REPORTES = [
        'resumen_del_negocio' => 'Resumen del negocio (ventas, existencias bajas, facturado)',
        'reporte_ventas' => 'Ventas del periodo',
        'existencias_bajas' => 'Productos con existencias bajas',
        'pendientes_de_hoy' => 'Pendientes del CRM',
        'resumen_embudo' => 'Embudo de ventas',
    ];

    protected $table = 'tareas_programadas';

    protected $guarded = ['id'];

    protected $casts = ['parametros' => 'array', 'proxima_at' => 'datetime', 'ultima_at' => 'datetime', 'activa' => 'boolean', 'avisar_correo' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function ejecuciones()
    {
        return $this->hasMany(TareaEjecucion::class, 'tarea_id');
    }

    /** La siguiente vez que toca después de `$desde` (en UTC), o null si ya no vuelve. */
    public function siguiente(?CarbonInterface $desde = null): ?Carbon
    {
        $ahora = Carbon::instance($desde ?? now())->setTimezone(self::ZONA);
        [$h, $m] = array_map('intval', explode(':', $this->hora ?: '08:00') + [1 => 0]);
        $base = $ahora->copy()->setTime($h, $m);

        $proxima = match ($this->frecuencia) {
            'cada_hora' => $ahora->copy()->setTime($ahora->hour, $m)->addHour(),
            'diaria', 'una_vez' => $base->lte($ahora) ? $base->addDay() : $base,
            'semanal' => $this->enSemana($base, $ahora),
            'mensual' => $this->enMes($base, $ahora),
            default => null,
        };

        return $proxima?->utc();
    }

    private function enSemana(Carbon $base, Carbon $ahora): Carbon
    {
        $dia = min(7, max(1, (int) ($this->dia ?: 1)));
        $fecha = $base->copy()->addDays(($dia - $base->dayOfWeekIso + 7) % 7);

        return $fecha->lte($ahora) ? $fecha->addWeek() : $fecha;
    }

    private function enMes(Carbon $base, Carbon $ahora): Carbon
    {
        $dia = min(28, max(1, (int) ($this->dia ?: 1)));
        $fecha = $base->copy()->setDate($base->year, $base->month, $dia);

        return $fecha->lte($ahora) ? $fecha->addMonthNoOverflow() : $fecha;
    }

    public function descripcionFrecuencia(): string
    {
        $dias = [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];

        return match ($this->frecuencia) {
            'una_vez' => __('Una vez'),
            'cada_hora' => __('Cada hora'),
            'diaria' => __('Diario a las :h', ['h' => $this->hora]),
            'semanal' => __('Cada :d a las :h', ['d' => __($dias[$this->dia ?: 1]), 'h' => $this->hora]),
            'mensual' => __('El día :d de cada mes a las :h', ['d' => $this->dia ?: 1, 'h' => $this->hora]),
            default => $this->frecuencia,
        };
    }
}

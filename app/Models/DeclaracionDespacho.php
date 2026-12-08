<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Declaración mensual de ISR e IVA de un contribuyente, ya presentada por el despacho. */
class DeclaracionDespacho extends Model
{
    protected $table = 'declaraciones_despacho';

    protected $fillable = ['organization_id', 'contribuyente_id', 'ejercicio', 'periodo', 'presentada_el', 'operacion', 'isr', 'iva', 'user_id'];

    protected $casts = ['presentada_el' => 'date', 'isr' => 'float', 'iva' => 'float'];

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Vence el 17 del mes siguiente (art. 14 LIVA, 14 y 106 LISR); si cae en
     * sábado o domingo, el lunes (art. 12 CFF). Los días festivos no se corren.
     */
    public static function vence(int $ejercicio, int $periodo): Carbon
    {
        $dia = Carbon::create($ejercicio, $periodo, 1)->addMonthNoOverflow()->day(17);

        return $dia->isWeekend() ? $dia->next(Carbon::MONDAY) : $dia;
    }
}

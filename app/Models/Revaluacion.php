<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Revaluación de saldos en moneda extranjera al cierre de un mes, con su póliza y la reversa del día 1 siguiente. */
class Revaluacion extends Model
{
    protected $table = 'revaluaciones';

    protected $fillable = ['organization_id', 'contribuyente_id', 'ejercicio', 'periodo', 'tipos', 'utilidad', 'perdida', 'poliza_id', 'reversa_id'];

    protected $casts = ['tipos' => 'array', 'utilidad' => 'float', 'perdida' => 'float'];

    public function poliza(): BelongsTo
    {
        return $this->belongsTo(Poliza::class);
    }

    public function reversa(): BelongsTo
    {
        return $this->belongsTo(Poliza::class, 'reversa_id');
    }
}

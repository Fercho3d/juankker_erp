<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Inversión de un contribuyente del despacho que se deduce por depreciación (arts. 31 a 36 LISR). */
class ActivoFijo extends Model
{
    protected $table = 'activos_fijos';

    protected $fillable = ['organization_id', 'contribuyente_id', 'cfdi_contable_id', 'descripcion', 'tipo', 'tasa', 'moi',
        'fecha_adquisicion', 'inicio_uso', 'baja_at'];

    protected $casts = ['tasa' => 'float', 'moi' => 'float', 'fecha_adquisicion' => 'date', 'inicio_uso' => 'date', 'baja_at' => 'date'];

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function cfdi(): BelongsTo
    {
        return $this->belongsTo(CfdiContable::class, 'cfdi_contable_id');
    }
}

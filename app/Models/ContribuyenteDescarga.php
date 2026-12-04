<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una solicitud de descarga masiva al SAT de un contribuyente del despacho. */
class ContribuyenteDescarga extends Model
{
    protected $fillable = ['organization_id', 'contribuyente_id', 'user_id', 'id_solicitud', 'tipo', 'desde', 'hasta',
        'estado', 'total_cfdis', 'paquetes', 'nuevos', 'repetidos', 'mensaje'];

    protected $casts = ['desde' => 'date', 'hasta' => 'date', 'paquetes' => 'array'];

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function nombreEstado(): string
    {
        return __(match ($this->estado) {
            'en_proceso' => 'El SAT la está preparando', 'descargada' => 'Descargada',
            'rechazada' => 'Rechazada por el SAT', default => 'Error',
        });
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cuotas patronales e impuesto sobre nóminas de un mes de un contribuyente del despacho. */
class CuotaPatronal extends Model
{
    protected $table = 'cuotas_patronales';

    protected $fillable = ['organization_id', 'contribuyente_id', 'ejercicio', 'periodo', 'imss', 'rcv', 'infonavit', 'isn_base', 'isn_tasa', 'isn',
        'cuota_obrera', 'credito_infonavit', 'fecha_pago', 'poliza_id', 'poliza_pago_id'];

    protected $casts = ['imss' => 'float', 'rcv' => 'float', 'infonavit' => 'float', 'isn_base' => 'float', 'isn_tasa' => 'float', 'isn' => 'float',
        'cuota_obrera' => 'float', 'credito_infonavit' => 'float', 'fecha_pago' => 'date'];

    public function poliza(): BelongsTo
    {
        return $this->belongsTo(Poliza::class);
    }

    public function polizaPago(): BelongsTo
    {
        return $this->belongsTo(Poliza::class, 'poliza_pago_id');
    }

    /** Lo que se deduce para ISR: las cuotas del patrón y el impuesto sobre nóminas. */
    public function deducible(): float
    {
        return round($this->imss + $this->rcv + $this->infonavit + $this->isn, 2);
    }
}

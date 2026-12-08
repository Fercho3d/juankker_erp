<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** CFDI de un contribuyente del despacho, listo para contabilizar. */
class CfdiContable extends Model
{
    protected $table = 'cfdis_contables';

    protected $fillable = ['organization_id', 'contribuyente_id', 'impuestos', 'uuid', 'direccion', 'tipo_comprobante', 'fecha',
        'rfc_emisor', 'nombre_emisor', 'rfc_receptor', 'nombre_receptor', 'uso_cfdi', 'metodo_pago', 'forma_pago',
        'moneda', 'tipo_cambio', 'subtotal', 'descuento', 'iva_trasladado', 'iva_retenido', 'isr_retenido', 'total',
        'pago', 'relacionados_leidos', 'estado', 'motivo', 'destino_iva', 'poliza_id', 'xml_path', 'estatus_sat', 'estatus_sat_at'];

    /** Estatus en el servicio de consulta del SAT (null = no se ha preguntado). */
    public const VIGENTE = 'vigente';

    public const CANCELADO = 'cancelado';

    public const NO_ENCONTRADO = 'no_encontrado';

    protected $casts = [
        'fecha' => 'date', 'pago' => 'array', 'relacionados_leidos' => 'boolean', 'impuestos' => 'array', 'tipo_cambio' => 'float',
        'subtotal' => 'float', 'descuento' => 'float', 'iva_trasladado' => 'float',
        'iva_retenido' => 'float', 'isr_retenido' => 'float', 'total' => 'float', 'estatus_sat_at' => 'datetime',
    ];

    /** Sin los que el SAT reporta cancelados: no tienen efectos fiscales. */
    public function scopeSinCancelar($q)
    {
        return $q->where(fn ($q) => $q->whereNull('estatus_sat')->orWhere('estatus_sat', '!=', self::CANCELADO));
    }

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function poliza(): BelongsTo
    {
        return $this->belongsTo(Poliza::class);
    }

    /** RFC y nombre de la otra parte: el cliente si la emitió, el proveedor si la recibió. */
    public function rfcTercero(): string
    {
        return $this->direccion === 'emitida' ? $this->rfc_receptor : $this->rfc_emisor;
    }

    public function nombreTercero(): string
    {
        return (string) ($this->direccion === 'emitida' ? $this->nombre_receptor : $this->nombre_emisor) ?: $this->rfcTercero();
    }
}

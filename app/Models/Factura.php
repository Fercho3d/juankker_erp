<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Factura extends Model
{
    protected $fillable = [
        'uuid', 'tipo_factura', 'tipo_comprobante', 'fecha_emision',
        'año', 'mes',
        'rfc_emisor', 'nombre_emisor', 'rfc_receptor', 'nombre_receptor',
        'subtotal', 'descuento', 'iva_trasladado', 'iva_retenido', 'isr_retenido', 'total',
        'moneda', 'tipo_cambio', 'metodo_pago', 'forma_pago', 'uso_cfdi', 'regimen_fiscal_emisor',
        'es_deducible', 'notas', 'xml_path', 'pdf_path', 'user_id',
        // CFDI emitidos desde el ERP
        'organization_id', 'origen', 'client_id', 'sale_id', 'estatus_cfdi', 'serie', 'folio',
        'regimen_fiscal_receptor', 'cp_receptor', 'conceptos', 'sello_sat', 'no_certificado_sat', 'fecha_timbrado',
        'motivo_cancelacion', 'folio_sustitucion', 'cancelada_at',
    ];

    protected $casts = [
        'fecha_emision' => 'date',
        'subtotal' => 'decimal:2',
        'descuento' => 'decimal:2',
        'iva_trasladado' => 'decimal:2',
        'iva_retenido' => 'decimal:2',
        'isr_retenido' => 'decimal:2',
        'total' => 'decimal:2',
        'tipo_cambio' => 'decimal:6',
        'es_deducible' => 'boolean',
        'conceptos' => 'array',
        'fecha_timbrado' => 'datetime',
        'cancelada_at' => 'datetime',
    ];

    /** Motivos de cancelación del SAT (CFDI 4.0). */
    public const MOTIVOS_CANCELACION = [
        '01' => 'Comprobante emitido con errores con relación',
        '02' => 'Comprobante emitido con errores sin relación',
        '03' => 'No se llevó a cabo la operación',
        '04' => 'Operación nominativa relacionada en una factura global',
    ];

    /** CFDI que la empresa timbró desde el ERP. */
    public function scopeEmitidasDe($query, int $organizationId)
    {
        return $query->where('organization_id', $organizationId)->where('origen', 'erp');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Tasas ISR RESICO PF 2024 (mensuales)
    public static function tasaResicoMensual(float $ingresos): float
    {
        return match (true) {
            $ingresos <= 25000 => 0.01,
            $ingresos <= 50000 => 0.011,
            $ingresos <= 83333.33 => 0.015,
            $ingresos <= 208333.33 => 0.02,
            default => 0.025,
        };
    }

    /**
     * Usos de CFDI que no son gasto de la actividad: S01 no tiene efectos fiscales y los D
     * (médicos, colegiaturas, etc.) son deducciones personales que van sólo en la anual.
     */
    public static function noDeducibleEnElMes(?string $usoCfdi): bool
    {
        return $usoCfdi === 'S01' || str_starts_with((string) $usoCfdi, 'D');
    }

    // Nombres de meses en español
    public static function nombreMes(int $mes): string
    {
        return [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ][$mes] ?? '';
    }
}

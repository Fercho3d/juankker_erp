<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lo que un complemento de pago o una nota de crédito le aplica a una factura. */
class DocumentoRelacionado extends Model
{
    protected $table = 'cfdi_documentos_relacionados';

    protected $fillable = ['organization_id', 'contribuyente_id', 'cfdi_contable_id', 'tipo', 'uuid_documento', 'fecha',
        'parcialidad', 'moneda', 'saldo_anterior', 'importe', 'equivalencia', 'tipo_cambio_pago', 'saldo_insoluto'];

    protected $casts = ['fecha' => 'date', 'saldo_anterior' => 'float', 'importe' => 'float', 'equivalencia' => 'float', 'tipo_cambio_pago' => 'float', 'saldo_insoluto' => 'float'];

    public function cfdi(): BelongsTo
    {
        return $this->belongsTo(CfdiContable::class, 'cfdi_contable_id');
    }
}

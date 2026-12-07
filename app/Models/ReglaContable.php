<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Las facturas de este proveedor (o de este uso de CFDI) van a esta cuenta." */
class ReglaContable extends Model
{
    protected $table = 'reglas_contables';

    protected $fillable = ['organization_id', 'contribuyente_id', 'direccion', 'rfc_tercero', 'uso_cfdi', 'cuenta_contable_id', 'centro_costo_id'];

    public function centro(): BelongsTo
    {
        return $this->belongsTo(CentroCosto::class, 'centro_costo_id');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_contable_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PolizaMovimiento extends Model
{
    protected $fillable = ['poliza_id', 'cuenta_contable_id', 'centro_costo_id', 'orden', 'concepto', 'cargo', 'abono', 'uuid', 'rfc', 'movimiento_bancario_id', 'moneda', 'importe_me', 'tipo_cambio'];

    protected $casts = ['cargo' => 'decimal:2', 'abono' => 'decimal:2', 'importe_me' => 'decimal:2', 'tipo_cambio' => 'float'];

    public function poliza(): BelongsTo
    {
        return $this->belongsTo(Poliza::class);
    }

    public function bancario(): BelongsTo
    {
        return $this->belongsTo(MovimientoBancario::class, 'movimiento_bancario_id');
    }

    public function centro(): BelongsTo
    {
        return $this->belongsTo(CentroCosto::class, 'centro_costo_id');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_contable_id');
    }
}

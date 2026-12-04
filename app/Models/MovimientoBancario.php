<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Renglón del estado de cuenta de una cuenta de bancos de un contribuyente del despacho. */
class MovimientoBancario extends Model
{
    protected $table = 'movimientos_bancarios';

    protected $fillable = ['organization_id', 'contribuyente_id', 'cuenta_contable_id', 'fecha', 'descripcion', 'referencia',
        'deposito', 'retiro', 'saldo', 'huella', 'conciliacion', 'user_id'];

    protected $casts = ['fecha' => 'date', 'deposito' => 'decimal:2', 'retiro' => 'decimal:2', 'saldo' => 'decimal:2'];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_contable_id');
    }

    /** Movimientos de póliza ligados (uno o varios que suman el importe). */
    public function movimientos(): HasMany
    {
        return $this->hasMany(PolizaMovimiento::class, 'movimiento_bancario_id');
    }

    /** Positivo si entra dinero, negativo si sale. */
    public function importe(): float
    {
        return round((float) $this->deposito - (float) $this->retiro, 2);
    }
}

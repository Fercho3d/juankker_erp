<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cuenta del catálogo de un contribuyente, ligada al código agrupador del SAT. */
class CuentaContable extends Model
{
    protected $table = 'cuentas_contables';

    protected $fillable = ['organization_id', 'contribuyente_id', 'padre_id', 'codigo', 'nombre', 'codigo_agrupador',
        'naturaleza', 'nivel', 'afectable', 'rol', 'rfc_tercero', 'moneda'];

    protected $casts = ['afectable' => 'boolean', 'nivel' => 'integer'];

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'padre_id');
    }

    public function hijas(): HasMany
    {
        return $this->hasMany(self::class, 'padre_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(PolizaMovimiento::class);
    }

    public function etiqueta(): string
    {
        return $this->codigo.' '.$this->nombre;
    }
}

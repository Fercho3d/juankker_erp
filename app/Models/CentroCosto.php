<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Centro de costo (sucursal, proyecto, área) de un contribuyente: se marca en los movimientos de resultados. */
class CentroCosto extends Model
{
    protected $table = 'centros_costo';

    protected $fillable = ['organization_id', 'contribuyente_id', 'codigo', 'nombre', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function movimientos(): HasMany
    {
        return $this->hasMany(PolizaMovimiento::class);
    }

    public function etiqueta(): string
    {
        return $this->codigo.' '.$this->nombre;
    }
}

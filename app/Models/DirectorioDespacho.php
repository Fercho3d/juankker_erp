<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un despacho contable del directorio público (DENUE). Sin correo ni teléfono a propósito. */
class DirectorioDespacho extends Model
{
    protected $table = 'directorio_despachos';

    protected $guarded = ['id'];

    protected $casts = ['oculto_at' => 'datetime', 'eliminado_at' => 'datetime', 'visto_at' => 'datetime'];

    /**
     * Lo saca del directorio. Eliminar borra nombre, domicilio y ubicación y deja
     * sólo la clave del DENUE, para que `directorio:traer` no lo vuelva a poner.
     */
    public function retirar(bool $eliminar = false): void
    {
        $this->update(['oculto_at' => $this->oculto_at ?? now()] + ($eliminar ? [
            'eliminado_at' => now(), 'nombre' => '(eliminado)', 'direccion' => null, 'cp' => null, 'latitud' => null, 'longitud' => null,
        ] : []));
    }
}

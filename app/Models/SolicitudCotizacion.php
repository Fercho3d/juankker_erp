<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una petición de cotización del sitio (desarrollo a la medida o servidor dedicado). */
class SolicitudCotizacion extends Model
{
    protected $table = 'solicitudes_cotizacion';

    public const TIPOS = ['desarrollo' => 'Desarrollo a la medida', 'servidor' => 'Servidor dedicado'];

    protected $guarded = ['id'];

    protected $casts = ['atendida_at' => 'datetime'];
}

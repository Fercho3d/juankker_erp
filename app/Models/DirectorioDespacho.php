<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un despacho contable del directorio público (DENUE). Sin correo ni teléfono a propósito. */
class DirectorioDespacho extends Model
{
    protected $table = 'directorio_despachos';

    protected $guarded = ['id'];

    protected $casts = ['oculto_at' => 'datetime', 'visto_at' => 'datetime'];
}

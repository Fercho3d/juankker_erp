<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un dispositivo (navegador) con la sesión abierta. Ver `App\Http\Middleware\LimitarDispositivos`. */
class SesionActiva extends Model
{
    protected $table = 'sesiones_activas';

    protected $fillable = ['user_id', 'token', 'ip', 'navegador', 'ultimo_uso'];

    protected $casts = ['ultimo_uso' => 'datetime'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaMensaje extends Model
{
    protected $table = 'ia_mensajes';

    protected $guarded = ['id'];

    protected $casts = ['herramientas' => 'array', 'costo' => 'float'];
}

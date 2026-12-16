<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TareaEjecucion extends Model
{
    protected $table = 'tarea_ejecuciones';

    protected $guarded = ['id'];

    protected $casts = ['empezo_at' => 'datetime', 'termino_at' => 'datetime', 'costo' => 'float'];

    public function tarea()
    {
        return $this->belongsTo(TareaProgramada::class, 'tarea_id');
    }
}

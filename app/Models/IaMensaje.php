<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaMensaje extends Model
{
    protected $table = 'ia_mensajes';

    protected $guarded = ['id'];

    protected $casts = ['herramientas' => 'array', 'costo' => 'float', 'tokens_entrada' => 'integer', 'tokens_salida' => 'integer', 'tokens_cache' => 'integer'];

    public function tokens(): int
    {
        return $this->tokens_entrada + $this->tokens_salida + $this->tokens_cache;
    }
}

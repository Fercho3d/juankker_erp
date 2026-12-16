<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaConversacion extends Model
{
    protected $table = 'ia_conversaciones';

    protected $guarded = ['id'];

    public function mensajes()
    {
        return $this->hasMany(IaMensaje::class, 'conversacion_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

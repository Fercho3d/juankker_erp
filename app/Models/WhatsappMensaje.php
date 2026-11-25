<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappMensaje extends Model
{
    protected $table = 'whatsapp_mensajes';

    protected $fillable = ['whatsapp_conversacion_id', 'rol', 'texto', 'wa_id'];
}

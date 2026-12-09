<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quien pidió el calendario fiscal por correo (sin cuenta del ERP). */
class RecordatorioFiscal extends Model
{
    protected $table = 'recordatorios_fiscales';

    protected $fillable = ['email', 'token_confirmar', 'token_baja', 'confirmado_at', 'baja_at', 'ultimo_envio', 'ip'];

    protected $casts = ['confirmado_at' => 'datetime', 'baja_at' => 'datetime'];

    public function scopeActivos($q)
    {
        return $q->whereNotNull('confirmado_at')->whereNull('baja_at');
    }
}

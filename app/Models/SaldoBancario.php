<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Saldo final de un mes según el estado de cuenta. */
class SaldoBancario extends Model
{
    protected $table = 'saldos_bancarios';

    protected $fillable = ['organization_id', 'contribuyente_id', 'cuenta_contable_id', 'ejercicio', 'periodo', 'saldo'];

    protected $casts = ['saldo' => 'decimal:2'];
}

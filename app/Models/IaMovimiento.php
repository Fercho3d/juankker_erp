<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaMovimiento extends Model
{
    protected $table = 'ia_movimientos';

    protected $guarded = ['id'];

    protected $casts = ['monto' => 'float', 'costo_usd' => 'float', 'tipo_cambio' => 'float'];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

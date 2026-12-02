<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una empresa pide que se active su facturación (alta de su RFC con el PAC). */
class PacSolicitud extends Model
{
    protected $table = 'pac_solicitudes';

    protected $fillable = ['organization_id', 'user_id', 'rfc', 'razon_social', 'correo', 'telefono', 'encargado', 'estado', 'atendida_at',
        'monto', 'stripe_session', 'pagada_at'];

    protected $casts = ['atendida_at' => 'datetime', 'pagada_at' => 'datetime'];

    public function pagada(): bool
    {
        return (bool) $this->pagada_at;
    }

    public function scopePendientes($query)
    {
        return $query->where('estado', 'pendiente');
    }

    /** La solicitud pendiente de la empresa, si tiene. */
    public static function pendienteDe(int $organizationId): ?self
    {
        return static::where('organization_id', $organizationId)->pendientes()->latest('id')->first();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

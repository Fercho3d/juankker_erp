<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Un cliente del despacho (por su correo) que puede ver un contribuyente en el portal, sólo lectura. */
class PortalAcceso extends Model
{
    protected $table = 'portal_accesos';

    protected $fillable = ['organization_id', 'contribuyente_id', 'nombre', 'email', 'invitado_por', 'ultimo_acceso_at'];

    protected $casts = ['ultimo_acceso_at' => 'datetime'];

    public function setEmailAttribute(string $valor): void
    {
        $this->attributes['email'] = Str::lower(trim($valor));
    }

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

<?php

namespace App\Models;

use App\Casts\EnBoveda;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * e.firma de un contribuyente del despacho, para su descarga masiva. El .cer,
 * el .key y la contraseña viven sólo en la base, cifrados con la bóveda.
 */
class ContribuyenteEfirma extends Model
{
    protected $fillable = ['organization_id', 'contribuyente_id', 'rfc', 'nombre', 'cer', 'llave', 'clave', 'vigencia',
        'user_id', 'consentimiento_at', 'consentimiento_ip'];

    protected $hidden = ['cer', 'llave', 'clave'];

    protected $casts = [
        'vigencia' => 'date', 'consentimiento_at' => 'datetime',
        'cer' => EnBoveda::class, 'llave' => EnBoveda::class, 'clave' => EnBoveda::class,
    ];

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vigente(): bool
    {
        return $this->vigencia === null || $this->vigencia->isFuture();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * El despacho (organization_id) recibe las facturas timbradas y las ventas del
 * ERP de su cliente (cliente_organization_id) en un contribuyente. Lo invita el
 * despacho y lo acepta el administrador de la cuenta del cliente con el correo
 * invitado; cualquiera de los dos lo termina.
 */
class VinculoErp extends Model
{
    protected $table = 'vinculos_erp';

    public const DIAS_INVITACION = 7;

    /** Invitaciones por despacho al día (cada una manda un correo). */
    public const INVITACIONES_POR_DIA = 20;

    protected $fillable = ['organization_id', 'contribuyente_id', 'user_id', 'correo', 'token_hash', 'expira_at', 'cliente_organization_id',
        'aceptado_por', 'aceptado_at', 'aceptado_ip', 'estado', 'terminado_at'];

    protected $casts = ['expira_at' => 'datetime', 'aceptado_at' => 'datetime', 'terminado_at' => 'datetime'];

    protected $hidden = ['token_hash'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'cliente_organization_id');
    }

    public function aceptadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aceptado_por');
    }

    public function scopeActivos(Builder $q): Builder
    {
        return $q->where('estado', 'activo');
    }

    /** Pendiente y sin caducar. */
    public function scopeVigentes(Builder $q): Builder
    {
        return $q->where('estado', 'pendiente')->where('expira_at', '>', now());
    }

    /** Crea el token; sólo se guarda su huella. */
    public function nuevoToken(): string
    {
        $token = Str::random(64);
        $this->forceFill(['token_hash' => hash('sha256', $token), 'expira_at' => now()->addDays(self::DIAS_INVITACION)]);

        return $token;
    }

    public static function porToken(string $token): ?self
    {
        return strlen($token) === 64 ? self::vigentes()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    /** La organización del ERP que alimenta a este contribuyente desde otra cuenta. */
    public static function clienteDe(int $contribuyenteId): ?int
    {
        return self::activos()->where('contribuyente_id', $contribuyenteId)->value('cliente_organization_id');
    }

    public function terminar(): void
    {
        $this->update(['estado' => 'terminado', 'terminado_at' => now(), 'token_hash' => null]);
    }
}

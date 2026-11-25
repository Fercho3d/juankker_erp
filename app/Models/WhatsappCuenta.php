<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class WhatsappCuenta extends Model
{
    protected $table = 'whatsapp_cuentas';

    protected $fillable = [
        'organization_id', 'nombre_negocio', 'info_negocio', 'phone_number_id',
        'token', 'app_secret', 'aviso_email', 'pausa_minutos', 'activo',
    ];

    protected $hidden = ['token', 'app_secret'];

    protected $casts = [
        'token' => 'encrypted',
        'app_secret' => 'encrypted',
        'activo' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $cuenta) => $cuenta->verify_token ??= Str::random(40));
    }

    /** La cuenta de la empresa; nace apagada, con el nombre de la empresa. */
    public static function deOrganizacion(Organization $organizacion): self
    {
        return static::firstOrCreate(
            ['organization_id' => $organizacion->id],
            ['nombre_negocio' => $organizacion->name ?? 'Mi negocio'],
        );
    }

    /** Lista para recibir y contestar mensajes reales de WhatsApp. */
    public function conectada(): bool
    {
        return $this->activo && $this->phone_number_id && $this->token && $this->app_secret;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function conversaciones(): HasMany
    {
        return $this->hasMany(WhatsappConversacion::class);
    }
}

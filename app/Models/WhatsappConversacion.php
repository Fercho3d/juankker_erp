<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappConversacion extends Model
{
    /** Las conversaciones del simulador de la pantalla llevan este prefijo en vez de un teléfono. */
    public const PRUEBA = 'prueba:';

    protected $table = 'whatsapp_conversaciones';

    protected $fillable = ['organization_id', 'whatsapp_cuenta_id', 'telefono', 'nombre', 'humano_hasta', 'lead_id'];

    protected $casts = ['humano_hasta' => 'datetime'];

    public function esPrueba(): bool
    {
        return str_starts_with($this->telefono, self::PRUEBA);
    }

    /** Ya la atiende una persona: el asistente no contesta hasta que pase la pausa. */
    public function conPersona(): bool
    {
        return $this->humano_hasta?->isFuture() ?? false;
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(WhatsappCuenta::class, 'whatsapp_cuenta_id');
    }

    public function mensajes(): HasMany
    {
        return $this->hasMany(WhatsappMensaje::class);
    }
}

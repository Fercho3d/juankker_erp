<?php

namespace App\Models;

use App\Casts\EnBoveda;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * e.firma de un usuario para la descarga masiva del SAT. El .cer, el .key y su
 * contraseña viven sólo en la base, cifrados con la bóveda (App\Support\Boveda);
 * nunca en disco ni con APP_KEY.
 */
class SatCredencial extends Model
{
    protected $table = 'sat_credenciales';

    protected $fillable = [
        'user_id', 'rfc', 'nombre', 'cer', 'llave', 'key_password_encrypted', 'vigencia',
        'consentimiento_at', 'consentimiento_ip',
    ];

    protected $hidden = ['cer', 'llave', 'key_password_encrypted'];

    protected $casts = [
        'vigencia' => 'date',
        'consentimiento_at' => 'datetime',
        'cer' => EnBoveda::class,
        'llave' => EnBoveda::class,
        'key_password_encrypted' => EnBoveda::class,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getPassword(): string
    {
        return (string) $this->key_password_encrypted;
    }

    public function getCerContents(): string
    {
        return (string) $this->cer;
    }

    public function getKeyContents(): string
    {
        return (string) $this->llave;
    }

    public function estaVigente(): bool
    {
        return $this->vigencia === null || $this->vigencia->isFuture();
    }
}

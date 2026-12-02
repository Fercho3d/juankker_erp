<?php

namespace App\Models;

use App\Casts\EnBoveda;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cuenta de una empresa con el PAC. La habilita el superadmin cuando ya dio de
 * alta el RFC con el proveedor; el plan sólo da acceso al módulo.
 */
class PacCuenta extends Model
{
    protected $table = 'pac_cuentas';

    public const PROVEEDORES = ['dinvbox' => 'Dinvbox'];

    public const AMBIENTES = ['pruebas', 'produccion'];

    public const MODOS = ['txt', 'xml'];

    protected $fillable = [
        'organization_id', 'proveedor', 'ambiente', 'modo', 'rfc', 'razon_social', 'regimen_fiscal', 'codigo_postal',
        'serie', 'folio_siguiente', 'usuario', 'secreto', 'csd_cer', 'csd_key', 'csd_password', 'csd_no_certificado',
        'csd_vigencia', 'timbres_contratados', 'timbres_usados', 'vigencia_hasta', 'activo', 'alta_at',
    ];

    protected $hidden = ['usuario', 'secreto', 'csd_cer', 'csd_key', 'csd_password'];

    protected $casts = [
        'usuario' => EnBoveda::class,
        'secreto' => EnBoveda::class,
        'csd_cer' => EnBoveda::class,
        'csd_key' => EnBoveda::class,
        'csd_password' => EnBoveda::class,
        'csd_vigencia' => 'date',
        'vigencia_hasta' => 'date',
        'alerta_80_at' => 'datetime',
        'alerta_95_at' => 'datetime',
        'alta_at' => 'datetime',
        'activo' => 'boolean',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function timbresRestantes(): int
    {
        return max(0, $this->timbres_contratados - $this->timbres_usados);
    }

    public function porcentajeUsado(): float
    {
        return $this->timbres_contratados > 0 ? round($this->timbres_usados * 100 / $this->timbres_contratados, 1) : 100.0;
    }

    /** Por qué no puede cancelar (o null si puede): basta con la cuenta activa. */
    public function bloqueoParaCancelar(): ?string
    {
        return $this->activo ? null : __('Timbrado no habilitado, contacta a soporte.');
    }

    /** Por qué no puede timbrar ahora mismo, o null si puede. */
    public function bloqueoParaTimbrar(): ?string
    {
        return $this->bloqueoParaCancelar()
            ?? ($this->vigencia_hasta?->endOfDay()->isPast() ? __('Tu paquete de timbres venció el :fecha. Contacta a soporte para renovarlo.', ['fecha' => $this->vigencia_hasta->format('d/m/Y')]) : null)
            ?? ($this->timbresRestantes() <= 0 ? __('Se agotaron tus timbres. Contacta a soporte para contratar más.') : null);
    }

    /** Lo que se muestra cuando la empresa no tiene cuenta con el PAC. */
    public static function bloqueoSinCuenta(): string
    {
        return __('Timbrado no habilitado, contacta a soporte.');
    }
}

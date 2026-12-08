<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un RFC al que el despacho (la organización) le lleva la contabilidad. */
class Contribuyente extends Model
{
    protected $table = 'contribuyentes';

    protected $fillable = ['organization_id', 'rfc', 'razon_social', 'regimen_fiscal', 'giro', 'parametros_fiscales', 'destinos_iva', 'activo', 'operacion_erp'];

    protected $casts = ['activo' => 'boolean', 'operacion_erp' => 'boolean', 'parametros_fiscales' => 'array', 'destinos_iva' => 'array'];

    public function scopeDeOrganizacion(Builder $q, int $orgId): Builder
    {
        return $q->where('organization_id', $orgId);
    }

    public function cuentas(): HasMany
    {
        return $this->hasMany(CuentaContable::class);
    }

    public function cfdis(): HasMany
    {
        return $this->hasMany(CfdiContable::class);
    }

    public function polizas(): HasMany
    {
        return $this->hasMany(Poliza::class);
    }

    public function centros(): HasMany
    {
        return $this->hasMany(CentroCosto::class)->orderBy('codigo');
    }

    public function reglas(): HasMany
    {
        return $this->hasMany(ReglaContable::class);
    }

    /** Persona moral: RFC de 12 caracteres. */
    public function esMoral(): bool
    {
        return strlen($this->rfc) === 12;
    }

    public function efirma(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ContribuyenteEfirma::class);
    }

    public function descargas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ContribuyenteDescarga::class);
    }

    public function movimientosBancarios(): HasMany
    {
        return $this->hasMany(MovimientoBancario::class);
    }
}

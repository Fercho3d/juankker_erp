<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poliza extends Model
{
    public const TIPOS = ['I' => 'Ingresos', 'E' => 'Egresos', 'D' => 'Diario'];

    protected $fillable = ['organization_id', 'contribuyente_id', 'tipo', 'numero', 'fecha', 'ejercicio', 'periodo', 'concepto', 'origen'];

    protected $casts = ['fecha' => 'date'];

    public function contribuyente(): BelongsTo
    {
        return $this->belongsTo(Contribuyente::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(PolizaMovimiento::class)->orderBy('orden');
    }

    public function cfdis(): HasMany
    {
        return $this->hasMany(CfdiContable::class);
    }

    public function nombreTipo(): string
    {
        return __(self::TIPOS[$this->tipo] ?? $this->tipo);
    }

    /** Siguiente folio del tipo en el periodo. */
    public static function siguienteNumero(int $contribuyenteId, int $ejercicio, int $periodo, string $tipo): int
    {
        return (int) self::where(compact('ejercicio', 'periodo', 'tipo') + ['contribuyente_id' => $contribuyenteId])->max('numero') + 1;
    }
}

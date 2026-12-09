<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Plan extends Model
{
    /** El anual cuesta 11 mensualidades: un mes gratis, además del descuento de lanzamiento. */
    public const MESES_ANUAL = 11;

    use SoftDeletes;

    protected $fillable = [
        'key', 'name', 'tagline', 'price', 'precio_anual', 'precio_regular', 'precio_anual_regular', 'solo_anual',
        'max_users', 'max_branches', 'max_products', 'max_rfc', 'max_storage_gb',
        'modules', 'features', 'orden', 'destacado', 'activo', 'visible',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'precio_anual' => 'decimal:2',
        'precio_regular' => 'decimal:2',
        'precio_anual_regular' => 'decimal:2',
        'modules' => 'array',
        'features' => 'array',
        'solo_anual' => 'boolean',
        'destacado' => 'boolean',
        'activo' => 'boolean',
        'visible' => 'boolean',
    ];

    /** Ciclos en que se puede contratar: los planes `solo_anual` no ofrecen el mensual. */
    public function ciclos(): array
    {
        return $this->solo_anual ? ['anual'] : ['mensual', 'anual'];
    }

    /** Último día de la oferta de lanzamiento (fin del día, hora de México), o null si no hay. */
    public static function ofertaHasta(): ?Carbon
    {
        $hasta = config('planes.oferta_hasta');

        return $hasta ? Carbon::parse($hasta, 'America/Mexico_City')->endOfDay() : null;
    }

    public static function ofertaVigente(): bool
    {
        return (bool) self::ofertaHasta()?->isFuture();
    }

    /** "31 de diciembre de 2026" / "December 31, 2026". */
    public static function ofertaHastaTexto(): string
    {
        return (string) self::ofertaHasta()?->locale(app()->getLocale())->isoFormat('LL');
    }

    /**
     * Le toca el precio de lanzamiento: la oferta sigue vigente o la empresa se
     * registró a más tardar el último día (aunque contrate después, p. ej. al
     * terminar su prueba).
     */
    public static function precioDeLanzamientoPara(?Organization $org = null): bool
    {
        $hasta = self::ofertaHasta();

        return $hasta && ($hasta->isFuture() || ($org?->created_at && $org->created_at->lte($hasta)));
    }

    /** Este plan tiene precio de lanzamiento y le toca (ver `precioDeLanzamientoPara`). */
    public function enOferta(?Organization $org = null): bool
    {
        return (float) $this->precio_regular > (float) $this->price && self::precioDeLanzamientoPara($org);
    }

    public function precioMensualRegular(): float
    {
        return (float) ($this->precio_regular ?: $this->price);
    }

    public function precioAnualRegular(): float
    {
        return (float) ($this->precio_anual_regular ?: ($this->precio_regular ? round($this->precio_regular * self::MESES_ANUAL) : $this->precioAnualBase()));
    }

    /** Lo que se cobra hoy al mes: el de lanzamiento durante la oferta, el regular después. */
    public function precioMensual(?Organization $org = null): float
    {
        return $this->enOferta($org) || ! $this->precio_regular ? (float) $this->price : $this->precioMensualRegular();
    }

    /** Lo que se cobra hoy al año (un mes gratis si no tiene precio anual propio). */
    public function precioAnual(?Organization $org = null): float
    {
        return $this->enOferta($org) || ! $this->precio_regular ? $this->precioAnualBase() : $this->precioAnualRegular();
    }

    private function precioAnualBase(): float
    {
        return (float) ($this->precio_anual ?: round($this->price * self::MESES_ANUAL));
    }

    /** % de descuento de la oferta sobre el precio regular, redondeado hacia abajo. */
    public function descuento(?Organization $org = null): int
    {
        return $this->enOferta($org) ? (int) floor((1 - (float) $this->price / $this->precioMensualRegular()) * 100) : 0;
    }

    /** El plan gratis se ofrece (se apaga desactivándolo en /superadmin/planes). */
    public static function gratisDisponible(): bool
    {
        return self::where('key', 'gratis')->where('activo', true)->exists();
    }

    /** Este plan se puede probar 14 días gratis (sólo el más chico). */
    public function conPrueba(): bool
    {
        return $this->key === Organization::PLAN_PRUEBA;
    }

    /** Registro: el de prueba entra directo; los demás se registran y pasan a pagar. */
    public function urlRegistro(): string
    {
        return $this->conPrueba() ? route('register') : route('register', ['plan' => $this->key]);
    }

    public function isFree(): bool
    {
        return $this->key === 'gratis' || (float) $this->price == 0.0;
    }
}

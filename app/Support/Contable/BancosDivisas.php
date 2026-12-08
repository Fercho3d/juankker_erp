<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\PolizaMovimiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas de banco en moneda extranjera. La contabilidad sigue en pesos
 * (cargo y abono); cada movimiento de la cuenta lleva además su importe en
 * divisas (`importe_me`, siempre positivo, del mismo lado que el cargo o el
 * abono) y el tipo de cambio. Con eso se sabe el saldo en divisas, se concilia
 * contra el estado de cuenta en esa moneda y se revalúa al cierre del mes.
 * Las pólizas de revaluación sólo mueven pesos.
 */
class BancosDivisas
{
    /** Monedas que se ofrecen (ISO 4217); el dólar es el único que se trae del DOF. */
    public const MONEDAS = ['USD', 'EUR', 'CAD', 'GBP', 'JPY', 'CHF', 'CNY'];

    public function __construct(private Contribuyente $c) {}

    public static function enDivisas(?CuentaContable $cuenta): bool
    {
        return $cuenta !== null && $cuenta->moneda !== null && $cuenta->moneda !== 'MXN';
    }

    /**
     * Importe de un movimiento con signo (positivo = entra) en la moneda de la
     * cuenta: pesos si la cuenta es nacional; null si es en divisas y el
     * movimiento no trae su importe en divisas.
     */
    public static function importe(object $m, CuentaContable $cuenta): ?float
    {
        $neto = (float) $m->cargo - (float) $m->abono;
        if (! self::enDivisas($cuenta)) {
            return $neto;
        }
        if ($m->importe_me === null) {
            return null;
        }

        return ($neto >= 0 ? 1 : -1) * (float) $m->importe_me;
    }

    /** La cuenta de bancos de esa moneda, si hay exactamente una. */
    public function cuentaDe(?string $moneda): ?CuentaContable
    {
        if (! $moneda || in_array($moneda, ['MXN', 'XXX'], true)) {
            return null;
        }
        $cuentas = (new ConciliacionBancaria($this->c))->cuentas()->where('moneda', $moneda);

        return $cuentas->count() === 1 ? $cuentas->first() : null;
    }

    /** @return list<CuentaContable> */
    public function cuentas(): array
    {
        return (new ConciliacionBancaria($this->c))->cuentas()->filter(fn ($x) => self::enDivisas($x))->values()->all();
    }

    /**
     * Saldos al cierre del periodo: en divisas y en pesos (con signo de cargo).
     * $sinPoliza deja fuera una póliza (la revaluación que se va a rehacer).
     *
     * @return array{divisas: float, pesos: float, sin_divisas: int}
     */
    public function saldos(CuentaContable $cuenta, int $ejercicio, int $periodo, ?int $sinPoliza = null): array
    {
        $r = DB::table('poliza_movimientos as m')->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->where('p.contribuyente_id', $this->c->id)->where('m.cuenta_contable_id', $cuenta->id)
            ->where(fn ($q) => $q->where('p.ejercicio', '<', $ejercicio)->orWhere(fn ($q) => $q->where('p.ejercicio', $ejercicio)->where('p.periodo', '<=', $periodo)))
            ->when($sinPoliza, fn ($q) => $q->where('p.id', '!=', $sinPoliza))
            ->selectRaw('SUM(m.cargo - m.abono) pesos,
                SUM(CASE WHEN m.importe_me IS NULL THEN 0 WHEN m.cargo >= m.abono THEN m.importe_me ELSE -m.importe_me END) divisas,
                SUM(CASE WHEN m.importe_me IS NULL AND p.origen <> ? AND (m.cargo <> 0 OR m.abono <> 0) THEN 1 ELSE 0 END) sin_divisas', [RevaluacionCambiaria::ORIGEN])
            ->first();

        return ['divisas' => round((float) $r->divisas, 2), 'pesos' => round((float) $r->pesos, 2), 'sin_divisas' => (int) $r->sin_divisas];
    }

    /** Movimientos de la cuenta que no traen su importe en divisas (sin las revaluaciones). */
    public function sinDivisas(CuentaContable $cuenta)
    {
        return PolizaMovimiento::query()->join('polizas as p', 'p.id', '=', 'poliza_movimientos.poliza_id')
            ->where('p.contribuyente_id', $this->c->id)->where('poliza_movimientos.cuenta_contable_id', $cuenta->id)
            ->whereNull('poliza_movimientos.importe_me')->where('p.origen', '!=', RevaluacionCambiaria::ORIGEN)
            ->where(fn ($q) => $q->where('poliza_movimientos.cargo', '!=', 0)->orWhere('poliza_movimientos.abono', '!=', 0))
            ->select('poliza_movimientos.*', 'p.fecha as fecha_poliza', 'p.tipo as tipo_poliza', 'p.numero as numero_poliza', 'p.concepto as concepto_poliza')
            ->orderBy('p.fecha');
    }

    /**
     * Cambia la moneda de la cuenta. Si tiene saldo de apertura, su importe en
     * divisas es obligatorio (el saldo en pesos ya está en la apertura).
     */
    public function marcar(CuentaContable $cuenta, ?string $moneda, ?float $saldoInicial): void
    {
        $moneda = $moneda === 'MXN' ? null : $moneda;
        $apertura = PolizaMovimiento::whereHas('poliza', fn ($p) => $p->where('contribuyente_id', $this->c->id)->where('origen', 'apertura'))
            ->where('cuenta_contable_id', $cuenta->id)->get();
        if ($moneda && $apertura->isNotEmpty() && $saldoInicial === null) {
            throw ValidationException::withMessages(['moneda' => __('La cuenta tiene saldo inicial: escribe cuánto era en :m.', ['m' => $moneda])]);
        }
        DB::transaction(function () use ($cuenta, $moneda, $saldoInicial, $apertura) {
            $cuenta->update(['moneda' => $moneda]);
            foreach ($apertura as $i => $m) {
                $pesos = abs((float) $m->cargo - (float) $m->abono);
                $me = $moneda && $i === 0 ? abs((float) $saldoInicial) : ($moneda ? 0 : null);
                $m->update(['moneda' => $moneda, 'importe_me' => $me, 'tipo_cambio' => $moneda && $me > 0 ? round($pesos / $me, 6) : null]);
            }
        });
    }

    /** Captura el importe en divisas de un movimiento que no lo trae (póliza manual o importada). */
    public function capturar(CuentaContable $cuenta, PolizaMovimiento $m, float $importe): void
    {
        $pesos = abs((float) $m->cargo - (float) $m->abono);
        if ($importe <= 0 || $pesos <= 0) {
            throw ValidationException::withMessages(['divisas' => __('Escribe el importe en :m (mayor que cero).', ['m' => $cuenta->moneda])]);
        }
        $m->update(['moneda' => $cuenta->moneda, 'importe_me' => round($importe, 2), 'tipo_cambio' => round($pesos / $importe, 6)]);
    }
}

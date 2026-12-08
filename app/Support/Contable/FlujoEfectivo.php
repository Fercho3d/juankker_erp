<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use Illuminate\Support\Facades\DB;

/**
 * Flujo de efectivo de un contribuyente por mes (método directo, de las
 * pólizas): cada póliza que mueve caja o bancos (agrupador 101 y 102) reparte
 * ese dinero según sus contrapartidas. El IVA y las retenciones de la póliza
 * van con su contrapartida principal (un gasto con IVA es todo "gastos").
 * Traspasos entre bancos se anulan solos. Apertura, cierre y traspaso de
 * resultados no son dinero.
 */
class FlujoEfectivo
{
    /** Rubro => [nombre, sección]. El orden es el de presentación. */
    public const RUBROS = [
        'cobros' => ['Cobros de clientes y ventas', 'operacion'],
        'pagos' => ['Pagos a proveedores y gastos', 'operacion'],
        'nomina' => ['Nómina', 'operacion'],
        'impuestos' => ['Impuestos y cuotas', 'operacion'],
        'inversion' => ['Compra y venta de activos', 'inversion'],
        'financiamiento' => ['Préstamos, socios e intereses', 'financiamiento'],
        'otros' => ['Otros', 'operacion'],
        // La revaluación de bancos en divisas cambia los pesos sin que se mueva dinero (NIF B-2)
        'cambiario' => ['Efecto del tipo de cambio en bancos en divisas', 'cambiario'],
    ];

    /** Agrupador (prefijo) → rubro; gana el prefijo más largo. */
    private const POR_AGRUPADOR = [
        '105' => 'cobros', '106' => 'cobros', '4' => 'cobros',
        '201' => 'pagos', '120' => 'pagos', '115' => 'pagos', '5' => 'pagos', '6' => 'pagos',
        '210' => 'nomina',
        '211' => 'impuestos', '213' => 'impuestos', '113' => 'impuestos',
        '15' => 'inversion', '16' => 'inversion', '17' => 'inversion', '18' => 'inversion',
        '2' => 'financiamiento', '3' => 'financiamiento', '7' => 'financiamiento', '103' => 'financiamiento', '107' => 'financiamiento',
    ];

    /** IVA (acreditable, trasladado, pendiente) y retenciones: siguen a la contrapartida principal. */
    private const ACOMPANAN = ['118', '119', '208', '209', '216'];

    private const NO_ES_DINERO = ['apertura', 'cierre', 'traspaso'];

    private array $agrupadores = [];

    public function __construct(private Contribuyente $c) {}

    /**
     * @return array{meses: array<int, array{rubros: array<string, float>, flujo: float, inicial: float, final: float}>, total: array<string, float>, inicial: float, final: float}
     */
    public function delEjercicio(int $ejercicio, int $hasta): array
    {
        $hasta = min(max($hasta, 1), 12);
        $this->cargarAgrupadores();
        $caja = array_keys(array_filter($this->agrupadores, fn ($a) => self::esCaja($a)));
        $inicial = $this->saldoInicial($ejercicio, $caja);

        $movs = DB::table('poliza_movimientos as m')->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->where('p.contribuyente_id', $this->c->id)->where('p.ejercicio', $ejercicio)->whereBetween('p.periodo', [1, $hasta])
            ->whereNotIn('p.origen', self::NO_ES_DINERO)
            ->whereExists(fn ($q) => $q->from('poliza_movimientos as b')->whereColumn('b.poliza_id', 'p.id')->whereIn('b.cuenta_contable_id', $caja ?: [0]))
            ->orderBy('p.id')->get(['m.poliza_id', 'm.cuenta_contable_id', 'm.cargo', 'm.abono', 'p.periodo', 'p.origen']);

        $vacio = array_fill_keys(array_keys(self::RUBROS), 0.0);
        $meses = array_fill(1, $hasta, $vacio);
        foreach ($movs->groupBy('poliza_id') as $lineas) {
            $p = $lineas->first();
            foreach ($this->repartir($lineas, $p->origen) as $rubro => $monto) {
                $meses[(int) $p->periodo][$rubro] += $monto;
            }
        }

        $saldo = $inicial;
        $total = $vacio;
        $resultado = [];
        foreach ($meses as $mes => $rubros) {
            $rubros = array_map(fn ($v) => round($v, 2), $rubros);
            $flujo = round(array_sum($rubros), 2);
            $resultado[$mes] = ['rubros' => $rubros, 'flujo' => $flujo, 'inicial' => round($saldo, 2), 'final' => round($saldo + $flujo, 2)];
            $saldo += $flujo;
            foreach ($rubros as $k => $v) {
                $total[$k] += $v;
            }
        }

        return ['meses' => $resultado, 'total' => array_map(fn ($v) => round($v, 2), $total), 'inicial' => round($inicial, 2), 'final' => round($saldo, 2)];
    }

    /**
     * El dinero de una póliza (cargos − abonos a caja y bancos) repartido entre
     * sus contrapartidas, en proporción a lo que cada una explica.
     *
     * @return array<string, float>
     */
    private function repartir($lineas, string $origen): array
    {
        $dinero = 0.0;
        $porRubro = [];
        $acompanan = 0.0;
        foreach ($lineas as $l) {
            $agr = $this->agrupadores[$l->cuenta_contable_id] ?? '';
            $neto = (float) $l->cargo - (float) $l->abono;
            if (self::esCaja($agr)) {
                $dinero += $neto;

                continue;
            }
            // lo que explica el dinero va del lado contrario: un abono a clientes es un cobro
            if (self::prefijo($agr, self::ACOMPANAN)) {
                $acompanan += -$neto;

                continue;
            }
            $rubro = match ($origen) {
                PolizaNomina::ORIGEN => 'nomina',
                PolizaCuotas::ORIGEN => 'impuestos',
                RevaluacionCambiaria::ORIGEN => 'cambiario',
                default => $this->rubro($agr),
            };
            $porRubro[$rubro] = ($porRubro[$rubro] ?? 0) - $neto;
        }
        if (abs($dinero) < 0.005) {
            return [];
        }
        if (! $porRubro) {
            return [$origen === PolizaNomina::ORIGEN ? 'nomina' : 'impuestos' => $dinero]; // sólo IVA o retenciones: un pago de impuestos
        }
        // El IVA y las retenciones se suman a la contrapartida principal; luego se ajusta al dinero real
        arsort($porRubro);
        $principal = abs(reset($porRubro)) >= abs(end($porRubro)) ? array_key_first($porRubro) : array_key_last($porRubro);
        $porRubro[$principal] += $acompanan;
        $suma = array_sum($porRubro);
        if (abs($suma) < 0.005) {
            return [$principal => $dinero];
        }

        return array_map(fn ($v) => $v / $suma * $dinero, $porRubro);
    }

    private function rubro(string $agrupador): string
    {
        $mejor = null;
        foreach (self::POR_AGRUPADOR as $prefijo => $rubro) {
            if (str_starts_with($agrupador, (string) $prefijo) && ($mejor === null || strlen((string) $prefijo) > strlen((string) $mejor))) {
                $mejor = $prefijo;
            }
        }

        return $mejor === null ? 'otros' : self::POR_AGRUPADOR[$mejor];
    }

    /** Saldo de caja y bancos al 1 de enero: todo lo de ejercicios anteriores más la apertura del año. */
    private function saldoInicial(int $ejercicio, array $caja): float
    {
        if (! $caja) {
            return 0.0;
        }

        return (float) DB::table('poliza_movimientos as m')->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->where('p.contribuyente_id', $this->c->id)->whereIn('m.cuenta_contable_id', $caja)
            ->where(fn ($w) => $w->where('p.ejercicio', '<', $ejercicio)->orWhere(fn ($a) => $a->where('p.ejercicio', $ejercicio)->where('p.origen', 'apertura')))
            ->sum(DB::raw('m.cargo - m.abono'));
    }

    /** Agrupador de cada cuenta: el suyo o el de la cuenta de arriba más cercana que lo tenga. */
    private function cargarAgrupadores(): void
    {
        $cuentas = $this->c->cuentas()->get(['id', 'padre_id', 'codigo_agrupador'])->keyBy('id');
        foreach ($cuentas as $id => $cuenta) {
            $c = $cuenta;
            while ($c && ! $c->codigo_agrupador && $c->padre_id) {
                $c = $cuentas[$c->padre_id] ?? null;
            }
            $this->agrupadores[$id] = (string) ($c->codigo_agrupador ?? '');
        }
    }

    private static function esCaja(string $agrupador): bool
    {
        return self::prefijo($agrupador, ['101', '102']);
    }

    private static function prefijo(string $agrupador, array $prefijos): bool
    {
        foreach ($prefijos as $p) {
            if ($agrupador === $p || str_starts_with($agrupador, $p.'.')) {
                return true;
            }
        }

        return false;
    }
}

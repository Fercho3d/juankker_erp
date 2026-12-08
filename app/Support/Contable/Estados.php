<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\CuentaContable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Estados financieros y auxiliares de un contribuyente. Las cuentas se agrupan
 * por el primer dígito del código agrupador (o del código si no tiene):
 * 1 activo, 2 pasivo, 3 capital, 4 ingresos, 5 costos, 6 gastos, 7 resultado
 * integral de financiamiento y otros. También el libro diario y el mayor.
 */
class Estados
{
    /** Secciones: grupo => [nombre, signo de presentación] (+1: abonos − cargos). Ojo: PHP vuelve enteras las llaves. */
    public const RESULTADOS = [
        '4' => ['Ingresos', 1], '5' => ['Costos', -1], '6' => ['Gastos', -1], '7' => ['Resultado integral de financiamiento y otros', 1],
    ];

    public const BALANCE = ['1' => 'Activo', '2' => 'Pasivo', '3' => 'Capital contable'];

    private ?Collection $cuentas = null;

    public function __construct(private Contribuyente $c) {}

    public static function grupo(CuentaContable $cuenta): string
    {
        return (string) (($cuenta->codigo_agrupador ?: $cuenta->codigo)[0] ?? '');
    }

    /**
     * Estado de resultados de los periodos desde..hasta del ejercicio. Acumulado
     * (desde enero) incluye la apertura, por si el año empezó a llevarse a medias.
     *
     * @return array{secciones: array<string, array{nombre: string, cuentas: Collection, total: float}>, bruta: float, operacion: float, neta: float}
     */
    public function resultados(int $ejercicio, int $desde, int $hasta): array
    {
        $netos = $this->netos($ejercicio, $desde, $hasta)->groupBy('m.cuenta_contable_id')
            ->selectRaw('m.cuenta_contable_id id, SUM(m.abono - m.cargo) neto')->pluck('neto', 'id');

        return $this->armarResultados($netos);
    }

    /**
     * Estado de resultados con una columna por centro de costo (los que tienen
     * movimientos en el rango, más "sin centro") y el total.
     *
     * @return array{columnas: array<string, string>, secciones: array, bruta: array, operacion: array, neta: array}
     */
    public function resultadosPorCentro(int $ejercicio, int $desde, int $hasta): array
    {
        $filas = $this->netos($ejercicio, $desde, $hasta)->groupBy('m.cuenta_contable_id', 'm.centro_costo_id')
            ->selectRaw('m.cuenta_contable_id id, m.centro_costo_id centro, SUM(m.abono - m.cargo) neto')->get();
        $centros = $this->c->centros()->whereIn('id', $filas->pluck('centro')->filter()->unique())->get();
        $columnas = $centros->mapWithKeys(fn ($k) => ['c'.$k->id => $k->etiqueta()])->all();
        $columnas['sin'] = __('Sin centro');
        $estados = [];
        foreach (array_keys($columnas) as $col) {
            $id = $col === 'sin' ? null : (int) substr($col, 1);
            $estados[$col] = $this->armarResultados($filas->filter(fn ($f) => ($f->centro === null ? null : (int) $f->centro) === $id)->pluck('neto', 'id'));
        }
        $estados['total'] = $this->armarResultados($filas->groupBy('id')->map(fn ($g) => $g->sum('neto')));
        $columnas['total'] = __('Total');

        // Renglones: todas las cuentas de mayor que aparecen en alguna columna
        $secciones = [];
        foreach (self::RESULTADOS as $g => [$nombre]) {
            $cuentas = collect($estados)->flatMap(fn ($e) => $e['secciones'][$g]['cuentas']->pluck('cuenta'))->unique('id')->sortBy('codigo')->values()
                ->map(fn ($cuenta) => ['cuenta' => $cuenta, 'importes' => collect($estados)->map(fn ($e) => (float) ($e['secciones'][$g]['cuentas']
                    ->firstWhere(fn ($r) => $r['cuenta']->id === $cuenta->id)['importe'] ?? 0))->all()]);
            $secciones[$g] = ['nombre' => $nombre, 'cuentas' => $cuentas, 'totales' => collect($estados)->map(fn ($e) => $e['secciones'][$g]['total'])->all()];
        }
        $columna = fn ($k) => collect($estados)->map(fn ($e) => $e[$k])->all();
        // Sólo "sin centro" y sin movimiento: la columna sobra
        if (count($columnas) > 2 && collect($estados['sin']['secciones'])->every(fn ($s) => $s['cuentas']->isEmpty())) {
            unset($columnas['sin']);
        }

        return ['columnas' => $columnas, 'secciones' => $secciones, 'bruta' => $columna('bruta'), 'operacion' => $columna('operacion'), 'neta' => $columna('neta')];
    }

    /**
     * Márgenes mes por mes y acumulados: ingresos, costos, gastos y los tres
     * márgenes (bruto, de operación y neto) en % de los ingresos.
     *
     * @return array{meses: array<int, array<string, ?float>>, acumulado: array<string, ?float>}
     */
    public function margenes(int $ejercicio, int $hasta): array
    {
        $hasta = min(max($hasta, 1), 12);
        $filas = $this->netos($ejercicio, 1, $hasta)->groupBy('p.periodo', 'm.cuenta_contable_id')
            ->selectRaw('p.periodo, m.cuenta_contable_id id, SUM(m.abono - m.cargo) neto')->get();
        $resumen = function (array $r) {
            $ingresos = $r['secciones']['4']['total'];
            $pct = fn (float $v) => $ingresos > 0 ? round($v / $ingresos * 100, 1) : null;

            return ['ingresos' => $ingresos, 'costos' => $r['secciones']['5']['total'], 'bruta' => $r['bruta'], 'margen_bruto' => $pct($r['bruta']),
                'gastos' => $r['secciones']['6']['total'], 'operacion' => $r['operacion'], 'margen_operacion' => $pct($r['operacion']),
                'otros' => $r['secciones']['7']['total'], 'neta' => $r['neta'], 'margen_neto' => $pct($r['neta'])];
        };
        $meses = [];
        for ($m = 1; $m <= $hasta; $m++) {
            $meses[$m] = $resumen($this->armarResultados($filas->where('periodo', $m)->pluck('neto', 'id')));
        }

        return ['meses' => $meses, 'acumulado' => $resumen($this->armarResultados($filas->groupBy('id')->map(fn ($g) => $g->sum('neto'))))];
    }

    /** Movimientos de las pólizas del rango que cuentan en resultados (sin el cierre; la apertura sólo desde enero). */
    private function netos(int $ejercicio, int $desde, int $hasta)
    {
        return DB::table('poliza_movimientos as m')->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->where('p.contribuyente_id', $this->c->id)->where('p.ejercicio', $ejercicio)
            ->whereBetween('p.periodo', [$desde, min($hasta, 12)])->where('p.origen', '!=', 'cierre')
            ->when($desde > 1, fn ($q) => $q->where('p.origen', '!=', 'apertura'));
    }

    private function armarResultados(Collection $netos): array
    {
        $mayores = $this->acumularEnMayores($netos);
        $secciones = [];
        foreach (self::RESULTADOS as $g => [$nombre, $signo]) {
            $cuentas = $mayores->filter(fn ($r) => self::grupo($r['cuenta']) === (string) $g)
                ->map(fn ($r) => ['cuenta' => $r['cuenta'], 'importe' => round($r['neto'] * $signo, 2)])->values();
            $secciones[$g] = ['nombre' => $nombre, 'cuentas' => $cuentas, 'total' => round($cuentas->sum('importe'), 2)];
        }
        $bruta = round($secciones['4']['total'] - $secciones['5']['total'], 2);
        $operacion = round($bruta - $secciones['6']['total'], 2);

        return compact('secciones', 'bruta', 'operacion') + ['neta' => round($operacion + $secciones['7']['total'], 2)];
    }

    /**
     * Balance general al cierre del periodo. Lo que quede en cuentas de
     * resultados (año sin cerrar) se muestra como resultado dentro del capital.
     *
     * @return array{secciones: array<string, array{nombre: string, cuentas: Collection, total: float}>, resultado: float, cuadra: bool}
     */
    public function balance(int $ejercicio, int $periodo): array
    {
        $mayores = Balanza::del($this->c, $ejercicio, $periodo)->filter(fn ($r) => $r->cuenta->padre_id === null);
        $secciones = [];
        foreach (self::BALANCE as $g => $nombre) {
            $cuentas = $mayores->filter(fn ($r) => self::grupo($r->cuenta) === (string) $g && round($r->final, 2) != 0)
                ->map(fn ($r) => ['cuenta' => $r->cuenta, 'importe' => round($r->final, 2)])->values();
            $secciones[$g] = ['nombre' => $nombre, 'cuentas' => $cuentas, 'total' => round($cuentas->sum('importe'), 2)];
        }
        // Saldo final con signo de su naturaleza → a "abonos − cargos" (utilidad positiva)
        $resultado = round($mayores->filter(fn ($r) => in_array(self::grupo($r->cuenta), ['4', '5', '6', '7'], true))
            ->sum(fn ($r) => $r->cuenta->naturaleza === 'A' ? $r->final : -$r->final), 2);
        $capital = round($secciones['3']['total'] + $resultado, 2);

        return compact('secciones', 'resultado') + ['capital' => $capital,
            'cuadra' => abs($secciones['1']['total'] - $secciones['2']['total'] - $capital) < 0.01];
    }

    /**
     * Auxiliar de una cuenta (con sus subcuentas) en los periodos desde..hasta,
     * con saldo corrido en el signo de su naturaleza.
     *
     * @return array{inicial: float, movimientos: Collection, cargos: float, abonos: float, final: float}
     */
    public function auxiliar(CuentaContable $cuenta, int $ejercicio, int $desde, int $hasta, ?int $tope = null): array
    {
        $ids = $this->descendientes($cuenta);
        $inicial = (float) (Balanza::del($this->c, $ejercicio, $desde)->first(fn ($r) => $r->cuenta->id === $cuenta->id)?->inicial ?? 0);
        $signo = $cuenta->naturaleza === 'A' ? -1 : 1;

        $movimientos = DB::table('poliza_movimientos as m')->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->join('cuentas_contables as c', 'c.id', '=', 'm.cuenta_contable_id')
            ->where('p.contribuyente_id', $this->c->id)->where('p.ejercicio', $ejercicio)->whereIn('m.cuenta_contable_id', $ids)
            ->whereBetween('p.periodo', [$desde, $hasta])
            // La apertura de un periodo ya incluido en el saldo inicial no se repite
            ->where(fn ($q) => $q->where('p.origen', '!=', 'apertura')->orWhere('p.periodo', '>', $desde))
            ->orderBy('p.fecha')->orderBy('p.periodo')->orderBy('p.tipo')->orderBy('p.numero')->orderBy('m.orden')
            ->when($tope, fn ($q) => $q->limit($tope))
            ->get(['p.id as poliza_id', 'p.fecha', 'p.tipo', 'p.numero', 'p.periodo', 'c.codigo', 'm.concepto', 'm.cargo', 'm.abono', 'm.uuid']);

        $saldo = $inicial;
        foreach ($movimientos as $m) {
            $saldo = round($saldo + $signo * ($m->cargo - $m->abono), 2);
            $m->saldo = $saldo;
        }
        $cargos = round($movimientos->sum('cargo'), 2);
        $abonos = round($movimientos->sum('abono'), 2);

        return compact('inicial', 'movimientos', 'cargos', 'abonos') + ['final' => round($inicial + $signo * ($cargos - $abonos), 2)];
    }

    /**
     * Libro diario: las pólizas de los periodos desde..hasta en orden de fecha,
     * con sus movimientos. Los totales son de todo el rango aunque haya tope.
     *
     * @return array{polizas: Collection, total: int, cargos: float, abonos: float}
     */
    public function diario(int $ejercicio, int $desde, int $hasta, ?int $tope = null): array
    {
        $polizas = $this->c->polizas()->where('ejercicio', $ejercicio)->whereBetween('periodo', [$desde, $hasta]);
        $sumas = DB::table('poliza_movimientos as m')->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->where('p.contribuyente_id', $this->c->id)->where('p.ejercicio', $ejercicio)->whereBetween('p.periodo', [$desde, $hasta])
            ->selectRaw('COALESCE(SUM(m.cargo), 0) cargos, COALESCE(SUM(m.abono), 0) abonos')->first();

        return [
            'total' => (clone $polizas)->count(),
            'polizas' => $polizas->orderBy('fecha')->orderBy('periodo')->orderBy('tipo')->orderBy('numero')
                ->with(['movimientos' => fn ($q) => $q->orderBy('orden'), 'movimientos.cuenta'])
                ->when($tope, fn ($q) => $q->limit($tope))->get(),
            'cargos' => round((float) $sumas->cargos, 2), 'abonos' => round((float) $sumas->abonos, 2),
        ];
    }

    /**
     * Libro mayor: cada cuenta de mayor con su saldo inicial, cargos, abonos y
     * saldo final mes por mes (de la balanza), en el signo de su naturaleza.
     *
     * @return Collection<int, array{cuenta: CuentaContable, meses: Collection, inicial: float, cargos: float, abonos: float, final: float}>
     */
    public function mayor(int $ejercicio, int $desde, int $hasta): Collection
    {
        $meses = [];
        for ($p = $desde; $p <= $hasta; $p++) {
            $meses[$p] = Balanza::del($this->c, $ejercicio, $p)->filter(fn ($r) => $r->cuenta->padre_id === null)->keyBy(fn ($r) => $r->cuenta->id);
        }

        return collect($meses)->flatMap(fn ($m) => $m->map(fn ($r) => $r->cuenta))->unique('id')->sortBy('codigo')->values()
            ->map(function (CuentaContable $cuenta) use ($meses) {
                $filas = collect($meses)->map(fn ($m, $p) => ($r = $m->get($cuenta->id)) ? ['periodo' => $p] + (array) $r : null)->filter()->values();

                return ['cuenta' => $cuenta, 'meses' => $filas, 'inicial' => $filas->first()['inicial'],
                    'cargos' => round($filas->sum('cargos'), 2), 'abonos' => round($filas->sum('abonos'), 2), 'final' => $filas->last()['final']];
            });
    }

    /** @return array<int, int> la cuenta y todas sus subcuentas */
    private function descendientes(CuentaContable $cuenta): array
    {
        $hijas = $this->c->cuentas()->whereNotNull('padre_id')->pluck('padre_id', 'id')->groupBy(fn ($padre) => $padre, true);
        $ids = [$cuenta->id];
        for ($i = 0; $i < count($ids); $i++) {
            foreach (array_keys(($hijas[$ids[$i]] ?? collect())->all()) as $hija) {
                $ids[] = $hija;
            }
        }

        return $ids;
    }

    /** Neto por cuenta sumado hacia arriba; regresa sólo las de mayor con importe. */
    private function acumularEnMayores(Collection $netos): Collection
    {
        $cuentas = $this->cuentas ??= $this->c->cuentas()->get()->keyBy('id');
        $suma = [];
        foreach ($netos as $id => $neto) {
            for ($c = $cuentas[$id] ?? null; $c; $c = $c->padre_id ? ($cuentas[$c->padre_id] ?? null) : null) {
                $suma[$c->id] = ($suma[$c->id] ?? 0) + (float) $neto;
            }
        }

        return collect($suma)->filter(fn ($v, $id) => $cuentas[$id]->padre_id === null && round($v, 2) != 0)
            ->map(fn ($v, $id) => ['cuenta' => $cuentas[$id], 'neto' => $v])->sortBy(fn ($r) => $r['cuenta']->codigo);
    }
}

<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\Poliza;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cierre del ejercicio:
 *
 * 1. Póliza de cierre (diario, periodo 13, 31 de diciembre): deja en cero las
 *    cuentas de resultados (ingresos, costos, gastos, financieros y otros: grupos
 *    4 a 7 del código agrupador) contra el resultado del ejercicio (305).
 * 2. Póliza de traspaso (diario, 1 de enero siguiente): pasa ese resultado a
 *    resultado de ejercicios anteriores (304).
 *
 * Se puede volver a generar: reemplaza las dos pólizas.
 */
class Cierre
{
    public const PERIODO = 13;

    public function __construct(private Contribuyente $contribuyente) {}

    public function poliza(int $ejercicio): ?Poliza
    {
        return $this->contribuyente->polizas()->where('origen', 'cierre')->where('ejercicio', $ejercicio)->with('movimientos.cuenta')->first();
    }

    /** Después del cierre se movió algo de ese año: hay que volver a generarlo. */
    public function desactualizado(Poliza $cierre): bool
    {
        return $this->contribuyente->polizas()->where('ejercicio', $cierre->ejercicio)->where('periodo', '<=', 12)
            ->where('updated_at', '>', $cierre->created_at)->exists();
    }

    /** @return array{cierre: Poliza, traspaso: Poliza, resultado: float} */
    public function generar(int $ejercicio): array
    {
        $catalogo = new Catalogo($this->contribuyente);
        $cuentas = [
            'utilidad' => $catalogo->rol('utilidad_ejercicio'), 'perdida' => $catalogo->rol('perdida_ejercicio'),
            'utilidad_ant' => $catalogo->rol('utilidad_anteriores'), 'perdida_ant' => $catalogo->rol('perdida_anteriores'),
        ];
        if (in_array(null, $cuentas, true)) {
            throw ValidationException::withMessages(['cierre' => __('Asigna en el catálogo las cuentas de resultado del ejercicio y de ejercicios anteriores (utilidad y pérdida).')]);
        }

        $saldos = $this->saldosDeResultados($ejercicio);
        if (! $saldos) {
            throw ValidationException::withMessages(['cierre' => __('No hay movimientos de ingresos ni gastos en :a.', ['a' => $ejercicio])]);
        }

        // Saldo deudor neto de resultados: negativo es utilidad
        $neto = round(array_sum(array_column($saldos, 1)), 2);
        $utilidad = -$neto;

        return DB::transaction(function () use ($ejercicio, $saldos, $utilidad, $cuentas) {
            $this->contribuyente->polizas()->whereIn('origen', ['cierre', 'traspaso'])->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('origen', 'cierre')->where('ejercicio', $ejercicio))
                ->orWhere(fn ($q) => $q->where('origen', 'traspaso')->where('ejercicio', $ejercicio + 1)))
                ->get()->each->delete();

            $lineas = array_map(fn ($s) => [$s[0], max(-$s[1], 0), max($s[1], 0)], $saldos);
            $lineas[] = $utilidad >= 0 ? [$cuentas['utilidad'], 0, $utilidad] : [$cuentas['perdida'], -$utilidad, 0];
            $cierre = $this->crear($ejercicio, self::PERIODO, "$ejercicio-12-31", 'cierre', __('Cierre del ejercicio :a', ['a' => $ejercicio]), $lineas);

            $traspaso = $this->crear($ejercicio + 1, 1, ($ejercicio + 1).'-01-01', 'traspaso',
                __('Traspaso del resultado de :a', ['a' => $ejercicio]), $utilidad >= 0
                    ? [[$cuentas['utilidad'], $utilidad, 0], [$cuentas['utilidad_ant'], 0, $utilidad]]
                    : [[$cuentas['perdida_ant'], -$utilidad, 0], [$cuentas['perdida'], 0, -$utilidad]]);

            return ['cierre' => $cierre, 'traspaso' => $traspaso, 'resultado' => $utilidad];
        });
    }

    /**
     * Saldo deudor neto (cargos − abonos) de cada cuenta de resultados en el año,
     * incluida la apertura si el año empezó a llevarse a medias.
     *
     * @return array<int, array{0: CuentaContable, 1: float}>
     */
    private function saldosDeResultados(int $ejercicio): array
    {
        $netos = DB::table('poliza_movimientos as m')->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->where('p.contribuyente_id', $this->contribuyente->id)->where('p.ejercicio', $ejercicio)
            ->where('p.periodo', '<=', 12)->where('p.origen', '!=', 'cierre')
            ->groupBy('m.cuenta_contable_id')->selectRaw('m.cuenta_contable_id id, SUM(m.cargo - m.abono) neto')
            ->pluck('neto', 'id');

        $cuentas = $this->contribuyente->cuentas()->whereIn('id', $netos->keys())->orderBy('codigo')->get();

        return $cuentas->filter(fn ($c) => self::esDeResultados($c) && round((float) $netos[$c->id], 2) != 0)
            ->map(fn ($c) => [$c, round((float) $netos[$c->id], 2)])->values()->all();
    }

    public static function esDeResultados(CuentaContable $c): bool
    {
        $grupo = ($c->codigo_agrupador ?: $c->codigo)[0] ?? '';

        return in_array($grupo, ['4', '5', '6', '7'], true);
    }

    private function crear(int $ejercicio, int $periodo, string $fecha, string $origen, string $concepto, array $lineas): Poliza
    {
        $poliza = Poliza::create([
            'organization_id' => $this->contribuyente->organization_id, 'contribuyente_id' => $this->contribuyente->id,
            'tipo' => 'D', 'numero' => Poliza::siguienteNumero($this->contribuyente->id, $ejercicio, $periodo, 'D'),
            'fecha' => $fecha, 'ejercicio' => $ejercicio, 'periodo' => $periodo, 'origen' => $origen, 'concepto' => $concepto,
        ]);
        foreach (array_values(array_filter($lineas, fn ($l) => round($l[1], 2) != 0 || round($l[2], 2) != 0)) as $i => [$cuenta, $cargo, $abono]) {
            $poliza->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'orden' => $i + 1, 'concepto' => $concepto,
                'cargo' => round($cargo, 2), 'abono' => round($abono, 2)]);
        }

        return $poliza;
    }
}

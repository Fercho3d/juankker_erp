<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\CuotaPatronal;
use App\Models\Poliza;
use App\Models\PolizaMovimiento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuotas patronales e impuesto sobre nóminas del mes, que no vienen en los
 * recibos de nómina: se capturan del resumen de liquidación del SUA y de la
 * declaración estatal.
 *
 * - Provisión (diario, último día del mes): cargo a 601.26 IMSS, 601.28 SAR
 *   (retiro, cesantía y vejez), 601.27 INFONAVIT y 601.29 impuesto sobre
 *   nóminas; abono a 211.01, 211.02, 211.03 y 213.04.
 * - Pago (egresos, en la fecha de pago, si se captura): cargo a esas cuentas por
 *   pagar más lo retenido a los trabajadores (IMSS obrero 216.11 y crédito
 *   INFONAVIT 211.03), abono a bancos.
 *
 * El papel de trabajo deduce las cuotas y el impuesto en el mes en que se pagan.
 */
class PolizaCuotas
{
    public const ORIGEN = 'cuotas';

    private Catalogo $catalogo;

    public function __construct(private Contribuyente $c)
    {
        $this->catalogo = new Catalogo($c);
    }

    public function del(int $ejercicio, int $periodo): ?CuotaPatronal
    {
        return CuotaPatronal::where(['contribuyente_id' => $this->c->id, 'ejercicio' => $ejercicio, 'periodo' => $periodo])->first();
    }

    /**
     * Lo que se puede saber de los recibos del mes: base del impuesto sobre
     * nóminas (todas las percepciones), IMSS obrero y crédito INFONAVIT retenidos,
     * y la tasa del impuesto que se usó la última vez.
     *
     * @return array{isn_base: float, cuota_obrera: float, credito_infonavit: float, isn_tasa: ?float}
     */
    public function sugerencia(int $ejercicio, int $periodo): array
    {
        $base = 0.0;
        $this->c->cfdis()->where('tipo_comprobante', 'N')->where('direccion', 'emitida')->where('estado', 'contabilizado')
            ->whereHas('poliza', fn ($q) => $q->where('ejercicio', $ejercicio)->where('periodo', $periodo))
            ->get(['id', 'impuestos'])->each(function ($cfdi) use (&$base) {
                $n = $cfdi->impuestos['nomina'] ?? null;
                $base += $n ? $n['gravado'] + $n['exento'] : 0;
            });
        $retenido = fn (string $agrupador) => round((float) PolizaMovimiento::whereHas('poliza', fn ($q) => $q->where('contribuyente_id', $this->c->id)
            ->where('origen', PolizaNomina::ORIGEN)->where('ejercicio', $ejercicio)->where('periodo', $periodo))
            ->whereHas('cuenta', fn ($q) => $q->where('codigo_agrupador', $agrupador))->sum('abono'), 2);
        $anterior = CuotaPatronal::where('contribuyente_id', $this->c->id)->where('isn_tasa', '>', 0)
            ->orderByDesc('ejercicio')->orderByDesc('periodo')->value('isn_tasa');

        return ['isn_base' => round($base, 2), 'cuota_obrera' => $retenido('216.11'), 'credito_infonavit' => $retenido('211.03'),
            'isn_tasa' => $anterior !== null ? (float) $anterior : null];
    }

    /** Guarda el mes y rehace sus pólizas. */
    public function guardar(int $ejercicio, int $periodo, array $datos): CuotaPatronal
    {
        $v = [];
        foreach (['imss', 'rcv', 'infonavit', 'isn_base', 'cuota_obrera', 'credito_infonavit'] as $k) {
            $v[$k] = round((float) ($datos[$k] ?? 0), 2);
        }
        $v['isn_tasa'] = round((float) ($datos['isn_tasa'] ?? 0), 3);
        $v['isn'] = round($v['isn_base'] * $v['isn_tasa'] / 100, 2);
        if ($v['imss'] + $v['rcv'] + $v['infonavit'] + $v['isn'] <= 0) {
            throw ValidationException::withMessages(['cuotas' => __('Captura al menos una cuota o el impuesto sobre nóminas.')]);
        }
        $fin = Carbon::create($ejercicio, $periodo)->endOfMonth();
        $pago = ! empty($datos['fecha_pago']) ? Carbon::parse($datos['fecha_pago']) : null;
        if ($pago && $pago->lt($fin->copy()->startOfMonth())) {
            throw ValidationException::withMessages(['cuotas' => __('La fecha de pago no puede ser antes del mes de las cuotas.')]);
        }

        $provision = [
            ['601.26', $v['imss'], 0], ['601.28', $v['rcv'], 0], ['601.27', $v['infonavit'], 0], ['601.29', $v['isn'], 0],
            ['211.01', 0, $v['imss']], ['211.02', 0, $v['rcv']], ['211.03', 0, $v['infonavit']], ['213.04', 0, $v['isn']],
        ];
        $pagado = round($v['imss'] + $v['rcv'] + $v['infonavit'] + $v['isn'] + $v['cuota_obrera'] + $v['credito_infonavit'], 2);
        $enPago = [
            ['211.01', $v['imss'], 0], ['211.02', $v['rcv'], 0], ['211.03', $v['infonavit'] + $v['credito_infonavit'], 0],
            ['213.04', $v['isn'], 0], ['216.11', $v['cuota_obrera'], 0],
        ];

        return DB::transaction(function () use ($ejercicio, $periodo, $v, $fin, $pago, $provision, $enPago, $pagado) {
            $cuota = CuotaPatronal::firstOrNew(['contribuyente_id' => $this->c->id, 'ejercicio' => $ejercicio, 'periodo' => $periodo]);
            $this->borrarPolizas($cuota);
            $mes = $fin->format('m/Y');
            $cuota->fill($v + ['organization_id' => $this->c->organization_id, 'fecha_pago' => $pago?->toDateString(),
                'poliza_id' => $this->poliza('D', $fin, __('Cuotas patronales e impuesto sobre nóminas de :mes', ['mes' => $mes]), $this->cuentas($provision))->id,
                'poliza_pago_id' => null]);
            if ($pago) {
                $bancos = $this->catalogo->rol('bancos') ?? throw ValidationException::withMessages(['cuotas' => __('Falta en el catálogo la cuenta de ":r".', ['r' => __(Catalogo::ROLES['bancos'])])]);
                $lineas = [...$this->cuentas($enPago), [$bancos, 0.0, $pagado]];
                $cuota->poliza_pago_id = $this->poliza('E', $pago, __('Pago de cuotas patronales e impuesto sobre nóminas de :mes', ['mes' => $mes]), $lineas)->id;
            }
            $cuota->save();

            return $cuota;
        });
    }

    /** Quita el mes y sus pólizas. */
    public function borrar(CuotaPatronal $cuota): void
    {
        DB::transaction(function () use ($cuota) {
            $this->borrarPolizas($cuota);
            $cuota->delete();
        });
    }

    private function borrarPolizas(CuotaPatronal $cuota): void
    {
        Poliza::where('contribuyente_id', $this->c->id)->where('origen', self::ORIGEN)
            ->whereIn('id', array_filter([$cuota->poliza_id, $cuota->poliza_pago_id]))->delete();
    }

    /** @return list<array{0: \App\Models\CuentaContable, 1: float, 2: float}> */
    private function cuentas(array $renglones): array
    {
        $lineas = [];
        foreach ($renglones as [$agrupador, $cargo, $abono]) {
            if (round($cargo, 2) == 0 && round($abono, 2) == 0) {
                continue;
            }
            $cuenta = $this->catalogo->porAgrupador($agrupador) ?? throw ValidationException::withMessages(['cuotas' => __(
                'La cuenta del código agrupador :a tiene movimientos y no admite subcuentas: crea una subcuenta con ese código.', ['a' => $agrupador])]);
            $lineas[] = [$cuenta, round($cargo, 2), round($abono, 2)];
        }

        return $lineas;
    }

    private function poliza(string $tipo, Carbon $fecha, string $concepto, array $lineas): Poliza
    {
        Poliza::where(['contribuyente_id' => $this->c->id, 'ejercicio' => $fecha->year, 'periodo' => $fecha->month, 'tipo' => $tipo])->lockForUpdate()->get(['id']);
        $poliza = Poliza::create(['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'tipo' => $tipo,
            'numero' => Poliza::siguienteNumero($this->c->id, $fecha->year, $fecha->month, $tipo), 'fecha' => $fecha->toDateString(),
            'ejercicio' => $fecha->year, 'periodo' => $fecha->month, 'concepto' => mb_substr($concepto, 0, 300), 'origen' => self::ORIGEN]);
        foreach ($lineas as $i => [$cuenta, $cargo, $abono]) {
            $poliza->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'orden' => $i + 1, 'concepto' => mb_substr($concepto, 0, 300),
                'cargo' => $cargo, 'abono' => $abono]);
        }

        return $poliza;
    }
}

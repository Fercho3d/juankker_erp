<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Services\DeclaracionSat;

/**
 * Papel de trabajo del pago provisional de ISR y del pago definitivo de IVA de
 * un contribuyente del despacho, mes a mes, con los CFDI contabilizados (el
 * mes es el periodo de su póliza).
 *
 * Flujo de efectivo para IVA, personas físicas y RESICO: facturas PUE, notas
 * de crédito PUE y complementos de pago (las PPD entran al pagarse). Las
 * personas morales del régimen general acumulan lo facturado (devengado).
 *
 * ISR según el régimen:
 *  - 601 personas morales: ingresos nominales acumulados × coeficiente de
 *    utilidad − pérdidas × 30% − pagos anteriores − retenciones (art. 14 LISR).
 *  - 612 actividad empresarial y profesional: ingresos cobrados − deducciones
 *    pagadas − pérdidas, acumulados, con la tarifa del art. 96 por los meses
 *    (art. 106).
 *  - 626 RESICO personas físicas: ingresos cobrados del mes × tasa (art. 113-E).
 *  - 606 arrendamiento: ingresos del mes − 35% (deducción ciega) o los gastos,
 *    con la tarifa mensual (art. 116).
 * IVA: cobrado − retenido por clientes − acreditable − saldo a favor anterior.
 */
class PapelTrabajo
{
    public const REGIMENES = [
        '601' => 'General de Ley Personas Morales', '612' => 'Actividades Empresariales y Profesionales',
        '626' => 'Régimen Simplificado de Confianza', '606' => 'Arrendamiento',
    ];

    /** Art. 113-E LISR: ingresos del mes hasta → tasa %. */
    public const TASAS_RESICO = [[25000.00, 1.00], [50000.00, 1.10], [83333.33, 1.50], [208333.33, 2.00], [3500000.00, 2.50]];

    public const TASA_MORALES = 30;

    public const DEDUCCION_CIEGA = 35;

    private const CAMPOS = ['ingresos_cobrados', 'ingresos_devengados', 'actos16', 'actos8', 'actos0', 'actos_exentos', 'actos_no_objeto',
        'iva_cobrado', 'iva_retenido_clientes', 'isr_retenido_clientes', 'gastos_pagados', 'inversiones', 'no_deducibles',
        'iva_acreditable', 'iva_retenido_terceros', 'isr_retenido_terceros', 'isr_retenido_salarios'];

    /** @var array<int, string> */
    public array $avisos = [];

    public function __construct(private Contribuyente $c) {}

    /** Régimen con el que se calcula el ISR, o null si no se calcula. */
    public function regimen(): ?string
    {
        $r = (string) $this->c->regimen_fiscal;
        $moral = strlen($this->c->rfc) === 12;

        return match (true) {
            $r === '601' && $moral => '601',
            in_array($r, ['612', '626', '606'], true) && ! $moral => $r,
            default => null,
        };
    }

    /** @return array{coeficiente: ?float, perdidas: float, saldo_iva: float, deduccion_ciega: bool} */
    public function parametros(int $ejercicio): array
    {
        $p = $this->c->parametros_fiscales[(string) $ejercicio] ?? [];

        return ['coeficiente' => isset($p['coeficiente']) ? (float) $p['coeficiente'] : null, 'perdidas' => (float) ($p['perdidas'] ?? 0),
            'saldo_iva' => (float) ($p['saldo_iva'] ?? 0), 'deduccion_ciega' => (bool) ($p['deduccion_ciega'] ?? true)];
    }

    public function guardarParametros(int $ejercicio, array $datos): void
    {
        $todos = $this->c->parametros_fiscales ?? [];
        $todos[(string) $ejercicio] = array_filter([
            'coeficiente' => $datos['coeficiente'] ?? null, 'perdidas' => $datos['perdidas'] ?? null,
            'saldo_iva' => $datos['saldo_iva'] ?? null, 'deduccion_ciega' => (bool) ($datos['deduccion_ciega'] ?? false),
        ], fn ($v) => $v !== null && $v !== '');
        $this->c->update(['parametros_fiscales' => $todos]);
    }

    /**
     * Sumas de cada mes del ejercicio con los CFDI contabilizados.
     *
     * @return array<int, array<string, float>>
     */
    public function totales(int $ejercicio): array
    {
        $meses = array_fill(1, 12, array_fill_keys(self::CAMPOS, 0.0));
        $sinDesglose = 0;
        $cfdis = $this->c->cfdis()->where('estado', 'contabilizado')->whereIn('tipo_comprobante', ['I', 'E', 'P', 'N'])
            ->whereHas('poliza', fn ($q) => $q->where('ejercicio', $ejercicio)->where('periodo', '<=', 12))
            ->with('poliza:id,periodo,origen')->get();

        foreach ($cfdis as $cfdi) {
            if ($cfdi->poliza->origen === OperacionErp::ORIGEN) {
                continue; // factura de una venta que ya cuenta en las ventas de mostrador
            }
            if ($cfdi->tipo_comprobante === 'N') {
                $this->nomina($meses[(int) $cfdi->poliza->periodo], $cfdi);

                continue;
            }
            $d = $cfdi->impuestos;
            if (! $d) {
                $sinDesglose++;

                continue;
            }
            $t = &$meses[(int) $cfdi->poliza->periodo];
            $es = $cfdi->tipo_comprobante;
            $signo = $es === 'E' ? -1 : 1;
            $tc = $es === 'P' ? 1.0 : ($cfdi->tipo_cambio ?: 1.0);
            $m = fn (string $k) => ($d[$k] ?? 0) * $tc * $signo;
            $base = $m('base16') + $m('base8') + $m('base0') + $m('exento') + $m('no_objeto');
            $iva = $m('iva16') + $m('iva8');
            $cobrado = $es === 'P' || $cfdi->metodo_pago !== 'PPD';

            if ($cfdi->direccion === 'emitida') {
                if ($es !== 'P') {
                    $t['ingresos_devengados'] += $base;
                }
                if ($cobrado) {
                    $t['ingresos_cobrados'] += $base;
                    $t['actos16'] += $m('base16');
                    $t['actos8'] += $m('base8');
                    $t['actos0'] += $m('base0');
                    $t['actos_exentos'] += $m('exento');
                    $t['actos_no_objeto'] += $m('no_objeto');
                    $t['iva_cobrado'] += $iva;
                    $t['iva_retenido_clientes'] += $m('iva_retenido');
                    $t['isr_retenido_clientes'] += $m('isr_retenido');
                }
            } elseif ($cobrado) {
                $uso = (string) $cfdi->uso_cfdi;
                if ($uso === 'S01' || str_starts_with($uso, 'D')) {
                    $t['no_deducibles'] += $base; // sin efectos fiscales o deducción personal (anual)
                } else {
                    $t[str_starts_with($uso, 'I') ? 'inversiones' : 'gastos_pagados'] += $base;
                    $t['iva_acreditable'] += $iva;
                }
                $t['iva_retenido_terceros'] += $m('iva_retenido');
                $t['isr_retenido_terceros'] += $m('isr_retenido');
            }
            unset($t);
        }
        $this->ventasDeMostrador($meses, $ejercicio);
        $this->cuotasPagadas($meses, $ejercicio);
        if ($sinDesglose) {
            $this->avisos[] = __(':n CFDI no tienen el desglose de impuestos y no entran: vuelve a subir sus XML.', ['n' => $sinDesglose]);
        }

        return $meses;
    }

    /**
     * Recibo de nómina pagado: deducible lo gravado y el 47% de lo exento (art. 28
     * fr. XXX LISR); el ISR retenido se entera aparte.
     */
    private function nomina(array &$t, \App\Models\CfdiContable $cfdi): void
    {
        $n = $cfdi->impuestos['nomina'] ?? null;
        if (! $n || $cfdi->direccion !== 'emitida') {
            return;
        }
        $t['gastos_pagados'] += $n['gravado'] + $n['exento'] * PolizaNomina::EXENTO_DEDUCIBLE;
        $t['no_deducibles'] += $n['exento'] * (1 - PolizaNomina::EXENTO_DEDUCIBLE);
        $t['isr_retenido_salarios'] += $n['isr'];
    }

    /** Cuotas patronales e impuesto sobre nóminas: se deducen en el mes en que se pagan. */
    private function cuotasPagadas(array &$meses, int $ejercicio): void
    {
        \App\Models\CuotaPatronal::where('contribuyente_id', $this->c->id)->whereNotNull('poliza_pago_id')->whereYear('fecha_pago', $ejercicio)
            ->get()->each(function ($cuota) use (&$meses) {
                $meses[(int) $cuota->fecha_pago->month]['gastos_pagados'] += $cuota->deducible();
            });
    }

    /**
     * Ventas del punto de venta sin factura (pólizas del día de `OperacionErp`):
     * cobradas al momento, al 16% si llevan IVA y si no, a la tasa 0%.
     */
    private function ventasDeMostrador(array &$meses, int $ejercicio): void
    {
        \App\Models\Sale::withoutGlobalScope('organization')->join('polizas', 'polizas.id', '=', 'sales.poliza_id')
            ->where('polizas.contribuyente_id', $this->c->id)->where('polizas.ejercicio', $ejercicio)->where('polizas.periodo', '<=', 12)
            ->groupBy('polizas.periodo')
            ->selectRaw('polizas.periodo, SUM(sales.subtotal) base, SUM(CASE WHEN sales.impuesto > 0 THEN sales.subtotal ELSE 0 END) base16, SUM(sales.impuesto) iva')
            ->get()->each(function ($v) use (&$meses) {
                $t = &$meses[(int) $v->periodo];
                $t['ingresos_devengados'] += (float) $v->base;
                $t['ingresos_cobrados'] += (float) $v->base;
                $t['actos16'] += (float) $v->base16;
                $t['actos0'] += (float) $v->base - (float) $v->base16;
                $t['iva_cobrado'] += (float) $v->iva;
            });
    }

    /**
     * Hojas de enero al mes: ISR, IVA y retenciones a enterar, en pesos.
     *
     * @return array<int, array<string, mixed>>
     */
    public function hojas(int $ejercicio, int $hasta): array
    {
        $this->avisos = [];
        $hasta = min(max($hasta, 1), 12);
        $regimen = $this->regimen();
        $p = $this->parametros($ejercicio);
        $totales = $this->totales($ejercicio);
        $acum = array_fill_keys(['ingresos_cobrados', 'ingresos_devengados', 'gastos_pagados', 'isr_retenido_clientes', 'pagos'], 0.0);
        $saldoIva = $p['saldo_iva'];
        $hojas = [];

        for ($mes = 1; $mes <= $hasta; $mes++) {
            $t = $totales[$mes];
            foreach (['ingresos_cobrados', 'ingresos_devengados', 'gastos_pagados', 'isr_retenido_clientes'] as $k) {
                $acum[$k] += $t[$k];
            }
            $isr = $this->isr($regimen, $p, $t, $acum, $ejercicio, $mes);
            $acum['pagos'] += $isr['a_cargo'] ?? 0;

            $neto = round($t['iva_cobrado']) - round($t['iva_retenido_clientes']) - round($t['iva_acreditable']);
            $acredita = $neto > 0 ? min($neto, round($saldoIva)) : 0;
            $iva = [
                'actos16' => round($t['actos16']), 'actos8' => round($t['actos8']), 'actos0' => round($t['actos0']),
                'actos_exentos' => round($t['actos_exentos']), 'actos_no_objeto' => round($t['actos_no_objeto']),
                'cobrado' => round($t['iva_cobrado']), 'retenido' => round($t['iva_retenido_clientes']), 'acreditable' => round($t['iva_acreditable']),
                'neto' => $neto, 'saldo_anterior' => round($saldoIva), 'acredita_saldo' => $acredita,
                'a_cargo' => max(0, $neto - $acredita), 'a_favor' => max(0, -$neto),
            ];
            $saldoIva = $saldoIva - $acredita + max(0, -$neto);

            $hojas[$mes] = ['mes' => $mes, 'isr' => $isr, 'iva' => $iva, 'gastos_pagados' => round($t['gastos_pagados']),
                'inversiones' => round($t['inversiones']), 'no_deducibles' => round($t['no_deducibles']),
                'retenciones' => ['isr' => round($t['isr_retenido_terceros']), 'iva' => round($t['iva_retenido_terceros']), 'isr_salarios' => round($t['isr_retenido_salarios'])]];
        }

        $this->avisosDelMes($regimen, $p, $hojas[$hasta], $ejercicio, $hasta);

        return $hojas;
    }

    /** ISR del mes según el régimen; null en a_cargo si no se puede calcular. */
    private function isr(?string $regimen, array $p, array $t, array $acum, int $ejercicio, int $mes): array
    {
        if ($regimen === '601') {
            if ($p['coeficiente'] === null) {
                return ['tipo' => '601', 'ingresos' => round($acum['ingresos_devengados']), 'a_cargo' => null];
            }
            $utilidad = round(round($acum['ingresos_devengados']) * $p['coeficiente']);
            $base = max(0, $utilidad - round($p['perdidas']));
            $causado = round($base * self::TASA_MORALES / 100);

            return ['tipo' => '601', 'ingresos' => round($acum['ingresos_devengados']), 'coeficiente' => $p['coeficiente'], 'utilidad' => $utilidad,
                'perdidas' => round($p['perdidas']), 'base' => $base, 'causado' => $causado, 'pagos_anteriores' => round($acum['pagos']),
                'retenido' => round($acum['isr_retenido_clientes']), 'a_cargo' => max(0, $causado - round($acum['pagos']) - round($acum['isr_retenido_clientes']))];
        }
        if ($regimen === '612') {
            $ingresos = round($acum['ingresos_cobrados']);
            $deducciones = round($acum['gastos_pagados']);
            $base = max(0, $ingresos - $deducciones - round($p['perdidas']));
            $causado = round(DeclaracionSat::isrTarifa($base, $ejercicio, $mes));

            return ['tipo' => '612', 'ingresos' => $ingresos, 'deducciones' => $deducciones, 'perdidas' => round($p['perdidas']), 'base' => $base, 'causado' => $causado,
                'pagos_anteriores' => round($acum['pagos']), 'retenido' => round($acum['isr_retenido_clientes']),
                'a_cargo' => max(0, $causado - round($acum['pagos']) - round($acum['isr_retenido_clientes']))];
        }
        if ($regimen === '626') {
            $ingresos = round($t['ingresos_cobrados']);
            $tasa = $ingresos > 0 ? (collect(self::TASAS_RESICO)->first(fn ($r) => $ingresos <= $r[0])[1] ?? null) : 0.0;
            $causado = $tasa === null ? null : round($ingresos * $tasa / 100);

            return ['tipo' => '626', 'ingresos' => $ingresos, 'tasa' => $tasa, 'causado' => $causado, 'retenido' => round($t['isr_retenido_clientes']),
                'a_cargo' => $causado === null ? null : max(0, $causado - round($t['isr_retenido_clientes']))];
        }
        if ($regimen === '606') {
            $ingresos = round($t['ingresos_cobrados']);
            $deducciones = $p['deduccion_ciega'] ? round($ingresos * self::DEDUCCION_CIEGA / 100) : round($t['gastos_pagados']);
            $base = max(0, $ingresos - $deducciones);
            $causado = round(DeclaracionSat::isrTarifa($base, $ejercicio, 1));

            return ['tipo' => '606', 'ingresos' => $ingresos, 'deducciones' => $deducciones, 'ciega' => $p['deduccion_ciega'], 'base' => $base,
                'causado' => $causado, 'retenido' => round($t['isr_retenido_clientes']), 'a_cargo' => max(0, $causado - round($t['isr_retenido_clientes']))];
        }

        return ['tipo' => null, 'a_cargo' => null];
    }

    private function avisosDelMes(?string $regimen, array $p, array $hoja, int $ejercicio, int $mes): void
    {
        $pendientes = $this->c->cfdis()->where('estado', 'pendiente')->whereYear('fecha', $ejercicio)->whereMonth('fecha', $mes)->count();
        if ($pendientes) {
            $this->avisos[] = trans_choice('{1} Hay 1 CFDI del mes sin contabilizar: no cuenta.|[2,*] Hay :n CFDI del mes sin contabilizar: no cuentan.', $pendientes, ['n' => $pendientes]);
        }
        if (($efos = Lista69B::gastoDefinitivo($this->c, $ejercicio, $mes)) > 0) {
            $this->avisos[] = __('Hay :m en facturas de proveedores definitivos de la lista 69-B: no tienen efectos fiscales. Quítalos de las deducciones y del IVA acreditable, salvo que el contribuyente demuestre la operación.', ['m' => '$'.number_format($efos)]);
        }
        $nomina = $this->c->polizas()->where('origen', PolizaNomina::ORIGEN)->where('ejercicio', $ejercicio)->where('periodo', $mes)->exists();
        $cuota = (new PolizaCuotas($this->c))->del($ejercicio, $mes);
        if ($nomina && ! $cuota) {
            $this->avisos[] = __('Hay nómina en el mes pero faltan las cuotas patronales y el impuesto sobre nóminas: captúralos abajo.');
        }
        if (in_array($regimen, ['612', '606'], true) && $cuota && ! $cuota->poliza_pago_id) {
            $this->avisos[] = __('Las cuotas patronales del mes no tienen fecha de pago: se deducen hasta que se pagan.');
        }
        if ($regimen === null) {
            $this->avisos[] = __('El ISR se calcula para los regímenes 601 (persona moral), 612, 626 y 606 (personas físicas). Revisa el régimen de este contribuyente; el IVA sí se calcula.');
        }
        if ($regimen === '601' && $p['coeficiente'] === null) {
            $this->avisos[] = __('Captura el coeficiente de utilidad de la última declaración anual para calcular el ISR.');
        }
        if ($regimen === '626' && $hoja['isr']['a_cargo'] === null) {
            $this->avisos[] = __('Los ingresos del mes pasan de 3.5 millones: ya no tributa en RESICO.');
        }
        if ($hoja['inversiones'] > 0) {
            $this->avisos[] = __('Hay :m en inversiones (uso I01 a I08): no se deducen completas en el mes; agrega su depreciación como deducción.', ['m' => '$'.number_format($hoja['inversiones'])]);
        }
        if ($hoja['iva']['actos_exentos'] > 0 && $hoja['iva']['acreditable'] > 0) {
            $this->avisos[] = __('Hay actos exentos: el IVA acreditable puede tener que ser proporcional.');
        }
        if ($hoja['iva']['actos8'] > 0) {
            $this->avisos[] = __('Hay ventas al 8% (estímulo de la región fronteriza): revisa que el contribuyente esté inscrito al estímulo.');
        }
    }
}

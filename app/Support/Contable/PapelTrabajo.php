<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Services\DeclaracionSat;
use Illuminate\Support\Facades\DB;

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
 *  - 626 RESICO personas morales: ingresos cobrados − deducciones pagadas −
 *    PTU pagada − pérdidas, acumulados, × 30% − pagos anteriores (art. 211).
 * PTU pagada (recibos con percepción 003 más la capturada aparte): no es
 * deducción; se resta de la base en 612 y RESICO PM desde que se paga y en 601
 * por octavos de mayo a diciembre (art. 14 fr. II).
 *  - 606 arrendamiento: ingresos del mes − 35% (deducción ciega) o los gastos,
 *    con la tarifa mensual (art. 116).
 * IVA: cobrado − retenido por clientes − acreditable − saldo a favor anterior.
 * Con actos exentos, el IVA pagado se acredita en la proporción de actos
 * gravados (16, 8 y 0%) entre el total del mes (art. 5 fr. V LIVA), o con la
 * proporción fija del ejercicio anterior si se captura (art. 5-B); lo que no se
 * acredita de los gastos se deduce para ISR. El IVA de gastos marcados sólo para
 * actos gravados se acredita completo y el de sólo para exentos no se acredita
 * (`DestinoIva`). El IVA de las inversiones se ajusta cada mes si la proporción
 * cambia más de 3% (art. 5-A, `AjusteIva5A`).
 *
 * Otros ingresos de personas morales (productos financieros 702 y otros
 * productos 704 de las pólizas, sin los que ya vienen de una factura emitida):
 * se acumulan en 601 (con la revaluación cambiaria, devengada) y en 626 PM (sin
 * ella: no está cobrada). No cuentan para la proporción de IVA (art. 5 fr. VI).
 *
 * Inversiones: no se deducen al pagarse; 612 y 606 (sin deducción ciega)
 * deducen su depreciación (`Depreciacion`, pestaña Activos fijos).
 */
class PapelTrabajo
{
    public const REGIMENES = [
        '601' => 'General de Ley Personas Morales', '612' => 'Actividades Empresariales y Profesionales',
        '626' => 'Régimen Simplificado de Confianza', '606' => 'Arrendamiento',
    ];

    /** Art. 113-E LISR: ingresos del mes hasta → tasa %. Desde 2027 el último tramo llega a 5 millones (DOF 13/11/2026). */
    public const TASAS_RESICO = [[25000.00, 1.00], [50000.00, 1.10], [83333.33, 1.50], [208333.33, 2.00], [3500000.00, 2.50]];

    /** Tope de ingresos de RESICO por ejercicio: [personas físicas, personas morales] (arts. 113-E y 206). */
    public static function topesResico(int $ejercicio): array
    {
        return $ejercicio >= 2027 ? [5000000.00, 50000000.00] : [3500000.00, 35000000.00];
    }

    public static function tasasResico(int $ejercicio): array
    {
        $tasas = self::TASAS_RESICO;
        $tasas[4][0] = self::topesResico($ejercicio)[0];

        return $tasas;
    }

    public const TASA_MORALES = 30;

    public const DEDUCCION_CIEGA = 35;

    private const CAMPOS = ['ingresos_cobrados', 'ingresos_devengados', 'actos16', 'actos8', 'actos0', 'actos_exentos', 'actos_no_objeto',
        'iva_cobrado', 'iva_retenido_clientes', 'isr_retenido_clientes', 'gastos_pagados', 'inversiones', 'no_deducibles',
        'iva_acreditable', 'iva_inversiones', 'iva_solo_gravados', 'iva_gravados_inv', 'iva_solo_exentos', 'iva_exentos_inv',
        'otros_ingresos', 'otros_revaluacion', 'iva_retenido_terceros', 'isr_retenido_terceros', 'isr_retenido_salarios', 'ptu_pagada', 'nomina_no_deducible'];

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
            $r === '626' => '626',
            in_array($r, ['612', '606'], true) && ! $moral => $r,
            default => null,
        };
    }

    public function moral(): bool
    {
        return strlen($this->c->rfc) === 12;
    }

    /** @return array{coeficiente: ?float, perdidas: float, saldo_iva: float, deduccion_ciega: bool, factor_iva: ?float, ptu_otra: float, ptu_otra_mes: int, renta_gravable: ?float, ptu_excluidos: array} */
    public function parametros(int $ejercicio): array
    {
        $p = $this->c->parametros_fiscales[(string) $ejercicio] ?? [];

        return ['coeficiente' => isset($p['coeficiente']) ? (float) $p['coeficiente'] : null, 'perdidas' => (float) ($p['perdidas'] ?? 0),
            'saldo_iva' => (float) ($p['saldo_iva'] ?? 0), 'deduccion_ciega' => (bool) ($p['deduccion_ciega'] ?? true),
            'factor_iva' => isset($p['factor_iva']) ? (float) $p['factor_iva'] : null,
            'ptu_otra' => (float) ($p['ptu_otra'] ?? 0), 'ptu_otra_mes' => (int) ($p['ptu_otra_mes'] ?? 5),
            'renta_gravable' => isset($p['renta_gravable']) ? (float) $p['renta_gravable'] : null, 'ptu_excluidos' => (array) ($p['ptu_excluidos'] ?? [])];
    }

    public function guardarParametros(int $ejercicio, array $datos): void
    {
        $this->guardar($ejercicio, [
            'coeficiente' => $datos['coeficiente'] ?? null, 'perdidas' => $datos['perdidas'] ?? null,
            'saldo_iva' => $datos['saldo_iva'] ?? null, 'deduccion_ciega' => (bool) ($datos['deduccion_ciega'] ?? false),
            'factor_iva' => $datos['factor_iva'] ?? null, 'ptu_otra' => $datos['ptu_otra'] ?? null,
            'ptu_otra_mes' => ($datos['ptu_otra'] ?? null) ? ($datos['ptu_otra_mes'] ?? null) : null,
        ]);
    }

    /** Cambia sólo los datos dados del ejercicio; vacío quita el dato. */
    public function guardar(int $ejercicio, array $cambios): void
    {
        $todos = $this->c->parametros_fiscales ?? [];
        $todos[(string) $ejercicio] = array_filter(array_merge($todos[(string) $ejercicio] ?? [], $cambios), fn ($v) => $v !== null && $v !== '' && $v !== []);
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
        $cfdis = $this->c->cfdis()->where('estado', 'contabilizado')->sinCancelar()->whereIn('tipo_comprobante', ['I', 'E', 'P', 'N'])
            ->whereHas('poliza', fn ($q) => $q->where('ejercicio', $ejercicio)->where('periodo', '<=', 12))
            ->with('poliza:id,periodo,origen')->get();
        $destinos = DestinoIva::mapa($this->c, $cfdis);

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
                $ingreso = $base - $m('ieps'); // el IEPS trasladado va en la base del IVA, pero no es ingreso
                if ($es !== 'P') {
                    $t['ingresos_devengados'] += $ingreso;
                }
                if ($cobrado) {
                    $t['ingresos_cobrados'] += $ingreso;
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
                    $inversion = str_starts_with($uso, 'I');
                    if ($inversion) {
                        $t['iva_inversiones'] += $iva;
                    }
                    if ($destino = $destinos[$cfdi->id] ?? null) {
                        $solo = $destino === DestinoIva::GRAVADOS ? 'gravados' : 'exentos';
                        $t['iva_solo_'.$solo] += $iva;
                        $t['iva_'.$solo.'_inv'] += $inversion ? $iva : 0;
                    }
                }
                $t['iva_retenido_terceros'] += $m('iva_retenido');
                $t['isr_retenido_terceros'] += $m('isr_retenido');
            }
            unset($t);
        }
        $this->ventasDeMostrador($meses, $ejercicio);
        $this->cuotasPagadas($meses, $ejercicio);
        $this->otrosIngresos($meses, $ejercicio);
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
        $n = $cfdi->direccion === 'emitida' ? PolizaNomina::resumen($cfdi) : null;
        if (! $n) {
            return;
        }
        // La PTU no es deducción (art. 28 fr. XXVI): se resta aparte, ya pagada
        $ptu = ($n['ptu_gravado'] ?? 0) + ($n['ptu_exento'] ?? 0);
        $exento = $n['exento'] - ($n['ptu_exento'] ?? 0);
        $t['gastos_pagados'] += $n['gravado'] - ($n['ptu_gravado'] ?? 0) + $exento * PolizaNomina::EXENTO_DEDUCIBLE;
        $t['no_deducibles'] += $exento * (1 - PolizaNomina::EXENTO_DEDUCIBLE) + $ptu;
        $t['nomina_no_deducible'] += $exento * (1 - PolizaNomina::EXENTO_DEDUCIBLE);
        $t['ptu_pagada'] += $ptu;
        $t['isr_retenido_salarios'] += $n['isr'];
    }

    /**
     * Personas morales: abonos menos cargos a productos financieros (702) y otros
     * productos (704) por mes, fuera de las pólizas de una factura emitida (ya
     * cuentan como ingreso) y de apertura, cierre y traspaso. La revaluación de
     * moneda extranjera va aparte: es devengada pero no cobrada.
     */
    private function otrosIngresos(array &$meses, int $ejercicio): void
    {
        if (! $this->moral()) {
            return;
        }
        DB::table('poliza_movimientos as m')->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->join('cuentas_contables as c', 'c.id', '=', 'm.cuenta_contable_id')
            ->where('p.contribuyente_id', $this->c->id)->where('p.ejercicio', $ejercicio)->where('p.periodo', '<=', 12)
            ->whereNotIn('p.origen', ['apertura', 'cierre', 'traspaso'])
            ->where(fn ($w) => $w->where('c.codigo_agrupador', 'like', '702%')->orWhere('c.codigo_agrupador', 'like', '704%'))
            ->whereNotExists(fn ($q) => $q->from('cfdis_contables as f')->whereColumn('f.poliza_id', 'p.id')
                ->where('f.direccion', 'emitida')->whereIn('f.tipo_comprobante', ['I', 'E']))
            ->groupBy('p.periodo', 'revaluacion')
            ->selectRaw('p.periodo, p.origen = ? revaluacion, SUM(m.abono - m.cargo) monto', [RevaluacionCambiaria::ORIGEN])
            ->get()->each(function ($r) use (&$meses) {
                $meses[(int) $r->periodo][$r->revaluacion ? 'otros_revaluacion' : 'otros_ingresos'] += (float) $r->monto;
            });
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
        $depreciacion = (new Depreciacion($this->c))->fiscalPorMes($ejercicio);
        $totales[min(max($p['ptu_otra_mes'], 1), 12)]['ptu_pagada'] += $p['ptu_otra'];
        $acum = array_fill_keys(['ingresos_cobrados', 'ingresos_devengados', 'otros_ingresos', 'otros_revaluacion', 'gastos_pagados', 'deduccion_inversiones', 'ptu_pagada', 'nomina_no_deducible', 'isr_retenido_clientes', 'pagos'], 0.0);
        $saldoIva = $p['saldo_iva'];
        $ajuste5a = new AjusteIva5A($this->c);
        $ajustes = $ajuste5a->delEjercicio($ejercicio, $totales);
        array_push($this->avisos, ...$ajuste5a->avisos);
        $hojas = [];

        for ($mes = 1; $mes <= $hasta; $mes++) {
            $t = $totales[$mes];
            [$factor, $pagado, $acreditable, $sinAcreditarGastos] = $this->proporcionIva($t, $p['factor_iva']);
            $sinAcreditar = $pagado - $acreditable;
            // lo que no se acredita de los gastos (no de las inversiones) se deduce para ISR
            $t['gastos_pagados'] += $sinAcreditarGastos;
            $t['deduccion_inversiones'] = $depreciacion[$mes];
            foreach (['ingresos_cobrados', 'ingresos_devengados', 'otros_ingresos', 'otros_revaluacion', 'gastos_pagados', 'deduccion_inversiones', 'ptu_pagada', 'nomina_no_deducible', 'isr_retenido_clientes'] as $k) {
                $acum[$k] += $t[$k];
            }
            $isr = $this->isr($regimen, $p, $t, $acum, $ejercicio, $mes);
            $acum['pagos'] += $isr['a_cargo'] ?? 0;

            $aj = $ajustes[$mes];
            $neto = round($t['iva_cobrado']) - round($t['iva_retenido_clientes']) - $acreditable + round($aj['reintegro']) - round($aj['incremento']);
            $acredita = $neto > 0 ? min($neto, round($saldoIva)) : 0;
            $iva = [
                'actos16' => round($t['actos16']), 'actos8' => round($t['actos8']), 'actos0' => round($t['actos0']),
                'actos_exentos' => round($t['actos_exentos']), 'actos_no_objeto' => round($t['actos_no_objeto']),
                'cobrado' => round($t['iva_cobrado']), 'retenido' => round($t['iva_retenido_clientes']),
                'pagado' => $pagado, 'factor' => $factor, 'no_acreditable' => $sinAcreditar, 'acreditable' => $acreditable,
                'solo_gravados' => $p['factor_iva'] === null ? round($t['iva_solo_gravados']) : 0,
                'solo_exentos' => $p['factor_iva'] === null ? round($t['iva_solo_exentos']) : 0,
                'reintegro_5a' => round($aj['reintegro']), 'incremento_5a' => round($aj['incremento']), 'detalle_5a' => $aj['detalle'],
                'neto' => $neto, 'saldo_anterior' => round($saldoIva), 'acredita_saldo' => $acredita,
                'a_cargo' => max(0, $neto - $acredita), 'a_favor' => max(0, -$neto),
            ];
            $saldoIva = $saldoIva - $acredita + max(0, -$neto);

            $hojas[$mes] = ['mes' => $mes, 'isr' => $isr, 'iva' => $iva, 'gastos_pagados' => round($t['gastos_pagados']),
                'inversiones' => round($t['inversiones']), 'deduccion_inversiones' => round($t['deduccion_inversiones']), 'no_deducibles' => round($t['no_deducibles']),
                'retenciones' => ['isr' => round($t['isr_retenido_terceros']), 'iva' => round($t['iva_retenido_terceros']), 'isr_salarios' => round($t['isr_retenido_salarios'])]];
        }

        $this->avisosDelMes($regimen, $p, $hojas[$hasta], $ejercicio, $hasta);

        return $hojas;
    }

    /**
     * Proporción del IVA pagado que se acredita: 1 sin actos exentos; con ellos,
     * actos gravados ÷ total de actos del mes, o la fija del art. 5-B. Sin la
     * fija, el IVA de lo marcado sólo para gravados va completo y el de sólo
     * para exentos no se acredita; la proporción es para lo indistinto.
     *
     * @return array{0: ?float, 1: float, 2: float, 3: float} [proporción o null si es completo, IVA pagado, acreditable, no acreditable de gastos]
     */
    private function proporcionIva(array $t, ?float $fija): array
    {
        $pagado = round($t['iva_acreditable']);
        $gravados = $t['actos16'] + $t['actos8'] + $t['actos0'];
        $exentos = $t['actos_exentos'];
        $factor = match (true) {
            $fija !== null => $fija,
            $exentos > 0.005 => $gravados > 0 ? round(min(1, $gravados / ($gravados + $exentos)), 4) : 0.0,
            default => null,
        };
        // parte de los gastos (no inversiones) en un monto de IVA
        $deGastos = fn (float $iva, float $inv) => $iva > 0 ? 1 - $inv / $iva : 0.0;
        if ($fija !== null) {
            $acreditable = round($pagado * $fija);

            return [$factor, $pagado, $acreditable, round(($pagado - $acreditable) * $deGastos($t['iva_acreditable'], $t['iva_inversiones']))];
        }
        $soloG = round($t['iva_solo_gravados']);
        $soloE = round($t['iva_solo_exentos']);
        $indistinto = $pagado - $soloG - $soloE;
        $ivaInd = $t['iva_acreditable'] - $t['iva_solo_gravados'] - $t['iva_solo_exentos'];
        $invInd = $t['iva_inversiones'] - $t['iva_gravados_inv'] - $t['iva_exentos_inv'];
        $indAcreditable = $factor === null ? $indistinto : round($indistinto * $factor);

        return [$factor, $pagado, $soloG + $indAcreditable,
            round(($t['iva_solo_exentos'] - $t['iva_exentos_inv']) + ($indistinto - $indAcreditable) * $deGastos($ivaInd, $invInd))];
    }

    /** ISR del mes según el régimen; null en a_cargo si no se puede calcular. */
    private function isr(?string $regimen, array $p, array $t, array $acum, int $ejercicio, int $mes): array
    {
        if ($regimen === '601') {
            $otros = round($acum['otros_ingresos'] + $acum['otros_revaluacion']);
            $ingresos = round($acum['ingresos_devengados']) + $otros;
            if ($p['coeficiente'] === null) {
                return ['tipo' => '601', 'ingresos' => $ingresos, 'otros_ingresos' => $otros, 'a_cargo' => null];
            }
            $utilidad = round($ingresos * $p['coeficiente']);
            $ptu = $mes >= 5 ? round($acum['ptu_pagada'] * ($mes - 4) / 8) : 0;
            $base = max(0, $utilidad - $ptu - round($p['perdidas']));
            $causado = round($base * self::TASA_MORALES / 100);

            return ['tipo' => '601', 'ingresos' => $ingresos, 'otros_ingresos' => $otros, 'coeficiente' => $p['coeficiente'], 'utilidad' => $utilidad,
                'ptu' => $ptu, 'perdidas' => round($p['perdidas']), 'base' => $base, 'causado' => $causado, 'pagos_anteriores' => round($acum['pagos']),
                'retenido' => round($acum['isr_retenido_clientes']), 'a_cargo' => max(0, $causado - round($acum['pagos']) - round($acum['isr_retenido_clientes']))];
        }
        if ($regimen === '612') {
            $ingresos = round($acum['ingresos_cobrados']);
            $deducciones = round($acum['gastos_pagados']);
            $inversiones = round($acum['deduccion_inversiones']);
            $ptu = round($acum['ptu_pagada']);
            $base = max(0, $ingresos - $deducciones - $inversiones - $ptu - round($p['perdidas']));
            $causado = round(DeclaracionSat::isrTarifa($base, $ejercicio, $mes));

            return ['tipo' => '612', 'ingresos' => $ingresos, 'deducciones' => $deducciones, 'inversiones' => $inversiones, 'ptu' => $ptu,
                'renta_gravable' => $ingresos - $deducciones - $inversiones, 'perdidas' => round($p['perdidas']), 'base' => $base, 'causado' => $causado,
                'pagos_anteriores' => round($acum['pagos']), 'retenido' => round($acum['isr_retenido_clientes']),
                'a_cargo' => max(0, $causado - round($acum['pagos']) - round($acum['isr_retenido_clientes']))];
        }
        if ($regimen === '626' && $this->moral()) {
            $otros = round($acum['otros_ingresos']);
            $ingresos = round($acum['ingresos_cobrados']) + $otros;
            $deducciones = round($acum['gastos_pagados']);
            $inversiones = round($acum['deduccion_inversiones']);
            $ptu = round($acum['ptu_pagada']);
            $base = max(0, $ingresos - $deducciones - $inversiones - $ptu - round($p['perdidas']));
            $causado = round($base * self::TASA_MORALES / 100);

            return ['tipo' => '626M', 'ingresos' => $ingresos, 'otros_ingresos' => $otros, 'deducciones' => $deducciones, 'inversiones' => $inversiones, 'ptu' => $ptu,
                'renta_gravable' => $ingresos - $deducciones - $inversiones - round($acum['nomina_no_deducible']),
                'perdidas' => round($p['perdidas']), 'base' => $base, 'causado' => $causado, 'pagos_anteriores' => round($acum['pagos']),
                'retenido' => round($acum['isr_retenido_clientes']), 'a_cargo' => max(0, $causado - round($acum['pagos']) - round($acum['isr_retenido_clientes']))];
        }
        if ($regimen === '626') {
            $ingresos = round($t['ingresos_cobrados']);
            $tasa = $ingresos > 0 ? (collect(self::tasasResico($ejercicio))->first(fn ($r) => $ingresos <= $r[0])[1] ?? null) : 0.0;
            $causado = $tasa === null ? null : round($ingresos * $tasa / 100);

            return ['tipo' => '626', 'ingresos' => $ingresos, 'tasa' => $tasa, 'causado' => $causado, 'retenido' => round($t['isr_retenido_clientes']),
                'a_cargo' => $causado === null ? null : max(0, $causado - round($t['isr_retenido_clientes']))];
        }
        if ($regimen === '606') {
            $ingresos = round($t['ingresos_cobrados']);
            $deducciones = $p['deduccion_ciega'] ? round($ingresos * self::DEDUCCION_CIEGA / 100) : round($t['gastos_pagados'] + $t['deduccion_inversiones']);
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
        if (($cancelados = EstatusCfdi::canceladosContabilizados($this->c, $ejercicio)->count()) > 0) {
            $this->avisos[] = trans_choice('{1} Hay 1 CFDI contabilizado que el SAT reporta cancelado: no cuenta aquí. Quítalo de su póliza en la pestaña CFDI.|[2,*] Hay :n CFDI contabilizados que el SAT reporta cancelados: no cuentan aquí. Quítalos de sus pólizas en la pestaña CFDI.', $cancelados, ['n' => $cancelados]);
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
            $this->avisos[] = __('El ISR se calcula para los regímenes 601 y 626 (personas morales) y 612, 626 y 606 (personas físicas). Revisa el régimen de este contribuyente; el IVA sí se calcula.');
        }
        if ($regimen === '601' && $p['coeficiente'] === null) {
            $this->avisos[] = __('Captura el coeficiente de utilidad de la última declaración anual para calcular el ISR.');
        }
        if ($regimen === '626' && $hoja['isr']['tipo'] === '626' && $hoja['isr']['a_cargo'] === null) {
            $this->avisos[] = __('Los ingresos del mes pasan de :m: ya no tributa en RESICO.', ['m' => '$'.number_format(self::topesResico($ejercicio)[0])]);
        }
        if ($hoja['isr']['tipo'] === '626M' && $hoja['isr']['ingresos'] > self::topesResico($ejercicio)[1]) {
            $this->avisos[] = __('Los ingresos del año pasan de :m: desde el próximo ejercicio tributa en el régimen general (art. 206).', ['m' => '$'.number_format(self::topesResico($ejercicio)[1])]);
        }
        if (($sinActivo = (new Depreciacion($this->c))->facturasSinActivo($ejercicio)->count()) > 0) {
            $this->avisos[] = trans_choice('{1} Hay 1 factura de inversión (uso I01 a I08) sin dar de alta como activo fijo: dala de alta en la pestaña Activos fijos para deducir su depreciación.|[2,*] Hay :n facturas de inversión (uso I01 a I08) sin dar de alta como activo fijo: dalas de alta en la pestaña Activos fijos para deducir su depreciación.', $sinActivo, ['n' => $sinActivo]);
        }
        if ($hoja['iva']['factor'] !== null && $hoja['iva']['pagado'] > 0) {
            $this->avisos[] = $p['factor_iva'] !== null
                ? __('El IVA pagado se acreditó con la proporción fija de :f (art. 5-B LIVA).', ['f' => number_format($hoja['iva']['factor'], 4)])
                : __('Hay actos exentos: el IVA pagado se acreditó en la proporción de actos gravados del mes (:f, art. 5 fr. V LIVA). Si un gasto sirve sólo a actos gravados (se acredita completo) o sólo a exentos (no se acredita), márcalo en la pestaña CFDI.', ['f' => number_format($hoja['iva']['factor'], 4)]);
        }
        if ($hoja['iva']['reintegro_5a'] || $hoja['iva']['incremento_5a']) {
            $this->avisos[] = __('La proporción de actos gravados cambió más de 3% contra la del mes en que se acreditó el IVA de inversiones: va el ajuste del art. 5-A (detalle abajo del IVA). El incremento es opcional; quítalo de la declaración si el contribuyente no lo aplica.');
        }
        if ($hoja['iva']['actos8'] > 0) {
            $this->avisos[] = __('Hay ventas al 8% (estímulo de la región fronteriza): revisa que el contribuyente esté inscrito al estímulo.');
        }
    }
}

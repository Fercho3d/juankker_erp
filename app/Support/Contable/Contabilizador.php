<?php

namespace App\Support\Contable;

use App\Models\CentroCosto;
use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\DocumentoRelacionado;
use App\Models\Poliza;
use App\Models\ReglaContable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Convierte cada CFDI en su póliza.
 *
 * - Emitida PUE: ingresos; cargo a bancos y abono a ingresos e IVA trasladado cobrado.
 * - Emitida PPD: diario; cargo al cliente y abono a ingresos e IVA trasladado no cobrado.
 * - Recibida PUE: egresos; cargo al gasto e IVA acreditable pagado, abono a bancos.
 * - Recibida PPD: diario; cargo al gasto e IVA pendiente de pago, abono al proveedor.
 * - Nota de crédito (E): lo mismo al revés.
 * - Complemento de pago (P): el cobro o pago contra el cliente o proveedor, y el IVA
 *   pasa de no cobrado a cobrado (o de pendiente a pagado). Si la factura es en otra
 *   moneda, el cliente o proveedor se salda al tipo de cambio de la factura y la
 *   diferencia con el del pago va a utilidad o pérdida cambiaria.
 * - Recibo de nómina emitido (N): a la póliza de nómina de su periodo (`PolizaNomina`).
 * - Retenciones: las que le hicieron al contribuyente van a impuestos a favor; las
 *   que él hizo, a impuestos retenidos por pagar.
 *
 * La cuenta del ingreso o del gasto sale de las reglas (por RFC y uso del CFDI, por
 * RFC, por uso) y si no, del uso del CFDI; el centro de costo, del que eligió el
 * contador o de la regla, y sólo va en ese renglón. Lo que no se puede decidir solo queda
 * pendiente con su motivo, para que el contador elija la cuenta.
 */
class Contabilizador
{
    /** Cuenta del gasto según el uso del CFDI, cuando no hay regla. */
    private const GASTO_POR_USO = [
        'G01' => 'compras', 'G02' => 'devoluciones_compras', 'G03' => 'gastos',
        'S01' => 'gastos_no_deducibles', 'I02' => 'activo_mobiliario', 'I04' => 'activo_computo',
    ];

    /** Impuestos locales (complemento implocal): trasladados o retenidos por pagar, y retenidos al contribuyente. */
    private const LOCALES_POR_PAGAR = '213.05';

    private const LOCALES_GASTO = '601.58';

    private Catalogo $catalogo;

    public function __construct(private Contribuyente $contribuyente)
    {
        $this->catalogo = new Catalogo($contribuyente);
    }

    /** @return array{contabilizados: int, pendientes: int} */
    public function pendientes(): array
    {
        $hechos = 0;
        $this->contribuyente->cfdis()->where('estado', 'pendiente')->orderBy('fecha')->orderBy('id')
            ->each(function (CfdiContable $cfdi) use (&$hechos) {
                $hechos += $this->contabilizar($cfdi) ? 1 : 0;
            });

        return ['contabilizados' => $hechos, 'pendientes' => $this->contribuyente->cfdis()->where('estado', 'pendiente')->count()];
    }

    /** Arma la póliza del CFDI; si falta algo, lo deja pendiente con el motivo. */
    public function contabilizar(CfdiContable $cfdi, ?CuentaContable $cuenta = null, ?CentroCosto $centro = null): ?Poliza
    {
        if ($cfdi->estado === 'contabilizado') {
            return $cfdi->poliza;
        }
        if ($cfdi->tipo_comprobante === 'N' && $cfdi->direccion === 'emitida') {
            return (new PolizaNomina($this->contribuyente))->contabilizar($cfdi);
        }
        if (in_array($cfdi->tipo_comprobante, ['N', 'T'], true)) {
            $cfdi->update(['estado' => 'ignorado', 'motivo' => $cfdi->tipo_comprobante === 'N'
                ? __('Recibo de nómina que le pagaron a este RFC: no lleva póliza.') : __('Carta porte de traslado: no mueve dinero.')]);

            return null;
        }
        if ($polizaId = OperacionErp::polizaDeLaVenta($cfdi)) {
            $cfdi->update(['estado' => 'contabilizado', 'motivo' => __('Ya está en las ventas de mostrador del día.'), 'poliza_id' => $polizaId]);

            return Poliza::find($polizaId);
        }

        if (! $cuenta && $this->esDeduccionPersonal($cfdi) && $cfdi->motivo === null && ! $this->regla($cfdi)) {
            $cfdi->update(['estado' => 'ignorado', 'motivo' => __('Deducción personal (uso :u): no es gasto del negocio, cuenta en la declaración anual. Si sí va en la contabilidad, reactívalo y elige la cuenta.', ['u' => $cfdi->uso_cfdi])]);

            return null;
        }

        $plan = $cfdi->tipo_comprobante === 'P' ? $this->pago($cfdi) : $this->comprobante($cfdi, $cuenta, $centro);
        if (is_string($plan)) {
            $cfdi->update(['estado' => 'pendiente', 'motivo' => $plan]);

            return null;
        }

        return $this->guardar($cfdi, ...$plan);
    }

    /** @return array{0: string, 1: string, 2: array}|string [tipo, concepto, movimientos [cuenta, cargo, abono, centro]] o el motivo para dejarlo pendiente */
    private function comprobante(CfdiContable $cfdi, ?CuentaContable $elegida, ?CentroCosto $centroElegido = null): array|string
    {
        $tc = in_array($cfdi->moneda, ['MXN', 'XXX', ''], true) ? 1.0 : (float) $cfdi->tipo_cambio;
        if ($tc <= 0) {
            return __('Viene en :m sin tipo de cambio.', ['m' => $cfdi->moneda]);
        }
        $m = fn ($v) => round($v * $tc, 2);
        $base = $m($cfdi->subtotal - $cfdi->descuento);
        $iva = $m($cfdi->iva_trasladado);
        $ivaRet = $m($cfdi->iva_retenido);
        $isrRet = $m($cfdi->isr_retenido);
        $d = $this->desglose($cfdi);
        $ieps = $m($d['ieps'] ?? 0);
        $locTras = $m($d['locales_trasladados'] ?? 0);
        $locRet = $m($d['locales_retenidos'] ?? 0);
        // Lo que el total trae aparte de base, IVA y retenciones federales (IEPS, locales…)
        $otros = round($m($cfdi->total) - ($base + $iva - $ivaRet - $isrRet), 2);
        $emitida = $cfdi->direccion === 'emitida';
        $nota = $cfdi->tipo_comprobante === 'E';
        $ppd = $cfdi->metodo_pago === 'PPD';

        $regla = $elegida ? null : $this->regla($cfdi);
        $cuenta = $elegida ?? $regla?->cuenta ?? $this->cuentaPorOmision($cfdi);
        $centro = $elegida ? $centroElegido?->id : $regla?->centro_costo_id;
        if (is_string($cuenta)) {
            return $cuenta;
        }

        // Ingreso sin IVA con tasa 0% y exento a la vez: [cuenta, parte de la base] por cada uno
        $ingresos = is_array($cuenta) ? $cuenta : [[$cuenta, 1.0]];
        $cuenta = $ingresos[0][0];
        if ($emitida) {
            if (abs($otros - ($ieps + $locTras - $locRet)) > 0.05) {
                return __('Trae otros impuestos (IEPS retenido u otros): elige cómo registrarla a mano.');
            }
            [$contra, $divisa] = $ppd ? [$this->tercero($cfdi, 'clientes'), null] : $this->banco($cfdi->moneda, $cfdi->total, $tc);
            $ivaCta = $this->catalogo->rol($ppd ? 'iva_trasladado_no_cobrado' : 'iva_trasladado_cobrado');
            $lineas = [
                [$contra, $base + $iva + $ieps + $locTras - $locRet - $ivaRet - $isrRet, 0, null, $divisa],
                [$this->catalogo->rol('isr_retenido_a_favor'), $isrRet, 0],
                [$this->catalogo->rol('iva_retenido_a_favor'), $ivaRet, 0],
                // Retenciones locales (5 al millar, etc.): gasto del contribuyente
                [$locRet ? $this->catalogo->porAgrupador(self::LOCALES_GASTO) : null, $locRet, 0],
                ...$this->repartir($ingresos, $base, $centro),
                [$ivaCta, 0, $iva],
                [$ieps ? $this->catalogo->porAgrupador($ppd ? '209.02' : '208.02') : null, 0, $ieps],
                [$locTras ? $this->catalogo->porAgrupador(self::LOCALES_POR_PAGAR) : null, 0, $locTras],
            ];
            $tipo = $ppd ? 'D' : ($nota ? 'E' : 'I');
            $concepto = ($nota ? __('Nota de crédito a') : __('Factura a')).' '.$cfdi->nombreTercero();
        } else {
            // IEPS u otros impuestos que no se acreditan van al costo del gasto; lo
            // que el contribuyente retuvo de impuestos locales lo debe enterar
            [$contra, $divisa] = $ppd ? [$this->tercero($cfdi, 'proveedores'), null] : $this->banco($cfdi->moneda, $cfdi->total, $tc);
            $ivaCta = $this->catalogo->rol($ppd ? 'iva_acreditable_por_pagar' : 'iva_acreditable_pagado');
            $lineas = [
                [$cuenta, $base + $otros + $locRet, 0, $centro],
                [$ivaCta, $iva, 0],
                [$this->catalogo->rol('isr_retenido_por_pagar'), 0, $isrRet],
                [$this->catalogo->rol('iva_retenido_por_pagar'), 0, $ivaRet],
                [$locRet ? $this->catalogo->porAgrupador(self::LOCALES_POR_PAGAR) : null, 0, $locRet],
                [$contra, 0, $base + $otros + $iva - $ivaRet - $isrRet, null, $divisa],
            ];
            $tipo = $ppd ? 'D' : ($nota ? 'I' : 'E');
            $concepto = ($nota ? __('Nota de crédito de') : __('Factura de')).' '.$cfdi->nombreTercero();
        }

        // La nota de crédito es el mismo asiento al revés
        if ($nota) {
            $lineas = array_map(fn ($l) => [$l[0], $l[2], $l[1], $l[3] ?? null, $l[4] ?? null], $lineas);
        }

        return [$tipo, $concepto, $lineas];
    }

    private function pago(CfdiContable $cfdi): array|string
    {
        $p = $cfdi->pago;
        if (! $p || empty($p['con_totales'])) {
            return __('Complemento de pago sin totales (versión 1.0): regístralo a mano.');
        }
        $monto = round((float) $p['monto'], 2);
        $iva = round((float) $p['iva'], 2);
        $ieps = round((float) ($this->desglose($cfdi)['ieps'] ?? 0), 2);
        // Lo que vale en libros (al tipo de cambio de la factura) menos lo que vale al del pago
        [$dif, $difIva] = $this->diferenciaCambiaria($cfdi);
        $cambiaria = round($dif - $difIva, 2);
        // Cobrado o pagado en otra moneda: a la cuenta de bancos de esa moneda, si hay una
        [$banco, $divisa] = $this->banco($p['moneda'] ?? null, (float) ($p['monto_me'] ?? 0), (float) ($p['tipo_cambio'] ?? 0));

        if ($cfdi->direccion === 'emitida') {
            return ['I', __('Cobro de').' '.$cfdi->nombreTercero(), [
                [$banco, $monto, 0, null, $divisa],
                [$this->tercero($cfdi, 'clientes'), 0, $monto + $dif],
                [$this->catalogo->rol('iva_trasladado_no_cobrado'), $iva + $difIva, 0],
                [$this->catalogo->rol('iva_trasladado_cobrado'), 0, $iva],
                [$ieps ? $this->catalogo->porAgrupador('209.02') : null, $ieps, 0],
                [$ieps ? $this->catalogo->porAgrupador('208.02') : null, 0, $ieps],
                [$cambiaria ? $this->cambiaria($cambiaria > 0) : null, max($cambiaria, 0), max(-$cambiaria, 0)],
            ]];
        }

        return ['E', __('Pago a').' '.$cfdi->nombreTercero(), [
            [$this->tercero($cfdi, 'proveedores'), $monto + $dif, 0],
            [$banco, 0, $monto, null, $divisa],
            [$this->catalogo->rol('iva_acreditable_pagado'), $iva, 0],
            [$this->catalogo->rol('iva_acreditable_por_pagar'), 0, $iva + $difIva],
            [$cambiaria ? $this->cambiaria($cambiaria < 0) : null, max(-$cambiaria, 0), max($cambiaria, 0)],
        ]];
    }

    /**
     * Facturas en otra moneda que salda el pago: [total, IVA] de (tipo de cambio
     * de la factura − tipo de cambio del pago) × lo pagado. Las que no están
     * aquí o no traen tipo de cambio cuentan al del pago (sin diferencia).
     *
     * @return array{0: float, 1: float}
     */
    private function diferenciaCambiaria(CfdiContable $pago): array
    {
        $dif = $difIva = 0.0;
        $docs = DocumentoRelacionado::where('cfdi_contable_id', $pago->id)->where('tipo', 'pago')
            ->whereNotIn('moneda', ['MXN', 'XXX', ''])->whereNotNull('tipo_cambio_pago')->where('equivalencia', '>', 0)->get();
        if ($docs->isEmpty()) {
            return [0.0, 0.0];
        }
        $facturas = $this->contribuyente->cfdis()->where('direccion', $pago->direccion)->where('tipo_comprobante', 'I')
            ->whereIn('uuid', $docs->pluck('uuid_documento'))->get()->keyBy(fn ($f) => strtoupper($f->uuid));
        foreach ($docs as $d) {
            $f = $facturas[$d->uuid_documento] ?? null;
            if (! $f || $f->moneda !== $d->moneda || (float) $f->tipo_cambio <= 0 || (float) $f->total <= 0) {
                continue;
            }
            $delta = $d->importe * ((float) $f->tipo_cambio - $d->tipo_cambio_pago / $d->equivalencia);
            $dif += $delta;
            $difIva += $delta * (float) $f->iva_trasladado / (float) $f->total;
        }

        return [round($dif, 2), round($difIva, 2)];
    }

    /**
     * Cuenta de bancos para un cobro o pago: la de esa moneda si el
     * contribuyente tiene exactamente una (con el importe en divisas), si no
     * la del rol `bancos` en pesos.
     *
     * @return array{0: ?CuentaContable, 1: ?array{0: string, 1: float, 2: float}}
     */
    /**
     * Desglose de impuestos del CFDI. Los que se subieron antes de que se
     * leyeran el IEPS y los impuestos locales se releen del XML una vez.
     */
    private function desglose(CfdiContable $cfdi): array
    {
        $d = $cfdi->impuestos ?? [];
        if (! array_key_exists('ieps', $d) && $cfdi->xml_path && Storage::disk('local')->exists($cfdi->xml_path)
            && ($nuevo = ImportadorCfdi::desglose(Storage::disk('local')->get($cfdi->xml_path)))) {
            $d = array_merge($d, $nuevo);
            $cfdi->update(['impuestos' => $d]);
        }

        return $d;
    }

    private function banco(?string $moneda, float $importe, float $tc): array
    {
        $cuenta = $importe > 0 && $tc > 0 ? (new BancosDivisas($this->contribuyente))->cuentaDe($moneda) : null;

        return $cuenta ? [$cuenta, [$moneda, round($importe, 2), $tc]] : [$this->catalogo->rol('bancos'), null];
    }

    private function cambiaria(bool $perdida): ?CuentaContable
    {
        return $this->catalogo->cambiaria($perdida);
    }

    private function regla(CfdiContable $cfdi): ?ReglaContable
    {
        $reglas = ReglaContable::where('contribuyente_id', $cfdi->contribuyente_id)->where('direccion', $cfdi->direccion)
            ->where(fn ($q) => $q->whereNull('rfc_tercero')->orWhere('rfc_tercero', $cfdi->rfcTercero()))
            ->where(fn ($q) => $q->whereNull('uso_cfdi')->orWhere('uso_cfdi', $cfdi->uso_cfdi))
            ->with('cuenta')->get()
            ->filter(fn ($r) => $r->rfc_tercero || $r->uso_cfdi);

        // La más específica gana: RFC y uso, luego RFC, luego uso
        return $reglas->sortByDesc(fn ($r) => ($r->rfc_tercero ? 2 : 0) + ($r->uso_cfdi ? 1 : 0))->first();
    }

    private function cuentaPorOmision(CfdiContable $cfdi): CuentaContable|string|array
    {
        if ($cfdi->direccion === 'emitida') {
            if ($cfdi->tipo_comprobante === 'E') {
                $rol = 'devoluciones_ingresos';
            } elseif ($cfdi->iva_trasladado > 0) {
                $rol = 'ingresos';
            } else {
                // El XML dice si es exento o a tasa 0%: sólo se pregunta si trae los dos o ninguno
                $d = $cfdi->impuestos ?? [];
                $exento = ($d['exento'] ?? 0) > 0;
                $cero = ($d['base0'] ?? 0) > 0;
                if ($exento xor $cero) {
                    return $this->catalogo->porAgrupador($exento ? '401.07' : '401.04') ?? __('Sin IVA: elige si el ingreso es a tasa 0% o exento.');
                }
                if ($exento && $cero) {
                    $tasa0 = $this->catalogo->porAgrupador('401.04');
                    $exentos = $this->catalogo->porAgrupador('401.07');
                    $parte = $d['base0'] / ($d['base0'] + $d['exento']);

                    return $tasa0 && $exentos ? [[$tasa0, $parte], [$exentos, 1 - $parte]] : __('Sin IVA: elige si el ingreso es a tasa 0% o exento.');
                }

                return __('Sin IVA: elige si el ingreso es a tasa 0% o exento.');
            }
        } else {
            $rol = self::GASTO_POR_USO[$cfdi->uso_cfdi] ?? null;
            // Inversiones: la cuenta oficial del tipo de activo (la misma que usa Activos fijos)
            if (! $rol && ($agrupador = self::agrupadorDeInversion((string) $cfdi->uso_cfdi))) {
                return $this->catalogo->porAgrupador($agrupador)
                    ?? __('Falta en el catálogo la cuenta :a de la inversión (uso :u).', ['a' => $agrupador, 'u' => $cfdi->uso_cfdi]);
            }
            if (! $rol) {
                return $this->esDeduccionPersonal($cfdi)
                    ? __('Deducción personal (uso :u): elige la cuenta si va en la contabilidad.', ['u' => $cfdi->uso_cfdi])
                    : __('Elige la cuenta del gasto (uso :u).', ['u' => $cfdi->uso_cfdi ?: '—']);
            }
        }

        return $this->catalogo->rol($rol) ?? __('Falta en el catálogo la cuenta de ":r".', ['r' => __(Catalogo::ROLES[$rol])]);
    }

    /** Código agrupador del activo para un uso de inversión (I01–I08), de `Depreciacion::TIPOS`. */
    public static function agrupadorDeInversion(string $uso): ?string
    {
        foreach (Depreciacion::TIPOS as $t) {
            if (in_array($uso, $t[6], true)) {
                return $t[2];
            }
        }

        return null;
    }

    /** Recibida con uso D01–D10: deducción personal de la anual de una persona física. */
    private function esDeduccionPersonal(CfdiContable $cfdi): bool
    {
        return $cfdi->direccion === 'recibida' && in_array($cfdi->tipo_comprobante, ['I', 'E'], true) && str_starts_with((string) $cfdi->uso_cfdi, 'D');
    }

    /**
     * Abonos de ingreso repartidos entre cuentas; el último se lleva el redondeo.
     *
     * @param  list<array{0: CuentaContable, 1: float}>  $ingresos
     */
    private function repartir(array $ingresos, float $base, ?int $centro): array
    {
        $lineas = [];
        $resto = $base;
        foreach ($ingresos as $i => [$cuenta, $parte]) {
            $monto = $i === count($ingresos) - 1 ? $resto : round($base * $parte, 2);
            $resto = round($resto - $monto, 2);
            $lineas[] = [$cuenta, 0, $monto, $centro];
        }

        return $lineas;
    }

    private function tercero(CfdiContable $cfdi, string $rol): ?CuentaContable
    {
        return $this->catalogo->tercero($rol, $cfdi->rfcTercero(), $cfdi->nombreTercero());
    }

    private function guardar(CfdiContable $cfdi, string $tipo, string $concepto, array $lineas): ?Poliza
    {
        $lineas = array_values(array_filter($lineas, fn ($l) => round($l[1], 2) != 0 || round($l[2], 2) != 0));
        foreach ($lineas as [$cuenta]) {
            if (! $cuenta) {
                $cfdi->update(['estado' => 'pendiente', 'motivo' => __('Faltan cuentas en el catálogo (bancos, clientes, proveedores o impuestos).')]);

                return null;
            }
            if (! $cuenta->afectable) {
                $cfdi->update(['estado' => 'pendiente', 'motivo' => __('La cuenta :c es de mayor: elige una subcuenta.', ['c' => $cuenta->codigo])]);

                return null;
            }
        }
        $cargos = round(array_sum(array_column($lineas, 1)), 2);
        $abonos = round(array_sum(array_column($lineas, 2)), 2);
        if ($cargos !== $abonos || $cargos == 0) {
            $cfdi->update(['estado' => 'pendiente', 'motivo' => __('Los importes no cuadran: revísala a mano.')]);

            return null;
        }

        $fecha = $cfdi->tipo_comprobante === 'P' && ! empty($cfdi->pago['fecha']) ? $cfdi->pago['fecha'] : $cfdi->fecha->toDateString();

        return DB::transaction(function () use ($cfdi, $tipo, $concepto, $lineas, $fecha) {
            [$ejercicio, $periodo] = [(int) substr($fecha, 0, 4), (int) substr($fecha, 5, 2)];
            $numero = (int) Poliza::where(['contribuyente_id' => $cfdi->contribuyente_id, 'ejercicio' => $ejercicio, 'periodo' => $periodo, 'tipo' => $tipo])
                ->lockForUpdate()->max('numero') + 1;

            $poliza = Poliza::create([
                'organization_id' => $cfdi->organization_id, 'contribuyente_id' => $cfdi->contribuyente_id,
                'tipo' => $tipo, 'numero' => $numero, 'fecha' => $fecha, 'ejercicio' => $ejercicio, 'periodo' => $periodo,
                'concepto' => mb_substr($concepto, 0, 300), 'origen' => 'cfdi',
            ]);
            foreach ($lineas as $i => $l) {
                [$cuenta, $cargo, $abono] = $l;
                $divisa = $l[4] ?? null;
                $poliza->movimientos()->create([
                    'cuenta_contable_id' => $cuenta->id, 'centro_costo_id' => $l[3] ?? null, 'orden' => $i + 1, 'concepto' => mb_substr($concepto, 0, 300),
                    'cargo' => round($cargo, 2), 'abono' => round($abono, 2), 'uuid' => $cfdi->uuid, 'rfc' => $cfdi->rfcTercero(),
                    'moneda' => $divisa[0] ?? null, 'importe_me' => $divisa[1] ?? null, 'tipo_cambio' => $divisa[2] ?? null,
                ]);
            }
            $cfdi->update(['estado' => 'contabilizado', 'motivo' => null, 'poliza_id' => $poliza->id]);

            return $poliza;
        });
    }
}

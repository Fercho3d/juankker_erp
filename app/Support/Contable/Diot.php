<?php

namespace App\Support\Contable;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use Illuminate\Support\Collection;

/**
 * Papel de trabajo de la DIOT: lo pagado a cada proveedor en el mes, por tasa
 * de IVA, en pesos. Flujo de efectivo: cuenta lo contabilizado en el mes
 * (facturas PUE, notas de crédito PUE y complementos de pago recibidos); las
 * PPD entran cuando llega su complemento.
 *
 * Tipo de operación: 03 servicios profesionales, 06 arrendamiento, 02 compra de
 * bienes, 85 otros, según la cuenta del gasto; 87 para el proveedor global.
 *
 * El TXT de carga batch sigue el "Instructivo para el armado del archivo de
 * carga masiva" de la DIOT del SAT (enero 2025, ejercicios 2025 en adelante):
 * 54 campos separados por "|", ver txt().
 */
class Diot
{
    public const MONTOS = ['base16', 'iva16', 'base8', 'iva8', 'base0', 'exento', 'no_objeto', 'dev_base', 'dev_iva', 'iva_retenido'];

    public const RFC_GLOBAL = 'XAXX010101000';

    public const RFC_EXTRANJERO = 'XEXX010101000';

    /** Devoluciones por tasa, para el TXT (en MONTOS van sumadas). */
    private const DEVOLUCIONES = ['dev_base16', 'dev_iva16', 'dev_base8', 'dev_iva8'];

    /** El layout de 54 campos es para declaraciones de 2025 en adelante. */
    public const TXT_DESDE = 2025;

    /** @var array<int, string> */
    public array $avisos = [];

    public function __construct(private Contribuyente $contribuyente) {}

    /** @return Collection<int, array<string, mixed>> renglones por tercero y tipo de operación */
    public function del(int $anio, int $mes): Collection
    {
        $this->avisos = [];
        $cfdis = $this->contribuyente->cfdis()->where('direccion', 'recibida')->where('estado', 'contabilizado')->sinCancelar()
            ->whereHas('poliza', fn ($q) => $q->where('ejercicio', $anio)->where('periodo', $mes))
            ->with('poliza.movimientos.cuenta')->get();

        $renglones = [];
        $operacionPorRfc = [];
        foreach ($cfdis as $cfdi) {
            $es = $cfdi->tipo_comprobante;
            if (in_array($es, ['I', 'E'], true) && $cfdi->metodo_pago === 'PPD') {
                continue; // se declara al pagarse
            }
            if (! in_array($es, ['I', 'E', 'P'], true)) {
                continue;
            }
            $d = $cfdi->impuestos;
            if (! $d) {
                $this->avisos[] = __('El CFDI :u no tiene el desglose de IVA: vuelve a subir su XML.', ['u' => $cfdi->uuid]);

                continue;
            }
            if ($es === 'P' && empty($cfdi->pago['con_totales'])) {
                $this->avisos[] = __('El pago :u no trae totales (pagos 1.0): captúralo a mano.', ['u' => $cfdi->uuid]);
            }

            $rfc = $cfdi->rfc_emisor;
            $tercero = match ($rfc) {
                self::RFC_GLOBAL => '15', self::RFC_EXTRANJERO => '05', default => '04'
            };
            $operacion = $tercero === '15' ? '87' : ($operacionPorRfc[$rfc] ??= $this->operacion($cfdi));
            if ($tercero === '05') {
                $this->avisos[] = __(':n es extranjero: no va en el TXT; captúralo en la DIOT con su número de identificación fiscal y país.', ['n' => $cfdi->nombre_emisor ?: $rfc]);
            }

            $clave = "$tercero|$operacion|$rfc";
            $r = &$renglones[$clave];
            $r ??= ['tercero' => $tercero, 'operacion' => $operacion, 'rfc' => $rfc, 'nombre' => $cfdi->nombre_emisor,
                'comprobantes' => 0] + array_fill_keys([...self::MONTOS, ...self::DEVOLUCIONES], 0.0);
            $r['comprobantes']++;

            $tc = $es === 'P' ? 1.0 : ($cfdi->tipo_cambio ?: 1.0);
            if ($es === 'E') {
                foreach (['16', '8'] as $t) {
                    $r["dev_base$t"] += $d["base$t"] * $tc;
                    $r["dev_iva$t"] += $d["iva$t"] * $tc;
                }
                $r['dev_base'] += ($d['base16'] + $d['base8']) * $tc;
                $r['dev_iva'] += ($d['iva16'] + $d['iva8']) * $tc;
            } else {
                foreach (['base16', 'iva16', 'base8', 'iva8', 'base0', 'exento', 'no_objeto', 'iva_retenido'] as $k) {
                    $r[$k] += ($d[$k] ?? 0) * $tc;
                }
            }
            unset($r);
        }

        $pendientes = $this->contribuyente->cfdis()->where('direccion', 'recibida')->where('estado', 'pendiente')
            ->whereYear('fecha', $anio)->whereMonth('fecha', $mes)->count();
        if ($pendientes) {
            array_unshift($this->avisos, trans_choice('{1} Hay 1 CFDI recibido del mes sin contabilizar: no cuenta en la DIOT.|[2,*] Hay :n CFDI recibidos del mes sin contabilizar: no cuentan en la DIOT.', $pendientes, ['n' => $pendientes]));
        }

        // La DIOT va en pesos, sin centavos
        $renglones = collect($renglones)->map(function ($r) {
            foreach ([...self::MONTOS, ...self::DEVOLUCIONES] as $k) {
                $r[$k] = (int) round($r[$k]);
            }

            return $r;
        })->sortBy([['tercero', 'asc'], ['rfc', 'asc']])->values();

        // Lo que el SAT rechazaría o no sabemos de los CFDI
        foreach ($renglones as $r) {
            if ($r['dev_base16'] > $r['base16'] || $r['dev_base8'] > $r['base8']) {
                $this->avisos[] = __(':rfc tiene más devoluciones que pagos en el mes y el SAT no lo acepta: corrígelo en la DIOT.', ['rfc' => $r['rfc']]);
            }
        }
        if ($renglones->sum('base8') > 0) {
            $this->avisos[] = __('Hay pagos a la tasa del 8%: el TXT los declara en la región fronteriza norte; si son de la frontera sur, corrígelos en la DIOT.');
        }

        return $renglones;
    }

    /**
     * Archivo de carga batch, un renglón por tercero (UTF-8, sin encabezado).
     * Campos: 1-7 datos del tercero; 8-17 valor de actos (norte, sur, 16%,
     * aduana, intangibles: pagado y devoluciones); 18-27 IVA acreditable
     * (exclusivo de gravadas y por proporción, mismo orden); 28-47 IVA no
     * acreditable; 48 IVA retenido; 49 importación exenta; 50 exentos; 51 tasa
     * 0%; 52 no objeto en territorio nacional; 53 no objeto sin
     * establecimiento; 54 efectos fiscales (01 sí). Los ceros van vacíos.
     *
     * Supuestos: todo el IVA es acreditable de actividades gravadas (sin
     * proporción), el 8% es región fronteriza norte, el IVA acreditable es neto
     * de devoluciones y los extranjeros (05) se capturan a mano.
     */
    public static function txt(Collection $renglones): string
    {
        $monto = fn (int $n) => $n > 0 ? (string) $n : '';
        $lineas = [];
        foreach ($renglones->where('tercero', '!=', '05') as $r) {
            $c = array_fill(1, 54, '');
            [$c[1], $c[2], $c[3]] = [$r['tercero'], $r['operacion'], strtoupper($r['rfc'])];
            [$c[8], $c[9]] = [$monto($r['base8']), $monto($r['dev_base8'])];
            [$c[12], $c[13]] = [$monto($r['base16']), $monto($r['dev_base16'])];
            if ($r['base8'] > 0) {
                $c[18] = (string) max(0, $r['iva8'] - $r['dev_iva8']);
            }
            if ($r['base16'] > 0) {
                $c[22] = (string) max(0, $r['iva16'] - $r['dev_iva16']);
            }
            [$c[48], $c[50], $c[51], $c[52]] = [$monto($r['iva_retenido']), $monto($r['exento']), $monto($r['base0']), $monto($r['no_objeto'])];
            $c[54] = '01';
            $lineas[] = implode('|', $c);
        }

        return $lineas ? implode("\r\n", $lineas)."\r\n" : '';
    }

    /** Por la cuenta de gasto de su póliza; un pago toma la de las facturas del mismo proveedor. */
    private function operacion(CfdiContable $cfdi): string
    {
        $polizas = $cfdi->tipo_comprobante === 'P'
            ? $this->contribuyente->cfdis()->where('direccion', 'recibida')->where('rfc_emisor', $cfdi->rfc_emisor)
                ->where('tipo_comprobante', 'I')->whereNotNull('poliza_id')->latest('fecha')->limit(5)->with('poliza.movimientos.cuenta')->get()->pluck('poliza')
            : collect([$cfdi->poliza]);

        foreach ($polizas->filter() as $p) {
            foreach ($p->movimientos->where('cargo', '>', 0) as $m) {
                $agrupador = (string) $m->cuenta->codigo_agrupador;
                $sub = (int) (explode('.', $agrupador)[1] ?? 0);
                if (str_starts_with($agrupador, '601.') && $sub >= 34 && $sub <= 43) {
                    return '03';
                }
                if (str_starts_with($agrupador, '601.') && $sub >= 45 && $sub <= 47) {
                    return '06';
                }
                if (preg_match('/^(115|151|152|153|154|155|156|157|158|159|160|161|162|163|164|165|166|167|168|169|170|171|502)\./', $agrupador)) {
                    return '02';
                }
            }
        }

        return '85';
    }

    public static function totales(Collection $renglones): array
    {
        return array_combine(self::MONTOS, array_map(fn ($k) => $renglones->sum($k), self::MONTOS));
    }
}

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
 */
class Diot
{
    public const MONTOS = ['base16', 'iva16', 'base8', 'iva8', 'base0', 'exento', 'no_objeto', 'dev_base', 'dev_iva', 'iva_retenido'];

    public const RFC_GLOBAL = 'XAXX010101000';

    public const RFC_EXTRANJERO = 'XEXX010101000';

    /** @var array<int, string> */
    public array $avisos = [];

    public function __construct(private Contribuyente $contribuyente) {}

    /** @return Collection<int, array<string, mixed>> renglones por tercero y tipo de operación */
    public function del(int $anio, int $mes): Collection
    {
        $this->avisos = [];
        $cfdis = $this->contribuyente->cfdis()->where('direccion', 'recibida')->where('estado', 'contabilizado')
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
            $tercero = match ($rfc) { self::RFC_GLOBAL => '15', self::RFC_EXTRANJERO => '05', default => '04' };
            $operacion = $tercero === '15' ? '87' : ($operacionPorRfc[$rfc] ??= $this->operacion($cfdi));
            if ($tercero === '05') {
                $this->avisos[] = __(':n es extranjero: completa su número de identificación fiscal y país en la DIOT.', ['n' => $cfdi->nombre_emisor ?: $rfc]);
            }

            $clave = "$tercero|$operacion|$rfc";
            $r = &$renglones[$clave];
            $r ??= ['tercero' => $tercero, 'operacion' => $operacion, 'rfc' => $rfc, 'nombre' => $cfdi->nombre_emisor,
                'comprobantes' => 0] + array_fill_keys(self::MONTOS, 0.0);
            $r['comprobantes']++;

            $tc = $es === 'P' ? 1.0 : ($cfdi->tipo_cambio ?: 1.0);
            if ($es === 'E') {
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
        return collect($renglones)->map(function ($r) {
            foreach (self::MONTOS as $k) {
                $r[$k] = (int) round($r[$k]);
            }

            return $r;
        })->sortBy([['tercero', 'asc'], ['rfc', 'asc']])->values();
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

<?php

namespace App\Support\Contable;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\DocumentoRelacionado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use Throwable;

/**
 * Cuentas por cobrar y por pagar factura por factura: cada factura PPD menos lo
 * que le aplican los complementos de pago (DoctoRelacionado) y las notas de
 * crédito (CfdiRelacionados tipo 01), al corte de un mes y por antigüedad.
 * Las PUE se dan por pagadas al emitirse.
 */
class Cartera
{
    /** Tramos por días desde la factura (el CFDI no trae vencimiento). */
    public const TRAMOS = ['0-30' => 30, '31-60' => 60, '61-90' => 90, '90+' => PHP_INT_MAX];

    /** @var list<string> */
    public array $avisos = [];

    public function __construct(private Contribuyente $c) {}

    // ------------------------------------------------------------ lectura del XML

    /** Guarda lo que el pago o la nota de crédito le aplica a cada factura. */
    public static function leer(CfdiContable $cfdi, string $xml): void
    {
        $filas = match ($cfdi->tipo_comprobante) {
            'P' => self::pagos($xml),
            'E' => self::notas($xml, $cfdi),
            default => [],
        };
        DB::transaction(function () use ($cfdi, $filas) {
            DocumentoRelacionado::where('cfdi_contable_id', $cfdi->id)->delete();
            foreach ($filas as $f) {
                DocumentoRelacionado::create($f + ['organization_id' => $cfdi->organization_id, 'contribuyente_id' => $cfdi->contribuyente_id,
                    'cfdi_contable_id' => $cfdi->id, 'fecha' => $f['fecha'] ?: $cfdi->fecha->toDateString()]);
            }
            $cfdi->update(['relacionados_leidos' => true]);
        });
    }

    /** Documentos relacionados de cada pago del complemento (1.0 y 2.0). */
    public static function pagos(string $xml): array
    {
        $x = self::xml($xml);
        $filas = [];
        foreach ($x?->xpath('//*[local-name()="Pagos"]/*[local-name()="Pago"]') ?: [] as $pago) {
            $tcPago = in_array((string) $pago['MonedaP'], ['MXN', ''], true) ? 1.0 : ((float) $pago['TipoCambioP'] ?: null);
            foreach ($pago->xpath('./*[local-name()="DoctoRelacionado"]') ?: [] as $d) {
                $num = fn (string $campo) => isset($d[$campo]) && (string) $d[$campo] !== '' ? (float) $d[$campo] : null;
                $filas[] = ['tipo' => 'pago', 'uuid_documento' => strtoupper((string) $d['IdDocumento']), 'fecha' => substr((string) $pago['FechaPago'], 0, 10),
                    'parcialidad' => ((int) $d['NumParcialidad']) ?: null, 'moneda' => (string) $d['MonedaDR'] ?: null,
                    'saldo_anterior' => $num('ImpSaldoAnt'), 'importe' => $num('ImpPagado') ?? 0.0, 'saldo_insoluto' => $num('ImpSaldoInsoluto'),
                    // Pesos por unidad de la moneda de la factura en la fecha del pago
                    'equivalencia' => $num('EquivalenciaDR') ?? 1.0, 'tipo_cambio_pago' => $tcPago];
            }
        }

        return $filas;
    }

    /** Facturas a las que se aplica la nota de crédito; con varias, el importe se reparte al calcular. */
    public static function notas(string $xml, CfdiContable $nota): array
    {
        $uuids = array_values(array_unique(array_map(fn ($u) => strtoupper((string) $u),
            self::xml($xml)?->xpath('//*[local-name()="CfdiRelacionados"][@TipoRelacion="01"]/*[local-name()="CfdiRelacionado"]/@UUID') ?: [])));

        return array_map(fn ($u) => ['tipo' => 'nota', 'uuid_documento' => $u, 'fecha' => $nota->fecha->toDateString(), 'moneda' => $nota->moneda,
            'importe' => count($uuids) === 1 ? (float) $nota->total : null], $uuids);
    }

    private static function xml(string $xml): ?SimpleXMLElement
    {
        try {
            return new SimpleXMLElement($xml);
        } catch (Throwable) {
            return null;
        }
    }

    /** Pagos y notas que entraron antes de que existiera la cartera: se leen una vez. */
    public function ponerAlDia(): void
    {
        $this->c->cfdis()->whereIn('tipo_comprobante', ['P', 'E'])->where('relacionados_leidos', false)->orderBy('id')
            ->each(function (CfdiContable $cfdi) {
                $disco = Storage::disk('local');
                $cfdi->xml_path && $disco->exists($cfdi->xml_path)
                    ? self::leer($cfdi, $disco->get($cfdi->xml_path))
                    : $cfdi->update(['relacionados_leidos' => true]);
            });
    }

    // ------------------------------------------------------------ saldos

    /**
     * Facturas con saldo al cierre del mes, por cliente o proveedor.
     *
     * @return array{lado: string, corte: Carbon, terceros: Collection, tramos: array<string, float>, total: float, contable: ?float}
     */
    public function al(string $lado, int $ejercicio, int $periodo): array
    {
        $this->ponerAlDia();
        $this->avisos = [];
        $corte = Carbon::create($ejercicio, min($periodo, 12), 1)->endOfMonth()->startOfDay();
        $direccion = $lado === 'proveedores' ? 'recibida' : 'emitida';

        $facturas = $this->c->cfdis()->where('direccion', $direccion)->where('tipo_comprobante', 'I')->where('estado', '!=', 'ignorado')->sinCancelar()
            ->whereDate('fecha', '<=', $corte)->orderBy('fecha')->orderBy('id')->get()
            ->keyBy(fn ($f) => strtoupper($f->uuid));
        $aplicado = DocumentoRelacionado::where('contribuyente_id', $this->c->id)->whereDate('fecha', '<=', $corte)
            ->whereHas('cfdi', fn ($q) => $q->where('direccion', $direccion)->where('estado', '!=', 'ignorado')->sinCancelar())->with('cfdi:id,total')->get();

        $ajenos = $aplicado->where('tipo', 'pago')->reject(fn ($r) => $facturas->has($r->uuid_documento));
        if ($ajenos->isNotEmpty()) {
            $this->avisos[] = trans_choice('{1} Un pago es de una factura que no está aquí (anterior o sin subir).|[2,*] :n pagos son de facturas que no están aquí (anteriores o sin subir).', $ajenos->count(), ['n' => $ajenos->count()]);
        }

        $docs = $facturas->where('metodo_pago', 'PPD')->map(fn ($f) => [
            'cfdi' => $f, 'pagado' => round($aplicado->where('tipo', 'pago')->where('uuid_documento', strtoupper($f->uuid))->sum('importe'), 2),
            'notas' => round($aplicado->where('tipo', 'nota')->where('uuid_documento', strtoupper($f->uuid))->whereNotNull('importe')->sum('importe'), 2),
            'parcialidades' => $aplicado->where('tipo', 'pago')->where('uuid_documento', strtoupper($f->uuid))->count(),
        ])->all();
        $this->repartirNotas($aplicado->where('tipo', 'nota')->whereNull('importe'), $docs);

        return $this->agrupar(collect($docs), $corte, $lado, $ejercicio, $periodo);
    }

    /** Una nota con varias facturas se aplica a la más antigua primero, hasta su saldo. */
    private function repartirNotas(Collection $notas, array &$docs): void
    {
        foreach ($notas->groupBy('cfdi_contable_id') as $filas) {
            $resto = (float) $filas->first()->cfdi->total;
            foreach ($filas->sortBy(fn ($r) => $docs[$r->uuid_documento]['cfdi']->fecha ?? null) as $r) {
                if (! isset($docs[$r->uuid_documento]) || $resto <= 0) {
                    continue;
                }
                $d = &$docs[$r->uuid_documento];
                $aplica = min($resto, max($d['cfdi']->total - $d['pagado'] - $d['notas'], 0));
                $d['notas'] = round($d['notas'] + $aplica, 2);
                $resto -= $aplica;
                unset($d);
            }
        }
    }

    private function agrupar(Collection $docs, Carbon $corte, string $lado, int $ejercicio, int $periodo): array
    {
        $vacio = array_fill_keys(array_keys(self::TRAMOS), 0.0);
        $terceros = $docs->map(function ($d) use ($corte) {
            $f = $d['cfdi'];
            $d['saldo'] = round($f->total - $d['pagado'] - $d['notas'], 2);
            $d['dias'] = (int) $f->fecha->diffInDays($corte);
            $d['tramo'] = collect(self::TRAMOS)->search(fn ($tope) => $d['dias'] <= $tope);
            $d['mxn'] = round($d['saldo'] * (in_array($f->moneda, ['MXN', 'XXX', '', null], true) ? 1.0 : ($f->tipo_cambio ?: 1.0)), 2);
            if ($d['saldo'] < -0.01) {
                $this->avisos[] = __('A la factura :uuid le aplicaron más de su total.', ['uuid' => substr($f->uuid, 0, 8)]);
            }

            return $d;
        })->filter(fn ($d) => $d['saldo'] > 0.01)
            ->groupBy(fn ($d) => $d['cfdi']->rfcTercero())
            ->map(function ($docs, $rfc) use ($vacio) {
                $tramos = $vacio;
                foreach ($docs as $d) {
                    $tramos[$d['tramo']] += $d['mxn'];
                }

                return ['rfc' => $rfc, 'nombre' => $docs->first()['cfdi']->nombreTercero(), 'documentos' => $docs->values(),
                    'tramos' => array_map(fn ($v) => round($v, 2), $tramos), 'total' => round(array_sum($tramos), 2)];
            })->sortByDesc('total')->values();

        $tramos = $vacio;
        foreach ($terceros as $t) {
            foreach ($t['tramos'] as $k => $v) {
                $tramos[$k] = round($tramos[$k] + $v, 2);
            }
        }

        return ['lado' => $lado, 'corte' => $corte, 'terceros' => $terceros, 'tramos' => $tramos, 'total' => round(array_sum($tramos), 2),
            'contable' => $this->saldoContable($lado, $ejercicio, $periodo)];
    }

    /** Saldo de la cuenta de clientes o proveedores en la balanza, para compararlo. */
    private function saldoContable(string $lado, int $ejercicio, int $periodo): ?float
    {
        $cuenta = (new Catalogo($this->c))->rol($lado);
        if (! $cuenta) {
            return null;
        }

        return (float) (Balanza::del($this->c, $ejercicio, min($periodo, 12))->first(fn ($r) => $r->cuenta->id === $cuenta->id)?->final ?? 0.0);
    }
}

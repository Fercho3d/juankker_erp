<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\Factura;
use App\Models\PacCuenta;
use App\Models\Poliza;
use App\Models\Sale;
use App\Models\VinculoErp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pólizas desde la operación del propio ERP, para el contribuyente que es la
 * empresa misma (`contribuyentes.operacion_erp`, uno por organización):
 *
 * - Las facturas que timbró desde el ERP entran como cualquier CFDI y se
 *   contabilizan con las mismas reglas.
 * - Las ventas del punto de venta sin factura van en una póliza de ingresos por
 *   día: efectivo a caja, tarjeta y transferencia a bancos, contra ventas e IVA
 *   trasladado cobrado. Con los roles `inventario` y `costo_ventas` asignados,
 *   también el costo de lo vendido al precio de compra del producto.
 * - Si una venta ya está en la póliza del día y después se factura, su CFDI se
 *   liga a esa póliza en vez de registrarse otra vez (`Contabilizador`).
 *
 * También sirve a un contribuyente del despacho conectado con la cuenta del ERP
 * de su cliente (`VinculoErp` aceptado por el cliente): entonces la operación
 * sale de esa otra organización (`origen()`).
 */
class OperacionErp
{
    public const ORIGEN = 'erp';

    /** Formas de cobro del punto de venta que llegan al banco; lo demás es caja. */
    private const AL_BANCO = ['tarjeta', 'transferencia'];

    /** @var list<string> */
    public array $avisos = [];

    public function __construct(private Contribuyente $c) {}

    /** RFC con el que la empresa timbra desde el ERP, si ya tiene cuenta con el PAC. */
    public static function rfcDeLaEmpresa(int $organizationId): ?string
    {
        return PacCuenta::where('organization_id', $organizationId)->value('rfc');
    }

    /** Organización cuyas facturas y ventas recibe el contribuyente: la propia o la del cliente conectado. */
    public static function origenDe(Contribuyente $c): ?int
    {
        return $c->operacion_erp ? $c->organization_id : VinculoErp::clienteDe($c->id);
    }

    /** Las ventas de una organización alimentan un solo contribuyente (`sales.poliza_id`). */
    public static function yaConectada(int $organizationId): bool
    {
        return VinculoErp::activos()->where('cliente_organization_id', $organizationId)->exists()
            || Contribuyente::where('organization_id', $organizationId)->where('operacion_erp', true)->exists();
    }

    /** Marca (o desmarca) este contribuyente como la empresa: sólo uno por organización. */
    public static function marcar(Contribuyente $c, bool $esLaEmpresa): void
    {
        $rfc = self::rfcDeLaEmpresa($c->organization_id);
        if ($esLaEmpresa && $rfc && strcasecmp($rfc, $c->rfc) !== 0) {
            throw ValidationException::withMessages(['erp' => __('Tu empresa factura con el RFC :rfc: marca ese contribuyente.', ['rfc' => $rfc])]);
        }
        if ($esLaEmpresa && VinculoErp::activos()->where('cliente_organization_id', $c->organization_id)->exists()) {
            throw ValidationException::withMessages(['erp' => __('Tu ERP ya está conectado con un despacho: desconéctalo en Mi contador para llevarlo aquí.')]);
        }
        if ($esLaEmpresa && VinculoErp::clienteDe($c->id)) {
            throw ValidationException::withMessages(['erp' => __('Este RFC ya recibe el ERP de tu cliente.')]);
        }
        DB::transaction(function () use ($c, $esLaEmpresa) {
            if ($esLaEmpresa) {
                Contribuyente::where('organization_id', $c->organization_id)->where('id', '!=', $c->id)->update(['operacion_erp' => false]);
            }
            $c->update(['operacion_erp' => $esLaEmpresa]);
        });
    }

    /** @return array{cfdi: int, contabilizados: int, pendientes: int, ventas: int, polizas: int} */
    public function sincronizar(int $ejercicio, int $periodo): array
    {
        $origen = self::origenDe($this->c);
        if (! $origen) {
            throw ValidationException::withMessages(['erp' => __('Primero marca este RFC como tu empresa o conéctalo con el ERP de tu cliente.')]);
        }
        $this->avisos = [];
        $imp = new ImportadorCfdi($this->c);
        $this->facturas($imp, $origen, $ejercicio, $periodo);
        $r = (new Contabilizador($this->c))->pendientes();
        [$ventas, $polizas] = $this->ventas($origen, $ejercicio, $periodo);
        array_push($this->avisos, ...$imp->errores);

        return ['cfdi' => $imp->nuevos, 'ventas' => $ventas, 'polizas' => $polizas] + $r;
    }

    /** Las facturas timbradas desde el ERP en el mes; las canceladas sólo se avisan si ya tenían póliza. */
    private function facturas(ImportadorCfdi $imp, int $origen, int $ejercicio, int $periodo): void
    {
        Factura::emitidasDe($origen)->whereYear('fecha_emision', $ejercicio)->whereMonth('fecha_emision', $periodo)
            ->whereNotNull('uuid')->whereNotNull('xml_path')->orderBy('id')
            ->chunk(200, function ($facturas) use ($imp) {
                foreach ($facturas as $f) {
                    if ($f->estatus_cfdi === 'cancelada') {
                        $this->avisarCancelada($f);
                    } elseif (Storage::disk('local')->exists($f->xml_path)) {
                        $imp->xml(Storage::disk('local')->get($f->xml_path), $f->uuid.'.xml');
                    }
                }
            });
    }

    private function avisarCancelada(Factura $f): void
    {
        $poliza = $this->c->cfdis()->where('uuid', $f->uuid)->whereNotNull('poliza_id')->with('poliza')->first()?->poliza;
        if ($poliza) {
            $this->avisos[] = __('La factura :folio se canceló y sigue en la póliza :p: bórrala o corrígela a mano.', [
                'folio' => trim($f->serie.' '.$f->folio), 'p' => $poliza->tipo.' '.$poliza->numero,
            ]);
        }
    }

    /**
     * Ventas cobradas en el mes que no tienen factura ni póliza, una póliza por día.
     *
     * @return array{0: int, 1: int} [ventas, pólizas]
     */
    private function ventas(int $origen, int $ejercicio, int $periodo): array
    {
        $inicio = Carbon::create($ejercicio, $periodo, 1)->startOfDay();
        $ventas = Sale::withoutGlobalScope('organization')->where('organization_id', $origen)
            ->where('estatus', 'completada')->whereNull('poliza_id')->where('total', '>', 0)
            ->whereBetween('completada_at', [$inicio, $inicio->copy()->endOfMonth()])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('facturas')->whereColumn('facturas.sale_id', 'sales.id')
                ->where('facturas.origen', 'erp')->where('facturas.estatus_cfdi', '!=', 'cancelada'))
            ->with('items.variant.product')->orderBy('completada_at')->orderBy('id')->get();

        [$hechas, $polizas] = [0, 0];
        foreach ($ventas->groupBy(fn (Sale $v) => $v->completada_at->toDateString()) as $dia => $delDia) {
            if ($this->polizaDelDia($dia, $delDia)) {
                $hechas += $delDia->count();
                $polizas++;
            }
        }

        return [$hechas, $polizas];
    }

    /** @param  Collection<int, Sale>  $ventas */
    private function polizaDelDia(string $dia, Collection $ventas): ?Poliza
    {
        $fecha = Carbon::parse($dia);
        $lineas = $this->lineasDelDia($ventas, $fecha);
        if (! $lineas) {
            return null;
        }
        $folios = $ventas->pluck('folio')->filter()->values();
        $concepto = __('Ventas de mostrador del :fecha: :n tickets', ['fecha' => $fecha->format('d/m/Y'), 'n' => $ventas->count()])
            .($folios->isNotEmpty() ? ' ('.$folios->first().($folios->count() > 1 ? ' – '.$folios->last() : '').')' : '');

        return DB::transaction(function () use ($ventas, $fecha, $lineas, $concepto) {
            [$ejercicio, $periodo] = [$fecha->year, $fecha->month];
            Poliza::where(['contribuyente_id' => $this->c->id, 'ejercicio' => $ejercicio, 'periodo' => $periodo, 'tipo' => 'I'])->lockForUpdate()->get(['id']);
            $poliza = Poliza::create([
                'organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'tipo' => 'I',
                'numero' => Poliza::siguienteNumero($this->c->id, $ejercicio, $periodo, 'I'), 'fecha' => $fecha->toDateString(),
                'ejercicio' => $ejercicio, 'periodo' => $periodo, 'concepto' => mb_substr($concepto, 0, 300), 'origen' => self::ORIGEN,
            ]);
            foreach ($lineas as $i => [$cuenta, $cargo, $abono, $texto]) {
                $poliza->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'orden' => $i + 1,
                    'concepto' => mb_substr($texto, 0, 300), 'cargo' => $cargo, 'abono' => $abono]);
            }
            Sale::withoutGlobalScope('organization')->whereIn('id', $ventas->pluck('id'))->update(['poliza_id' => $poliza->id]);

            return $poliza;
        });
    }

    /**
     * Movimientos del día [cuenta, cargo, abono, concepto], o null con el aviso.
     *
     * @param  Collection<int, Sale>  $ventas
     */
    private function lineasDelDia(Collection $ventas, Carbon $fecha): ?array
    {
        $cat = new Catalogo($this->c);
        $centavos = fn ($n) => (int) round($n * 100);
        $total = $centavos($ventas->sum('total'));
        $alBanco = $centavos($ventas->filter(fn (Sale $v) => in_array($v->metodo_pago, self::AL_BANCO, true))->sum('total'));
        $base = $centavos($ventas->sum('subtotal'));
        $iva = $centavos($ventas->sum('impuesto'));
        $dia = $fecha->format('d/m/Y');
        if ($base + $iva !== $total) {
            $this->avisos[] = __('Las ventas del :dia no cuadran (subtotal más IVA no da el total): revísalas.', ['dia' => $dia]);

            return null;
        }

        $lineas = [
            [$cat->rol('caja'), $total - $alBanco, 0, __('Cobrado en efectivo')],
            [$cat->rol('bancos'), $alBanco, 0, __('Cobrado con tarjeta o transferencia')],
            [$cat->rol('ingresos'), 0, $base, __('Ventas de mostrador')],
            [$cat->rol('iva_trasladado_cobrado'), 0, $iva, __('IVA de las ventas de mostrador')],
        ];
        [$inventario, $costoVentas] = [$cat->rol('inventario'), $cat->rol('costo_ventas')];
        if ($inventario && $costoVentas) {
            $costo = $centavos($ventas->flatMap->items->sum(fn ($it) => $it->cantidad * (float) ($it->variant?->precio_compra ?: $it->variant?->product?->precio_compra)));
            $lineas[] = [$costoVentas, $costo, 0, __('Costo de lo vendido')];
            $lineas[] = [$inventario, 0, $costo, __('Salida de inventario')];
        }
        $lineas = array_values(array_filter($lineas, fn ($l) => $l[1] !== 0 || $l[2] !== 0));

        foreach ($lineas as [$cuenta]) {
            if (! $cuenta || ! $cuenta->afectable) {
                $this->avisos[] = __('Las ventas del :dia no se registraron: asigna en el catálogo las cuentas de caja, bancos, ingresos e IVA trasladado cobrado.', ['dia' => $dia]);

                return null;
            }
        }

        return array_map(fn ($l) => [$l[0], $l[1] / 100, $l[2] / 100, $l[3]], $lineas);
    }

    /**
     * Si el CFDI es la factura de una venta que ya está en la póliza del día, esa
     * es su póliza: registrarlo otra vez duplicaría el ingreso.
     */
    public static function polizaDeLaVenta(\App\Models\CfdiContable $cfdi): ?int
    {
        if ($cfdi->direccion !== 'emitida' || $cfdi->tipo_comprobante !== 'I' || ! ($origen = self::origenDe($cfdi->contribuyente))) {
            return null;
        }
        $saleId = Factura::emitidasDe($origen)->where('uuid', $cfdi->uuid)->value('sale_id');

        return $saleId ? Sale::withoutGlobalScope('organization')->where('organization_id', $origen)->where('id', $saleId)
            ->whereHas('poliza', fn ($q) => $q->where('contribuyente_id', $cfdi->contribuyente_id))->value('poliza_id') : null;
    }
}

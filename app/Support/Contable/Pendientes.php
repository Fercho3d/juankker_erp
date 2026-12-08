<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\CuotaPatronal;
use App\Models\DeclaracionDespacho;
use App\Models\MovimientoBancario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Tablero de pendientes del despacho: por cada contribuyente, lo que falta
 * para cerrar y declarar un mes (por omisión el anterior, que se declara a más
 * tardar el 17). Cada alerta: nivel (alta = afecta los impuestos, media =
 * falta información, baja = revisar), texto y a qué pestaña lleva.
 */
class Pendientes
{
    public const ALTA = 'alta';

    public const MEDIA = 'media';

    public const BAJA = 'baja';

    /** Días antes de que venza la e.firma para avisar. */
    public const DIAS_EFIRMA = 30;

    /** El mes que toca declarar hoy (hora de México): el anterior. */
    public static function mesPorDeclarar(): array
    {
        $mes = now('America/Mexico_City')->startOfMonth()->subMonth();

        return [$mes->year, $mes->month];
    }

    /**
     * Estado del mes de cada contribuyente.
     *
     * @param  Collection<int, Contribuyente>  $contribuyentes
     * @return Collection<int, array{declaracion: ?DeclaracionDespacho, alertas: list<array{nivel: string, texto: string, ver: string}>}>
     */
    public static function de(Collection $contribuyentes, int $ejercicio, int $periodo): Collection
    {
        $declaraciones = DeclaracionDespacho::whereIn('contribuyente_id', $contribuyentes->pluck('id'))
            ->where('ejercicio', $ejercicio)->where('periodo', $periodo)->get()->keyBy('contribuyente_id');

        return $contribuyentes->mapWithKeys(fn (Contribuyente $c) => [$c->id => [
            'declaracion' => $declaraciones[$c->id] ?? null,
            'alertas' => (new self($c, $ejercicio, $periodo))->alertas(),
        ]]);
    }

    /** @var list<array{nivel: string, texto: string, ver: string}> */
    private array $alertas = [];

    public function __construct(private Contribuyente $c, private int $ejercicio, private int $periodo) {}

    /** @return list<array{nivel: string, texto: string, ver: string}> */
    public function alertas(): array
    {
        $this->alertas = [];
        $mes = Carbon::create($this->ejercicio, $this->periodo, 1);
        $nombreMes = $mes->translatedFormat('F Y');

        $this->datosFiscales();
        $this->cfdi($mes, $nombreMes);
        $this->nomina($nombreMes);
        $this->bancos($mes, $nombreMes);
        $this->efirma();

        $orden = [self::ALTA => 0, self::MEDIA => 1, self::BAJA => 2];
        usort($this->alertas, fn ($a, $b) => $orden[$a['nivel']] <=> $orden[$b['nivel']]);

        return $this->alertas;
    }

    private function agregar(string $nivel, string $texto, string $ver): void
    {
        $this->alertas[] = ['nivel' => $nivel, 'texto' => $texto, 'ver' => $ver];
    }

    private function datosFiscales(): void
    {
        $papel = new PapelTrabajo($this->c);
        $regimen = $papel->regimen();
        if ($regimen === null) {
            $this->agregar(self::ALTA, __('Sin régimen fiscal con el que se calcule el ISR'), 'impuestos');
        } elseif ($regimen === '601' && $papel->parametros($this->ejercicio)['coeficiente'] === null) {
            $this->agregar(self::ALTA, __('Falta el coeficiente de utilidad de :a', ['a' => $this->ejercicio]), 'impuestos');
        }
    }

    private function cfdi(Carbon $mes, string $nombreMes): void
    {
        $cfdis = $this->c->cfdis();
        $pendientes = (clone $cfdis)->where('estado', 'pendiente')->count();
        if ($pendientes) {
            $this->agregar(self::ALTA, trans_choice('{1} 1 CFDI por revisar|[2,*] :n CFDI por revisar', $pendientes, ['n' => $pendientes]), 'cfdi');
        }
        if ((clone $cfdis)->where('fecha', '<', $mes)->exists() && ! (clone $cfdis)->whereYear('fecha', $this->ejercicio)->whereMonth('fecha', $this->periodo)->exists()) {
            $this->agregar(self::MEDIA, __('No hay CFDI de :mes: ¿falta descargarlos del SAT?', ['mes' => $nombreMes]), 'cfdi');
        }
        if ($cancelados = EstatusCfdi::canceladosContabilizados($this->c)->count()) {
            $this->agregar(self::ALTA, trans_choice('{1} 1 CFDI contabilizado está cancelado en el SAT|[2,*] :n CFDI contabilizados están cancelados en el SAT', $cancelados, ['n' => $cancelados]), 'cfdi');
        }
        if ($efos = Lista69B::proveedores($this->c, $this->ejercicio)->count()) {
            $this->agregar(self::ALTA, trans_choice('{1} 1 proveedor del año en la lista 69-B|[2,*] :n proveedores del año en la lista 69-B', $efos, ['n' => $efos]), 'cfdi');
        }
        if ($sinActivo = (new Depreciacion($this->c))->facturasSinActivo($this->ejercicio)->count()) {
            $this->agregar(self::MEDIA, trans_choice('{1} 1 factura de inversión sin alta de activo fijo|[2,*] :n facturas de inversión sin alta de activo fijo', $sinActivo, ['n' => $sinActivo]), 'activos');
        }
    }

    private function nomina(string $nombreMes): void
    {
        $hayNomina = $this->c->polizas()->where('origen', PolizaNomina::ORIGEN)->where('ejercicio', $this->ejercicio)->where('periodo', $this->periodo)->exists();
        if (! $hayNomina) {
            return;
        }
        $cuota = CuotaPatronal::where('contribuyente_id', $this->c->id)->where('ejercicio', $this->ejercicio)->where('periodo', $this->periodo)->first();
        if (! $cuota) {
            $this->agregar(self::MEDIA, __('Hay nómina de :mes sin cuotas patronales ni impuesto sobre nóminas', ['mes' => $nombreMes]), 'impuestos');
        } elseif (! $cuota->poliza_pago_id) {
            $this->agregar(self::BAJA, __('Las cuotas patronales de :mes no tienen fecha de pago', ['mes' => $nombreMes]), 'impuestos');
        }
    }

    /** Sólo si ya concilia: falta el estado de cuenta del mes o tiene renglones sin conciliar. */
    private function bancos(Carbon $mes, string $nombreMes): void
    {
        $movs = MovimientoBancario::where('contribuyente_id', $this->c->id);
        if (! (clone $movs)->where('fecha', '<', $mes)->exists()) {
            return;
        }
        $delMes = (clone $movs)->whereBetween('fecha', [$mes->toDateString(), $mes->copy()->endOfMonth()->toDateString()]);
        if (! (clone $delMes)->exists()) {
            $this->agregar(self::MEDIA, __('Falta el estado de cuenta de :mes', ['mes' => $nombreMes]), 'bancos');
        } elseif ($sueltos = (clone $delMes)->whereNull('conciliacion')->count()) {
            $this->agregar(self::BAJA, trans_choice('{1} 1 movimiento del banco sin conciliar|[2,*] :n movimientos del banco sin conciliar', $sueltos, ['n' => $sueltos]), 'bancos');
        }
    }

    private function efirma(): void
    {
        $vigencia = $this->c->efirma?->vigencia;
        if ($vigencia === null) {
            return;
        }
        if ($vigencia->isPast()) {
            $this->agregar(self::ALTA, __('La e.firma venció el :f: la descarga del SAT ya no funciona', ['f' => $vigencia->format('d/m/Y')]), 'sat');
        } elseif ($vigencia->lte(now()->addDays(self::DIAS_EFIRMA))) {
            $this->agregar(self::MEDIA, __('La e.firma vence el :f', ['f' => $vigencia->format('d/m/Y')]), 'sat');
        }
    }
}

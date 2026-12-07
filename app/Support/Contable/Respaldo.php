<?php

namespace App\Support\Contable;

use App\Models\BitacoraContable;
use App\Models\Contribuyente;
use App\Models\CuotaPatronal;
use App\Models\MovimientoBancario;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Respaldo de un ejercicio de un contribuyente en un ZIP que se abre sin el
 * sistema: los XML de sus CFDI por mes y, en CSV (UTF-8, Excel), el catálogo,
 * las pólizas con sus movimientos, los CFDI con su estado, los movimientos del
 * banco, las cuotas patronales y la bitácora.
 */
class Respaldo
{
    public function __construct(private Contribuyente $c) {}

    public function nombre(int $ejercicio): string
    {
        return sprintf('Respaldo_%s_%04d.zip', $this->c->rfc, $ejercicio);
    }

    /** Arma el ZIP en un archivo temporal y regresa su ruta (quien lo descarga lo borra). */
    public function zip(int $ejercicio): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'respaldo');
        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el ZIP.');
        }
        $zip->addFromString('LEEME.txt', $this->leeme($ejercicio));
        $zip->addFromString('catalogo.csv', $this->csv(['Cuenta', 'Nombre', 'Código agrupador', 'Naturaleza', 'Nivel', 'Afectable', 'RFC del tercero'],
            $this->c->cuentas()->orderBy('codigo')->lazy()->map(fn ($k) => [$k->codigo, $k->nombre, $k->codigo_agrupador, $k->naturaleza, $k->nivel,
                $k->afectable ? 'Sí' : 'No', $k->rfc_tercero])));
        $zip->addFromString('polizas.csv', $this->csv(['Periodo', 'Tipo', 'Número', 'Fecha', 'Concepto', 'Origen', 'Cuenta', 'Nombre de la cuenta', 'Cargo', 'Abono', 'UUID', 'RFC', 'Centro de costo'],
            $this->c->polizas()->where('ejercicio', $ejercicio)->orderBy('periodo')->orderBy('tipo')->orderBy('numero')->with('movimientos.cuenta', 'movimientos.centro')->lazy(200)
                ->flatMap(fn ($p) => $p->movimientos->map(fn ($m) => [$p->periodo, $p->tipo, $p->numero, $p->fecha->format('Y-m-d'), $m->concepto ?: $p->concepto,
                    $p->origen, $m->cuenta->codigo, $m->cuenta->nombre, $m->cargo, $m->abono, $m->uuid, $m->rfc, $m->centro?->codigo]))));

        $cfdis = $this->c->cfdis()->whereYear('fecha', $ejercicio)->orderBy('fecha')->orderBy('id')->with('poliza:id,tipo,numero,periodo');
        $zip->addFromString('cfdi.csv', $this->csv(['UUID', 'Fecha', 'Tipo', 'Dirección', 'RFC del tercero', 'Nombre del tercero', 'Moneda', 'Total', 'Estado', 'Motivo', 'Póliza'],
            (clone $cfdis)->lazy()->map(fn ($x) => [$x->uuid, $x->fecha->format('Y-m-d'), $x->tipo_comprobante, $x->direccion, $x->rfcTercero(), $x->nombreTercero(),
                $x->moneda, $x->total, $x->estado, $x->motivo, $x->poliza ? sprintf('%s-%d (%02d)', $x->poliza->tipo, $x->poliza->numero, $x->poliza->periodo) : ''])));
        $disco = Storage::disk('local');
        foreach ((clone $cfdis)->whereNotNull('xml_path')->lazy(500) as $x) {
            if ($disco->exists($x->xml_path)) {
                $zip->addFromString(sprintf('xml/%s/%s/%s.xml', $x->fecha->format('Y-m'), $x->direccion === 'emitida' ? 'emitidos' : 'recibidos', $x->uuid),
                    $disco->get($x->xml_path));
            }
        }

        $zip->addFromString('bancos.csv', $this->csv(['Cuenta', 'Fecha', 'Descripción', 'Referencia', 'Depósito', 'Retiro', 'Saldo', 'Conciliación'],
            MovimientoBancario::where('contribuyente_id', $this->c->id)->whereYear('fecha', $ejercicio)->orderBy('fecha')->orderBy('id')->with('cuenta:id,codigo')->lazy()
                ->map(fn ($m) => [$m->cuenta?->codigo, $m->fecha->format('Y-m-d'), $m->descripcion, $m->referencia, $m->deposito, $m->retiro, $m->saldo, $m->conciliacion])));
        $zip->addFromString('cuotas_patronales.csv', $this->csv(['Mes', 'IMSS', 'Retiro, cesantía y vejez', 'INFONAVIT', 'Base ISN', 'Tasa ISN', 'ISN',
            'IMSS obrero', 'Crédito INFONAVIT', 'Fecha de pago'],
            CuotaPatronal::where('contribuyente_id', $this->c->id)->where('ejercicio', $ejercicio)->orderBy('periodo')->get()
                ->map(fn ($q) => [$q->periodo, $q->imss, $q->rcv, $q->infonavit, $q->isn_base, $q->isn_tasa, $q->isn, $q->cuota_obrera, $q->credito_infonavit,
                    $q->fecha_pago?->format('Y-m-d')])));
        $zip->addFromString('bitacora.csv', $this->csv(['Fecha', 'Usuario', 'Acción', 'Detalle', 'IP'],
            BitacoraContable::where('contribuyente_id', $this->c->id)->whereYear('created_at', $ejercicio)->orderBy('id')->with('user:id,name')->lazy()
                ->map(fn ($b) => [$b->created_at->format('Y-m-d H:i'), $b->user?->name, $b->nombreAccion(), $b->detalle, $b->ip])));

        $zip->close();

        return $ruta;
    }

    private function leeme(int $ejercicio): string
    {
        return implode("\r\n", [
            __('Respaldo de :n (:rfc), ejercicio :a, generado el :f.', ['n' => $this->c->razon_social, 'rfc' => $this->c->rfc, 'a' => $ejercicio, 'f' => now()->format('d/m/Y H:i')]),
            '',
            'catalogo.csv — '.__('Catálogo de cuentas con su código agrupador del SAT.'),
            'polizas.csv — '.__('Pólizas del ejercicio, un renglón por movimiento.'),
            'cfdi.csv — '.__('CFDI del ejercicio, su estado y la póliza donde quedaron.'),
            'xml/ — '.__('Los XML de los CFDI, por mes, emitidos y recibidos.'),
            'bancos.csv — '.__('Movimientos de los estados de cuenta.'),
            'cuotas_patronales.csv — '.__('Cuotas patronales e impuesto sobre nóminas por mes.'),
            'bitacora.csv — '.__('Quién hizo cada cambio.'),
        ])."\r\n";
    }

    private function csv(array $encabezados, iterable $filas): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map(fn ($e) => __($e), $encabezados));
        foreach ($filas as $fila) {
            fputcsv($out, $fila);
        }
        rewind($out);
        $texto = stream_get_contents($out);
        fclose($out);

        return $texto;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Contribuyente;
use App\Support\Contable\Balanza;
use App\Support\Contable\Catalogo;
use App\Support\Contable\CodigoAgrupador;
use App\Support\Contable\ExportadorContpaqi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Catálogo de cuentas, pólizas y lo que se descarga: pólizas para CONTPAQi y
 * reportes para Excel.
 */
class DespachoReportesController extends Controller
{
    /** Suma al catálogo las cuentas de un giro que le falten. */
    public function agregarGiro(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate(['giro' => ['required', Rule::in(array_keys(Catalogo::GIROS))]]);
        $n = (new Catalogo($c))->agregarGiro($datos['giro']);

        return back()->with('status', trans_choice('{0} Plantilla :g: el catálogo ya tenía todas sus cuentas.|{1} Plantilla :g: se agregó 1 cuenta.|[2,*] Plantilla :g: se agregaron :n cuentas.', $n,
            ['n' => $n, 'g' => __(Catalogo::GIROS[$datos['giro']][0])]));
    }

    public function agregarCuenta(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:30', 'regex:/^[0-9A-Za-z.\-]+$/', Rule::unique('cuentas_contables')->where('contribuyente_id', $c->id)],
            'nombre' => 'required|string|max:255',
            'codigo_agrupador' => ['nullable', 'string', fn ($a, $v, $fail) => CodigoAgrupador::existe($v) ? null : $fail(__('Ese código agrupador no existe en el catálogo del SAT.'))],
            'padre_id' => ['nullable', 'integer', Rule::exists('cuentas_contables', 'id')->where('contribuyente_id', $c->id)],
        ]);
        $cuenta = (new Catalogo($c))->agregar($datos);

        return back()->with('status', __('Cuenta :c agregada.', ['c' => $cuenta->etiqueta()]));
    }

    public function importarCatalogo(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['archivo' => 'required_without:texto|nullable|file|max:5120|mimes:csv,txt', 'texto' => 'nullable|string|max:500000']);
        $texto = $request->file('archivo') ? file_get_contents($request->file('archivo')->getRealPath()) : (string) $request->input('texto');
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }
        $r = (new Catalogo($c))->importar($texto);

        return back()->with('status', __(':n cuentas nuevas y :a actualizadas.', ['n' => $r['nuevas'], 'a' => $r['actualizadas']]))
            ->withErrors($r['errores'] ? ['catalogo' => implode(' ', array_slice($r['errores'], 0, 8))] : []);
    }

    /** Estado de resultados, balance general o auxiliar del mes elegido, en CSV. */
    public function reporteCsv(Request $request, int $contribuyente)
    {
        [$c, $ejercicio, $periodo] = $this->mes($request, $contribuyente);
        $d = DespachoController::datosReportes($request, $c, $ejercicio, $periodo);
        $sufijo = sprintf('%s_%04d_%02d.csv', $c->rfc, $ejercicio, $periodo);

        if ($d['reporte'] === 'auxiliar') {
            abort_unless($d['auxiliar'], 404);
            $a = $d['auxiliar'];
            $filas = collect([['', '', '', '', __('Saldo inicial'), '', '', $a['inicial']]])
                ->concat($a['movimientos']->map(fn ($m) => [substr($m->fecha, 0, 10), $m->tipo.'-'.$m->numero, $m->codigo, $m->uuid, $m->concepto, $m->cargo, $m->abono, $m->saldo]));

            return self::csv('Auxiliar_'.$d['cuenta']->codigo.'_'.$sufijo, ['Fecha', 'Póliza', 'Cuenta', 'UUID', 'Concepto', 'Cargo', 'Abono', 'Saldo'], $filas);
        }

        if ($d['reporte'] === 'diario') {
            $filas = $d['diario']['polizas']->flatMap(fn ($p) => $p->movimientos->map(fn ($m) => [
                $p->fecha->format('Y-m-d'), $p->nombreTipo(), $p->numero, $p->concepto,
                $m->cuenta?->codigo, $m->cuenta?->nombre, $m->concepto, $m->uuid, $m->cargo, $m->abono,
            ]))->push(['', '', '', __('Totales (:n pólizas)', ['n' => $d['diario']['total']]), '', '', '', '', $d['diario']['cargos'], $d['diario']['abonos']]);

            return self::csv('Libro_diario_'.$sufijo, ['Fecha', 'Tipo', 'Número', 'Concepto de la póliza', 'Cuenta', 'Nombre', 'Concepto', 'UUID', 'Cargo', 'Abono'], $filas);
        }
        if ($d['reporte'] === 'cartera') {
            $filas = $d['cartera']['terceros']->flatMap(fn ($t) => $t['documentos']->map(fn ($doc) => [
                $t['rfc'], $t['nombre'], $doc['cfdi']->fecha->format('Y-m-d'), $doc['cfdi']->uuid, $doc['cfdi']->moneda, $doc['cfdi']->total,
                $doc['pagado'], $doc['notas'], $doc['saldo'], $doc['mxn'], $doc['dias'], $doc['tramo'],
            ]));

            return self::csv(($d['lado'] === 'proveedores' ? 'Cuentas_por_pagar_' : 'Cuentas_por_cobrar_').$sufijo,
                ['RFC', 'Nombre', 'Fecha', 'UUID', 'Moneda', 'Total', 'Pagado', 'Notas de crédito', 'Saldo', 'Saldo MXN', 'Días', 'Tramo'], $filas);
        }
        if ($d['reporte'] === 'centros') {
            $pc = $d['porCentro'];
            $cols = array_keys($pc['columnas']);
            $filas = [];
            foreach ($pc['secciones'] as $s) {
                $filas[] = [__($s['nombre'])];
                foreach ($s['cuentas'] as $r) {
                    $filas[] = ['', $r['cuenta']->codigo.' '.$r['cuenta']->nombre, ...array_map(fn ($k) => $r['importes'][$k], $cols)];
                }
                $filas[] = [__('Total :s', ['s' => mb_strtolower(__($s['nombre']))]), '', ...array_map(fn ($k) => $s['totales'][$k], $cols)];
            }
            $filas[] = [__('Utilidad (pérdida) neta'), '', ...array_map(fn ($k) => $pc['neta'][$k], $cols)];

            return self::csv('Resultados_por_centro_'.$sufijo, ['Concepto', 'Cuenta', ...array_values($pc['columnas'])], $filas);
        }
        if ($d['reporte'] === 'flujo') {
            $f = $d['flujo'];
            $meses = array_keys($f['meses']);
            $col = fn (string $k) => array_map(fn ($n) => $f['meses'][$n][$k], $meses);
            $filas = [[__('Saldo inicial de caja y bancos'), ...$col('inicial'), $f['inicial']]];
            foreach (\App\Support\Contable\FlujoEfectivo::RUBROS as $k => [$nombre]) {
                $filas[] = [__($nombre), ...array_map(fn ($n) => $f['meses'][$n]['rubros'][$k], $meses), $f['total'][$k]];
            }
            $filas[] = [__('Flujo del mes'), ...$col('flujo'), round($f['final'] - $f['inicial'], 2)];
            $filas[] = [__('Saldo final de caja y bancos'), ...$col('final'), $f['final']];

            return self::csv('Flujo_de_efectivo_'.$sufijo, ['Concepto', ...array_map(fn ($n) => sprintf('%04d-%02d', $ejercicio, $n), $meses), 'Total'], $filas);
        }
        if ($d['reporte'] === 'margenes') {
            $g = $d['margenes'];
            $meses = array_keys($g['meses']);
            $filas = collect(['ingresos' => 'Ingresos', 'costos' => 'Costos', 'bruta' => 'Utilidad bruta', 'margen_bruto' => 'Margen bruto %', 'gastos' => 'Gastos',
                'operacion' => 'Utilidad de operación', 'margen_operacion' => 'Margen de operación %', 'otros' => 'Resultado integral de financiamiento y otros',
                'neta' => 'Utilidad (pérdida) neta', 'margen_neto' => 'Margen neto %'])
                ->map(fn ($nombre, $k) => [$nombre, ...array_map(fn ($n) => $g['meses'][$n][$k] ?? '', $meses), $g['acumulado'][$k] ?? ''])->values();

            return self::csv('Margenes_'.$sufijo, ['Concepto', ...array_map(fn ($n) => sprintf('%04d-%02d', $ejercicio, $n), $meses), 'Acumulado'], $filas);
        }
        if ($d['reporte'] === 'mayor') {
            $filas = $d['mayor']->flatMap(fn ($cta) => $cta['meses']->map(fn ($r) => [
                $cta['cuenta']->codigo, $cta['cuenta']->nombre, sprintf('%04d-%02d', $ejercicio, $r['periodo']), $r['inicial'], $r['cargos'], $r['abonos'], $r['final'],
            ]));

            return self::csv('Libro_mayor_'.$sufijo, ['Cuenta', 'Nombre', 'Mes', 'Saldo inicial', 'Cargos', 'Abonos', 'Saldo final'], $filas);
        }

        $filas = [];
        $estado = $d['resultados'] ?? $d['balance'];
        foreach ($estado['secciones'] as $s) {
            $filas[] = [__($s['nombre']), '', ''];
            foreach ($s['cuentas'] as $r) {
                $filas[] = ['', $r['cuenta']->codigo.' '.$r['cuenta']->nombre, $r['importe']];
            }
            $filas[] = [__('Total :s', ['s' => mb_strtolower(__($s['nombre']))]), '', $s['total']];
        }
        if ($d['reporte'] === 'resultados') {
            $filas[] = [__('Utilidad (pérdida) neta'), '', $estado['neta']];
        } else {
            $filas[] = [__('Resultado de cuentas sin cerrar'), '', $estado['resultado']];
            $filas[] = [__('Pasivo más capital'), '', round($estado['secciones']['2']['total'] + $estado['capital'], 2)];
        }

        return self::csv(($d['reporte'] === 'resultados' ? 'Estado_de_resultados_' : 'Balance_general_').$sufijo, ['Concepto', 'Cuenta', 'Importe'], $filas);
    }

    /** Migración desde CONTPAQi con sus XML de contabilidad electrónica (catálogo, balanza, pólizas). */
    public function importarContpaqi(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate([
            'archivos' => 'required|array|max:60',
            'archivos.*' => 'file|max:102400|mimes:xml,zip,txt',
        ], ['archivos.required' => __('Elige los XML o ZIP de contabilidad electrónica.')]);

        $imp = new \App\Support\Contable\ImportadorContpaqi($c);
        foreach ($request->file('archivos') as $archivo) {
            $imp->archivo($archivo->getRealPath(), $archivo->getClientOriginalName());
        }
        $imp->procesar($request->boolean('quitar_plantilla'));
        $r = $imp->resumen;
        \App\Models\AuditLog::record('contpaqi_importado', $c);

        $partes = array_filter([
            $r['cuentas_nuevas'] || $r['cuentas_actualizadas'] ? __(':n cuentas nuevas y :a actualizadas.', ['n' => $r['cuentas_nuevas'], 'a' => $r['cuentas_actualizadas']]) : null,
            $r['plantilla_quitada'] ? __(':n cuentas de la plantilla quitadas.', ['n' => $r['plantilla_quitada']]) : null,
            $r['roles'] ? __(':n cuentas de la contabilización automática asignadas por su código agrupador.', ['n' => $r['roles']]) : null,
            $r['saldos'] ? __('Saldos iniciales de :m.', ['m' => $r['saldos']]) : null,
            $r['polizas'] ? __(':n pólizas importadas.', ['n' => $r['polizas']]) : null,
            $r['cfdis_ligados'] ? __(':n CFDI ya cargados quedaron ligados a esas pólizas.', ['n' => $r['cfdis_ligados']]) : null,
        ]);

        return back()->with('status', $partes ? implode(' ', $partes) : __('No se importó nada.'))
            ->withErrors($imp->errores ? ['contpaqi' => implode(' ', array_slice($imp->errores, 0, 8)).(count($imp->errores) > 8 ? ' '.__('(y :n más)', ['n' => count($imp->errores) - 8]) : '')] : []);
    }

    public function borrarPoliza(int $contribuyente, int $poliza)
    {
        $modelo = DespachoController::contribuyente($contribuyente)->polizas()->findOrFail($poliza);
        $total = (float) $modelo->movimientos()->sum('cargo');
        DB::transaction(function () use ($modelo) {
            $modelo->cfdis()->update(['estado' => 'pendiente', 'motivo' => __('Se borró su póliza.'), 'poliza_id' => null]);
            $modelo->delete();
        });

        return back()->with('status', __('Póliza :t :n del :f borrada (:concepto, :m); su CFDI volvió a pendientes.', [
            't' => $modelo->nombreTipo(), 'n' => $modelo->numero, 'f' => $modelo->fecha->format('d/m/Y'), 'concepto' => $modelo->concepto,
            'm' => '$'.number_format($total, 2)]));
    }

    public function contpaqi(Request $request, int $contribuyente)
    {
        [$c, $ejercicio, $periodo] = $this->mes($request, $contribuyente);
        $polizas = $c->polizas()->where('ejercicio', $ejercicio)->where('periodo', $periodo)
            ->with('movimientos.cuenta')->orderBy('fecha')->orderBy('tipo')->orderBy('numero')->get();
        abort_if($polizas->isEmpty(), 404, __('No hay pólizas en ese mes.'));

        return response(ExportadorContpaqi::texto($polizas), 200, [
            'Content-Type' => 'text/plain; charset=windows-1252',
            'Content-Disposition' => 'attachment; filename="'.sprintf('Polizas_%s_%04d_%02d.txt', $c->rfc, $ejercicio, $periodo).'"',
        ]);
    }

    public function polizasCsv(Request $request, int $contribuyente)
    {
        [$c, $ejercicio, $periodo] = $this->mes($request, $contribuyente);
        $polizas = $c->polizas()->where('ejercicio', $ejercicio)->where('periodo', $periodo)
            ->with('movimientos.cuenta', 'movimientos.centro')->orderBy('tipo')->orderBy('numero')->get();

        return $this->csv(sprintf('Polizas_%s_%04d_%02d.csv', $c->rfc, $ejercicio, $periodo),
            ['Tipo', 'Número', 'Fecha', 'Concepto', 'Cuenta', 'Nombre de la cuenta', 'Cargo', 'Abono', 'UUID', 'RFC', 'Centro de costo'],
            $polizas->flatMap(fn ($p) => $p->movimientos->map(fn ($m) => [
                $p->nombreTipo(), $p->numero, $p->fecha->format('d/m/Y'), $m->concepto ?: $p->concepto,
                $m->cuenta->codigo, $m->cuenta->nombre, $m->cargo, $m->abono, $m->uuid, $m->rfc, $m->centro?->codigo,
            ])));
    }

    public function balanzaCsv(Request $request, int $contribuyente)
    {
        [$c, $ejercicio, $periodo] = $this->mes($request, $contribuyente);

        return $this->csv(sprintf('Balanza_%s_%04d_%02d.csv', $c->rfc, $ejercicio, $periodo),
            ['Cuenta', 'Nombre', 'Código agrupador', 'Saldo inicial', 'Cargos', 'Abonos', 'Saldo final'],
            Balanza::del($c, $ejercicio, $periodo)->map(fn ($r) => [
                $r->cuenta->codigo, $r->cuenta->nombre, $r->cuenta->codigo_agrupador, $r->inicial, $r->cargos, $r->abonos, $r->final,
            ]));
    }

    /** @return array{0: Contribuyente, 1: int, 2: int} */
    private function mes(Request $request, int $contribuyente): array
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['mes' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-3])$/']]); // 13: cierre
        [$a, $m] = explode('-', $request->input('mes'));

        return [$c, (int) $a, (int) $m];
    }

    /** CSV con BOM para que Excel respete los acentos. */
    /** ZIP del ejercicio para guardarlo fuera del sistema; queda en la bitácora. */
    public function respaldo(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $ejercicio = (int) $request->validate(['ejercicio' => 'required|integer|between:2000,2100'])['ejercicio'];
        $respaldo = new \App\Support\Contable\Respaldo($c);
        $ruta = $respaldo->zip($ejercicio);
        \App\Models\BitacoraContable::create(['organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'user_id' => $request->user()->id,
            'accion' => 'despacho.respaldo', 'detalle' => __('Ejercicio :a', ['a' => $ejercicio]), 'ip' => $request->ip()]);

        return response()->download($ruta, $respaldo->nombre($ejercicio), ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public static function csv(string $nombre, array $encabezados, iterable $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($encabezados, $filas) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($e) => __($e), $encabezados));
            foreach ($filas as $fila) {
                fputcsv($out, $fila);
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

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

    public function borrarPoliza(int $contribuyente, int $poliza)
    {
        $modelo = DespachoController::contribuyente($contribuyente)->polizas()->findOrFail($poliza);
        DB::transaction(function () use ($modelo) {
            $modelo->cfdis()->update(['estado' => 'pendiente', 'motivo' => __('Se borró su póliza.'), 'poliza_id' => null]);
            $modelo->delete();
        });

        return back()->with('status', __('Póliza borrada; su CFDI volvió a pendientes.'));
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
            ->with('movimientos.cuenta')->orderBy('tipo')->orderBy('numero')->get();

        return $this->csv(sprintf('Polizas_%s_%04d_%02d.csv', $c->rfc, $ejercicio, $periodo),
            ['Tipo', 'Número', 'Fecha', 'Concepto', 'Cuenta', 'Nombre de la cuenta', 'Cargo', 'Abono', 'UUID', 'RFC'],
            $polizas->flatMap(fn ($p) => $p->movimientos->map(fn ($m) => [
                $p->nombreTipo(), $p->numero, $p->fecha->format('d/m/Y'), $m->concepto ?: $p->concepto,
                $m->cuenta->codigo, $m->cuenta->nombre, $m->cargo, $m->abono, $m->uuid, $m->rfc,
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

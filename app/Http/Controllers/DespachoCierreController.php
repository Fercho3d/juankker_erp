<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\Contable\Catalogo;
use App\Support\Contable\Cierre;
use App\Support\Contable\RevaluacionCambiaria;
use App\Support\Contable\SaldosIniciales;
use Illuminate\Http\Request;

/**
 * Saldos iniciales, cierre del ejercicio y las cuentas que usa cada asiento
 * automático (roles del catálogo).
 */
class DespachoCierreController extends Controller
{
    public function guardarSaldos(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate([
            'mes' => ['required', 'date_format:Y-m'],
            'archivo' => 'required_without:texto|nullable|file|max:5120|mimes:csv,txt',
            'texto' => 'nullable|string|max:500000',
        ], ['archivo.required_without' => __('Pega los saldos o elige el archivo.')]);
        $texto = $request->file('archivo') ? file_get_contents($request->file('archivo')->getRealPath()) : (string) $request->input('texto');
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }
        [$a, $m] = array_map('intval', explode('-', $request->input('mes')));

        $poliza = (new SaldosIniciales($c))->guardar($texto, $a, $m);
        AuditLog::record('saldos_iniciales', $poliza);

        return redirect()->route('despacho.show', [$c->id, 'ver' => 'apertura', 'mes' => $request->input('mes')])
            ->with('status', __('Saldos iniciales guardados: :n cuentas.', ['n' => $poliza->movimientos()->count()]));
    }

    public function borrarSaldos(int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $c->polizas()->where('origen', 'apertura')->get()->each->delete();

        return back()->with('status', __('Saldos iniciales borrados.'));
    }

    public function cierre(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['ejercicio' => 'required|integer|min:2000|max:2100']);
        $r = (new Cierre($c))->generar((int) $request->input('ejercicio'));
        AuditLog::record('cierre_ejercicio', $r['cierre']);

        $texto = $r['resultado'] >= 0 ? __('Utilidad de :m', ['m' => number_format($r['resultado'], 2)]) : __('Pérdida de :m', ['m' => number_format(-$r['resultado'], 2)]);

        return back()->with('status', __('Cierre de :a generado. :r, traspasada a ejercicios anteriores el 1 de enero.', ['a' => $r['cierre']->ejercicio, 'r' => $texto]));
    }

    /** Revaluación de clientes y proveedores en otra moneda al cierre del mes, con los tipos de cambio capturados. */
    public function revaluar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate(['mes' => ['required', 'date_format:Y-m'], 'tc' => 'nullable|array', 'tc.*' => 'nullable|numeric|gt:0|lt:100000'],
            ['tc.*.gt' => __('El tipo de cambio tiene que ser mayor que cero.')]);
        [$a, $m] = array_map('intval', explode('-', $datos['mes']));
        $tipos = array_filter(array_map('floatval', $datos['tc'] ?? []));
        $r = (new RevaluacionCambiaria($c))->registrar($a, $m, $tipos);
        $corte = RevaluacionCambiaria::corte($a, $m);

        return back()->with('status', $r->poliza_id
            ? __('Revaluación al :f: utilidad cambiaria :u, pérdida cambiaria :p (póliza de diario :n); se revierte el :r.', ['f' => $corte->format('d/m/Y'),
                'u' => number_format($r->utilidad, 2), 'p' => number_format($r->perdida, 2), 'n' => $r->poliza->numero, 'r' => $corte->copy()->addDay()->format('d/m/Y')])
            : __('Al :f no hay saldos en moneda extranjera que revaluar.', ['f' => $corte->format('d/m/Y')]));
    }

    public function borrarRevaluacion(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate(['mes' => ['required', 'date_format:Y-m']]);
        [$a, $m] = array_map('intval', explode('-', $datos['mes']));
        abort_unless((new RevaluacionCambiaria($c))->borrar($a, $m), 404);

        return back()->with('status', __('Revaluación al :f borrada, con su póliza y su reversa.', ['f' => RevaluacionCambiaria::corte($a, $m)->format('d/m/Y')]));
    }

    public function roles(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['roles' => 'required|array', 'roles.*' => 'nullable|integer']);
        (new Catalogo($c))->asignarRoles(array_intersect_key($request->input('roles'), Catalogo::ROLES));

        return back()->with('status', __('Cuentas de la contabilización automática actualizadas.'));
    }
}

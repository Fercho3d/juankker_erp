<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\Contable\Catalogo;
use App\Support\Contable\Cierre;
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

    public function roles(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['roles' => 'required|array', 'roles.*' => 'nullable|integer']);
        (new Catalogo($c))->asignarRoles(array_intersect_key($request->input('roles'), Catalogo::ROLES));

        return back()->with('status', __('Cuentas de la contabilización automática actualizadas.'));
    }
}

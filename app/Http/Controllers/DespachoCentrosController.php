<?php

namespace App\Http\Controllers;

use App\Models\Contribuyente;
use App\Models\PolizaMovimiento;
use App\Support\Contable\Estados;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Centros de costo de un contribuyente (sucursales, proyectos, áreas). Se
 * marcan en los movimientos de cuentas de resultados y dan el estado de
 * resultados por centro (Reportes).
 */
class DespachoCentrosController extends Controller
{
    /** Alta, o reactivar y renombrar si el código ya existe. */
    public function store(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->merge(['codigo' => strtoupper(trim((string) $request->input('codigo')))]);
        $datos = $request->validate(['codigo' => 'required|string|max:20', 'nombre' => 'required|string|max:120']);
        $centro = $c->centros()->updateOrCreate(['codigo' => $datos['codigo']],
            ['organization_id' => $c->organization_id, 'nombre' => $datos['nombre'], 'activo' => true]);

        return back()->with('status', $centro->wasRecentlyCreated
            ? __('Centro de costo :c dado de alta.', ['c' => $centro->etiqueta()])
            : __('Centro de costo :c actualizado.', ['c' => $centro->etiqueta()]));
    }

    /** Sin movimientos se borra; con movimientos se desactiva para no perder los reportes. */
    public function destroy(int $contribuyente, int $centro)
    {
        $modelo = DespachoController::contribuyente($contribuyente)->centros()->findOrFail($centro);
        if ($modelo->movimientos()->exists()) {
            $modelo->update(['activo' => false]);

            return back()->with('status', __('Centro de costo :c desactivado: conserva sus movimientos, pero ya no se ofrece.', ['c' => $modelo->etiqueta()]));
        }
        $modelo->delete();

        return back()->with('status', __('Centro de costo :c borrado.', ['c' => $modelo->etiqueta()]));
    }

    /** Cambia el centro de un movimiento de una cuenta de resultados. */
    public function movimiento(Request $request, int $contribuyente, int $movimiento)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $mov = PolizaMovimiento::whereHas('poliza', fn ($q) => $q->where('contribuyente_id', $c->id))->with('cuenta', 'poliza')->findOrFail($movimiento);
        abort_unless(self::deResultados($mov), 422, __('Sólo las cuentas de resultados llevan centro de costo.'));
        $datos = $request->validate(['centro_costo_id' => ['nullable', 'integer',
            Rule::exists('centros_costo', 'id')->where('contribuyente_id', $c->id)->where('activo', true)]]);
        $mov->update(['centro_costo_id' => $datos['centro_costo_id'] ?? null]);
        $centro = $mov->fresh('centro')->centro;

        return back()->with('status', __('Póliza :t :n, cuenta :k: centro de costo :c.', ['t' => $mov->poliza->nombreTipo(), 'n' => $mov->poliza->numero,
            'k' => $mov->cuenta->codigo, 'c' => $centro?->etiqueta() ?? __('ninguno')]));
    }

    public static function deResultados(PolizaMovimiento $m): bool
    {
        return $m->cuenta && array_key_exists(Estados::grupo($m->cuenta), Estados::RESULTADOS);
    }

    /** Los que se ofrecen en las listas. */
    public static function activos(Contribuyente $c)
    {
        return $c->centros()->where('activo', true)->get(['id', 'codigo', 'nombre']);
    }
}

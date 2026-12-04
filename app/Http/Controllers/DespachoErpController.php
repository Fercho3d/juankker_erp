<?php

namespace App\Http\Controllers;

use App\Support\Contable\OperacionErp;
use Illuminate\Http\Request;

/** Pólizas desde la operación del ERP para el contribuyente que es la propia empresa. */
class DespachoErpController extends Controller
{
    public function marcar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        OperacionErp::marcar($c, $request->boolean('activo'));

        return back()->with('status', $c->operacion_erp
            ? __('Listo: aquí llegan las facturas y las ventas de tu ERP.')
            : __('Este RFC ya no recibe la operación del ERP.'));
    }

    public function sincronizar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate(['mes' => 'required|date_format:Y-m']);
        [$ejercicio, $periodo] = array_map('intval', explode('-', $request->input('mes')));

        $erp = new OperacionErp($c);
        $r = $erp->sincronizar($ejercicio, $periodo);
        $aviso = __(':f facturas del ERP nuevas y :v ventas de mostrador en :p pólizas del día.', ['f' => $r['cfdi'], 'v' => $r['ventas'], 'p' => $r['polizas']])
            .($r['pendientes'] ? ' '.__('Quedan :n por revisar.', ['n' => $r['pendientes']]) : '');
        $respuesta = redirect()->route('despacho.show', [$c->id, 'mes' => $request->input('mes'), 'estado' => $r['pendientes'] ? 'pendiente' : 'todos'])
            ->with('status', $aviso);

        return $erp->avisos ? $respuesta->withErrors(['erp' => implode(' ', array_slice($erp->avisos, 0, 5))]) : $respuesta;
    }
}

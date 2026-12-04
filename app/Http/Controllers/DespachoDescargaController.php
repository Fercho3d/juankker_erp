<?php

namespace App\Http\Controllers;

use App\Exceptions\AvisoSat;
use App\Support\Contable\DescargaSat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * e.firma y descarga masiva del SAT de cada contribuyente. Todas las rutas van
 * con `efirma`: dos pasos activos y confirmación de hace menos de 15 minutos.
 */
class DespachoDescargaController extends Controller
{
    public function index(int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);

        return view('despacho.descarga', [
            'c' => $c, 'efirma' => $c->efirma,
            'descargas' => $c->descargas()->latest()->paginate(20),
        ]);
    }

    public function guardarEfirma(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate([
            'cer_file' => 'required|file|max:512',
            'key_file' => 'required|file|max:512',
            'key_password' => 'required|string|max:255',
            'acepto_resguardo' => 'accepted',
        ], ['acepto_resguardo.accepted' => __('Confirma que el contribuyente te autorizó a guardar su e.firma.')]);

        try {
            $e = DescargaSat::guardarEfirma($c, $request->file('cer_file')->get(), $request->file('key_file')->get(),
                $request->input('key_password'), Auth::user(), $request->ip());
        } catch (AvisoSat $e) {
            return back()->withErrors(['efirma' => $e->getMessage()]);
        }

        return back()->with('status', __('e.firma guardada, vigente hasta :f.', ['f' => $e->vigencia?->format('d/m/Y')]));
    }

    public function borrarEfirma(int $contribuyente)
    {
        DescargaSat::borrarEfirma(DespachoController::contribuyente($contribuyente), Auth::user());

        return back()->with('status', __('e.firma eliminada del servidor.'));
    }

    public function solicitar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate([
            'tipo' => 'required|in:emitida,recibida,ambas',
            'desde' => 'required|date_format:Y-m-d|after_or_equal:2014-01-01',
            'hasta' => 'required|date_format:Y-m-d|after_or_equal:desde',
        ]);

        try {
            $tipos = $datos['tipo'] === 'ambas' ? ['emitida', 'recibida'] : [$datos['tipo']];
            foreach ($tipos as $tipo) {
                (new DescargaSat($c))->solicitar($tipo, $datos['desde'], $datos['hasta'], Auth::id());
            }
        } catch (\Throwable $e) {
            return back()->withErrors(['descarga' => $this->mensaje($e)])->withInput();
        }

        return back()->with('status', __('Solicitud enviada al SAT. Suele tardar de unos minutos a unas horas: vuelve a verificar.'));
    }

    public function verificar(int $contribuyente, int $descarga)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $d = $c->descargas()->where('estado', 'en_proceso')->findOrFail($descarga);

        try {
            $r = (new DescargaSat($c))->verificar($d);
        } catch (\Throwable $e) {
            return back()->withErrors(['descarga' => $this->mensaje($e)]);
        }
        if ($r === null) {
            return back()->with('status', __('El SAT todavía la está preparando. Vuelve a verificar en un rato.'));
        }
        if ($d->estado === 'rechazada') {
            return back()->withErrors(['descarga' => __('El SAT rechazó la solicitud: :m', ['m' => $d->mensaje])]);
        }

        return back()->with('status', __(':n CFDI nuevos y :r que ya estaban.', ['n' => $r['nuevos'], 'r' => $r['repetidos']])
            .($r['pendientes'] ? ' '.__('Quedan :n por revisar.', ['n' => $r['pendientes']]) : ''));
    }

    public function borrar(int $contribuyente, int $descarga)
    {
        DespachoController::contribuyente($contribuyente)->descargas()->findOrFail($descarga)->delete();

        return back()->with('status', __('Solicitud quitada del historial.'));
    }

    /** El aviso propio se muestra; lo demás va al log. */
    private function mensaje(\Throwable $e): string
    {
        if ($e instanceof AvisoSat) {
            return $e->getMessage();
        }
        report($e);

        return __('No pudimos conectar con el SAT. Intenta de nuevo en unos minutos.');
    }
}

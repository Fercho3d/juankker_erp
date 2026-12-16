<?php

namespace App\Http\Controllers;

use App\Mcp\HerramientasCrm;
use App\Models\TareaProgramada;
use App\Support\Tareas\Programador;
use Illuminate\Http\Request;

/** Tareas que el ERP hace solo: reportes, recordatorios e instrucciones para la IA. */
class TareaProgramadaController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $disponibles = collect(HerramientasCrm::lista($user))->pluck('name');

        return view('tareas.index', [
            'tareas' => TareaProgramada::where('user_id', $user->id)->with(['ejecuciones' => fn ($q) => $q->latest('id')->limit(5)])->latest('id')->get(),
            'reportes' => collect(TareaProgramada::REPORTES)->only($disponibles->all()),
        ]);
    }

    public function store(Request $request)
    {
        Programador::crear($request->user(), $request->all() + ['avisar_correo' => $request->boolean('avisar_correo')]);

        return back()->with('status', __('Tarea programada.'));
    }

    public function alternar(Request $request, TareaProgramada $tarea)
    {
        $this->propia($request, $tarea);
        $activa = ! $tarea->activa;
        $tarea->update(['activa' => $activa, 'proxima_at' => $activa ? $tarea->siguiente() : null]);

        return back()->with('status', $activa ? __('Tarea reanudada.') : __('Tarea en pausa.'));
    }

    public function ejecutar(Request $request, TareaProgramada $tarea)
    {
        $this->propia($request, $tarea);
        Programador::encolar($tarea);

        return back()->with('status', __('La tarea está en cola; el resultado llega en un momento.'));
    }

    public function destroy(Request $request, TareaProgramada $tarea)
    {
        $this->propia($request, $tarea);
        $tarea->delete();

        return back()->with('status', __('Tarea eliminada.'));
    }

    private function propia(Request $request, TareaProgramada $tarea): void
    {
        abort_unless($tarea->user_id === $request->user()->id, 404);
    }
}

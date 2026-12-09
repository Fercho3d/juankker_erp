<?php

namespace App\Http\Controllers;

use App\Models\DirectorioSolicitud;
use Illuminate\Http\Request;

/** Solicitudes de baja del directorio de contadores (ARCO): pendientes y las últimas resueltas. */
class SuperadminDirectorioController extends Controller
{
    public function index()
    {
        return view('superadmin.directorio', [
            'pendientes' => DirectorioSolicitud::pendientes()->with('directorioDespacho')->oldest()->get(),
            'resueltas' => DirectorioSolicitud::where('estado', '!=', 'pendiente')->latest('resuelta_at')->limit(50)->get(),
        ]);
    }

    public function resolver(Request $request, DirectorioSolicitud $solicitud)
    {
        abort_unless($solicitud->estado === 'pendiente', 404);
        $datos = $request->validate([
            'accion' => 'required|in:ocultar,eliminar,rechazar',
            'resolucion' => 'required_if:accion,rechazar|nullable|string|max:500',
        ]);

        $datos['accion'] === 'rechazar'
            ? $solicitud->rechazar($datos['resolucion'])
            : $solicitud->aplicar($datos['accion'], ($datos['resolucion'] ?? null) ?: ($datos['accion'] === 'eliminar' ? 'Datos eliminados.' : 'Ficha ocultada.'));

        return back()->with('status', __('Solicitud resuelta y avisada a :c.', ['c' => $solicitud->solicitante_correo]));
    }
}

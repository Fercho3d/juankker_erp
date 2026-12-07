<?php

namespace App\Http\Controllers;

use App\Models\PortalAcceso;
use App\Support\PortalCliente;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Quién del lado del cliente puede ver su contabilidad en el portal (pestaña Portal del cliente). */
class DespachoPortalController extends Controller
{
    /** Da acceso (o reenvía la invitación si ya lo tenía). */
    public function store(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate(['nombre' => 'required|string|max:120', 'email' => 'required|email:rfc|max:190']);
        $acceso = PortalAcceso::firstOrNew(['contribuyente_id' => $c->id, 'email' => Str::lower(trim($datos['email']))]);
        $nuevo = ! $acceso->exists;
        $acceso->fill(['organization_id' => $c->organization_id, 'nombre' => $datos['nombre'], 'invitado_por' => $request->user()->id])->save();
        PortalCliente::enviarEnlace($acceso->email, $acceso->load('contribuyente', 'organization'));

        return back()->with('status', $nuevo
            ? __(':n (:e) ya puede ver esta contabilidad: le mandamos la invitación.', ['n' => $acceso->nombre, 'e' => $acceso->email])
            : __('Invitación reenviada a :n (:e).', ['n' => $acceso->nombre, 'e' => $acceso->email]));
    }

    public function destroy(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate(['acceso' => ['required', 'integer', Rule::exists('portal_accesos', 'id')->where('contribuyente_id', $c->id)]]);
        $acceso = PortalAcceso::where('contribuyente_id', $c->id)->findOrFail($datos['acceso']);
        $acceso->delete();

        return back()->with('status', __(':n (:e) ya no puede ver esta contabilidad.', ['n' => $acceso->nombre, 'e' => $acceso->email]));
    }
}

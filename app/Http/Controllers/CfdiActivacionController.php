<?php

namespace App\Http\Controllers;

use App\Mail\SolicitudFacturacionMail;
use App\Models\PacCuenta;
use App\Models\PacSolicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * La empresa pide activar su facturación con los datos que el PAC necesita
 * para dar de alta su RFC. Soporte recibe el correo y la habilita desde
 * superadmin; mientras, la empresa ve su solicitud en espera.
 */
class CfdiActivacionController extends Controller
{
    public function create(Request $request)
    {
        $user = $request->user();
        if (PacCuenta::where('organization_id', $user->organization_id)->where('activo', true)->exists()) {
            return redirect()->route('cfdi.index');
        }
        $anterior = PacSolicitud::where('organization_id', $user->organization_id)->latest('id')->first();

        return view('cfdi.activar', [
            'solicitud' => PacSolicitud::pendienteDe($user->organization_id),
            'datos' => [
                'rfc' => $anterior?->rfc, 'razon_social' => $anterior?->razon_social ?? $user->organization->name,
                'correo' => $anterior?->correo ?? $user->email, 'telefono' => $anterior?->telefono, 'encargado' => $anterior?->encargado ?? $user->name,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['rfc' => strtoupper(trim((string) $request->input('rfc'))), 'telefono' => preg_replace('/\D/', '', (string) $request->input('telefono'))]);
        $datos = $request->validate([
            'rfc' => ['required', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u'],
            'razon_social' => 'required|string|max:254',
            'correo' => 'required|email|max:160',
            'telefono' => 'required|digits_between:10,12',
            'encargado' => 'required|string|max:120',
        ], ['rfc.regex' => __('El RFC no tiene un formato válido.'), 'telefono.digits_between' => __('El teléfono debe tener 10 dígitos.')]);

        $orgId = $request->user()->organization_id;
        // Una sola solicitud pendiente por empresa: si corrige datos, se actualiza.
        $solicitud = PacSolicitud::updateOrCreate(['organization_id' => $orgId, 'estado' => 'pendiente'], $datos + ['user_id' => $request->user()->id]);
        rescue(fn () => Mail::to(config('legal.correo'))->send(new SolicitudFacturacionMail($solicitud->load('organization'))), null, false);

        return redirect()->route('cfdi.index')->with('status', __('Recibimos tu solicitud. La activación tarda aproximadamente :n días hábiles; te avisaremos por correo cuando tu facturación esté activa.', ['n' => config('services.pac.dias_activacion')]));
    }
}

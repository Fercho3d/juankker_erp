<?php

namespace App\Http\Controllers;

use App\Models\PacCuenta;
use App\Models\PacSolicitud;
use App\Support\Cobro\CobroStripe;
use Illuminate\Http\Request;
use Throwable;

/**
 * La facturación es un adicional de cualquier plan: la empresa ve el precio del
 * paquete de timbres, deja los datos que el PAC necesita para dar de alta su
 * RFC y lo paga con Stripe. Pagada, soporte recibe el correo y la habilita
 * desde superadmin; mientras, la empresa ve su solicitud en proceso.
 */
class CfdiActivacionController extends Controller
{
    public function __construct(private CobroStripe $stripe)
    {
    }

    public function create(Request $request)
    {
        $user = $request->user();
        if (PacCuenta::where('organization_id', $user->organization_id)->where('activo', true)->exists()) {
            return redirect()->route('cfdi.index');
        }
        $anterior = PacSolicitud::where('organization_id', $user->organization_id)->latest('id')->first();

        return view('cfdi.activar', [
            'solicitud' => PacSolicitud::pendienteDe($user->organization_id),
            'paquete' => CobroStripe::montoPaquete(),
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

        $user = $request->user();
        // Una sola solicitud pendiente por empresa: si corrige datos, se actualiza.
        $solicitud = PacSolicitud::updateOrCreate(['organization_id' => $user->organization_id, 'estado' => 'pendiente'], $datos + ['user_id' => $user->id]);

        if ($solicitud->pagada()) {
            return redirect()->route('cfdi.index')->with('status', __('Actualizamos los datos de tu solicitud.'));
        }

        if ($this->stripe->configurado()) {
            try {
                return redirect()->away($this->stripe->checkoutPaquete($user->organization, $solicitud, $user));
            } catch (Throwable $e) {
                report($e);

                return back()->withInput()->withErrors(['pago' => __('No pudimos abrir el pago. Intenta de nuevo en unos minutos.')]);
            }
        }

        if (app()->isProduction()) {
            return back()->withInput()->withErrors(['pago' => __('Los pagos en línea no están disponibles en este momento. Escríbenos para activar tu facturación.')]);
        }

        // Fuera de producción y sin Stripe: se da por pagada, para desarrollo y pruebas.
        $solicitud->update(['pagada_at' => now(), 'monto' => CobroStripe::montoPaquete()['total']]);
        CobroStripe::avisarSolicitudPagada($solicitud);

        return $this->pagadaListo();
    }

    /** Regreso del Checkout: se confirma con Stripe (el webhook también lo registra). */
    public function pagado(Request $request)
    {
        try {
            $sesion = $this->stripe->sesion((string) $request->query('session_id'));
            if ((string) $sesion->client_reference_id === (string) $request->user()->organization_id
                && $this->stripe->registrarPagoPaquete($sesion)?->pagada()) {
                return $this->pagadaListo();
            }
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('cfdi.index')->with('status', __('Estamos confirmando tu pago; en unos minutos verás tu solicitud en proceso.'));
    }

    private function pagadaListo()
    {
        return redirect()->route('cfdi.index')->with('status', __('¡Pago recibido! Ya estamos dando de alta tu RFC. La activación tarda aproximadamente :n días hábiles; te avisaremos por correo cuando puedas facturar.',
            ['n' => config('services.pac.dias_activacion')]));
    }
}

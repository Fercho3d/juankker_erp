<?php

namespace App\Http\Controllers;

use App\Mail\SolicitudCotizacionMail;
use App\Models\SolicitudCotizacion;
use App\Rules\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Formulario público para cotizar un desarrollo a la medida o un servidor
 * dedicado (con Turnstile). Avisa a soporte y queda en /superadmin/cotizaciones.
 * No se manda nada al correo que escriben: un formulario abierto no debe servir
 * para mandar correos a terceros.
 */
class CotizacionController extends Controller
{
    public function create(Request $request)
    {
        $tipo = array_key_exists($request->query('tipo'), SolicitudCotizacion::TIPOS) ? $request->query('tipo') : 'desarrollo';

        return view('cotizar', ['tipo' => $tipo]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'tipo' => 'required|in:'.implode(',', array_keys(SolicitudCotizacion::TIPOS)),
            'nombre' => 'required|string|max:120',
            'empresa' => 'nullable|string|max:160',
            'correo' => 'required|email:rfc|max:190',
            'telefono' => 'nullable|string|max:30',
            'mensaje' => 'required|string|min:10|max:3000',
            'acepto' => 'accepted',
            'cf-turnstile-response' => [new Turnstile],
        ]);
        unset($datos['acepto'], $datos['cf-turnstile-response']);

        $solicitud = SolicitudCotizacion::create($datos + ['ip' => $request->ip()]);
        try {
            Mail::to(config('legal.correo'))->send(new SolicitudCotizacionMail($solicitud));
        } catch (\Throwable $e) {
            report($e); // queda en la tabla y en el panel aunque el correo falle
        }

        return redirect()->route('cotizar', ['tipo' => $datos['tipo']])
            ->with('status', __('¡Gracias, :n! Recibimos tu solicitud y te escribimos a :c en un día hábil.', ['n' => $datos['nombre'], 'c' => $datos['correo']]));
    }

    /** Superadmin: las solicitudes, las nuevas primero. */
    public function index()
    {
        return view('superadmin.cotizaciones', ['solicitudes' => SolicitudCotizacion::latest()->limit(200)->get()]);
    }

    public function atender(SolicitudCotizacion $solicitud)
    {
        $solicitud->update(['atendida_at' => $solicitud->atendida_at ? null : now()]);

        return back();
    }
}

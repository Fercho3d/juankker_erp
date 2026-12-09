<?php

namespace App\Http\Controllers;

use App\Mail\DirectorioSolicitudMail;
use App\Models\DirectorioDespacho;
use App\Models\DirectorioSolicitud;
use App\Rules\Turnstile;
use App\Support\Herramientas\Directorio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Formulario público para pedir que un despacho salga del directorio (ARCO):
 * ocultar o eliminar, con motivo y contacto. Lo revisa soporte en
 * /superadmin/directorio; si nadie lo atiende, `directorio:solicitudes` lo aplica.
 */
class DirectorioBajaController extends Controller
{
    public function create(int $despacho)
    {
        $d = DirectorioDespacho::whereNull('oculto_at')->findOrFail($despacho);

        return view('directorio.baja', ['despacho' => $d]);
    }

    public function store(Request $request, int $despacho)
    {
        $d = DirectorioDespacho::whereNull('oculto_at')->findOrFail($despacho);
        $datos = $request->validate([
            'tipo' => 'required|in:'.implode(',', array_keys(DirectorioSolicitud::TIPOS)),
            'motivo' => 'required|in:'.implode(',', array_keys(DirectorioSolicitud::MOTIVOS)),
            'motivo_detalle' => 'nullable|string|max:500',
            'solicitante_nombre' => 'required|string|max:120',
            'solicitante_correo' => 'required|email:rfc|max:190',
            'cf-turnstile-response' => [new Turnstile],
        ]);
        unset($datos['cf-turnstile-response']);

        // Una sola pendiente por despacho y correo: el segundo envío no duplica el aviso
        $solicitud = DirectorioSolicitud::pendientes()->where('directorio_despacho_id', $d->id)->where('solicitante_correo', $datos['solicitante_correo'])->first();
        if (! $solicitud) {
            $solicitud = DirectorioSolicitud::create($datos + ['directorio_despacho_id' => $d->id, 'despacho' => $d->nombre, 'ip' => $request->ip()]);
            try {
                Mail::to(config('legal.correo'))->send(new DirectorioSolicitudMail($solicitud));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return redirect()->route('directorio.index')->with('status', __('Recibimos tu solicitud sobre :d. La atendemos a más tardar el :f y te avisamos a :c.', [
            'd' => Directorio::nombre($d->nombre), 'f' => $solicitud->vence()->format('d/m/Y'), 'c' => $solicitud->solicitante_correo,
        ]));
    }
}

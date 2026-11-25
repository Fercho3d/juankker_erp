<?php

namespace App\Http\Controllers;

use App\Models\WhatsappConversacion;
use App\Models\WhatsappCuenta;
use App\Support\WhatsApp\Asistente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Pantalla del asistente de WhatsApp: lo que sabe del negocio, la conexión con
 * Meta y un simulador para probarlo (o enseñarlo) sin un número real.
 */
class WhatsAppController extends Controller
{
    public function edit(Request $request)
    {
        $cuenta = WhatsappCuenta::deOrganizacion($request->user()->organization);

        return view('crm.whatsapp', [
            'cuenta' => $cuenta,
            'prueba' => $this->conversacionDePrueba($request, $cuenta)->mensajes()->orderBy('id')->get(),
            'puedeEditar' => $request->user()->esAdmin(),
        ]);
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->esAdmin(), 403);
        $cuenta = WhatsappCuenta::deOrganizacion($request->user()->organization);

        $datos = $request->validate([
            'nombre_negocio' => 'required|string|max:120',
            'info_negocio' => 'nullable|string|max:20000',
            'phone_number_id' => 'nullable|string|regex:/^\d{5,40}$/|unique:whatsapp_cuentas,phone_number_id,'.$cuenta->id,
            'token' => 'nullable|string|max:1000',
            'app_secret' => 'nullable|string|max:200',
            'aviso_email' => 'nullable|email|max:160',
            'pausa_horas' => 'required|numeric|min:0.5|max:168',
            'activo' => 'boolean',
        ]);

        // Las llaves no se vuelven a mostrar: vacío deja la que ya estaba.
        $cuenta->fill(collect($datos)->except(['token', 'app_secret', 'pausa_horas'])->all() + [
            'pausa_minutos' => (int) round($datos['pausa_horas'] * 60),
            'activo' => $request->boolean('activo'),
        ]);
        foreach (['token', 'app_secret'] as $llave) {
            if (filled($datos[$llave] ?? null)) {
                $cuenta->{$llave} = trim($datos[$llave]);
            }
        }

        $incompleta = $cuenta->activo && ! $cuenta->conectada();
        $cuenta->activo = $cuenta->activo && ! $incompleta;
        $cuenta->save();

        if ($incompleta) {
            return back()->withErrors(['activo' => __('Se guardó apagado: para encenderlo hace falta el identificador del número, el token y el secreto de la app.')]);
        }

        return back()->with('status', __('Guardado.'));
    }

    /** Un mensaje en el simulador: misma lógica que en WhatsApp, sin mandar nada a Meta. */
    public function probar(Request $request, Asistente $asistente)
    {
        $texto = $request->validate(['texto' => 'required|string|max:1000'])['texto'];
        $cuenta = WhatsappCuenta::deOrganizacion($request->user()->organization);
        $conversacion = $this->conversacionDePrueba($request, $cuenta);

        if ($conversacion->conPersona()) {
            return response()->json(['respuesta' => null, 'persona' => true]);
        }
        if (! RateLimiter::attempt('wa-prueba:'.$request->user()->id, 60, fn () => true, 3600)) {
            return response()->json(['error' => __('Llegaste al límite de pruebas por hora.')], 429);
        }

        $conversacion->mensajes()->create(['rol' => 'cliente', 'texto' => $texto]);
        $respuesta = $asistente->responder($conversacion);
        if ($respuesta !== null) {
            $conversacion->mensajes()->create(['rol' => 'asistente', 'texto' => $respuesta]);
        }

        return response()->json([
            'respuesta' => $respuesta,
            'persona' => $conversacion->refresh()->conPersona(),
            'error' => $respuesta === null ? __('El asistente no pudo contestar; revisa la llave de Anthropic.') : null,
        ]);
    }

    public function reiniciar(Request $request)
    {
        $cuenta = WhatsappCuenta::deOrganizacion($request->user()->organization);
        $this->conversacionDePrueba($request, $cuenta)->delete();

        return response()->json(['ok' => true]);
    }

    private function conversacionDePrueba(Request $request, WhatsappCuenta $cuenta): WhatsappConversacion
    {
        return WhatsappConversacion::firstOrCreate(
            ['whatsapp_cuenta_id' => $cuenta->id, 'telefono' => WhatsappConversacion::PRUEBA.$request->user()->id],
            ['organization_id' => $cuenta->organization_id, 'nombre' => $request->user()->name],
        );
    }
}

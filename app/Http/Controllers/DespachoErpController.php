<?php

namespace App\Http\Controllers;

use App\Mail\VinculoErpMail;
use App\Models\VinculoErp;
use App\Support\Contable\OperacionErp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Pólizas desde la operación del ERP: la de la propia empresa o, con su permiso,
 * la de la cuenta del ERP de un cliente (`VinculoErp`).
 */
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

    /** Invita por correo al administrador del ERP del cliente; reemplaza la invitación anterior. */
    public function invitar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate(['correo' => 'required|email:rfc|max:255']);
        if ($c->operacion_erp || VinculoErp::clienteDe($c->id)) {
            throw ValidationException::withMessages(['correo' => __('Este RFC ya recibe la operación de un ERP.')]);
        }
        $llave = 'vinculo-erp:'.$c->organization_id;
        if (RateLimiter::tooManyAttempts($llave, VinculoErp::INVITACIONES_POR_DIA)) {
            throw ValidationException::withMessages(['correo' => __('Ya mandaste muchas invitaciones hoy; intenta mañana.')]);
        }
        RateLimiter::hit($llave, 86400);

        VinculoErp::where('contribuyente_id', $c->id)->where('estado', 'pendiente')->update(['estado' => 'terminado', 'terminado_at' => now(), 'token_hash' => null]);
        $v = new VinculoErp(['organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'user_id' => $request->user()->id,
            'correo' => mb_strtolower($datos['correo']), 'estado' => 'pendiente']);
        $token = $v->nuevoToken();
        $v->save();

        $texto = __(':u, del despacho :d, te invita a conectar tu cuenta de Juancker ERP para llevar la contabilidad de :n (:rfc).', [
            'u' => $request->user()->name, 'd' => $request->user()->organization->name, 'n' => $c->razon_social, 'rfc' => $c->rfc])."\n\n"
            .__('Si aceptas, el despacho recibe las facturas que timbras en el ERP y las ventas cobradas del punto de venta. No ve nada más de tu cuenta y puedes desconectarlo cuando quieras en Mi contador.')."\n\n"
            .__('Revísalo y decide aquí (el enlace vence en :d días): :url', ['d' => VinculoErp::DIAS_INVITACION, 'url' => route('mi-contador.ver', $token)])."\n\n"
            .__('Entra con este mismo correo. Si todavía no tienes cuenta, puedes crearla con él. Si no conoces a este despacho, ignora este correo.');
        Mail::to($v->correo)->send(new VinculoErpMail(__('Tu contador quiere conectarse con tu ERP'), $texto, $request->user()));

        return back()->with('status', __('Mandamos la invitación a :correo. Cuando la acepte, aquí llegarán sus facturas y ventas.', ['correo' => $v->correo]));
    }

    /** Cancela la invitación o termina la conexión; al cliente se le avisa. */
    public function desligar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $v = VinculoErp::where('contribuyente_id', $c->id)->whereIn('estado', ['pendiente', 'activo'])->latest('id')->firstOrFail();
        $activo = $v->estado === 'activo';
        $v->terminar();
        if ($activo) {
            MiContadorController::auditar($v, 'vinculo_erp_terminado_por_despacho');
            if ($v->aceptadoPor?->email) {
                Mail::to($v->aceptadoPor->email)->send(new VinculoErpMail(__('Un despacho dejó de recibir tu ERP'), __('El despacho :d dejó de recibir las facturas y ventas de tu ERP para :rfc.', [
                    'd' => $v->organization->name, 'rfc' => $c->rfc])));
            }
        }

        return back()->with('status', $activo ? __('Desconectamos el ERP del cliente de :rfc.', ['rfc' => $c->rfc]) : __('Cancelamos la invitación para :rfc.', ['rfc' => $c->rfc]));
    }
}

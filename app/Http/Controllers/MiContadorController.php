<?php

namespace App\Http\Controllers;

use App\Mail\VinculoErpMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\VinculoErp;
use App\Support\Contable\OperacionErp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Del lado del cliente: los despachos que reciben su ERP. Acepta la invitación
 * sólo quien entra con el correo invitado y administra la cuenta; el despacho
 * recibe las facturas timbradas y las ventas cobradas, nada más.
 */
class MiContadorController extends Controller
{
    public function index(Request $request)
    {
        $org = $request->user()->organization_id;

        return view('mi-contador.index', [
            'conectados' => VinculoErp::activos()->where('cliente_organization_id', $org)->with(['organization', 'contribuyente', 'aceptadoPor'])->latest('aceptado_at')->get(),
            'invitaciones' => VinculoErp::vigentes()->where('correo', mb_strtolower($request->user()->email))->with(['organization', 'contribuyente'])->latest()->get(),
        ]);
    }

    public function ver(Request $request, string $token)
    {
        $v = VinculoErp::porToken($token);

        return view('mi-contador.invitacion', ['v' => $v, 'token' => $token, 'impedimento' => $v ? $this->impedimento($v, $request->user()) : null]);
    }

    public function decidir(Request $request, string $token)
    {
        $request->validate(['decision' => 'required|in:aceptar,rechazar']);
        $user = $request->user();
        $aceptar = $request->input('decision') === 'aceptar';

        $v = DB::transaction(function () use ($token, $user, $aceptar, $request) {
            $v = VinculoErp::porToken($token);
            $v = $v ? VinculoErp::whereKey($v->id)->lockForUpdate()->first() : null;
            abort_if(! $v || $v->estado !== 'pendiente' || ! $this->esElInvitado($v, $user), 404);
            if ($aceptar) {
                abort_if($this->impedimento($v, $user) !== null, 403);
                $v->update(['estado' => 'activo', 'cliente_organization_id' => $user->organization_id, 'aceptado_por' => $user->id,
                    'aceptado_at' => now(), 'aceptado_ip' => $request->ip(), 'token_hash' => null]);
            } else {
                $v->update(['estado' => 'rechazado', 'terminado_at' => now(), 'token_hash' => null]);
            }

            return $v;
        });

        $c = $v->contribuyente;
        if ($aceptar) {
            self::auditar($v, 'vinculo_erp_aceptado');
        }
        if ($v->user?->email) {
            Mail::to($v->user->email)->send(new VinculoErpMail(
                $aceptar ? __(':n conectó su ERP', ['n' => $user->organization->name]) : __(':n no aceptó conectar su ERP', ['n' => $user->organization->name]),
                $aceptar
                    ? __(':u aceptó conectar el ERP de :n con :rfc. Ya puedes traer sus facturas y ventas desde la pestaña CFDI.', ['u' => $user->name, 'n' => $user->organization->name, 'rfc' => $c->rfc])
                    : __(':u no aceptó conectar su ERP con :rfc.', ['u' => $user->name, 'rfc' => $c->rfc])));
        }

        return redirect()->route('mi-contador.index')->with('status', $aceptar
            ? __('Listo: :d ya recibe las facturas y ventas de tu ERP.', ['d' => $v->organization->name])
            : __('Rechazaste la invitación de :d.', ['d' => $v->organization->name]));
    }

    public function desconectar(Request $request, int $vinculo)
    {
        $v = VinculoErp::activos()->where('cliente_organization_id', $request->user()->organization_id)->findOrFail($vinculo);
        $v->terminar();
        self::auditar($v, 'vinculo_erp_terminado');
        if ($v->user?->email) {
            Mail::to($v->user->email)->send(new VinculoErpMail(__(':n desconectó su ERP', ['n' => $request->user()->organization->name]),
                __(':u desconectó el ERP de :n de :rfc. Lo que ya estaba en la contabilidad se queda; lo nuevo ya no llega.', [
                    'u' => $request->user()->name, 'n' => $request->user()->organization->name, 'rfc' => $v->contribuyente->rfc])));
        }

        return back()->with('status', __(':d ya no recibe tu ERP.', ['d' => $v->organization->name]));
    }

    /** En la actividad de la cuenta del cliente. */
    public static function auditar(VinculoErp $v, string $accion): void
    {
        AuditLog::create(['organization_id' => $v->cliente_organization_id, 'user_id' => Auth::id(), 'action' => $accion,
            'subject_type' => $v->getMorphClass(), 'subject_id' => $v->id, 'ip' => request()->ip()]);
    }

    private function esElInvitado(VinculoErp $v, User $user): bool
    {
        return strcasecmp($v->correo, $user->email) === 0;
    }

    /** Por qué no se puede aceptar, o null. */
    private function impedimento(VinculoErp $v, User $user): ?string
    {
        if (! $this->esElInvitado($v, $user)) {
            return __('Esta invitación es para otro correo: entra con la cuenta de ese correo para aceptarla.');
        }
        if (! $user->esAdmin()) {
            return __('Sólo un administrador de la cuenta puede conectar el ERP con un despacho.');
        }
        if ($v->organization_id === $user->organization_id) {
            return __('Es tu propio despacho: en el contribuyente usa "Es mi empresa".');
        }
        $rfc = OperacionErp::rfcDeLaEmpresa($user->organization_id);
        if ($rfc && strcasecmp($rfc, $v->contribuyente->rfc) !== 0) {
            return __('Tu empresa factura con el RFC :rfc y la invitación es para :otro: pide al despacho que te invite desde el RFC correcto.', ['rfc' => $rfc, 'otro' => $v->contribuyente->rfc]);
        }
        if (OperacionErp::yaConectada($user->organization_id)) {
            return __('Tu ERP ya está conectado con un despacho. Desconéctalo en Mi contador para conectarlo con otro.');
        }

        return null;
    }
}

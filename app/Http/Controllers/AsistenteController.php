<?php

namespace App\Http\Controllers;

use App\Models\IaConversacion;
use App\Models\IaMovimiento;
use App\Support\Cobro\CobroStripe;
use App\Support\Ia\Agente;
use App\Support\Ia\ClienteIa;
use App\Support\Ia\SaldoIa;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** El chat con el asistente de IA y el saldo con que se paga. */
class AsistenteController extends Controller
{
    private const HISTORIAL = 30;

    public function index(Request $request, ?IaConversacion $conversacion = null)
    {
        $user = $request->user();
        abort_if($conversacion && $conversacion->user_id !== $user->id, 404);

        return view('asistente.index', [
            'conversacion' => $conversacion?->load('mensajes'),
            'conversaciones' => IaConversacion::where('user_id', $user->id)->latest('updated_at')->limit(30)->get(),
            'saldo' => SaldoIa::disponible($user->organization),
            'configurado' => ClienteIa::configurado(),
            'herramientas' => count(app(Agente::class)->herramientas($user, false)),
            'total' => $conversacion ? $this->totales($conversacion) : null,
            'mes' => $this->delMes($user),
        ]);
    }

    /** Lo que lleva gastado una conversación. */
    private function totales(IaConversacion $conversacion): array
    {
        $fila = $conversacion->mensajes()->where('rol', 'assistant')
            ->selectRaw('COALESCE(SUM(costo),0) costo, COALESCE(SUM(tokens_entrada + tokens_salida + tokens_cache),0) tokens, COUNT(*) respuestas')->first();

        return ['costo' => round((float) $fila->costo, 2), 'tokens' => (int) $fila->tokens, 'respuestas' => (int) $fila->respuestas];
    }

    /** Lo que el usuario lleva gastado en el chat este mes. */
    private function delMes(\App\Models\User $user): array
    {
        $fila = IaMovimiento::where('organization_id', $user->organization_id)->where('user_id', $user->id)->where('tipo', 'consumo')
            ->where('created_at', '>=', now(SaldoIa::ZONA)->startOfMonth()->utc())
            ->selectRaw('COALESCE(-SUM(monto),0) costo, COALESCE(SUM(tokens_entrada + tokens_salida + tokens_cache),0) tokens')->first();

        return ['costo' => round((float) $fila->costo, 2), 'tokens' => (int) $fila->tokens];
    }

    public function mensaje(Request $request, Agente $agente)
    {
        $user = $request->user();
        $datos = $request->validate([
            'texto' => 'required|string|max:8000',
            'conversacion_id' => 'nullable|integer',
        ]);
        abort_unless(ClienteIa::configurado(), 503, __('El asistente de IA todavía no está configurado.'));

        $conversacion = $datos['conversacion_id'] ?? null
            ? IaConversacion::where('user_id', $user->id)->findOrFail($datos['conversacion_id'])
            : IaConversacion::create(['organization_id' => $user->organization_id, 'user_id' => $user->id, 'titulo' => Str::limit($datos['texto'], 80)]);

        $historial = $conversacion->mensajes()->latest('id')->limit(self::HISTORIAL)->get()->reverse()
            ->skipUntil(fn ($m) => $m->rol === 'user')
            ->map(fn ($m) => ['role' => $m->rol, 'content' => $m->texto])->values()->all();
        $historial[] = ['role' => 'user', 'content' => $datos['texto']];
        $conversacion->mensajes()->create(['rol' => 'user', 'texto' => $datos['texto']]);

        $r = $agente->correr($user, $historial, false, 'chat:'.$conversacion->id);
        $mensaje = $conversacion->mensajes()->create(['rol' => 'assistant', 'texto' => $r['texto'], 'herramientas' => $r['herramientas'], 'costo' => $r['costo']] + $r['uso']);
        $conversacion->touch();

        return response()->json([
            'conversacion_id' => $conversacion->id,
            'url' => route('asistente.index', $conversacion),
            'html' => Str::markdown($mensaje->texto, ['html_input' => 'escape', 'allow_unsafe_links' => false]),
            'burbuja' => view('asistente._mensaje', ['m' => $mensaje])->render(),
            'total' => $this->totales($conversacion),
            'mes' => $this->delMes($user),
            'herramientas' => $r['herramientas'],
            'costo' => $r['costo'],
            'saldo' => SaldoIa::disponible($user->organization),
        ]);
    }

    public function borrar(Request $request, IaConversacion $conversacion)
    {
        abort_unless($conversacion->user_id === $request->user()->id, 404);
        $conversacion->delete();

        return redirect()->route('asistente.index');
    }

    public function saldo(Request $request)
    {
        $org = $request->user()->organization;

        return view('asistente.saldo', [
            'org' => SaldoIa::renovarCupo($org),
            'cupoPlan' => SaldoIa::cupoDelPlan($org),
            'paquetes' => config('ia.paquetes'),
            'movimientos' => IaMovimiento::where('organization_id', $org->id)->with('user:id,name')->latest('id')->paginate(30),
            'gastoMes' => -IaMovimiento::where('organization_id', $org->id)->where('tipo', 'consumo')
                ->where('created_at', '>=', now(SaldoIa::ZONA)->startOfMonth()->utc())->sum('monto'),
            'puedeRecargar' => $request->user()->puede('plan'),
            'stripe' => app(CobroStripe::class)->configurado(),
        ]);
    }

    public function recargar(Request $request, CobroStripe $stripe)
    {
        abort_unless($request->user()->puede('plan'), 403);
        $monto = (int) $request->validate(['monto' => ['required', 'integer', 'in:'.implode(',', config('ia.paquetes'))]])['monto'];

        return redirect()->away($stripe->checkoutRecargaIa($request->user()->organization, $monto, $request->user()));
    }

    public function pagado(Request $request, CobroStripe $stripe)
    {
        $id = (string) $request->query('session_id');
        if ($id !== '') {
            $sesion = rescue(fn () => $stripe->sesion($id), null, false);
            if ($sesion && (int) ($sesion->metadata->organization_id ?? 0) === $request->user()->organization_id) {
                $stripe->registrarRecargaIa($sesion);
            }
        }

        return redirect()->route('asistente.saldo')->with('status', __('¡Gracias! Tu saldo de IA ya está recargado.'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Support\Cobro\CobroStripe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Suscripción de la empresa. Los planes de pago se cobran con Stripe
 * (Checkout la primera vez, cambio de plan sobre la misma suscripción y el
 * portal de Stripe para tarjeta y facturas). Sin Stripe configurado sólo fuera
 * de producción se activan a mano, para desarrollo y pruebas.
 */
class SubscriptionController extends Controller
{
    public function __construct(private readonly CobroStripe $stripe)
    {
    }

    public function index()
    {
        $org = Auth::user()->organization;
        $plans = Plan::where('activo', true)->orderBy('orden')->get();

        return view('subscription.index', ['org' => $org, 'plans' => $plans, 'conStripe' => $this->stripe->configurado()]);
    }

    public function upgrade(string $planKey)
    {
        $plan = Plan::where('key', $planKey)->where('activo', true)->firstOrFail();
        $org = Auth::user()->organization;
        $montos = collect($plan->ciclos())->mapWithKeys(fn ($ciclo) => [$ciclo => CobroStripe::montos($plan, $ciclo, $org)]);

        return view('subscription.upgrade', ['plan' => $plan, 'montos' => $montos, 'org' => $org,
            'baja' => $org->stripe_subscription_id && (float) $plan->price < (float) ($org->planModel?->price ?? 0)]);
    }

    public function confirm(Request $request, string $planKey)
    {
        $plan = Plan::where('key', $planKey)->where('activo', true)->firstOrFail();
        // Un plan `solo_anual` no acepta el ciclo mensual, aunque se mande a mano.
        $ciclo = $request->validate(['ciclo' => 'nullable|in:'.implode(',', $plan->ciclos())])['ciclo'] ?? $plan->ciclos()[0];
        $org = Auth::user()->organization;

        if ($plan->isFree()) {
            return $this->aGratis($org);
        }

        if (! $this->stripe->configurado()) {
            return app()->isProduction()
                ? back()->withErrors(['pago' => __('Los pagos en línea no están disponibles en este momento. Escríbenos para activar tu plan.')])
                : $this->activarSinCobro($org, $plan, $ciclo);
        }

        try {
            if ($org->stripe_subscription_id) {
                $this->stripe->cambiarPlan($org, $plan, $ciclo);
                $org->refresh();

                return redirect()->route('subscription.index')->with('status', $org->plan_siguiente
                    ? __('Listo: el :fecha pasarás a :plan. Hasta entonces conservas tu plan actual.', ['plan' => __($plan->name), 'fecha' => $org->subscription_ends_at?->format('d/m/Y')])
                    : __('Tu plan cambió a :plan.', ['plan' => __($plan->name)]));
            }

            return redirect()->away($this->stripe->checkout($org, $plan, $ciclo, Auth::user()));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['pago' => __('No pudimos conectar con el sistema de pagos. Intenta de nuevo en unos minutos.')]);
        }
    }

    /** Regreso del Checkout: aplica el pago en ese momento, sin esperar al webhook. */
    public function exito(Request $request)
    {
        $org = Auth::user()->organization;

        try {
            $sesion = $this->stripe->sesion((string) $request->query('session_id'));
            if ((string) $sesion->client_reference_id === (string) $org->id && $sesion->status === 'complete' && $sesion->subscription) {
                // El correo de bienvenida lo manda sincronizar(), una sola vez.
                $this->stripe->sincronizar($this->stripe->suscripcion($sesion->subscription));
                $org->refresh();

                return redirect()->route('subscription.index')
                    ->with('status', __('¡Listo! Tu plan :plan está activo.', ['plan' => __($org->planModel?->name ?? $org->plan)]));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('subscription.index')
            ->with('status', __('Estamos confirmando tu pago; en un momento verás tu plan activo.'));
    }

    public function portal()
    {
        $org = Auth::user()->organization;
        abort_unless($this->stripe->configurado() && $org->stripe_id, 404);

        try {
            return redirect()->away($this->stripe->portal($org));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['pago' => __('No pudimos abrir el portal de pagos. Intenta de nuevo en unos minutos.')]);
        }
    }

    /** Se arrepiente de un cambio a un plan menor ya programado. */
    public function mantener()
    {
        $org = Auth::user()->organization;
        abort_unless($org->plan_siguiente && $org->stripe_subscription_id && $this->stripe->configurado(), 404);

        try {
            $this->stripe->mantenerPlan($org);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['pago' => __('No pudimos conectar con el sistema de pagos. Intenta de nuevo en unos minutos.')]);
        }

        return back()->with('status', __('Conservas tu plan :plan y se renovará igual.', ['plan' => __($org->planModel?->name ?? $org->plan)]));
    }

    public function cancel()
    {
        return $this->aGratis(Auth::user()->organization);
    }

    public function resume()
    {
        $org = Auth::user()->organization;
        abort_unless($org->stripe_subscription_id && $this->stripe->configurado(), 404);

        try {
            $this->stripe->cancelarAlFinal($org, false);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['pago' => __('No pudimos reanudar tu suscripción. Intenta de nuevo en unos minutos.')]);
        }

        return back()->with('status', __('Tu suscripción sigue activa y se renovará normalmente.'));
    }

    /**
     * Cancelar (o pasar al gratuito, si se ofrece): con suscripción se conserva
     * lo pagado hasta el fin del periodo; sin ella, termina ya.
     */
    private function aGratis($org)
    {
        if ($org->stripe_subscription_id && $this->stripe->configurado()) {
            try {
                $this->stripe->cancelarAlFinal($org);
            } catch (Throwable $e) {
                report($e);

                return back()->withErrors(['pago' => __('No pudimos cancelar en el sistema de pagos. Intenta de nuevo en unos minutos.')]);
            }
            AuditLog::record('suscripcion_cancelada', $org);

            return back()->with('status', __('Tu suscripción no se renovará. Conservas tu plan hasta el :fecha.', ['fecha' => $org->refresh()->subscription_ends_at?->format('d/m/Y')]));
        }

        $org->terminarSuscripcion();
        AuditLog::record('suscripcion_cancelada', $org);

        return $org->subscription_status === 'free'
            ? redirect()->route('subscription.index')->with('status', __('Ahora estás en el plan gratuito.'))
            : redirect()->route('pricing')->with('status', __('Cancelaste tu suscripción. Tu información se conserva; contrata un plan cuando quieras volver.'));
    }

    /** Sólo fuera de producción: activa el plan sin cobrar, para desarrollo y pruebas. */
    private function activarSinCobro($org, Plan $plan, string $ciclo)
    {
        $org->applyPlan($plan);
        $org->forceFill([
            'subscription_status' => 'active',
            'subscription_ends_at' => $ciclo === 'anual' ? now()->addYear() : now()->addMonth(),
            'subscription_ciclo' => $ciclo,
        ])->save();
        AuditLog::record('suscripcion_activada', $org);

        return redirect()->route('subscription.index')
            ->with('status', __('Plan :plan activado correctamente.', ['plan' => __($plan->name)]));
    }
}

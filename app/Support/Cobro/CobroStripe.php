<?php

namespace App\Support\Cobro;

use App\Mail\SuscripcionActivadaMail;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Stripe\StripeClient;
use Stripe\StripeObject;

/**
 * Cobro de los planes del ERP con Stripe.
 *
 * El precio sale de la tabla `plans` (más IVA) y viaja como `price_data`, así
 * que no hay que dar de alta precios en Stripe. El estado de la organización
 * lo escribe `sincronizar()`, que llaman el webhook y el regreso del Checkout:
 * es idempotente, se puede llamar las veces que sea.
 */
class CobroStripe
{
    public const CICLOS = ['mensual' => 'month', 'anual' => 'year'];

    /** Estados de Stripe que conservan el plan de pago. */
    private const VIGENTES = ['active', 'trialing', 'past_due'];

    private ?StripeClient $cliente = null;

    public function configurado(): bool
    {
        return str_starts_with((string) config('services.stripe.secret'), 'sk_');
    }

    public function cliente(): StripeClient
    {
        return $this->cliente ??= new StripeClient((string) config('services.stripe.secret'));
    }

    /** Lo que paga el cliente por el periodo, sin y con IVA. */
    public static function montos(Plan $plan, string $ciclo): array
    {
        $subtotal = $ciclo === 'anual'
            ? (float) ($plan->precio_anual ?: round($plan->price * 10))
            : (float) $plan->price;

        return ['subtotal' => $subtotal, 'total' => round($subtotal * (1 + config('services.stripe.iva')), 2)];
    }

    private function precio(Plan $plan, string $ciclo): array
    {
        return [
            'currency' => config('services.stripe.moneda'),
            'unit_amount' => (int) round(self::montos($plan, $ciclo)['total'] * 100),
            'recurring' => ['interval' => self::CICLOS[$ciclo]],
            'product_data' => ['name' => "ERP Juancker · Plan {$plan->name} ({$ciclo}, IVA incluido)"],
        ];
    }

    private function datos(Organization $org, Plan $plan, string $ciclo): array
    {
        return ['organization_id' => (string) $org->id, 'plan' => $plan->key, 'ciclo' => $ciclo];
    }

    /** El cliente de Stripe de la organización; se crea la primera vez. */
    private function clienteDe(Organization $org, User $usuario): string
    {
        if ($org->stripe_id) {
            return $org->stripe_id;
        }

        $cliente = $this->cliente()->customers->create([
            'name' => $org->name,
            'email' => $org->owner?->email ?? $usuario->email,
            'metadata' => ['organization_id' => (string) $org->id],
        ]);
        $org->forceFill(['stripe_id' => $cliente->id])->save();

        return $cliente->id;
    }

    /** URL del Checkout de Stripe para contratar un plan. */
    public function checkout(Organization $org, Plan $plan, string $ciclo, User $usuario): string
    {
        $sesion = $this->cliente()->checkout->sessions->create([
            'mode' => 'subscription',
            'customer' => $this->clienteDe($org, $usuario),
            'client_reference_id' => (string) $org->id,
            'line_items' => [['price_data' => $this->precio($plan, $ciclo), 'quantity' => 1]],
            'metadata' => $this->datos($org, $plan, $ciclo),
            'subscription_data' => ['metadata' => $this->datos($org, $plan, $ciclo)],
            'allow_promotion_codes' => true,
            'locale' => 'es',
            'success_url' => route('subscription.exito').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('subscription.upgrade', $plan->key),
        ]);

        return $sesion->url;
    }

    /**
     * Cambia el plan de una suscripción que ya existe. Al subir se cobra de
     * inmediato la diferencia proporcional; al bajar, el precio nuevo aplica
     * desde la siguiente renovación.
     */
    public function cambiarPlan(Organization $org, Plan $plan, string $ciclo): void
    {
        $actual = $this->suscripcion($org->stripe_subscription_id);
        $sube = (float) $plan->price >= (float) ($org->planModel?->price ?? 0);

        $nueva = $this->cliente()->subscriptions->update($actual->id, [
            'items' => [['id' => $actual->items->data[0]->id, 'price_data' => $this->precio($plan, $ciclo)]],
            'proration_behavior' => $sube ? 'always_invoice' : 'none',
            'cancel_at_period_end' => false,
            'metadata' => $this->datos($org, $plan, $ciclo),
        ]);
        $this->sincronizar($nueva);
    }

    public function suscripcion(string $id): StripeObject
    {
        return $this->cliente()->subscriptions->retrieve($id);
    }

    public function sesion(string $id): StripeObject
    {
        return $this->cliente()->checkout->sessions->retrieve($id);
    }

    /** El portal de Stripe: tarjeta, facturas y cancelación. */
    public function portal(Organization $org): string
    {
        return $this->cliente()->billingPortal->sessions->create(array_filter([
            'customer' => $org->stripe_id,
            'return_url' => route('subscription.index'),
            'configuration' => config('services.stripe.portal'),
        ]))->url;
    }

    /** Cancela al final del periodo ya pagado (o lo deshace). */
    public function cancelarAlFinal(Organization $org, bool $cancelar = true): void
    {
        $this->sincronizar($this->cliente()->subscriptions->update($org->stripe_subscription_id, ['cancel_at_period_end' => $cancelar]));
    }

    /**
     * Pasa el estado de una suscripción de Stripe a la organización. Vigente
     * aplica el plan con su fecha de renovación; terminada regresa al gratuito.
     */
    public function sincronizar(StripeObject $sub): ?Organization
    {
        $org = $this->organizacionDe($sub);
        if (! $org) {
            return null;
        }
        // Que termine una suscripción que no es la actual de la empresa (una vieja,
        // o cuando el plan se asignó a mano) no le quita nada.
        if ($org->stripe_subscription_id !== $sub->id && ! in_array($sub->status, self::VIGENTES, true)) {
            return $org;
        }

        if (in_array($sub->status, self::VIGENTES, true)) {
            $nueva = $org->stripe_subscription_id !== $sub->id;
            $plan = Plan::where('key', $sub->metadata->plan ?? $org->plan)->first();
            if ($plan && $plan->key !== $org->plan) {
                $org->applyPlan($plan);
            }
            $fin = $sub->items->data[0]->current_period_end ?? $sub->current_period_end ?? null;
            $org->forceFill([
                'stripe_id' => is_string($sub->customer) ? $sub->customer : $org->stripe_id,
                'stripe_subscription_id' => $sub->id,
                'subscription_status' => $sub->status === 'past_due' ? 'past_due' : 'active',
                'subscription_ends_at' => $fin ? Carbon::createFromTimestamp($fin) : null,
                'subscription_ciclo' => $sub->metadata->ciclo ?? $org->subscription_ciclo,
                'cancel_at_period_end' => (bool) ($sub->cancel_at_period_end ?? false),
            ])->save();
            if ($nueva) {
                $this->avisarActivacion($org, $sub->id);
            }
        } elseif (in_array($sub->status, ['canceled', 'unpaid', 'incomplete_expired'], true)) {
            if ($gratis = Plan::where('key', 'gratis')->first()) {
                $org->applyPlan($gratis);
            }
            $org->forceFill([
                'stripe_subscription_id' => null,
                'subscription_status' => 'free',
                'subscription_ends_at' => null,
                'subscription_ciclo' => null,
                'cancel_at_period_end' => false,
            ])->save();
            AuditLog::record('suscripcion_terminada', $org);
        }

        return $org;
    }

    /**
     * Correo de bienvenida al plan, una sola vez por suscripción: el webhook y
     * el regreso del Checkout llegan casi al mismo tiempo y cualquiera puede ser
     * el primero.
     */
    private function avisarActivacion(Organization $org, string $suscripcion): void
    {
        if (! Cache::add('suscripcion-avisada:'.$suscripcion, true, now()->addDays(2))) {
            return;
        }
        AuditLog::record('suscripcion_activada', $org);
        // El dueño; las empresas de antes sin dueño registrado, a su primer usuario.
        $para = $org->owner?->email ?? $org->users()->orderBy('id')->value('email');
        if ($para && $org->planModel) {
            rescue(fn () => Mail::to($para)->send(new SuscripcionActivadaMail($org, $org->planModel)), null, false);
        }
    }

    private function organizacionDe(StripeObject $sub): ?Organization
    {
        $id = $sub->metadata->organization_id ?? null;

        return ($id ? Organization::find($id) : null)
            ?? Organization::where('stripe_subscription_id', $sub->id)->first()
            ?? (is_string($sub->customer ?? null) ? Organization::where('stripe_id', $sub->customer)->first() : null);
    }
}

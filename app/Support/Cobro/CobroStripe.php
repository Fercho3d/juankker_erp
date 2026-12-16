<?php

namespace App\Support\Cobro;

use App\Mail\SolicitudFacturacionMail;
use App\Mail\SuscripcionActivadaMail;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PacSolicitud;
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
 * El precio sale de la tabla `plans` (ya con IVA) y viaja como `price_data`, así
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
        // sk_ completa, o rk_ restringida (sin operaciones que saquen dinero de la cuenta)
        return (bool) preg_match('/^(sk|rk)_(test|live)_/', (string) config('services.stripe.secret'));
    }

    public function cliente(): StripeClient
    {
        return $this->cliente ??= new StripeClient((string) config('services.stripe.secret'));
    }

    /** Lo que paga el cliente por el periodo, sin y con IVA: el precio de `plans` ya trae el IVA. */
    public static function montos(Plan $plan, string $ciclo, ?Organization $org = null): array
    {
        // Durante la oferta de lanzamiento, el precio de lanzamiento; después, el regular.
        return self::desglose($ciclo === 'anual' ? $plan->precioAnual($org) : $plan->precioMensual($org));
    }

    private function precio(Plan $plan, string $ciclo, ?Organization $org = null): array
    {
        if (! in_array($ciclo, $plan->ciclos(), true)) {
            throw new \InvalidArgumentException("El plan {$plan->key} no se contrata en ciclo {$ciclo}.");
        }

        return [
            'currency' => config('services.stripe.moneda'),
            'unit_amount' => (int) round(self::montos($plan, $ciclo, $org)['total'] * 100),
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
            'line_items' => [['price_data' => $this->precio($plan, $ciclo, $org), 'quantity' => 1]],
            'metadata' => $this->datos($org, $plan, $ciclo),
            'subscription_data' => ['metadata' => $this->datos($org, $plan, $ciclo)],
            'allow_promotion_codes' => true,
            'locale' => 'es',
            'success_url' => route('subscription.exito').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('subscription.upgrade', $plan->key),
        ]);

        return $sesion->url;
    }

    /** El paquete de facturación (adicional de cualquier plan), sin y con IVA. */
    public static function montoPaquete(): array
    {
        return self::desglose((float) config('services.pac.paquete.precio'))
            + ['timbres' => (int) config('services.pac.paquete.timbres')];
    }

    /**
     * Los precios se publican y se guardan con IVA incluido (en México el
     * precio al público es el total); el subtotal sale de quitárselo.
     */
    public static function desglose(float $total): array
    {
        return ['subtotal' => round($total / (1 + config('services.stripe.iva')), 2), 'total' => round($total, 2)];
    }

    /** Checkout de pago único del paquete de facturación de una solicitud. */
    public function checkoutPaquete(Organization $org, PacSolicitud $solicitud, User $usuario): string
    {
        $monto = self::montoPaquete();
        $datos = ['tipo' => 'paquete_timbres', 'organization_id' => (string) $org->id, 'solicitud_id' => (string) $solicitud->id];
        $sesion = $this->cliente()->checkout->sessions->create([
            'mode' => 'payment',
            'customer' => $this->clienteDe($org, $usuario),
            'client_reference_id' => (string) $org->id,
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => config('services.stripe.moneda'),
                'unit_amount' => (int) round($monto['total'] * 100),
                'product_data' => ['name' => 'ERP Juancker · Facturación electrónica: '.number_format($monto['timbres']).' timbres por un año (IVA incluido)'],
            ]]],
            'metadata' => $datos,
            'payment_intent_data' => ['metadata' => $datos],
            'locale' => 'es',
            'success_url' => route('cfdi.activar.pagado').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('cfdi.activar'),
        ]);
        $solicitud->update(['stripe_session' => $sesion->id]);

        return $sesion->url;
    }

    /** Checkout de pago único de una recarga de saldo de IA (pesos, IVA incluido). */
    public function checkoutRecargaIa(Organization $org, int $monto, User $usuario): string
    {
        $datos = ['tipo' => 'recarga_ia', 'organization_id' => (string) $org->id, 'monto' => (string) $monto, 'user_id' => (string) $usuario->id];
        $sesion = $this->cliente()->checkout->sessions->create([
            'mode' => 'payment',
            'customer' => $this->clienteDe($org, $usuario),
            'client_reference_id' => (string) $org->id,
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => config('services.stripe.moneda'),
                'unit_amount' => $monto * 100,
                'product_data' => ['name' => 'ERP Juancker · Saldo para el asistente de IA: $'.number_format($monto).' MXN (IVA incluido)'],
            ]]],
            'metadata' => $datos,
            'payment_intent_data' => ['metadata' => $datos],
            'locale' => 'es',
            'success_url' => route('asistente.saldo.pagado').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('asistente.saldo'),
        ]);

        return $sesion->url;
    }

    /** Recarga pagada (webhook o regreso del Checkout): suma el saldo una sola vez. */
    public function registrarRecargaIa(StripeObject $sesion): bool
    {
        $meta = $sesion->metadata ?? null;
        if (($sesion->mode ?? null) !== 'payment' || ($meta->tipo ?? null) !== 'recarga_ia' || ($sesion->payment_status ?? null) !== 'paid') {
            return false;
        }
        $org = Organization::find((int) ($meta->organization_id ?? 0));
        if (! $org) {
            return false;
        }

        return \App\Support\Ia\SaldoIa::abonar($org, ($sesion->amount_total ?? 0) / 100, 'stripe:'.$sesion->id, User::find((int) ($meta->user_id ?? 0)));
    }

    /**
     * Pago del paquete confirmado (webhook o regreso del Checkout): marca la
     * solicitud pagada y avisa a soporte una sola vez.
     */
    public function registrarPagoPaquete(StripeObject $sesion): ?PacSolicitud
    {
        $meta = $sesion->metadata ?? null;
        if (($sesion->mode ?? null) !== 'payment' || ($meta->tipo ?? null) !== 'paquete_timbres' || ($sesion->payment_status ?? null) !== 'paid') {
            return null;
        }
        $solicitud = PacSolicitud::where('id', (int) ($meta->solicitud_id ?? 0))
            ->where('organization_id', (int) ($meta->organization_id ?? 0))->first();
        if ($solicitud && ! $solicitud->pagada()) {
            $solicitud->update(['pagada_at' => now(), 'stripe_session' => $sesion->id, 'monto' => ($sesion->amount_total ?? 0) / 100]);
            self::avisarSolicitudPagada($solicitud);
        }

        return $solicitud;
    }

    public static function avisarSolicitudPagada(PacSolicitud $solicitud): void
    {
        AuditLog::record('paquete_timbres_pagado', $solicitud->organization);
        rescue(fn () => Mail::to(config('legal.correo'))->send(new SolicitudFacturacionMail($solicitud->load('organization'))), null, false);
    }

    /**
     * Bajar es ir a un plan más barato, o del mismo plan pasar de anual a
     * mensual: ya pagó el periodo, así que conserva lo que tiene hasta renovar.
     */
    public static function esBaja(Organization $org, Plan $plan, string $ciclo): bool
    {
        $actual = $org->planModel;

        return $actual && ((float) $plan->price < (float) $actual->price
            || ($plan->key === $actual->key && $org->subscription_ciclo === 'anual' && $ciclo === 'mensual'));
    }

    /**
     * Cambia el plan de una suscripción que ya existe. Al subir, Stripe
     * descuenta lo no usado del plan actual y cobra hoy la diferencia por los
     * días que faltan. Al bajar, el cambio se programa para la renovación.
     */
    public function cambiarPlan(Organization $org, Plan $plan, string $ciclo): void
    {
        $actual = $this->suscripcion($org->stripe_subscription_id);
        $this->liberarProgramacion($actual); // un cambio pendiente se reemplaza por éste

        if (self::esBaja($org, $plan, $ciclo)) {
            $this->programarCambio($org, $actual, $plan, $ciclo);

            return;
        }

        $nueva = $this->cliente()->subscriptions->update($actual->id, [
            'items' => [['id' => $actual->items->data[0]->id, 'price_data' => $this->precioConProducto($plan, $ciclo, $org)]],
            'proration_behavior' => 'always_invoice',
            'cancel_at_period_end' => false,
            'metadata' => $this->datos($org, $plan, $ciclo),
        ]);
        $this->sincronizar($nueva);
    }

    /**
     * Programación de Stripe en dos fases: hasta la renovación, el plan y el
     * precio de hoy; desde la renovación, el plan nuevo. La metadata de cada
     * fase pasa a la suscripción al entrar, y con ella `sincronizar()` aplica
     * el plan ese día.
     */
    private function programarCambio(Organization $org, StripeObject $actual, Plan $plan, string $ciclo): void
    {
        $item = $actual->items->data[0];
        $programacion = $this->cliente()->subscriptionSchedules->create(['from_subscription' => $actual->id]);

        $this->cliente()->subscriptionSchedules->update($programacion->id, [
            'end_behavior' => 'release',
            'proration_behavior' => 'none',
            'phases' => [
                [
                    'items' => [['price' => $item->price->id, 'quantity' => 1]],
                    'start_date' => $programacion->phases[0]->start_date,
                    'end_date' => $item->current_period_end,
                    'metadata' => $actual->metadata->toArray(),
                ],
                [
                    'items' => [['price_data' => $this->precioConProducto($plan, $ciclo, $org), 'quantity' => 1]],
                    'duration' => ['interval' => self::CICLOS[$ciclo], 'interval_count' => 1],
                    'metadata' => $this->datos($org, $plan, $ciclo),
                ],
            ],
        ]);

        $org->forceFill(['plan_siguiente' => $plan->key, 'ciclo_siguiente' => $ciclo, 'cancel_at_period_end' => false])->save();
    }

    /**
     * Fuera del Checkout, Stripe sólo acepta `price_data` sobre un producto que
     * ya exista (no `product_data`): uno por plan y ciclo, creado la primera vez.
     */
    private function precioConProducto(Plan $plan, string $ciclo, ?Organization $org = null): array
    {
        $precio = $this->precio($plan, $ciclo, $org);
        $modo = str_contains((string) config('services.stripe.secret'), '_test_') ? 'prueba' : 'real';
        $precio['product'] = Cache::rememberForever("stripe-producto:{$modo}:{$plan->key}:{$ciclo}",
            fn () => $this->cliente()->products->create([
                'name' => $precio['product_data']['name'],
                'metadata' => ['plan' => $plan->key, 'ciclo' => $ciclo],
            ])->id);
        unset($precio['product_data']);

        return $precio;
    }

    /** Suelta la programación pendiente: la suscripción sigue como está hoy. */
    private function liberarProgramacion(StripeObject $sub): void
    {
        if ($id = is_string($sub->schedule ?? null) ? $sub->schedule : ($sub->schedule->id ?? null)) {
            $this->cliente()->subscriptionSchedules->release($id);
        }
    }

    /** Se arrepiente de bajar de plan: conserva el actual y se renueva igual. */
    public function mantenerPlan(Organization $org): void
    {
        $this->liberarProgramacion($this->suscripcion($org->stripe_subscription_id));
        $org->forceFill(['plan_siguiente' => null, 'ciclo_siguiente' => null])->save();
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
        // Una suscripción con programación no acepta cancelarse: se suelta primero.
        $this->liberarProgramacion($this->suscripcion($org->stripe_subscription_id));
        $org->forceFill(['plan_siguiente' => null, 'ciclo_siguiente' => null])->save();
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
            // El cambio programado ya entró, o ya no hay programación que lo haga.
            $entro = $org->plan === $org->plan_siguiente && $org->subscription_ciclo === $org->ciclo_siguiente;
            if ($org->plan_siguiente && ($entro || empty($sub->schedule))) {
                $org->forceFill(['plan_siguiente' => null, 'ciclo_siguiente' => null])->save();
            }
            if ($nueva) {
                $this->avisarActivacion($org, $sub->id);
            }
        } elseif (in_array($sub->status, ['canceled', 'unpaid', 'incomplete_expired'], true)) {
            $org->terminarSuscripcion([
                'stripe_subscription_id' => null,
                'cancel_at_period_end' => false,
                'plan_siguiente' => null,
                'ciclo_siguiente' => null,
            ]);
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

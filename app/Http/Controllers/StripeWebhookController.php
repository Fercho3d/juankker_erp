<?php

namespace App\Http\Controllers;

use App\Support\Cobro\CobroStripe;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Throwable;
use UnexpectedValueException;

/**
 * Avisos de Stripe sobre las suscripciones: alta, renovación, cambio, pago
 * rechazado y cancelación. Sólo se aceptan con la firma del secreto del
 * webhook; el estado lo aplica `CobroStripe::sincronizar()`.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, CobroStripe $stripe)
    {
        $secreto = (string) config('services.stripe.webhook_secret');
        if ($secreto === '') {
            return response('', 404);
        }

        try {
            $evento = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secreto);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('', 400);
        }

        $objeto = $evento->data->object;

        try {
            if ($evento->type === 'checkout.session.completed' && ($objeto->mode ?? null) === 'payment') {
                $stripe->registrarPagoPaquete($objeto); // paquete de facturación
                $stripe->registrarRecargaIa($objeto); // saldo del asistente de IA
            } elseif (str_starts_with($evento->type, 'customer.subscription.')) {
                $stripe->sincronizar($objeto);
            } elseif ($id = $this->suscripcionDe($evento->type, $objeto)) {
                // El aviso trae la suscripción sólo por su id: se lee completa.
                $stripe->sincronizar($stripe->suscripcion($id));
            }
        } catch (Throwable $e) {
            // Stripe reintenta si no respondemos 2xx: que lo vuelva a mandar.
            report($e);

            return response('', 500);
        }

        return response('', 200);
    }

    /**
     * La suscripción de un Checkout completado o de una factura pagada o
     * rechazada. En versiones nuevas de la API la de la factura viene en `parent`.
     */
    private function suscripcionDe(string $tipo, $objeto): ?string
    {
        return match ($tipo) {
            'checkout.session.completed' => ($objeto->mode ?? null) === 'subscription' ? ($objeto->subscription ?? null) : null,
            'invoice.paid', 'invoice.payment_failed' => $objeto->subscription
                ?? $objeto->parent->subscription_details->subscription
                ?? null,
            default => null,
        };
    }
}

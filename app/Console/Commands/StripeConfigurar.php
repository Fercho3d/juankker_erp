<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Stripe\StripeClient;
use Throwable;

/**
 * Deja listo el cobro con Stripe en esta instalación sin que las llaves pasen
 * por ningún chat: las pide ocultas, crea el webhook y la configuración del
 * portal en la cuenta de Stripe y las guarda en el `.env`.
 */
class StripeConfigurar extends Command
{
    protected $signature = 'stripe:configurar';

    protected $description = 'Pide las llaves de Stripe, crea el webhook y el portal, y las guarda en el .env';

    private const EVENTOS = [
        'checkout.session.completed',
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'invoice.paid',
        'invoice.payment_failed',
    ];

    public function handle(): int
    {
        $secreta = trim((string) $this->secret('Llave secreta (sk_… o restringida rk_…)'));
        $publica = trim((string) $this->ask('Llave publicable (pk_test_… o pk_live_…)'));

        if (! preg_match('/^(sk|rk)_(test|live)_/', $secreta) || ! preg_match('/^pk_(test|live)_/', $publica)
            || str_contains($secreta, '_test_') !== str_contains($publica, '_test_')) {
            $this->error('Las llaves no tienen el formato esperado o mezclan modo de prueba y modo real.');

            return self::FAILURE;
        }

        $stripe = new StripeClient($secreta);
        $url = route('api.stripe.webhook');

        try {
            $cuenta = $stripe->accounts->retrieve();
            // El secreto de un webhook sólo se ve al crearlo: se reemplaza el de esta URL.
            foreach ($stripe->webhookEndpoints->all(['limit' => 100])->data as $ep) {
                if ($ep->url === $url) {
                    $stripe->webhookEndpoints->delete($ep->id);
                }
            }
            $webhook = $stripe->webhookEndpoints->create([
                'url' => $url,
                'enabled_events' => self::EVENTOS,
                'description' => 'ERP Juancker: suscripciones',
            ]);
            $portal = $stripe->billingPortal->configurations->create([
                'business_profile' => ['headline' => 'ERP Juancker: tu plan, tus pagos y tus facturas'],
                'features' => [
                    'customer_update' => ['enabled' => true, 'allowed_updates' => ['email', 'address', 'tax_id']],
                    'invoice_history' => ['enabled' => true],
                    'payment_method_update' => ['enabled' => true],
                    'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end'],
                ],
            ]);
        } catch (Throwable $e) {
            $this->error('Stripe rechazó la configuración: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->guardar([
            'STRIPE_KEY' => $publica,
            'STRIPE_SECRET' => $secreta,
            'STRIPE_WEBHOOK_SECRET' => $webhook->secret,
            'STRIPE_PORTAL_CONFIG' => $portal->id,
        ]);
        if (app()->configurationIsCached()) {
            Artisan::call('config:cache');
        }

        $this->info('Listo. Cuenta: '.($cuenta->settings->dashboard->display_name ?? $cuenta->id)
            .(str_contains($secreta, '_test_') ? ' (modo de prueba)' : ' (MODO REAL: se cobra de verdad)'));
        $this->line('Webhook: '.$url);

        return self::SUCCESS;
    }

    /** Reemplaza o agrega cada variable en el `.env` sin tocar las demás. */
    private function guardar(array $valores): void
    {
        $ruta = app()->environmentFilePath();
        $env = (string) file_get_contents($ruta);
        foreach ($valores as $clave => $valor) {
            $linea = $clave.'='.$valor;
            $env = preg_match("/^{$clave}=.*$/m", $env)
                ? preg_replace("/^{$clave}=.*$/m", str_replace('$', '\\$', $linea), $env)
                : rtrim($env, "\n")."\n".$linea."\n";
        }
        file_put_contents($ruta, $env);
    }
}

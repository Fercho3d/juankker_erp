<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Support\Cobro\CobroStripe;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Stripe\StripeObject;
use Tests\TestCase;

class StripeSuscripcionTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::find(1);
        $this->org = $this->user->organization;
        $this->org->forceFill(['plan' => 'gratis', 'subscription_status' => 'free', 'stripe_id' => null,
            'stripe_subscription_id' => null, 'subscription_ends_at' => null, 'cancel_at_period_end' => false])->save();
        config(['services.stripe.secret' => 'sk_test_prueba', 'services.stripe.webhook_secret' => 'whsec_prueba']);
    }

    private function suscripcion(array $datos = []): array
    {
        return array_replace_recursive([
            'id' => 'sub_1', 'object' => 'subscription', 'status' => 'active', 'customer' => 'cus_1',
            'cancel_at_period_end' => false,
            'metadata' => ['organization_id' => (string) $this->org->id, 'plan' => 'profesional', 'ciclo' => 'mensual'],
            'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'current_period_end' => now()->addMonth()->timestamp]]],
        ], $datos);
    }

    /** El plan `facturacion` ya no se vende (es un adicional), pero el mecanismo de planes sólo anuales sigue. */
    private function planSoloAnualActivo(): void
    {
        Plan::where('key', 'facturacion')->update(['activo' => true, 'visible' => true]);
    }

    private function webhook(string $tipo, array $objeto, string $secreto = 'whsec_prueba')
    {
        $cuerpo = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $tipo, 'data' => ['object' => $objeto]]);
        $t = time();

        return $this->call('POST', '/api/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$cuerpo}", $secreto),
        ], $cuerpo);
    }

    public function test_en_produccion_sin_stripe_no_se_activa_un_plan_de_pago(): void
    {
        config(['services.stripe.secret' => null]);
        $this->app->detectEnvironment(fn () => 'production');

        // En "production" el token CSRF sí se revisa; aquí sólo importa el cobro.
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
            ->actingAs($this->user)->post(route('subscription.confirm', 'basico'))->assertSessionHasErrors('pago');

        $this->assertSame('gratis', $this->org->refresh()->plan);
    }

    public function test_fuera_de_produccion_sin_stripe_se_activa_para_pruebas(): void
    {
        config(['services.stripe.secret' => null]);

        $this->actingAs($this->user)->post(route('subscription.confirm', 'basico'), ['ciclo' => 'anual']);

        $org = $this->org->refresh();
        $this->assertSame('basico', $org->plan);
        $this->assertSame('anual', $org->subscription_ciclo);
        $this->assertTrue($org->subscription_ends_at->greaterThan(now()->addMonths(11)));
    }

    public function test_con_stripe_manda_al_checkout(): void
    {
        $this->mock(CobroStripe::class, function ($m) {
            $m->shouldReceive('configurado')->andReturn(true);
            $m->shouldReceive('checkout')->withArgs(fn ($org, $plan, $ciclo) => $plan->key === 'basico' && $ciclo === 'mensual')
                ->andReturn('https://checkout.stripe.com/c/pay/prueba');
        });

        $this->actingAs($this->user)->post(route('subscription.confirm', 'basico'), ['ciclo' => 'mensual'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/prueba');
        $this->assertSame('gratis', $this->org->refresh()->plan); // se activa hasta que Stripe confirme
    }

    public function test_los_precios_llevan_iva(): void
    {
        $plan = \App\Models\Plan::where('key', 'basico')->first();

        // El precio publicado ya trae el IVA: eso se cobra, y el subtotal sale de quitárselo
        $this->assertSame(round((float) $plan->price, 2), CobroStripe::montos($plan, 'mensual')['total']);
        $this->assertSame(round($plan->price / 1.16, 2), CobroStripe::montos($plan, 'mensual')['subtotal']);
    }

    public function test_el_webhook_rechaza_una_firma_invalida(): void
    {
        $this->webhook('customer.subscription.updated', $this->suscripcion(), 'whsec_otro')->assertStatus(400);

        $this->assertSame('gratis', $this->org->refresh()->plan);
    }

    public function test_una_suscripcion_activa_aplica_el_plan_y_su_renovacion(): void
    {
        $this->webhook('customer.subscription.updated', $this->suscripcion())->assertOk();

        $org = $this->org->refresh();
        $this->assertSame('profesional', $org->plan);
        $this->assertSame('active', $org->subscription_status);
        $this->assertSame('sub_1', $org->stripe_subscription_id);
        $this->assertSame('cus_1', $org->stripe_id);
        $this->assertTrue($org->subscription_ends_at->isFuture());
        $this->assertTrue($org->isActive());
    }

    public function test_un_pago_rechazado_da_dias_de_gracia(): void
    {
        $this->webhook('customer.subscription.updated', $this->suscripcion(['status' => 'past_due',
            'items' => ['data' => [['current_period_end' => now()->subDays(2)->timestamp]]]]))->assertOk();
        $this->assertSame('past_due', $this->org->refresh()->subscription_status);
        $this->assertTrue($this->org->isActive());

        $this->org->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
        $this->assertFalse($this->org->refresh()->isActive());
    }

    public function test_sin_plan_gratis_al_terminar_la_suscripcion_la_cuenta_queda_en_pausa(): void
    {
        $this->webhook('customer.subscription.updated', $this->suscripcion())->assertOk();
        $this->webhook('customer.subscription.deleted', $this->suscripcion(['status' => 'canceled']))->assertOk();

        $org = $this->org->refresh();
        $this->assertSame('cancelled', $org->subscription_status);
        $this->assertNull($org->stripe_subscription_id);
        $this->assertFalse($org->isActive());
        $this->actingAs($this->user)->get('/crm')->assertRedirect(route('pricing'));
    }

    public function test_al_terminar_la_suscripcion_regresa_al_gratuito_si_se_ofrece(): void
    {
        Plan::where('key', 'gratis')->update(['activo' => true]);
        $this->webhook('customer.subscription.updated', $this->suscripcion())->assertOk();
        $this->webhook('customer.subscription.deleted', $this->suscripcion(['status' => 'canceled']))->assertOk();

        $org = $this->org->refresh();
        $this->assertSame('gratis', $org->plan);
        $this->assertSame('free', $org->subscription_status);
        $this->assertNull($org->stripe_subscription_id);
    }

    public function test_una_suscripcion_vieja_no_pisa_la_nueva(): void
    {
        $this->webhook('customer.subscription.updated', $this->suscripcion(['id' => 'sub_nueva']))->assertOk();
        $this->webhook('customer.subscription.deleted', $this->suscripcion(['id' => 'sub_vieja', 'status' => 'canceled']))->assertOk();

        $this->assertSame('profesional', $this->org->refresh()->plan);
        $this->assertSame('sub_nueva', $this->org->stripe_subscription_id);
    }

    public function test_checkout_completado_lee_la_suscripcion_y_la_aplica(): void
    {
        $this->partialMock(CobroStripe::class, fn ($m) => $m->shouldReceive('suscripcion')->with('sub_1')
            ->andReturn(StripeObject::constructFrom($this->suscripcion(['metadata' => ['plan' => 'basico']]))));

        $this->webhook('checkout.session.completed', ['id' => 'cs_1', 'object' => 'checkout.session', 'mode' => 'subscription', 'subscription' => 'sub_1'])->assertOk();

        $this->assertSame('basico', $this->org->refresh()->plan);
    }

    public function test_el_regreso_del_checkout_ignora_sesiones_de_otra_empresa(): void
    {
        $this->partialMock(CobroStripe::class, function ($m) {
            $m->shouldReceive('sesion')->andReturn(StripeObject::constructFrom([
                'id' => 'cs_1', 'client_reference_id' => '999999', 'status' => 'complete', 'subscription' => 'sub_x']));
            $m->shouldNotReceive('suscripcion');
        });

        $this->actingAs($this->user)->get(route('subscription.exito', ['session_id' => 'cs_1']))->assertRedirect(route('subscription.index'));

        $this->assertSame('gratis', $this->org->refresh()->plan);
    }

    public function test_cancelar_con_suscripcion_conserva_lo_pagado_hasta_el_final(): void
    {
        $this->org->forceFill(['plan' => 'basico', 'subscription_status' => 'active', 'stripe_subscription_id' => 'sub_1',
            'subscription_ends_at' => now()->addDays(20)])->save();
        $this->mock(CobroStripe::class, function ($m) {
            $m->shouldReceive('configurado')->andReturn(true);
            $m->shouldReceive('cancelarAlFinal')->once()->withArgs(fn ($org, $cancelar = true) => $cancelar);
        });

        $this->actingAs($this->user)->get(route('subscription.index'))->assertSee(__('Cancelar suscripción'));
        $this->actingAs($this->user)->post(route('subscription.cancel'))->assertSessionHasNoErrors();

        $this->assertSame('basico', $this->org->refresh()->plan);
        $this->assertTrue($this->org->isActive());
        $this->actingAs($this->user)->post(route('subscription.confirm', 'gratis'))->assertNotFound(); // ya no se ofrece
    }

    public function test_pasar_al_gratuito_con_suscripcion_cancela_al_final_del_periodo(): void
    {
        Plan::where('key', 'gratis')->update(['activo' => true]);
        $this->org->forceFill(['plan' => 'basico', 'subscription_status' => 'active', 'stripe_subscription_id' => 'sub_1',
            'subscription_ends_at' => now()->addDays(20)])->save();
        $this->mock(CobroStripe::class, function ($m) {
            $m->shouldReceive('configurado')->andReturn(true);
            $m->shouldReceive('cancelarAlFinal')->once()->withArgs(fn ($org, $cancelar = true) => $cancelar);
        });

        $this->actingAs($this->user)->post(route('subscription.confirm', 'gratis'))->assertSessionHasNoErrors();

        $this->assertSame('basico', $this->org->refresh()->plan); // conserva lo pagado
    }

    public function test_las_pantallas_muestran_precios_con_iva_y_ciclos(): void
    {
        $this->actingAs($this->user)->get(route('subscription.index'))->assertOk()->assertSee(__('IVA incluido'))->assertSee(__('Contratar'));
        $this->actingAs($this->user)->get(route('subscription.upgrade', 'basico'))->assertOk()
            ->assertSee(__('Pagar con tarjeta'))->assertSee(__('2 meses gratis'))->assertSee(number_format((float) Plan::where('key', 'basico')->value('price'), 2));
    }

    public function test_el_correo_de_bienvenida_sale_una_vez_aunque_lleguen_webhook_y_regreso(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $this->webhook('customer.subscription.created', $this->suscripcion(['id' => 'sub_correo']))->assertOk();
        $this->webhook('customer.subscription.updated', $this->suscripcion(['id' => 'sub_correo']))->assertOk();
        app(CobroStripe::class)->sincronizar(StripeObject::constructFrom($this->suscripcion(['id' => 'sub_correo'])));

        \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\SuscripcionActivadaMail::class, 1);
    }

    public function test_cancelar_una_suscripcion_ajena_no_quita_un_plan_asignado_a_mano(): void
    {
        $this->org->forceFill(['plan' => 'profesional', 'subscription_status' => 'active', 'stripe_subscription_id' => null])->save();

        $this->webhook('customer.subscription.deleted', $this->suscripcion(['id' => 'sub_prueba', 'status' => 'canceled']))->assertOk();

        $this->assertSame('profesional', $this->org->refresh()->plan);
    }

    public function test_bajar_es_plan_mas_barato_o_de_anual_a_mensual(): void
    {
        $plan = fn ($k) => \App\Models\Plan::where('key', $k)->first();
        $this->org->forceFill(['plan' => 'profesional', 'subscription_ciclo' => 'mensual'])->save();
        $org = $this->org->refresh();

        $this->assertTrue(CobroStripe::esBaja($org, $plan('basico'), 'mensual'));
        $this->assertFalse(CobroStripe::esBaja($org, $plan('enterprise'), 'mensual'));
        $this->assertFalse(CobroStripe::esBaja($org, $plan('profesional'), 'anual'));

        $org->forceFill(['subscription_ciclo' => 'anual'])->save();
        $this->assertTrue(CobroStripe::esBaja($org->refresh(), $plan('profesional'), 'mensual'));
        $this->assertFalse(CobroStripe::esBaja($org, $plan('enterprise'), 'mensual')); // subir de plan entra hoy
    }

    public function test_un_cambio_programado_conserva_el_plan_hasta_la_renovacion(): void
    {
        $this->webhook('customer.subscription.updated', $this->suscripcion())->assertOk();
        $this->org->refresh()->forceFill(['plan_siguiente' => 'basico', 'ciclo_siguiente' => 'mensual'])->save();

        // Ya con la programación, antes de renovar: sigue en Profesional
        $this->webhook('customer.subscription.updated', $this->suscripcion(['schedule' => 'sub_sched_1']))->assertOk();
        $org = $this->org->refresh();
        $this->assertSame('profesional', $org->plan);
        $this->assertSame('basico', $org->plan_siguiente);

        // Renovación: la fase nueva pone su metadata y entra el plan Básico
        $this->webhook('customer.subscription.updated', $this->suscripcion(['schedule' => 'sub_sched_1', 'metadata' => ['plan' => 'basico'],
            'items' => ['data' => [['current_period_end' => now()->addMonths(2)->timestamp]]]]))->assertOk();
        $org = $this->org->refresh();
        $this->assertSame('basico', $org->plan);
        $this->assertNull($org->plan_siguiente);
        $this->assertSame(5, (int) $org->max_users);
    }

    public function test_sin_programacion_se_olvida_el_cambio_pendiente(): void
    {
        $this->webhook('customer.subscription.updated', $this->suscripcion())->assertOk();
        $this->org->refresh()->forceFill(['plan_siguiente' => 'basico', 'ciclo_siguiente' => 'mensual'])->save();

        $this->webhook('customer.subscription.updated', $this->suscripcion())->assertOk(); // sin schedule

        $this->assertNull($this->org->refresh()->plan_siguiente);
        $this->assertSame('profesional', $this->org->plan);
    }

    public function test_bajar_de_plan_avisa_la_fecha_y_se_puede_mantener(): void
    {
        $this->org->forceFill(['plan' => 'profesional', 'subscription_status' => 'active', 'stripe_subscription_id' => 'sub_1',
            'subscription_ends_at' => now()->addDays(20)])->save();
        $this->mock(CobroStripe::class, function ($m) {
            $m->shouldReceive('configurado')->andReturn(true);
            $m->shouldReceive('cambiarPlan')->once()->andReturnUsing(fn ($org) => $org->forceFill(['plan_siguiente' => 'basico', 'ciclo_siguiente' => 'mensual'])->save());
            $m->shouldReceive('mantenerPlan')->once()->andReturnUsing(fn ($org) => $org->forceFill(['plan_siguiente' => null])->save());
        });

        $this->actingAs($this->user)->get(route('subscription.upgrade', 'basico'))->assertSee(__('Conservas tu plan actual hasta tu renovación del :fecha; desde ese día pasas a este plan y pagas su precio.', ['fecha' => now()->addDays(20)->format('d/m/Y')]));
        $this->actingAs($this->user)->post(route('subscription.confirm', 'basico'), ['ciclo' => 'mensual'])->assertSessionHas('status');
        $this->assertSame('profesional', $this->org->refresh()->plan);
        $this->actingAs($this->user)->get(route('subscription.index'))->assertSee(__('Mantener mi plan actual'));

        $this->actingAs($this->user)->post(route('subscription.mantener'))->assertSessionHasNoErrors();
        $this->assertNull($this->org->refresh()->plan_siguiente);
    }

    public function test_el_plan_de_facturacion_solo_se_ofrece_anual(): void
    {
        $this->planSoloAnualActivo();
        $this->actingAs($this->user)->get(route('subscription.upgrade', 'facturacion'))->assertOk()
            ->assertSee('value="anual"', false)->assertDontSee('value="mensual"', false)
            ->assertSee(number_format(5090, 2))->assertSee(__('Contrato anual'));
    }

    public function test_el_plan_de_facturacion_rechaza_el_ciclo_mensual(): void
    {
        $this->planSoloAnualActivo();
        $this->mock(CobroStripe::class, function ($m) {
            $m->shouldReceive('configurado')->andReturn(true);
            $m->shouldNotReceive('checkout');
        });

        $this->actingAs($this->user)->post(route('subscription.confirm', 'facturacion'), ['ciclo' => 'mensual'])
            ->assertSessionHasErrors('ciclo');
        $this->assertSame('gratis', $this->org->refresh()->plan);
    }

    public function test_el_plan_de_facturacion_sin_ciclo_se_cobra_anual(): void
    {
        $this->planSoloAnualActivo();
        $this->mock(CobroStripe::class, function ($m) {
            $m->shouldReceive('configurado')->andReturn(true);
            $m->shouldReceive('checkout')->once()->withArgs(fn ($org, $plan, $ciclo) => $plan->key === 'facturacion' && $ciclo === 'anual')
                ->andReturn('https://checkout.stripe.com/c/pay/anual');
        });

        $this->actingAs($this->user)->post(route('subscription.confirm', 'facturacion'))
            ->assertRedirect('https://checkout.stripe.com/c/pay/anual');
    }

    public function test_stripe_no_arma_un_cobro_mensual_de_un_plan_solo_anual(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $metodo = new \ReflectionMethod(CobroStripe::class, 'precio');
        $metodo->invoke(new CobroStripe, \App\Models\Plan::where('key', 'facturacion')->first(), 'mensual');
    }

    public function test_precios_muestra_el_anual_del_plan_de_facturacion(): void
    {
        $this->planSoloAnualActivo();
        $this->get(route('pricing'))->assertOk()->assertSee('$5,090')->assertSee(__('/año'));
    }

    public function test_superadmin_puede_marcar_y_desmarcar_solo_anual(): void
    {
        $admin = User::create(['name' => 'Super '.uniqid(), 'email' => uniqid().'@super.test', 'password' => bcrypt('Secreta123'),
            'organization_id' => $this->org->id, 'is_superadmin' => true]);
        $plan = \App\Models\Plan::where('key', 'facturacion')->first();
        $datos = $plan->only(['key', 'name', 'tagline', 'price', 'precio_anual', 'max_users', 'max_branches', 'max_products', 'max_storage_gb', 'orden'])
            + ['modules' => implode("\n", $plan->modules), 'features' => implode("\n", $plan->features), 'activo' => 1, 'visible' => 1];

        $this->actingAs($admin)->put(route('superadmin.planes.update', $plan), $datos)->assertSessionHasNoErrors();
        $this->assertFalse($plan->refresh()->solo_anual); // casilla desmarcada

        $this->actingAs($admin)->put(route('superadmin.planes.update', $plan), $datos + ['solo_anual' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($plan->refresh()->solo_anual);
        $this->actingAs($admin)->get(route('superadmin.planes'))->assertOk()->assertSee(__('Sólo anual (no se ofrece el mensual)'));
    }
}

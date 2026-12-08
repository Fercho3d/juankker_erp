<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Support\Cobro\CobroStripe;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Precio de lanzamiento hasta `planes.oferta_hasta`; al día siguiente, el regular. Sin descuentos ficticios. */
class OfertaLanzamientoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['planes.oferta_hasta' => '2026-12-31']);
        Plan::where('key', 'profesional')->update(['price' => 1299, 'precio_anual' => 12990, 'precio_regular' => 1999, 'precio_anual_regular' => 19990]);
    }

    private function en(string $fecha): void
    {
        $this->travelTo(Carbon::parse($fecha, 'America/Mexico_City'));
    }

    private function profesional(): Plan
    {
        return Plan::where('key', 'profesional')->firstOrFail();
    }

    public function test_durante_la_oferta_se_cobra_el_precio_de_lanzamiento(): void
    {
        $this->en('2026-12-31 23:59:00');
        $plan = $this->profesional();

        $this->assertTrue($plan->enOferta());
        $this->assertSame(35, $plan->descuento());
        $this->assertSame((float) $plan->price, CobroStripe::montos($plan, 'mensual')['total']);
        $this->assertSame((float) $plan->precio_anual, CobroStripe::montos($plan, 'anual')['total']);

        $this->get('/')->assertOk()->assertSee('Oferta de lanzamiento')->assertSee('31 de diciembre de 2026')
            ->assertSeeInOrder(['$'.number_format($plan->precio_regular), '$'.number_format($plan->price)]);
    }

    public function test_al_terminar_la_oferta_se_cobra_el_regular_y_ya_no_se_anuncia(): void
    {
        $this->en('2027-01-01 00:00:01');
        $plan = $this->profesional();

        $this->assertFalse($plan->enOferta());
        $this->assertSame(0, $plan->descuento());
        $this->assertSame((float) $plan->precio_regular, CobroStripe::montos($plan, 'mensual')['total']);
        $this->assertSame((float) $plan->precio_anual_regular, CobroStripe::montos($plan, 'anual')['total']);

        $this->get('/')->assertOk()->assertDontSee('Oferta de lanzamiento')->assertDontSee('$1,299');
    }

    public function test_un_plan_sin_precio_regular_no_cambia(): void
    {
        $facturacion = Plan::where('key', 'facturacion')->firstOrFail();
        foreach (['2026-12-15 12:00', '2027-02-01 12:00'] as $fecha) {
            $this->en($fecha);
            $this->assertFalse($facturacion->enOferta());
            $this->assertSame((float) $facturacion->precio_anual, CobroStripe::montos($facturacion, 'anual')['total']);
        }
    }

    public function test_quien_se_registro_antes_del_cierre_conserva_el_precio_al_contratar_despues(): void
    {
        $plan = $this->profesional();
        $diciembre = Organization::create(['name' => 'Registrada en diciembre '.uniqid()]);
        $diciembre->forceFill(['created_at' => Carbon::parse('2026-12-30 18:00', 'America/Mexico_City')])->save();
        $enero = Organization::create(['name' => 'Registrada en enero '.uniqid()]);
        $enero->forceFill(['created_at' => Carbon::parse('2027-01-02 10:00', 'America/Mexico_City')])->save();

        $this->en('2027-01-05 12:00');

        $this->assertSame((float) $plan->price, CobroStripe::montos($plan, 'mensual', $diciembre)['total']);
        $this->assertSame((float) $plan->precio_anual, CobroStripe::montos($plan, 'anual', $diciembre)['total']);
        $this->assertSame((float) $plan->precio_regular, CobroStripe::montos($plan, 'mensual', $enero)['total']);

        // En su pantalla de suscripción lo ve con el regular tachado.
        $usuario = User::create(['name' => 'Dueña '.uniqid(), 'email' => uniqid().'@prueba.test', 'password' => bcrypt('Secreta123'),
            'organization_id' => $diciembre->id, 'activo' => true]);
        $diciembre->forceFill(['owner_id' => $usuario->id])->save();
        $this->actingAs($usuario)->get(route('subscription.index'))->assertOk()
            ->assertSee('te respetamos el precio de lanzamiento')->assertSeeInOrder(['$'.number_format($plan->precio_regular), '$'.number_format($plan->price)]);
    }
}

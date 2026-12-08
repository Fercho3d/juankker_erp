<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** El plan decide cuántos RFC lleva el despacho (`plans.max_rfc`; null = sin tope). */
class DespachoTopeRfcTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(?int $tope): User
    {
        $plan = Plan::create(['key' => 'p-'.uniqid(), 'name' => 'Plan prueba', 'modules' => ['despacho'], 'max_rfc' => $tope, 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Empresa '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);

        return User::create(['name' => 'Dueño', 'email' => uniqid().'@empresa.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
    }

    public function test_con_tope_no_deja_dar_de_alta_mas_rfc(): void
    {
        $u = $this->usuario(1);
        $this->actingAs($u)->get('/despacho')->assertSee(__('Tu plan: :o de :n RFC.', ['o' => 0, 'n' => 1]));
        $this->post('/despacho', ['rfc' => 'CACX7605101P8', 'razon_social' => 'Mi empresa'])->assertSessionHasNoErrors();
        $this->post('/despacho', ['rfc' => 'EMP010101AB1', 'razon_social' => 'Otra'])->assertSessionHasErrors('rfc');
        $this->assertSame(1, Contribuyente::where('organization_id', $u->organization_id)->count());
        $this->get('/despacho')->assertSee(__('Cambiar de plan para llevar más RFC'))->assertDontSee('name="razon_social"', false);
    }

    public function test_sin_tope_no_limita(): void
    {
        $u = $this->usuario(null);
        $this->actingAs($u);
        foreach (['CACX7605101P8', 'EMP010101AB1', 'OTR010101AB1'] as $rfc) {
            $this->post('/despacho', ['rfc' => $rfc, 'razon_social' => $rfc])->assertSessionHasNoErrors();
        }
        $this->get('/despacho')->assertDontSee(__('Tu plan: :o de :n RFC.', ['o' => 3, 'n' => 3]));
        $this->assertSame(3, Contribuyente::where('organization_id', $u->organization_id)->count());
    }
}

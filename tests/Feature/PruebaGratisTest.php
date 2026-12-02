<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PruebaGratisTest extends TestCase
{
    use DatabaseTransactions;

    private function registrarse(?string $plan = null, string $destino = '/'): User
    {
        Mail::fake();
        $correo = 'prueba'.uniqid().'@empresa.test';
        $this->withSession(array_filter([
            'pending_registration' => ['name' => 'Ana', 'organization_name' => 'Refaccionaria Prueba', 'email' => $correo, 'password' => bcrypt('Secreta123!')],
            'otp' => ['code' => '123456', 'expires' => now()->addMinutes(5)->timestamp, 'attempts' => 0],
            'plan_a_contratar' => $plan,
        ]))->post(route('register.verify'), ['code' => '123456'])->assertRedirect($destino);

        return User::where('email', $correo)->firstOrFail();
    }

    public function test_la_prueba_de_14_dias_es_solo_del_plan_basico(): void
    {
        $org = $this->registrarse()->organization;

        $this->assertSame('basico', Organization::PLAN_PRUEBA);
        $this->assertSame('basico', $org->plan);
        $this->assertSame('trial', $org->subscription_status);
        $this->assertTrue($org->inTrial());
        $this->assertTrue($org->trial_ends_at->isSameDay(now()->addDays(14)));
        $this->assertTrue($org->esPremium());
        $this->assertSame(5, (int) $org->max_users); // límites del Básico
        $this->assertTrue($org->allowsModule('cfdi')); // ve la facturación para pedirla (y pagarla) como adicional
        $this->assertFalse($org->allowsModule('crm'));
    }

    public function test_en_prueba_puede_contratar_el_plan_que_esta_probando(): void
    {
        $user = $this->registrarse();

        $this->actingAs($user)->get(route('subscription.index'))->assertOk()
            ->assertSee(route('subscription.upgrade', Organization::PLAN_PRUEBA))
            ->assertDontSee(__('Plan actual').'</span>', false);
    }

    public function test_al_vencer_la_prueba_le_pide_elegir_plan(): void
    {
        $user = $this->registrarse();
        $user->organization->forceFill(['trial_ends_at' => now()->subDay()])->save();

        $this->actingAs($user)->get('/clientes')->assertRedirect(route('pricing'));
    }

    public function test_los_demas_planes_se_registran_y_pasan_directo_a_pagar(): void
    {
        $this->get(route('register', ['plan' => 'profesional']))->assertOk()->assertSee(__('Al verificar tu correo pasas directo al pago del plan :plan.', ['plan' => 'Profesional']));
        $this->get(route('register', ['plan' => 'basico']))->assertOk()->assertSee(__('Plan Básico · 14 días gratis · sin tarjeta'));

        $this->registrarse('profesional', route('subscription.upgrade', 'profesional'));
    }

    public function test_la_portada_solo_ofrece_prueba_en_el_basico(): void
    {
        $this->get('/')->assertOk()
            ->assertSee(route('register', ['plan' => 'profesional']), false)
            ->assertSee(route('register', ['plan' => 'enterprise']), false)
            ->assertDontSee('plan Profesional 14 días');
    }
}
